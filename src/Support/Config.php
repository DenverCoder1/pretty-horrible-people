<?php
declare(strict_types=1);

namespace Pyx\Support;

use Dotenv\Dotenv;

final class Config
{
    /** @param array<string,string> $values */
    private function __construct(
        private readonly array $values,
        private readonly string $root,
    ) {}

    public static function load(
        string $root,
        bool $requireSecrets = true,
        bool $includeAdmin = false,
    ): self {
        if (is_file($root . "/.env.local")) {
            Dotenv::createImmutable($root, ".env.local")->load();
        }
        if (
            $includeAdmin &&
            !isset($_ENV["DB_ADMIN_USER"]) &&
            !getenv("DB_ADMIN_USER") &&
            is_file($root . "/.env.admin")
        ) {
            Dotenv::createImmutable($root, ".env.admin")->load();
        }
        $values = [];
        foreach ($_ENV as $key => $value) {
            if (is_string($key) && is_string($value)) {
                $values[$key] = $value;
            }
        }
        $config = new self($values, $root);
        if ($requireSecrets && strlen($config->string("APP_SECRET")) < 32) {
            throw new \RuntimeException(
                "APP_SECRET must contain at least 32 characters.",
            );
        }
        return $config;
    }

    public function string(string $key, string $default = ""): string
    {
        return $this->values[$key] ?? getenv($key) ?: $default;
    }

    public function int(string $key, int $default): int
    {
        return (int) $this->string($key, (string) $default);
    }

    public function bool(string $key, bool $default): bool
    {
        $raw = strtolower($this->string($key, $default ? "true" : "false"));
        return in_array($raw, ["1", "true", "yes", "on"], true);
    }

    /** @return string|array<string,string> */
    private function localized(string $key): string|array
    {
        $raw = trim($this->string($key));
        if ($raw === "") {
            return "";
        }

        $entries = explode(";", $raw);
        if (count($entries) === 1) {
            $parts = explode(",", $entries[0], 2);
            if (
                count($parts) !== 2 ||
                preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/i', trim($parts[0])) !== 1
            ) {
                return $raw;
            }
            $entries = [$entries[0]];
        }

        $localized = [];
        foreach ($entries as $entry) {
            $parts = explode(",", $entry, 2);
            $locale = strtolower(trim($parts[0]));
            $text = trim($parts[1] ?? "");
            if (
                count($parts) !== 2 ||
                preg_match('/^[a-z]{2}(?:-[a-z]{2})?$/', $locale) !== 1 ||
                $text === ""
            ) {
                throw new \RuntimeException(
                    $key . " entries must use LOCALE,TEXT format.",
                );
            }
            $localized[$locale] = $text;
        }
        return $localized;
    }

    /** @return list<string> */
    public function list(string $key, string $default = ""): array
    {
        $parts = array_map("trim", explode(",", $this->string($key, $default)));
        return array_values(
            array_filter($parts, static fn(string $v): bool => $v !== ""),
        );
    }

    private function ctaUrl(): string
    {
        $url = trim($this->string("CTA_URL"));
        if ($url === "") {
            return "";
        }

        $urlParts = parse_url($url);
        if (
            !is_array($urlParts) ||
            !in_array(
                strtolower((string) ($urlParts["scheme"] ?? "")),
                ["http", "https"],
                true,
            ) ||
            !isset($urlParts["host"]) ||
            isset($urlParts["user"]) ||
            isset($urlParts["pass"])
        ) {
            throw new \RuntimeException(
                "CTA_URL must use an HTTP or HTTPS URL without credentials.",
            );
        }

        return $url;
    }

    private function navBrandMode(): string
    {
        $mode = strtolower(trim($this->string("NAV_BRAND_MODE")));
        if ($mode === "") {
            return $this->string("LOGO_PATH") === "" ? "text" : "logo";
        }
        if (!in_array($mode, ["text", "logo", "both"], true)) {
            throw new \RuntimeException(
                "NAV_BRAND_MODE must be text, logo, or both.",
            );
        }
        return $mode;
    }

