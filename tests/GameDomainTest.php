<?php
declare(strict_types=1);

namespace Pyx\Tests;

use Closure;
use PHPUnit\Framework\TestCase;
use Pyx\Deck\BlackCard;
use Pyx\Deck\BlackDeck;
use Pyx\Deck\CardSet;
use Pyx\Deck\WhiteCard;
use Pyx\Deck\WhiteDeck;
use Pyx\Game\Clock;
use Pyx\Game\ErrorCode;
use Pyx\Game\EventPublisher;
use Pyx\Game\Game;
use Pyx\Game\GameEvent;
use Pyx\Game\GameException;
use Pyx\Game\GameOptions;
use Pyx\Game\GameState;
use Pyx\Game\PlayerStatus;
use Pyx\Game\Randomizer;
use Pyx\Game\TimerMultiplier;
use Pyx\Game\TimerScheduler;
use Pyx\Stats\BestEffortStatsRecorder;
use Pyx\Stats\StatsGameStarted;
use Pyx\Stats\StatsRecorder;
use Pyx\Stats\StatsRoundFinished;

final class GameDomainTest extends TestCase
{
    public function testOptionsValidateRangesAndParseWireValues(): void
    {
        $options = GameOptions::fromArray([
            "pL" => 4,
            "vL" => 2,
            "sl" => 7,
            "bl" => 3,
            "tm" => "0.5x",
            "pw" => "secret",
            "css" => [4, -2],
            "aj" => false,
        ]);

        self::assertSame(4, $options->playerLimit);
        self::assertSame(TimerMultiplier::HALF, $options->timerMultiplier);
        self::assertFalse($options->allowMidGameJoin);
        self::assertArrayNotHasKey("password", $options->toArray());
        self::assertSame("secret", $options->toArray(true)["password"]);
        self::assertFalse($options->toArray()["allowMidGameJoin"]);
        self::assertFalse($options->toWire()["aj"]);

        $this->expectException(\InvalidArgumentException::class);
        GameOptions::fromArray(["playerLimit" => 2]);
    }

    public function testBlankCardLimitIs500(): void
    {
        self::assertSame(500, new GameOptions(blanksInDeck: 500)->blanksInDeck);

        $this->expectException(\InvalidArgumentException::class);
        new GameOptions(blanksInDeck: 501);
    }

    public function testStatisticsCaptureGamesRoundsAndWriteIns(): void
    {
        $stats = new RecordingStats();
        [$game] = $this->game(blanks: 1, statistics: $stats);
        $game->join("Bob");
        $game->join("Cara");
        $game->addDeck("Host", $this->deck());
        $game->start("Host");

        self::assertCount(1, $stats->games);
        self::assertSame("Host", $stats->games[0]->hostNickname);
        self::assertSame(3, $stats->games[0]->playerCount);
        self::assertSame(1_700_000_000.25, $stats->games[0]->startedAt);
        self::assertSame(1, $stats->games[0]->decks[0]->cardSetId);

        $writeIn = array_find(
            $game->hand("Host"),
            static fn(array $card): bool => $card["wi"] === true,
        );
        self::assertNotNull($writeIn);
        $databaseCard = $game->hand("Cara")[0];
        $game->play("Host", $writeIn["cid"], "A custom answer");
        $game->play("Cara", $databaseCard["cid"]);
        $game->judge("Bob", $writeIn["cid"]);

        self::assertCount(1, $stats->rounds);
        $round = $stats->rounds[0];
        self::assertNotNull($round->blackCard->cardId);
        self::assertNull($round->blackCard->cardText);
        self::assertSame("A custom answer", $round->plays[0]->card->cardText);
        self::assertNull($round->plays[0]->card->cardId);
        self::assertTrue($round->plays[0]->isWinner);
        self::assertNotNull($round->plays[1]->card->cardId);
        self::assertNull($round->plays[1]->card->cardText);
        self::assertFalse($round->plays[1]->isWinner);
    }

    public function testStatisticsFailuresDoNotInterruptGameplay(): void
    {
        [$game, $events, $timer] = $this->game(
            statistics: new BestEffortStatsRecorder(new ThrowingStats()),
        );
        $game->join("Bob");
        $game->join("Cara");
        $game->addDeck("Host", $this->deck());
        $game->start("Host");
        $hostCard = $game->hand("Host")[0];
        $game->play("Host", $hostCard["cid"]);
        $game->play("Cara", $game->hand("Cara")[0]["cid"]);
        $game->judge("Bob", $hostCard["cid"]);

        self::assertTrue($events->contains("game:roundComplete"));
        $timer->runNext();
        self::assertSame(GameState::LOBBY, $game->state());
    }

