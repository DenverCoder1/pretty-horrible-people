<?php
declare(strict_types=1);

namespace Pyx\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Pyx\Deck\CardSet;
use Pyx\Game\Clock;
use Pyx\Game\EventPublisher;
use Pyx\Game\Game;
use Pyx\Game\GameOptions;
use Pyx\Game\Randomizer;
use Pyx\Game\TimerScheduler;
use Pyx\Server\ClientIp;
use Pyx\Server\GameServer;
use Pyx\Server\UserSession;
use Pyx\Stats\FileStatsRecorder;
use Pyx\Stats\StatsDeck;
use Pyx\Stats\StatsGameStarted;
use Pyx\Support\AdminToken;
use Pyx\Support\Config;
use Pyx\Support\DeckLoader;
use Pyx\Support\ErrorCode;
use Pyx\Support\PyxException;
use Workerman\Connection\TcpConnection;

final class SupportTest extends TestCase
{
    public function testAdminTokenIsBoundToSecretIpAndExpiry(): void
    {
        $token = AdminToken::issue("secret", "session", 60);
        self::assertTrue(AdminToken::verify($token, "secret"));
        self::assertFalse(AdminToken::verify($token, "wrong"));
        self::assertFalse(AdminToken::verify($token . "x", "secret"));
        self::assertFalse(
            AdminToken::verify(
                AdminToken::issue("secret", "session", -1),
                "secret",
            ),
        );
    }

    public function testStatisticsSpoolUsesStructuredAppendOnlyEvents(): void
    {
        $directory =
            sys_get_temp_dir() . "/pyx-stats-" . bin2hex(random_bytes(6));
        $recorder = new FileStatsRecorder($directory);
        try {
            $recorder->gameStarted(
                new StatsGameStarted(
                    "0123456789abcdef0123456789abcdef",
                    1_700_000_000.25,
                    "Host",
                    3,
                    [new StatsDeck(0, null, "CUSTOM", "Custom")],
                ),
            );
            $lines = file(
                $directory . "/pending.ndjson",
                FILE_IGNORE_NEW_LINES,
            );
            self::assertIsArray($lines);
            self::assertCount(1, $lines);
            $event = json_decode($lines[0], true, 512, JSON_THROW_ON_ERROR);
            self::assertSame("gameStarted", $event["type"]);
            self::assertSame("Host", $event["data"]["hostNickname"]);
            self::assertNull($event["data"]["decks"][0]["cardSetId"]);
        } finally {
            foreach (glob($directory . "/*") ?: [] as $file) {
                unlink($file);
            }
            if (is_dir($directory)) {
                rmdir($directory);
            }
        }
    }

    public function testIconFormattingUsesCurrentColorAndRequestedSize(): void
    {
        require_once dirname(__DIR__) . "/views/components/icons.php";

        $prefix =
            '<svg aria-hidden="true" focusable="false" stroke="currentColor" fill="currentColor" stroke-width="0"';
        $svg = '<svg viewBox="0 0 1 1"><path d="M0 0h1v1H0z"/></svg>';

        self::assertStringStartsWith(
            $prefix . ' height="1em" width="1em"',
            formatIcon($svg),
        );
        self::assertStringStartsWith(
            $prefix . ' height="2rem" width="2rem"',
            formatIcon($svg, "2rem"),
        );
        self::assertStringContainsString(
            'class="icon-directional"',
            formatIcon($svg, "1em", true),
        );
    }

    public function testAssetUrlsAreContentVersioned(): void
    {
        $root = sys_get_temp_dir() . "/pyx-assets-" . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($root . "/assets", 0777, true));
        file_put_contents($root . "/assets/app.css", "body { color: navy; }");
        require_once dirname(__DIR__) . "/views/components/assets.php";