    /** @return list<array{name:string,url:string}|array{name:string,file:string,code:string}> */
    private function presetDecks(): array
    {
        $raw = trim($this->string("PRESET_DECK_URLS"));
        $presets = [];
        foreach (explode(";", $raw) as $entry) {
            if (trim($entry) === "") {
                continue;
            }
            $parts = explode(",", $entry, 2);
            $name = trim($parts[0]);
            $url = trim($parts[1] ?? "");
            $urlParts = parse_url($url);
            if (
                $name === "" ||
                !is_array($urlParts) ||
                !in_array(
                    strtolower((string) ($urlParts["scheme"] ?? "")),
                    ["http", "https"],
                    true,
                ) ||
                !isset($urlParts["host"]) ||
                isset($urlParts["user"], $urlParts["pass"])
            ) {
                throw new \RuntimeException(
                    "PRESET_DECK_URLS entries must use NAME,https://URL format.",
                );
            }
            $presets[] = ["name" => $name, "url" => $url];
        }
        return [...$presets, ...DeckLoader::localPresets($this->root)];
    }

    /** @return array<string,mixed> */
    public function public(): array
    {
        return [
            "wsUrl" => $this->string("WS_URL", "/ws"),
            "logoPath" => $this->string("LOGO_PATH"),
            "brandText" => $this->localized("BRAND_TEXT"),
            "navBrandMode" => $this->navBrandMode(),
            "ctaText" => trim($this->string("CTA_TEXT")),
            "ctaUrl" => $this->ctaUrl(),
            "globalChatEnabled" => $this->bool("GLOBAL_CHAT_ENABLED", true),
            "gameChatEnabled" => $this->bool("GAME_CHAT_ENABLED", true),
            "customDecksEnabled" => $this->bool("CUSTOM_DECKS_ENABLED", true),
            "customDecksShowUrl" => $this->bool("CUSTOM_DECKS_SHOW_URL", true),
            "customDecksShowJson" => $this->bool(
                "CUSTOM_DECKS_SHOW_JSON",
                true,
            ),
            "idCodeEnabled" => $this->bool("ID_CODE_ENABLED", true),
            "presetDecks" => $this->presetDecks(),
            "allowBlankCards" => $this->bool("ALLOW_BLANK_CARDS", true),
            "chatMaxLength" => $this->int("CHAT_MAX_LENGTH", 200),
            "timerMultipliers" => [
                "0.25x",
                "0.5x",
                "0.75x",
                "1x",
                "1.25x",
                "1.5x",
                "1.75x",
                "2x",
                "2.5x",
                "3x",
                "4x",
                "5x",
                "10x",
                "Unlimited",
            ],
            "limits" => [
                "players" => [
                    "min" => $this->int("MIN_PLAYER_LIMIT", 3),
                    "max" => $this->int("MAX_PLAYER_LIMIT", 20),
                    "default" => $this->int("DEFAULT_PLAYER_LIMIT", 10),
                ],
                "spectators" => [
                    "min" => $this->int("MIN_SPECTATOR_LIMIT", 0),
                    "max" => $this->int("MAX_SPECTATOR_LIMIT", 20),
                    "default" => $this->int("DEFAULT_SPECTATOR_LIMIT", 10),
                ],
                "score" => [
                    "min" => $this->int("MIN_SCORE_LIMIT", 1),
                    "max" => $this->int("MAX_SCORE_LIMIT", 69),
                    "default" => $this->int("DEFAULT_SCORE_LIMIT", 8),
                ],
                "blanks" => [
                    "min" => $this->int("MIN_BLANK_CARDS", 0),
                    "max" => $this->int("MAX_BLANK_CARDS", 30),
                    "default" => $this->int("DEFAULT_BLANK_CARDS", 0),
                ],
            ],
        ];
    }
}