    public function testGameCanRunAPickOneRoundScoreAndReset(): void
    {
        [$game, $events, $timer] = $this->game();
        $game->join("Bob");
        $game->join("Cara");
        $game->addDeck("Host", $this->deck());
        $game->start("Host");

        self::assertSame(GameState::PLAYING, $game->state());
        self::assertSame("Bob", $game->judgeNickname());
        self::assertCount(10, $game->hand("Host"));
        self::assertSame(PlayerStatus::JUDGE->value, $game->scores()[1]["st"]);

        $hostCard = $game->hand("Host")[0];
        $caraCard = $game->hand("Cara")[0];
        $game->play("Host", $hostCard["cid"]);
        $game->play("Cara", $caraCard["cid"]);

        self::assertSame(GameState::JUDGING, $game->state());
        self::assertCount(2, $game->revealedCardSets());
        $game->judge("Bob", $hostCard["cid"]);
        self::assertSame(GameState::ROUND_OVER, $game->state());
        self::assertSame(1, $game->scores()[0]["sc"]);
        self::assertSame(PlayerStatus::WINNER->value, $game->scores()[0]["st"]);
        self::assertTrue($events->contains("game:roundComplete"));
        self::assertNotNull($game->cardView("Cara")["blackCard"]);
        self::assertCount(2, $game->revealedCardSets());
        self::assertSame(
            $hostCard["cid"],
            $game->cardView("Cara")["winningCardId"],
        );
        self::assertContains(
            $hostCard["cid"],
            array_merge(
                ...array_map(
                    static fn(array $set): array => array_column($set, "cid"),
                    $game->revealedCardSets(),
                ),
            ),
        );

        $timer->runNext();
        self::assertSame(GameState::LOBBY, $game->state());
        self::assertSame([1, 0, 0], array_column($game->scores(), "sc"));
        self::assertSame(PlayerStatus::WINNER->value, $game->scores()[0]["st"]);

        $game->start("Host");
        self::assertSame(GameState::PLAYING, $game->state());
        self::assertSame([0, 0, 0], array_column($game->scores(), "sc"));
    }

    public function testPlayerCanJoinMidGameAndStartsPlayingNextRound(): void
    {
        [$game, , $timer] = $this->game(scoreGoal: 2, playerLimit: 4);
        $game->join("Bob");
        $game->join("Cara");
        $game->addDeck("Host", $this->deck());
        $game->start("Host");

        $game->join("Dan");

        self::assertCount(10, $game->hand("Dan"));
        self::assertSame(0, $game->scores()[3]["sc"]);
        self::assertTrue($game->cardView("Dan")["waitingForNextRound"]);
        try {
            $game->play("Dan", $game->hand("Dan")[0]["cid"]);
            self::fail(
                "A late player was allowed to play in the active round.",
            );
        } catch (GameException $exception) {
            self::assertSame(ErrorCode::NOT_YOUR_TURN, $exception->errorCode);
        }

        $hostCard = $game->hand("Host")[0];
        $game->play("Host", $hostCard["cid"]);
        $game->play("Cara", $game->hand("Cara")[0]["cid"]);
        $game->judge("Bob", $hostCard["cid"]);
        $timer->runNext();

        self::assertFalse($game->cardView("Dan")["waitingForNextRound"]);
        self::assertSame(
            PlayerStatus::PLAYING->value,
            $game->scores()[3]["st"],
        );
        $game->play("Dan", $game->hand("Dan")[0]["cid"]);
    }

    public function testMidGameJoiningCanBeDisabled(): void
    {
        [$game] = $this->game(playerLimit: 4, allowMidGameJoin: false);
        $game->join("Bob");
        $game->join("Cara");
        $game->addDeck("Host", $this->deck());
        $game->start("Host");

        $this->expectExceptionObject(
            new GameException(ErrorCode::ALREADY_STARTED),
        );
        $game->join("Dan");
    }