        try {
            self::assertSame(
                "/assets/app.css?v=" .
                    substr(hash("sha256", "body { color: navy; }"), 0, 12),
                pyxAssetUrl("/assets/app.css", $root),
            );
            $this->expectException(\RuntimeException::class);
            pyxAssetUrl("/assets/missing.css", $root);
        } finally {
            unlink($root . "/assets/app.css");
            rmdir($root . "/assets");
            rmdir($root);
        }
    }

    public function testClientIpUsesOnlyTheUntrustedEndOfForwardedChain(): void
    {
        self::assertSame(
            "203.0.113.7",
            ClientIp::fromHeaders(
                "127.0.0.1",
                "198.51.100.2, 203.0.113.7, 127.0.0.1",
                ["127.0.0.1", "::1"],
            ),
        );
        self::assertSame(
            "127.0.0.1",
            ClientIp::fromHeaders("127.0.0.1", "invalid", ["127.0.0.1", "::1"]),
        );
    }

    public function testCallTextRendersBlanksAndSuppressesPunctuationTrailingBlank(): void
    {
        self::assertSame(
            "Why is ________ better than ________?",
            DeckLoader::callText(["Why is ", " better than ", "?"]),
        );
        self::assertSame(
            "Where is my super suit?",
            DeckLoader::callText(["Where is my super suit?", ""]),
        );
    }

    public function testNormalizeKeepsPickForStaticBlackCards(): void
    {
        $deck = DeckLoader::normalize(
            json_encode(
                [
                    "name" => "Static",
                    "code" => "STATIC",
                    "calls" => [["text" => ["A question with no blank"]]],
                    "responses" => [],
                ],
                JSON_THROW_ON_ERROR,
            ),
        );

        self::assertSame(1, $deck["calls"][0]["pick"]);
        self::assertSame(
            "A question with no blank",
            DeckLoader::callText($deck["calls"][0]["text"]),
        );
    }

    public function testCrcastMetadataAndCardsAreNormalizedTogether(): void
    {
        $deck = DeckLoader::normalizeCrcast(
            "kwrq0",
            [
                "error" => 0,
                "name" => "Example",
                "description" => "Deck",
                "watermark" => "KWRQ0",
            ],
            [
                "error" => 0,
                "calls" => [["text" => ["Why ", "?"]]],
                "responses" => [["text" => ["Tea &amp; biscuits"]]],
            ],
        );

        self::assertSame("KWRQ0", $deck["code"]);
        self::assertSame([["text" => ["Why ", "?"]]], $deck["calls"]);
        self::assertSame([["text" => ["Tea & biscuits"]]], $deck["responses"]);
    }

    public function testCrcastDeckAndCardsUrlsExposeTheirCode(): void
    {
        $parse = new \ReflectionMethod(DeckLoader::class, "crcastCodeFromUrl");

        self::assertSame(
            "KWRQ0",
            $parse->invoke(
                null,
                "https://api.crcast.cc/v1/cc/decks/KWRQ0/cards",
            ),
        );
        self::assertSame(
            "KWRQ0",
            $parse->invoke(null, "https://api.crcast.cc/v1/cc/decks/KWRQ0"),
        );
        self::assertNull(
            $parse->invoke(null, "https://example.com/v1/cc/decks/KWRQ0/cards"),
        );
        self::assertNull(
            $parse->invoke(
                null,
                "https://api.crcast.cc/v1/cc/decks/KWRQ0/cards?download=1",
            ),
        );
    }

    public function testCrcastRejectsErrorsAndMismatchedCodes(): void
    {
        foreach (
            [
                [
                    ["error" => 112],
                    ["error" => 0, "calls" => [], "responses" => []],
                ],
                [
                    ["error" => 0, "code" => "OTHER"],
                    ["error" => 0, "calls" => [], "responses" => []],
                ],
                [["error" => 0, "code" => "KWRQ0"], ["error" => 112]],
            ]
            as [$metadata, $cards]
        ) {
            try {
                DeckLoader::normalizeCrcast("KWRQ0", $metadata, $cards);
                self::fail("Invalid crcast response was accepted.");
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testManyDecksCardsAreNormalized(): void
    {
        $deck = DeckLoader::normalizeManyDecks("gr45z", [
            "name" => "ManyDecks Example",
            "calls" => [
                [["Why is ", [], "?"]],
                [["Choose ", [], " and ", []], ["Then wait."]],
            ],
            "responses" => ["Tea &amp; biscuits", ""],
        ]);

        self::assertSame("GR45Z", $deck["code"]);
        self::assertSame("ManyDecks Example", $deck["name"]);
        self::assertSame(["Why is ", "?"], $deck["calls"][0]["text"]);
        self::assertSame(
            ["Choose ", " and ", "\nThen wait."],
            $deck["calls"][1]["text"],
        );
        self::assertSame([["text" => ["Tea & biscuits"]]], $deck["responses"]);
    }

    public function testManyDecksUrlsExposeTheirCode(): void
    {
        $parse = new \ReflectionMethod(
            DeckLoader::class,
            "manyDecksCodeFromUrl",
        );

        self::assertSame(
            "GR45Z",
            $parse->invoke(
                null,
                "https://decks.rereadgames.com/api/decks/GR45Z",
            ),
        );
        self::assertSame(
            "GR45Z",
            $parse->invoke(
                null,
                "https://decks.rereadgames.com/api/decks/GR45Z/",
            ),
        );
        self::assertNull(
            $parse->invoke(
                null,
                "https://decks.rereadgames.com/api/decks/GR45Z/cards",
            ),
        );
        self::assertNull(
            $parse->invoke(
                null,
                "https://decks.rereadgames.com/api/decks/GR45Z?download=1",
            ),
        );
    }

    public function testManyDecksRejectsInvalidCardShapes(): void
    {
        foreach (
            [
                ["name" => "Missing cards", "calls" => []],
                [
                    "name" => "Bad call",
                    "calls" => [[["Text", "not a placeholder", 1]]],
                    "responses" => [],
                ],
                [
                    "name" => "Bad response",
                    "calls" => [],
                    "responses" => [["not", "a string"]],
                ],
            ]
            as $deck
        ) {
            try {
                DeckLoader::normalizeManyDecks("GR45Z", $deck);
                self::fail("Invalid ManyDecks response was accepted.");
            } catch (\InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testAddingBuiltInDeckById(): void
    {
        $server = new GameServer(
            Config::load(dirname(__DIR__), false),
            dirname(__DIR__),
        );
        $sets = new \ReflectionProperty($server, "cardSets");
        $sets->setValue($server, [
            1 => new CardSet(1, "First", "", "KWRQ0", [], []),
        ]);
        $clock = $this->createStub(Clock::class);
        $clock->method("now")->willReturn(1.0);
        $game = new Game(
            1,
            "Host",
            new GameOptions(),
            $this->createStub(Randomizer::class),
            $this->createStub(EventPublisher::class),
            $this->createStub(TimerScheduler::class),
            $clock,
        );
        $session = new UserSession(
            "Host",
            "session",
            "cookie",
            "persistent",
            "",
            false,
            "127.0.0.1",
            time(),
        );
        $add = new \ReflectionMethod($server, "addDeck");

        $result = $add->invoke($server, $game, $session, ["deckId" => 1]);
        self::assertSame(1, $result["id"]);
        self::assertSame([1], $game->options()->cardSetIds);

        try {
            $add->invoke($server, $game, $session, ["code" => "KWRQ0"]);
            self::fail("Code lookup was accepted.");
        } catch (PyxException $error) {
            self::assertSame(ErrorCode::BadRequest, $error->error);
        }

        try {
            $add->invoke($server, $game, $session, ["deckId" => 999]);
            self::fail("Missing deck ID was accepted.");
        } catch (PyxException $error) {
            self::assertSame(ErrorCode::CustomSetCannotFind, $error->error);
        }
        self::assertSame([1], $game->options()->cardSetIds);
    }

    public function testNormalizeCleansCustomContentAndRejectsBadCodes(): void
    {
        $deck = DeckLoader::normalize(
            json_encode(
                [
                    "name" => "<b>Deck</b>",
                    "description" => "<script>alert(1)</script>",
                    "code" => "My Deck!",
                    "calls" => [["text" => ["Prompt &quot;<x>&quot; _", "."]]],
                    "responses" => [["text" => ["&lt;img src=x&gt;"]]],
                ],
                JSON_THROW_ON_ERROR,
            ),
        );

        self::assertSame("<b>Deck</b>", $deck["name"]);
        self::assertSame(
            'Prompt "<x>" ________.',
            $deck["calls"][0]["text"][0] . $deck["calls"][0]["text"][1],
        );
        self::assertSame("<img src=x>", $deck["responses"][0]["text"][0]);
    }

    public function testNormalizeAcceptsMultilingualCodesUpToTwentyCharacters(): void
    {
        foreach (
            ["Café — Amis", "我的卡组", "हिन्दी कार्ड!", "KWRQ0", ".", "❄️"]
            as $code
        ) {
            $deck = DeckLoader::normalize(
                json_encode(
                    [
                        "name" => "International",
                        "code" => $code,
                        "calls" => [],
                        "responses" => [],
                    ],
                    JSON_THROW_ON_ERROR,
                ),
            );

            self::assertSame($code, $deck["code"]);
        }
    }

    public function testNormalizeAcceptsLegacyWatermarks(): void
    {
        $deck = DeckLoader::normalize(
            json_encode(
                [
                    "name" => "Period Pack",
                    "watermark" => ".",
                    "calls" => [],
                    "responses" => [],
                ],
                JSON_THROW_ON_ERROR,
            ),
        );

        self::assertSame(".", $deck["code"]);
    }

    #[DataProvider("invalidCodes")]
    public function testNormalizeRejectsInvalidCodes(string $code): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DeckLoader::normalize(
            json_encode(
                [
                    "name" => "Bad",
                    "code" => $code,
                    "calls" => [],
                    "responses" => [],
                ],
                JSON_THROW_ON_ERROR,
            ),
        );
    }

    /** @return list<array{string}> */
    public static function invalidCodes(): array
    {
        return [
            "empty" => [""],
            "too long" => [str_repeat("a", 21)],
            "symbol" => ["Deck! 💩"],
            "line break" => ["Deck\nName"],
        ];
    }

    public function testCardSetEnforcesTheSameCodeRule(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new CardSet(1, "Bad", "", "Deck! 💩", [], []);
    }

    public function testPublicConfigParsesPresetDeckUrls(): void
    {
        $key = "PRESET_DECK_URLS";
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] =
            "English,https://example.com/en.json; Hebrew,https://example.com/he.json";

        try {
            $config = Config::load(dirname(__DIR__), false);
            self::assertSame(
                [
                    [
                        "name" => "English",
                        "url" => "https://example.com/en.json",
                    ],
                    [
                        "name" => "Hebrew",
                        "url" => "https://example.com/he.json",
                    ],
                ],
                array_slice($config->public()["presetDecks"], 0, 2),
            );
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testLocalPresetDecksUseEmbeddedNamesAndLoadOnDemand(): void
    {
        $key = "PRESET_DECK_URLS";
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = "";
        $root = sys_get_temp_dir() . "/pyx-presets-" . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($root . "/decks", 0777, true));
        $deck = json_encode(
            [
                "name" => "A Local Deck",
                "watermark" => "❄️2012",
                "calls" => [["text" => ["Prompt", "."]]],
                "responses" => [["text" => ["Answer"]]],
            ],
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
        file_put_contents($root . "/decks/holiday.json", $deck);

        try {
            self::assertSame(
                [
                    [
                        "name" => "A Local Deck",
                        "file" => "holiday.json",
                        "code" => "❄️2012",
                    ],
                ],
                Config::load($root, false)->public()["presetDecks"],
            );
            self::assertSame(
                "A Local Deck",
                DeckLoader::loadLocalPreset($root, "holiday.json")["name"],
            );
            $this->expectException(\InvalidArgumentException::class);
            DeckLoader::loadLocalPreset($root, "../.env.local");
        } finally {
            unlink($root . "/decks/holiday.json");
            rmdir($root . "/decks");
            rmdir($root);
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testPublicConfigIncludesLogoPath(): void
    {
        $key = "LOGO_PATH";
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = "/assets/branding/logo.png";

        try {
            $config = Config::load(dirname(__DIR__), false);
            self::assertSame(
                "/assets/branding/logo.png",
                $config->public()["logoPath"],
            );
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testPublicConfigIncludesCallToAction(): void
    {
        $previous = [
            "CTA_TEXT" => $_ENV["CTA_TEXT"] ?? null,
            "CTA_URL" => $_ENV["CTA_URL"] ?? null,
        ];
        $_ENV["CTA_TEXT"] = "Buy the Game";
        $_ENV["CTA_URL"] = "https://example.com/game";

        try {
            $config = Config::load(dirname(__DIR__), false);
            self::assertSame("Buy the Game", $config->public()["ctaText"]);
            self::assertSame(
                "https://example.com/game",
                $config->public()["ctaUrl"],
            );
        } finally {
            foreach ($previous as $key => $value) {
                if ($value === null) {
                    unset($_ENV[$key]);
                } else {
                    $_ENV[$key] = $value;
                }
            }
        }
    }

    public function testPublicConfigParsesLocalizedBrand(): void
    {
        $key = "BRAND_TEXT";
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = "en,My Cards;he,קלפים שלי";

        try {
            $config = Config::load(dirname(__DIR__), false);
            self::assertSame(
                [
                    "en" => "My Cards",
                    "he" => "קלפים שלי",
                ],
                $config->public()["brandText"],
            );
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testPublicConfigAcceptsSingleBrandValue(): void
    {
        $key = "BRAND_TEXT";
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = "My Cards";

        try {
            $config = Config::load(dirname(__DIR__), false);
            self::assertSame("My Cards", $config->public()["brandText"]);
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testPublicConfigAcceptsNavbarBrandMode(): void
    {
        $key = "NAV_BRAND_MODE";
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = "both";

        try {
            $config = Config::load(dirname(__DIR__), false);
            self::assertSame("both", $config->public()["navBrandMode"]);
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testPublicConfigRejectsInvalidNavbarBrandMode(): void
    {
        $key = "NAV_BRAND_MODE";
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = "everything";

        try {
            $config = Config::load(dirname(__DIR__), false);
            $this->expectException(\RuntimeException::class);
            $config->public();
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testPublicConfigRejectsUnsafeCallToActionUrls(): void
    {
        $key = "CTA_URL";
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = "javascript:alert(1)";

        try {
            $config = Config::load(dirname(__DIR__), false);
            $this->expectException(\RuntimeException::class);
            $config->public();
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testPublicConfigCanDisableIdentificationCodes(): void
    {
        $key = "ID_CODE_ENABLED";
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = "false";

        try {
            $config = Config::load(dirname(__DIR__), false);
            self::assertFalse($config->public()["idCodeEnabled"]);
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testPublicConfigRejectsMalformedPresetDeckUrls(): void
    {
        $key = "PRESET_DECK_URLS";
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = "Missing URL";

        try {
            $config = Config::load(dirname(__DIR__), false);
            $this->expectException(\RuntimeException::class);
            $config->public();
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testAdminLoginProtectsStatsAndActions(): void
    {
        $keys = [
            "ADMIN_IPS" => "127.0.0.1",
            "RESTRICT_ADMIN_IPS" => "true",
            "ADMIN_PASSWORD" => "correct horse battery staple",
        ];
        $previous = [];
        foreach ($keys as $key => $value) {
            $previous[$key] = [
                array_key_exists($key, $_ENV),
                $_ENV[$key] ?? null,
            ];
            $_ENV[$key] = $value;
        }

        try {
            $server = new GameServer(
                Config::load(dirname(__DIR__), false),
                dirname(__DIR__),
            );
            $dispatch = new \ReflectionMethod($server, "dispatch");
            $session = new UserSession(
                "admin",
                "session",
                "cookie",
                "persistent",
                "",
                false,
                "127.0.0.1",
                time(),
            );

            try {
                $dispatch->invoke($server, $session, "server:stats", []);
                self::fail("Unauthenticated stats request succeeded.");
            } catch (PyxException $error) {
                self::assertSame(ErrorCode::AccessDenied, $error->error);
            }

            $result = $dispatch->invoke($server, $session, "admin:login", [
                "password" => "correct horse battery staple",
            ]);
            self::assertTrue($session->isAdmin);
            self::assertTrue($result["isAdmin"]);
            self::assertArrayHasKey(
                "memory",
                $dispatch->invoke($server, $session, "server:stats", []),
            );
        } finally {
            foreach ($previous as $key => [$hadValue, $value]) {
                if ($hadValue) {
                    $_ENV[$key] = $value;
                } else {
                    unset($_ENV[$key]);
                }
            }
        }
    }

    public function testAdminLoginRejectsWrongPasswordAndDisallowedIp(): void
    {
        $keys = [
            "ADMIN_IPS" => "127.0.0.1",
            "RESTRICT_ADMIN_IPS" => "true",
            "ADMIN_PASSWORD" => "secret",
        ];
        $previous = [];
        foreach ($keys as $key => $value) {
            $previous[$key] = [
                array_key_exists($key, $_ENV),
                $_ENV[$key] ?? null,
            ];
            $_ENV[$key] = $value;
        }

        try {
            $server = new GameServer(
                Config::load(dirname(__DIR__), false),
                dirname(__DIR__),
            );
            $dispatch = new \ReflectionMethod($server, "dispatch");
            foreach (
                [
                    [
                        new UserSession(
                            "wrong",
                            "session-1",
                            "cookie",
                            "persistent",
                            "",
                            false,
                            "127.0.0.1",
                            time(),
                        ),
                        "wrong",
                    ],
                    [
                        new UserSession(
                            "remote",
                            "session-2",
                            "cookie",
                            "persistent",
                            "",
                            false,
                            "192.0.2.1",
                            time(),
                        ),
                        "secret",
                    ],
                ]
                as [$session, $password]
            ) {
                try {
                    $dispatch->invoke($server, $session, "admin:login", [
                        "password" => $password,
                    ]);
                    self::fail("Invalid admin login succeeded.");
                } catch (PyxException $error) {
                    self::assertSame(ErrorCode::AccessDenied, $error->error);
                    self::assertFalse($session->isAdmin);
                }
            }
        } finally {
            foreach ($previous as $key => [$hadValue, $value]) {
                if ($hadValue) {
                    $_ENV[$key] = $value;
                } else {
                    unset($_ENV[$key]);
                }
            }
        }
    }

    public function testAdminLoginCanDisableIpRestriction(): void
    {
        $keys = [
            "ADMIN_IPS" => "127.0.0.1",
            "RESTRICT_ADMIN_IPS" => "false",
            "ADMIN_PASSWORD" => "secret",
        ];
        $previous = [];
        foreach ($keys as $key => $value) {
            $previous[$key] = [
                array_key_exists($key, $_ENV),
                $_ENV[$key] ?? null,
            ];
            $_ENV[$key] = $value;
        }

        try {
            $server = new GameServer(
                Config::load(dirname(__DIR__), false),
                dirname(__DIR__),
            );
            $dispatch = new \ReflectionMethod($server, "dispatch");
            $session = new UserSession(
                "remote",
                "session",
                "cookie",
                "persistent",
                "",
                false,
                "192.0.2.1",
                time(),
            );

            $result = $dispatch->invoke($server, $session, "admin:login", [
                "password" => "secret",
            ]);

            self::assertTrue($session->isAdmin);
            self::assertTrue($result["isAdmin"]);
        } finally {
            foreach ($previous as $key => [$hadValue, $value]) {
                if ($hadValue) {
                    $_ENV[$key] = $value;
                } else {
                    unset($_ENV[$key]);
                }
            }
        }
    }

    public function testRegisterRestoresSessionFromCookieWhenPersistentIdIsMissing(): void
    {
        $server = new GameServer(
            Config::load(dirname(__DIR__), false),
            dirname(__DIR__),
        );
        $connection = $this->createStub(TcpConnection::class);
        $connection->id = 42;
        $session = new UserSession(
            "Remembered",
            "session-id",
            "cookie-hash",
            "persistent-id",
            "",
            false,
            "127.0.0.1",
            time(),
        );

        $cardsLoaded = new \ReflectionProperty($server, "cardsLoaded");
        $cardsLoaded->setValue($server, true);
        $sessions = new \ReflectionProperty($server, "sessions");
        $sessions->setValue($server, [$session->sessionId => $session]);
        $connections = new \ReflectionProperty($server, "connections");
        $connections->setValue($server, [
            $connection->id => [
                "cookieHash" => $session->cookieHash,
                "ip" => $session->ip,
            ],
        ]);

        $register = new \ReflectionMethod($server, "register");
        $result = $register->invoke($server, $connection, [
            "nickname" => $session->nickname,
        ]);

        self::assertSame($session->nickname, $result["nickname"]);
        self::assertSame($session->persistentId, $result["persistentId"]);
        self::assertSame([$connection], $session->connections());
    }

    public function testRegisterIgnoresIdentificationCodeWhenDisabled(): void
    {
        $key = "ID_CODE_ENABLED";
        $hadValue = array_key_exists($key, $_ENV);
        $previousValue = $_ENV[$key] ?? null;
        $_ENV[$key] = "false";

        try {
            $server = new GameServer(
                Config::load(dirname(__DIR__), false),
                dirname(__DIR__),
            );
            $connection = $this->createStub(TcpConnection::class);
            $connection->id = 42;

            $cardsLoaded = new \ReflectionProperty($server, "cardsLoaded");
            $cardsLoaded->setValue($server, true);
            $connections = new \ReflectionProperty($server, "connections");
            $connections->setValue($server, [
                $connection->id => [
                    "cookieHash" => "cookie-hash",
                    "ip" => "127.0.0.1",
                ],
            ]);

            $register = new \ReflectionMethod($server, "register");
            $result = $register->invoke($server, $connection, [
                "nickname" => "NoIdentification",
                "idCode" => "private-identification-code",
            ]);

            self::assertSame("", $result["sigil"]);
        } finally {
            if ($hadValue) {
                $_ENV[$key] = $previousValue;
            } else {
                unset($_ENV[$key]);
            }
        }
    }

    public function testRegisterAllowsTheSameSessionFromDifferentTabs(): void
    {
        $server = new GameServer(
            Config::load(dirname(__DIR__), false),
            dirname(__DIR__),
        );
        $first = $this->createStub(TcpConnection::class);
        $first->id = 42;
        $second = $this->createStub(TcpConnection::class);
        $second->id = 43;
        $session = new UserSession(
            "Remembered",
            "session-id",
            "cookie-hash",
            "persistent-id",
            "",
            false,
            "127.0.0.1",
            time(),
        );
        $session->connect("tab-one", $first);

        $cardsLoaded = new \ReflectionProperty($server, "cardsLoaded");
        $cardsLoaded->setValue($server, true);
        $sessions = new \ReflectionProperty($server, "sessions");
        $sessions->setValue($server, [$session->sessionId => $session]);
        $connections = new \ReflectionProperty($server, "connections");
        $connections->setValue($server, [
            $second->id => [
                "cookieHash" => $session->cookieHash,
                "ip" => $session->ip,
            ],
        ]);

        $register = new \ReflectionMethod($server, "register");
        $register->invoke($server, $second, [
            "nickname" => $session->nickname,
            "persistentId" => $session->persistentId,
            "clientId" => "tab-two-ok",
        ]);

        self::assertSame([$first, $second], $session->connections());
    }
}