    public function testPickTwoRequiresTheCorrectNumberAndPreservesOrder(): void
    {
        [$game] = $this->game(2, 3);
        $game->join("Bob");
        $game->join("Cara");
        $game->addDeck("Host", $this->deck(pick: 2, draw: 1));
        $game->start("Host");
        $first = $game->hand("Host")[0];
        $second = $game->hand("Host")[1];
        $game->play("Host", $first["cid"]);

        self::assertSame(GameState::PLAYING, $game->state());
        $game->play("Host", $second["cid"]);
        self::assertSame(PlayerStatus::IDLE->value, $game->scores()[0]["st"]);

        foreach ($game->hand("Cara") as $index => $card) {
            if ($index === 2) {
                break;
            }
            $game->play("Cara", $card["cid"]);
        }
        self::assertSame(GameState::JUDGING, $game->state());

        $game->judge("Bob", $second["cid"]);
        self::assertSame(
            [$first["cid"], $second["cid"]],
            $game->cardView("Cara")["winningCardIds"],
        );
        self::assertCount(2, $game->revealedCardSets());
    }

    public function testBlankTextIsDecodedAndClearedWhenDiscarded(): void
    {
        [$game] = $this->game(blanks: 1);
        $game->join("Bob");
        $game->join("Cara");
        $deck = $this->deck();
        $game->addDeck("Host", $deck);
        $game->start("Host");
        $blank = array_values(
            array_filter(
                $game->hand("Host"),
                static fn(array $card): bool => $card["wi"],
            ),
        )[0];

        $game->play("Host", $blank["cid"], "&lt;b&gt;answer&lt;/b&gt;");
        $played = $game->cardView("Host")["playedCards"]["Host"][0];
        self::assertSame("<b>answer</b>", $played["T"]);

        $other = array_values(
            array_filter(
                $game->hand("Cara"),
                static fn(array $card): bool => !$card["wi"],
            ),
        )[0];
        $game->play("Cara", $other["cid"]);
        $game->judge("Bob", $blank["cid"]);
        self::assertStringNotContainsString(
            "<b>",
            json_encode($game->cardView("Host"), JSON_THROW_ON_ERROR),
        );
    }

    public function testSpectatorsAreSeparatedFromPlayersAndCannotHaveHands(): void
    {
        [$game] = $this->passwordGame();
        $game->spectate("Viewer", "letmein");

        self::assertSame(["Viewer"], $game->spectatorNicknames());
        self::assertSame(
            PlayerStatus::SPECTATOR->value,
            $game->scores()[1]["st"],
        );
        self::assertSame(1, $game->playerCount());

        $this->expectException(GameException::class);
        $game->hand("Viewer");
    }

    public function testPasswordComparisonAndPlayerLimitAreEnforced(): void
    {
        [$game] = $this->passwordGame();
        try {
            $game->join("Wrong", "nope");
            self::fail("A wrong password was accepted.");
        } catch (GameException $exception) {
            self::assertSame(ErrorCode::WRONG_PASSWORD, $exception->errorCode);
        }

        $game->join("Alice", "letmein");
        $game->join("Bob", "letmein");
        $this->expectExceptionObject(new GameException(ErrorCode::GAME_FULL));
        $game->join("Cara", "letmein");
    }

    public function testStartRejectsInsufficientCardsAndNonHost(): void
    {
        [$game] = $this->game();
        $game->join("Bob");
        $game->join("Cara");
        $game->addDeck("Host", $this->deck(whiteCount: 32));

        try {
            $game->start("Host");
            self::fail("An undersized white deck was accepted.");
        } catch (GameException $exception) {
            self::assertSame(
                ErrorCode::NOT_ENOUGH_CARDS,
                $exception->errorCode,
            );
        }

        $this->expectExceptionObject(
            new GameException(ErrorCode::NOT_GAME_HOST),
        );
        $game->addDeck("Bob", $this->deck());
    }

    public function testWhiteCardRequirementUsesScoreGoalAndPlayerLimit(): void
    {
        [$game] = $this->game(scoreGoal: 2, playerLimit: 4);
        $game->join("Bob");
        $game->join("Cara");
        $game->addDeck("Host", $this->deck(whiteCount: 47));

        try {
            $game->start("Host");
            self::fail(
                "A deck below the calculated white card requirement was accepted.",
            );
        } catch (GameException $exception) {
            self::assertSame(
                ErrorCode::NOT_ENOUGH_CARDS,
                $exception->errorCode,
            );
        }

        [$game] = $this->game(scoreGoal: 2, playerLimit: 4);
        $game->join("Bob");
        $game->join("Cara");
        $game->addDeck("Host", $this->deck(whiteCount: 48));
        $game->start("Host");
    }

    public function testLeavingJudgeCancelsRoundReturnsCardsAndSelectsRemainingPlayer(): void
    {
        [$game, $events, $timer] = $this->game(playerLimit: 4);
        $game->join("Bob");
        $game->join("Cara");
        $game->join("Dan");
        $game->addDeck("Host", $this->deck(whiteCount: 100));
        $game->start("Host");
        $card = $game->hand("Host")[0];
        $game->play("Host", $card["cid"]);

        $game->leave("Bob");
        self::assertSame(GameState::ROUND_OVER, $game->state());
        self::assertTrue($events->contains("game:judgeLeft"));
        self::assertContains($card, $game->hand("Host"));

        $timer->runNext();
        self::assertSame(GameState::PLAYING, $game->state());
        self::assertSame("Cara", $game->judgeNickname());
    }

    public function testNonJudgeLeaveBelowThreeResetsToLobby(): void
    {
        [$game, $events] = $this->game();
        $game->join("Bob");
        $game->join("Cara");
        $game->addDeck("Host", $this->deck());
        $game->start("Host");
        $game->leave("Cara");

        self::assertSame(GameState::LOBBY, $game->state());
        $lastReset = $events->last("game:reset");
        self::assertNotNull($lastReset);
        self::assertTrue($lastReset->data["lostPlayer"]);
    }

    public function testLastLobbyPlayerLeavesAndDestroysGame(): void
    {
        [$game] = $this->game();
        self::assertTrue($game->leave("Host"));
    }

    public function testIdlePlayersAreSkippedBeforeTheyAreKicked(): void
    {
        [$game, $events] = $this->game(scoreGoal: 2, playerLimit: 4);
        $game->join("Bob");
        $game->join("Cara");
        $game->join("Dan");
        $game->addDeck("Host", $this->deck(whiteCount: 100));
        $game->start("Host");

        $game->play("Host", $game->hand("Host")[0]["cid"]);
        $game->play("Cara", $game->hand("Cara")[0]["cid"]);
        $game->skipIdlePlayers();

        self::assertSame(GameState::JUDGING, $game->state());
        self::assertTrue($events->contains("game:playerSkipped"));
        self::assertCount(4, $game->playerNicknames());
    }

    public function testIdleJudgeAdvancesRotationWithoutAwardingPoints(): void
    {
        [$game, $events, $timer] = $this->game(scoreGoal: 2);
        $game->join("Bob");
        $game->join("Cara");
        $game->addDeck("Host", $this->deck());
        $game->start("Host");
        $game->play("Host", $game->hand("Host")[0]["cid"]);
        $game->play("Cara", $game->hand("Cara")[0]["cid"]);
        $game->skipIdleJudge();

        self::assertTrue($events->contains("game:judgeSkipped"));
        self::assertSame(GameState::ROUND_OVER, $game->state());
        $timer->runNext();
        self::assertSame("Cara", $game->judgeNickname());
        self::assertSame([0, 0, 0], array_column($game->scores(), "sc"));
    }

    public function testUnlimitedMultiplierSchedulesNoAutomaticTurnTimers(): void
    {
        [$game, , $timer] = $this->game(multiplier: TimerMultiplier::UNLIMITED);
        $game->join("Bob");
        $game->join("Cara");
        $game->addDeck("Host", $this->deck());
        $game->start("Host");
        self::assertSame(0, $timer->activeCount());
    }

    public function testWhiteAndBlackDecksReshuffleTheirDiscards(): void
    {
        $random = new IdentityRandomizer();
        $white = new WhiteDeck(
            [
                new WhiteCard(1, "", "BLANK", true),
                new WhiteCard(2, "two", "WHITE"),
            ],
            $random,
        );
        $white->discard($white->draw()["card"]);
        $blank = $white->draw()["card"];
        $white->discard($blank->withWriteIn("used"));
        $draw = $white->draw();
        self::assertTrue($draw["reshuffled"]);
        self::assertSame(
            "",
            $draw["card"]->isWriteIn ? $draw["card"]->text : "",
        );

        $black = new BlackDeck(
            [new BlackCard(1, "one _", 1, 0, "BLACK")],
            $random,
        );
        [$card] = $black->draw();
        $black->discard($card);
        [, $reshuffled] = $black->draw();
        self::assertTrue($reshuffled);
    }

    /** @return array{Game,RecordingEvents,ManualTimers} */
    private function game(
        int $scoreGoal = 1,
        int $playerLimit = 3,
        int $blanks = 0,
        TimerMultiplier $multiplier = TimerMultiplier::ONE,
        bool $allowMidGameJoin = true,
        ?StatsRecorder $statistics = null,
    ): array {
        $events = new RecordingEvents();
        $timers = new ManualTimers();
        $game = new Game(
            7,
            "Host",
            new GameOptions(
                playerLimit: $playerLimit,
                spectatorLimit: 10,
                scoreGoal: $scoreGoal,
                blanksInDeck: $blanks,
                timerMultiplier: $multiplier,
                cardSetIds: [1],
                allowMidGameJoin: $allowMidGameJoin,
            ),
            new IdentityRandomizer(),
            $events,
            $timers,
            new FrozenClock(),
            $statistics,
        );
        return [$game, $events, $timers];
    }

    /** @return array{Game,RecordingEvents,ManualTimers} */
    private function passwordGame(): array
    {
        $events = new RecordingEvents();
        $timers = new ManualTimers();
        return [
            new Game(
                8,
                "Host",
                new GameOptions(
                    playerLimit: 3,
                    spectatorLimit: 1,
                    password: "letmein",
                ),
                new IdentityRandomizer(),
                $events,
                $timers,
                new FrozenClock(),
            ),
            $events,
            $timers,
        ];
    }

    private function deck(
        int $pick = 1,
        int $draw = 0,
        int $whiteCount = 100,
    ): CardSet {
        $black = [];
        for ($id = 1; $id <= 50; $id++) {
            $black[] = new BlackCard($id, "Black $id _", $pick, $draw, "BLACK");
        }
        $white = [];
        for ($id = 1; $id <= $whiteCount; $id++) {
            $white[] = new WhiteCard($id, "White $id", "WHITE");
        }
        return new CardSet(1, "Test deck", "", "TEST", $black, $white, true);
    }
}

final class IdentityRandomizer implements Randomizer
{
    public function int(int $min, int $max): int
    {
        return $min;
    }

    public function shuffle(array $values): array
    {
        return $values;
    }
}

final class FrozenClock implements Clock
{
    public function now(): float
    {
        return 1_700_000_000.25;
    }
}

final class RecordingEvents implements EventPublisher
{
    /** @var list<GameEvent> */
    public array $events = [];

    public function publish(GameEvent $event): void
    {
        $this->events[] = $event;
    }

    public function contains(string $name): bool
    {
        return $this->last($name) !== null;
    }

    public function last(string $name): ?GameEvent
    {
        foreach (array_reverse($this->events) as $event) {
            if ($event->name === $name) {
                return $event;
            }
        }
        return null;
    }
}

final class RecordingStats implements StatsRecorder
{
    /** @var list<StatsGameStarted> */
    public array $games = [];
    /** @var list<StatsRoundFinished> */
    public array $rounds = [];

    public function gameStarted(StatsGameStarted $event): void
    {
        $this->games[] = $event;
    }

    public function roundFinished(StatsRoundFinished $event): void
    {
        $this->rounds[] = $event;
    }
}

final class ThrowingStats implements StatsRecorder
{
    public function gameStarted(StatsGameStarted $event): void
    {
        throw new \RuntimeException("Database unavailable.");
    }

    public function roundFinished(StatsRoundFinished $event): void
    {
        throw new \RuntimeException("Database unavailable.");
    }
}

final class ManualTimers implements TimerScheduler
{
    private int $nextId = 1;
    /** @var array<int,array{seconds:float,callback:callable(),cancelled:bool}> */
    private array $timers = [];

    public function schedule(float $delaySeconds, callable $callback): int
    {
        $id = $this->nextId++;
        $this->timers[$id] = [
            "seconds" => $delaySeconds,
            "callback" => Closure::fromCallable($callback),
            "cancelled" => false,
        ];
        return $id;
    }

    public function cancel(mixed $timer): void
    {
        if (is_int($timer) && isset($this->timers[$timer])) {
            $this->timers[$timer]["cancelled"] = true;
        }
    }

    public function activeCount(): int
    {
        return count(
            array_filter(
                $this->timers,
                static fn(array $timer): bool => !$timer["cancelled"],
            ),
        );
    }

    public function runNext(): void
    {
        $active = array_filter(
            $this->timers,
            static fn(array $timer): bool => !$timer["cancelled"],
        );
        if ($active === []) {
            throw new \LogicException("No active timer is available.");
        }
        uasort(
            $active,
            static fn(array $a, array $b): int => $a["seconds"] <=>
                $b["seconds"],
        );
        $id = array_key_first($active);
        $this->timers[$id]["cancelled"] = true;
        $active[$id]["callback"]();
    }
}
