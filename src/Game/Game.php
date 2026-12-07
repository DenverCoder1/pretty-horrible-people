<?php
declare(strict_types=1);

namespace Pyx\Game;

use Pyx\Deck\BlackCard;
use Pyx\Deck\BlackDeck;
use Pyx\Deck\CardSet;
use Pyx\Deck\WhiteCard;
use Pyx\Deck\WhiteDeck;
use Pyx\Stats\NullStatsRecorder;
use Pyx\Stats\StatsCard;
use Pyx\Stats\StatsDeck;
use Pyx\Stats\StatsGameStarted;
use Pyx\Stats\StatsPlay;
use Pyx\Stats\StatsRecorder;
use Pyx\Stats\StatsRoundFinished;

final class Game
{
    public const HAND_SIZE = 10;
    public const MAX_SKIPS_BEFORE_KICK = 2;
    public const PLAY_TIMER_SECONDS = 45.0;
    public const JUDGE_TIMER_SECONDS = 40.0;
    public const ROUND_INTERMISSION_SECONDS = 8.0;
    public const WARNING_SECONDS = 10.0;

    /** @var array<string,Player> */
    private array $players = [];
    /** @var list<Spectator> */
    private array $spectators = [];
    /** @var array<int,CardSet> */
    private array $decks = [];
    /** @var list<mixed> */
    private array $timers = [];
    /** @var array<string,list<WhiteCard>> */
    private array $playedCards = [];
    /** @var list<list<WhiteCard>> */
    private array $judgingCardSets = [];
    /** @var list<string> */
    private array $roundPlayers = [];
    /** @var array<string,int> */
    private array $previousGameScores = [];
    private ?string $previousGameWinner = null;
    private GameState $state = GameState::LOBBY;
    private int $judgeIndex = 0;
    private int $roundNumber = 0;
    private ?BlackCard $blackCard = null;
    private ?BlackCard $completedBlackCard = null;
    private ?WhiteDeck $whiteDeck = null;
    private ?BlackDeck $blackDeck = null;
    private ?string $roundWinner = null;
    private ?int $winningCardId = null;
    /** @var list<int> */
    private array $winningCardIds = [];
    /** @var list<array{nickname:string,card:StatsCard}> */
    private array $statsRoundPlays = [];
    private ?string $statsGameId = null;
    private bool $statsRoundRecorded = false;
    private StatsRecorder $statistics;

    public readonly int $createdAtMilliseconds;
    public string $hostNickname;

    public function __construct(
        public readonly int $id,
        string $hostNickname,
        private GameOptions $options,
        private readonly Randomizer $randomizer,
        private readonly EventPublisher $events,
        private readonly TimerScheduler $timersScheduler,
        private readonly Clock $clock,
        ?StatsRecorder $statistics = null,
    ) {
        if ($id < 0) {
            throw new \InvalidArgumentException("Game IDs cannot be negative.");
        }
        $this->createdAtMilliseconds = (int) ($clock->now() * 1000);
        $this->hostNickname = $hostNickname;
        $this->players[$hostNickname] = new Player($hostNickname);
        $this->statistics = $statistics ?? new NullStatsRecorder();
    }

    public function state(): GameState
    {
        return $this->state;
    }

    public function options(): GameOptions
    {
        return $this->options;
    }

    public function roundNumber(): int
    {
        return $this->roundNumber;
    }

    public function judgeNickname(): ?string
    {
        $players = array_values($this->players);
        return $players[$this->judgeIndex]->nickname ?? null;
    }

    /** @return list<string> */
    public function playerNicknames(): array
    {
        return array_keys($this->players);
    }

    /** @return list<string> */
    public function spectatorNicknames(): array
    {
        return array_map(
            static fn(Spectator $spectator): string => $spectator->nickname,
            $this->spectators,
        );
    }

    public function playerCount(): int
    {
        return count($this->players);
    }

    public function spectatorCount(): int
    {
        return count($this->spectators);
    }

    public function hostJoin(string $nickname, string $password = ""): void
    {
        $this->join($nickname, $password);
    }

    public function join(string $nickname, string $password = ""): void
    {
        if (
            $this->options->password !== "" &&
            !hash_equals($this->options->password, $password)
        ) {
            throw new GameException(ErrorCode::WRONG_PASSWORD);
        }
        if (
            isset($this->players[$nickname]) ||
            $this->hasSpectator($nickname)
        ) {
            return;
        }
        if (
            $this->state !== GameState::LOBBY &&
            !$this->options->allowMidGameJoin
        ) {
            throw new GameException(ErrorCode::ALREADY_STARTED);
        }
        if (count($this->players) >= $this->options->playerLimit) {
            throw new GameException(ErrorCode::GAME_FULL);
        }

        $player = new Player($nickname);
        $this->players[$nickname] = $player;
        if ($this->state !== GameState::LOBBY && $this->whiteDeck !== null) {
            $this->topUpHand($player, self::HAND_SIZE);
        }
        $this->emit("game:playerJoin", ["nickname" => $nickname]);
    }

    public function spectate(string $nickname, string $password = ""): void
    {
        if (
            $this->options->password !== "" &&
            !hash_equals($this->options->password, $password)
        ) {
            throw new GameException(ErrorCode::WRONG_PASSWORD);
        }
        if (
            isset($this->players[$nickname]) ||
            $this->hasSpectator($nickname)
        ) {
            return;
        }
        if (count($this->spectators) >= $this->options->spectatorLimit) {
            throw new GameException(ErrorCode::GAME_FULL);
        }
        $this->spectators[] = new Spectator($nickname);
        $this->emit("game:spectatorJoin", ["nickname" => $nickname]);
    }

    public function leave(string $nickname): bool
    {
        if ($this->hasSpectator($nickname)) {
            $this->spectators = array_values(
                array_filter(
                    $this->spectators,
                    static fn(
                        Spectator $spectator,
                    ): bool => $spectator->nickname !== $nickname,
                ),
            );
            $this->emit("game:spectatorLeave", ["nickname" => $nickname]);
            return false;
        }
        if (!isset($this->players[$nickname])) {
            throw new GameException(ErrorCode::NOT_IN_THAT_GAME);
        }

        $destroy = $this->removePlayer($nickname);
        $this->emit("game:playerLeave", ["nickname" => $nickname]);
        return $destroy;
    }

    public function updateOptions(string $nickname, GameOptions $options): void
    {
        $this->assertHost($nickname);
        $this->assertLobby();
        $this->options = $options;
        $this->emit("game:optionsChanged", [
            "gameInfo" => $this->gameInfo(true),
        ]);
    }

    public function addDeck(string $nickname, CardSet $deck): void
    {
        $this->assertHost($nickname);
        $this->assertLobby();
        if (!in_array($deck->id, $this->options->cardSetIds, true)) {
            $this->options = new GameOptions(
                $this->options->playerLimit,
                $this->options->spectatorLimit,
                $this->options->scoreGoal,
                $this->options->blanksInDeck,
                $this->options->password,
                $this->options->timerMultiplier,
                [...$this->options->cardSetIds, $deck->id],
                $this->options->allowMidGameJoin,
            );
        }
        $this->decks[$deck->id] = $deck;
        $this->emit("deck:added", ["deckInfo" => $deck->toArray()]);
    }

    public function removeDeck(string $nickname, int $deckId): void
    {
        $this->assertHost($nickname);
        $this->assertLobby();
        unset($this->decks[$deckId]);
        $this->options = new GameOptions(
            $this->options->playerLimit,
            $this->options->spectatorLimit,
            $this->options->scoreGoal,
            $this->options->blanksInDeck,
            $this->options->password,
            $this->options->timerMultiplier,
            array_values(
                array_filter(
                    $this->options->cardSetIds,
                    static fn(int $id): bool => $id !== $deckId,
                ),
            ),
            $this->options->allowMidGameJoin,
        );
        $this->emit("deck:removed", ["deckId" => $deckId]);
    }

    public function start(string $nickname): void
    {
        $this->assertHost($nickname);
        $this->assertLobby();
        if (count($this->players) < 3) {
            throw new GameException(ErrorCode::NOT_ENOUGH_PLAYERS);
        }
        [$blackCards, $whiteCards] = $this->cardsForSelectedDecks();
        $requiredWhiteCards =
            (10 + min($this->options->scoreGoal, 8)) *
            min($this->options->playerLimit, 10);
        if (
            count($blackCards) < 50 ||
            count($whiteCards) + $this->options->blanksInDeck <
                $requiredWhiteCards
        ) {
            throw new GameException(ErrorCode::NOT_ENOUGH_CARDS);
        }
        for ($index = 1; $index <= $this->options->blanksInDeck; $index++) {
            $lowestId = empty($whiteCards)
                ? 0
                : min(
                    array_map(
                        static fn(WhiteCard $card): int => $card->id,
                        $whiteCards,
                    ),
                );
            $whiteCards[] = new WhiteCard(
                min(0, $lowestId) - 1,
                "",
                "BLANK",
                true,
            );
        }
        $this->whiteDeck = new WhiteDeck($whiteCards, $this->randomizer);
        $this->blackDeck = new BlackDeck($blackCards, $this->randomizer);
        $this->previousGameScores = [];
        $this->previousGameWinner = null;
        $this->roundWinner = null;
        $this->statsGameId = bin2hex(random_bytes(16));
        $statsDecks = [];
        foreach ($this->options->cardSetIds as $index => $deckId) {
            if (isset($this->decks[$deckId])) {
                $statsDecks[] = StatsDeck::from($index, $this->decks[$deckId]);
            }
        }
        $this->statistics->gameStarted(
            new StatsGameStarted(
                $this->statsGameId,
                $this->clock->now(),
                $this->hostNickname,
                count($this->players),
                $statsDecks,
            ),
        );

        $randomIndex = $this->randomizer->int(0, count($this->players) - 1);
        $this->judgeIndex = ($randomIndex + 1) % count($this->players);
        $this->startRound(false);
    }

    public function stop(string $nickname): void
    {
        $this->assertHost($nickname);
        if ($this->state === GameState::LOBBY) {
            throw new GameException(ErrorCode::ALREADY_STOPPED);
        }
        $this->reset(false);
    }

    public function play(
        string $nickname,
        int $cardId,
        ?string $cardText = null,
    ): void {
        $player = $this->playerForAction($nickname);
        if (
            $this->state !== GameState::PLAYING ||
            $nickname === $this->judgeNickname() ||
            !in_array($nickname, $this->roundPlayers, true)
        ) {
            throw new GameException(ErrorCode::NOT_YOUR_TURN);
        }
        if (
            count($this->playedCards[$nickname] ?? []) >=
            ($this->blackCard?->pick ?? 0)
        ) {
            throw new GameException(ErrorCode::PLAYED_ALL_CARDS);
        }

        $card = $player->hand->take($cardId);
        if ($card->isWriteIn) {
            if (
                $cardText === null ||
                mb_strlen($cardText) < 1 ||
                mb_strlen($cardText) > 200
            ) {
                $player->hand->add($card);
                throw new GameException(ErrorCode::INVALID_CARD);
            }
            $card = $card->withWriteIn(
                \Pyx\Support\DeckLoader::cleanText($cardText),
            );
        }
        $this->playedCards[$nickname] = [
            ...$this->playedCards[$nickname] ?? [],
            $card,
        ];
        $this->statsRoundPlays[] = [
            "nickname" => $nickname,
            "card" => StatsCard::white($card),
        ];
        $player->skipCount = 0;
        $this->emit("game:playerInfoChange", [
            "playerInfo" => $this->playerInfo($nickname),
        ]);

        if (count($this->playedCards[$nickname]) === $this->blackCard?->pick) {
            $this->emit("game:playerPlayed", [
                "nickname" => $nickname,
                "cards" => count($this->playedCards[$nickname]),
            ]);
        }
        if ($this->allRoundPlayersPlayed()) {
            $this->enterJudging();
        }
    }

    public function judge(string $nickname, int $cardId): void
    {
        if ($this->state !== GameState::JUDGING) {
            throw new GameException(ErrorCode::NOT_YOUR_TURN);
        }
        if ($nickname !== $this->judgeNickname()) {
            throw new GameException(ErrorCode::NOT_JUDGE);
        }

        $winner = null;
        $winningCard = null;
        foreach ($this->playedCards as $owner => $cards) {
            foreach ($cards as $card) {
                if ($card->id === $cardId) {
                    $winner = $owner;
                    $winningCard = $cards[0];
                    break 2;
                }
            }
        }
        if ($winner === null || $winningCard === null) {
            throw new GameException(ErrorCode::INVALID_CARD);
        }

        $this->cancelTimers();
        $this->players[$winner]->score++;
        $this->roundWinner = $winner;
        $this->winningCardId = $winningCard?->id;
        $this->winningCardIds = array_map(
            static fn(WhiteCard $card): int => $card->id,
            $this->playedCards[$winner],
        );
        $this->completedBlackCard = $this->blackCard;
        $this->finishRoundStatistics($winner);
        $this->discardRoundCards();
        $this->discardCurrentBlackCard();
        $this->state = GameState::ROUND_OVER;
        $this->emit("game:roundComplete", [
            "roundWinner" => $winner,
            "winningCard" => $winningCard->id,
            "intermission" => (int) (self::ROUND_INTERMISSION_SECONDS * 1000),
        ]);
        $this->emit("game:stateChange", ["state" => $this->state->value]);
        $round = $this->roundNumber;
        $this->schedule(self::ROUND_INTERMISSION_SECONDS, function () use (
            $round,
        ): void {
            if (
                $round !== $this->roundNumber ||
                $this->state !== GameState::ROUND_OVER
            ) {
                return;
            }
            if (
                $this->roundWinner !== null &&
                isset($this->players[$this->roundWinner]) &&
                $this->players[$this->roundWinner]->score >=
                    $this->options->scoreGoal
            ) {
                $this->reset(false);
                return;
            }
            $this->startRound(true);
        });
    }

    public function skipIdlePlayers(): void
    {
        if ($this->state !== GameState::PLAYING || $this->blackCard === null) {
            return;
        }
        $judge = $this->judgeNickname();
        $submitted = 0;
        foreach ($this->roundPlayers as $nickname) {
            if (
                count($this->playedCards[$nickname] ?? []) ===
                $this->blackCard->pick
            ) {
                $submitted++;
            }
        }

        foreach (array_values($this->roundPlayers) as $nickname) {
            if (
                !isset($this->players[$nickname]) ||
                count($this->playedCards[$nickname] ?? []) ===
                    $this->blackCard->pick
            ) {
                continue;
            }
            $player = $this->players[$nickname];
            $player->skipCount++;
            if (
                $player->skipCount >= self::MAX_SKIPS_BEFORE_KICK ||
                $submitted < 2
            ) {
                $this->discardPlayerHand($player);
                $this->discardPlayedBy($nickname);
                unset($this->players[$nickname], $this->playedCards[$nickname]);
                if (
                    $this->hostNickname === $nickname &&
                    $this->players !== []
                ) {
                    $this->hostNickname = array_key_first($this->players);
                }
                $this->roundPlayers = array_values(
                    array_filter(
                        $this->roundPlayers,
                        static fn(string $member): bool => $member !==
                            $nickname,
                    ),
                );
                $this->emit("game:playerKickedIdle", ["nickname" => $nickname]);
                $this->emit("kickedFromGame", [], [$nickname]);
            } else {
                $this->returnPlayedCardsTo($nickname);
                $this->roundPlayers = array_values(
                    array_filter(
                        $this->roundPlayers,
                        static fn(string $member): bool => $member !==
                            $nickname,
                    ),
                );
                $this->emit("game:playerSkipped", ["nickname" => $nickname]);
            }
        }

        if (count($this->players) < 3) {
            $this->reset(true);
            return;
        }
        $judgeIndex = array_search($judge, array_keys($this->players), true);
        $this->judgeIndex = $judgeIndex === false ? 0 : $judgeIndex;
        if ($this->allRoundPlayersPlayed()) {
            $this->enterJudging();
        }
    }

    public function skipIdleJudge(): void
    {
        if ($this->state !== GameState::JUDGING) {
            return;
        }
        $this->cancelRoundForJudge("game:judgeSkipped", true);
    }

    /** @return array{gid:int,gca:int,H:string,S:string,go:array,hp:bool,P:list<string>,V:list<string>,ccs:list<array>} */
    public function gameInfo(bool $includePasswordForMembers = false): array
    {
        return [
            "gid" => $this->id,
            "gca" => $this->createdAtMilliseconds,
            "H" => $this->hostNickname,
            "S" => $this->state->value,
            "round" => $this->roundNumber,
            "go" => $this->options->toWire($includePasswordForMembers),
            "hp" => $this->options->password !== "",
            "P" => $this->playerNicknames(),
            "V" => $this->spectatorNicknames(),
            "ccs" => array_map(
                static fn(CardSet $deck): array => $deck->toArray(),
                array_values($this->decks),
            ),
        ];
    }

    /** @return list<array{N:string,sc:int,st:string}> */
    public function scores(): array
    {
        $scores = array_map(function (Player $player): array {
            $info = $this->playerInfo($player->nickname);
            if ($this->state === GameState::LOBBY) {
                $info["sc"] =
                    $this->previousGameScores[$player->nickname] ?? $info["sc"];
                if ($player->nickname === $this->previousGameWinner) {
                    $info["st"] = PlayerStatus::WINNER->value;
                }
            }
            return $info;
        }, array_values($this->players));
        foreach ($this->spectators as $spectator) {
            $scores[] = $spectator->toPlayerInfo();
        }
        return $scores;
    }

    /** @return list<array{cid:int,T:string,C:string,wi:bool}> */
    public function hand(string $nickname): array
    {
        return $this->playerForAction($nickname)->hand->toArray();
    }

    /** @return list<list<array{cid:int,T:string,C:string,wi:bool}>> */
    public function revealedCardSets(): array
    {
        if ($this->state === GameState::ROUND_OVER) {
            return array_map(
                static fn(array $set): array => array_map(static function (
                    WhiteCard $card,
                ): array {
                    $cardView = $card->toArray();
                    $cardView["T"] = htmlspecialchars(
                        $cardView["T"],
                        ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5,
                        "UTF-8",
                    );
                    return $cardView;
                }, $set),
                $this->judgingCardSets,
            );
        }
        if ($this->state !== GameState::JUDGING) {
            return [];
        }
        return array_map(
            static fn(array $set): array => array_map(
                static fn(WhiteCard $card): array => $card->toArray(),
                $set,
            ),
            $this->judgingCardSets,
        );
    }

    /** @return array<string,mixed> */
    public function cardView(string $nickname): array
    {
        $this->requireMember($nickname);
        $visible = [];
        foreach ($this->playedCards as $owner => $cards) {
            if ($this->state === GameState::JUDGING) {
                $visible[$owner] = array_fill(0, count($cards), null);
            } else {
                $visible[$owner] =
                    $owner === $nickname
                        ? array_map(
                            static fn(
                                WhiteCard $card,
                            ): array => $card->toArray(),
                            $cards,
                        )
                        : array_fill(0, count($cards), null);
            }
        }
        return [
            "blackCard" => ($this->state === GameState::ROUND_OVER
                ? $this->completedBlackCard
                : $this->blackCard
            )?->toArray(),
            "hand" => isset($this->players[$nickname])
                ? $this->hand($nickname)
                : [],
            "playedCards" => $visible,
            "revealedCardSets" => $this->revealedCardSets(),
            "winningCardId" => $this->winningCardId,
            "winningCardIds" => $this->winningCardIds,
            "waitingForNextRound" =>
                isset($this->players[$nickname]) &&
                $this->state !== GameState::LOBBY &&
                $nickname !== $this->judgeNickname() &&
                !in_array($nickname, $this->roundPlayers, true),
        ];
    }

    public function isMember(string $nickname): bool
    {
        return isset($this->players[$nickname]) ||
            $this->hasSpectator($nickname);
    }

    private function startRound(bool $advanceJudge): void
    {
        $this->cancelTimers();
        if ($advanceJudge) {
            $this->judgeIndex = ($this->judgeIndex + 1) % count($this->players);
        }
        $this->roundNumber++;
        $this->roundWinner = null;
        $this->winningCardId = null;
        $this->winningCardIds = [];
        $this->completedBlackCard = null;
        $this->playedCards = [];
        $this->judgingCardSets = [];
        $this->statsRoundPlays = [];
        $this->statsRoundRecorded = false;
        $judge = $this->judgeNickname();
        $this->roundPlayers = array_values(
            array_filter(
                array_keys($this->players),
                static fn(string $nickname): bool => $nickname !== $judge,
            ),
        );
        if ($this->blackDeck === null || $this->whiteDeck === null) {
            throw new \LogicException("The game decks have not been created.");
        }
        [$blackCard, $reshuffled] = $this->blackDeck->draw();
        if ($reshuffled) {
            $this->emit("game:blackReshuffle");
        }
        $this->blackCard = $blackCard;

        foreach ($this->roundPlayers as $nickname) {
            $this->topUpHand(
                $this->players[$nickname],
                self::HAND_SIZE + $blackCard->draw,
            );
        }
        $this->state = GameState::PLAYING;
        $this->emit("game:stateChange", [
            "state" => $this->state->value,
            "blackCard" => $blackCard->toArray(),
            "playTimer" => $this->options->timerMultiplier->seconds(
                self::PLAY_TIMER_SECONDS + 15 * $blackCard->pick,
            ),
        ]);
        $this->schedulePlayTimer();
    }

    private function enterJudging(): void
    {
        if ($this->state !== GameState::PLAYING || $this->blackCard === null) {
            return;
        }
        $this->cancelTimers();
        $this->state = GameState::JUDGING;
        $this->judgingCardSets = $this->randomizer->shuffle(
            array_values($this->playedCards),
        );
        $this->emit("game:stateChange", [
            "state" => $this->state->value,
            "cardSets" => $this->revealedCardSets(),
        ]);
        $this->scheduleJudgeTimer();
    }

    private function schedulePlayTimer(): void
    {
        if ($this->blackCard === null) {
            return;
        }
        $seconds = $this->options->timerMultiplier->seconds(
            self::PLAY_TIMER_SECONDS + 15 * $this->blackCard->pick,
        );
        if ($seconds === null) {
            return;
        }
        $round = $this->roundNumber;
        if ($seconds > self::WARNING_SECONDS) {
            $this->schedule($seconds - self::WARNING_SECONDS, function () use (
                $round,
            ): void {
                if (
                    $round === $this->roundNumber &&
                    $this->state === GameState::PLAYING
                ) {
                    $idlePlayers = array_values(
                        array_filter(
                            $this->roundPlayers,
                            fn(string $nickname): bool => count(
                                $this->playedCards[$nickname] ?? [],
                            ) <
                                ($this->blackCard?->pick ?? 0),
                        ),
                    );
                    $this->emit("hurryUp", [], $idlePlayers);
                }
            });
        }
        $this->schedule($seconds, function () use ($round): void {
            if (
                $round === $this->roundNumber &&
                $this->state === GameState::PLAYING
            ) {
                $this->skipIdlePlayers();
            }
        });
    }

    private function scheduleJudgeTimer(): void
    {
        $totalCards = array_sum(array_map("count", $this->playedCards));
        $seconds = $this->options->timerMultiplier->seconds(
            self::JUDGE_TIMER_SECONDS + 7 * $totalCards,
        );
        if ($seconds === null) {
            return;
        }
        $round = $this->roundNumber;
        if ($seconds > self::WARNING_SECONDS) {
            $this->schedule($seconds - self::WARNING_SECONDS, function () use (
                $round,
            ): void {
                if (
                    $round === $this->roundNumber &&
                    $this->state === GameState::JUDGING
                ) {
                    $judge = $this->judgeNickname();
                    $this->emit("hurryUp", [], $judge === null ? [] : [$judge]);
                }
            });
        }
        $this->schedule($seconds, function () use ($round): void {
            if (
                $round === $this->roundNumber &&
                $this->state === GameState::JUDGING
            ) {
                $this->skipIdleJudge();
            }
        });
    }

    private function schedule(float $seconds, callable $callback): void
    {
        $this->timers[] = $this->timersScheduler->schedule($seconds, $callback);
    }

    private function cancelTimers(): void
    {
        foreach ($this->timers as $timer) {
            $this->timersScheduler->cancel($timer);
        }
        $this->timers = [];
    }

    private function topUpHand(Player $player, int $target): void
    {
        $newCards = [];
        while ($player->hand->count() < $target && $this->whiteDeck !== null) {
            $draw = $this->whiteDeck->draw();
            if ($draw["reshuffled"]) {
                $this->emit("game:whiteReshuffle");
            }
            $player->addCard($draw["card"]);
            $newCards[] = $draw["card"]->toArray();
        }
        if ($newCards !== []) {
            $this->emit(
                "game:cardDealt",
                ["hand" => $newCards],
                [$player->nickname],
            );
        }
    }

    private function allRoundPlayersPlayed(): bool
    {
        if ($this->blackCard === null || $this->roundPlayers === []) {
            return false;
        }
        foreach ($this->roundPlayers as $nickname) {
            if (
                count($this->playedCards[$nickname] ?? []) !==
                $this->blackCard->pick
            ) {
                return false;
            }
        }
        return true;
    }

    /** @return array{0:list<BlackCard>,1:list<WhiteCard>} */
    private function cardsForSelectedDecks(): array
    {
        $black = [];
        $white = [];
        $cardIds = [];
        foreach ($this->options->cardSetIds as $id) {
            if (!isset($this->decks[$id])) {
                throw new GameException(ErrorCode::NOT_ENOUGH_CARDS);
            }
            foreach ($this->decks[$id]->blackCards as $card) {
                if (isset($cardIds["b:$card->id"])) {
                    throw new \LogicException(
                        "A black card ID occurs in multiple selected decks.",
                    );
                }
                $cardIds["b:$card->id"] = true;
                $black[] = $card;
            }
            foreach ($this->decks[$id]->whiteCards as $card) {
                if (isset($cardIds["w:$card->id"])) {
                    throw new \LogicException(
                        "A white card ID occurs in multiple selected decks.",
                    );
                }
                $cardIds["w:$card->id"] = true;
                $white[] = $card;
            }
        }
        return [$black, $white];
    }

    /** @return bool Whether the game should be destroyed */
    private function removePlayer(string $nickname): bool
    {
        $removedIndex = array_search(
            $nickname,
            array_keys($this->players),
            true,
        );
        $wasJudge = $nickname === $this->judgeNickname();
        $player = $this->players[$nickname];
        if ($removedIndex === false) {
            throw new GameException(ErrorCode::NOT_IN_THAT_GAME);
        }

        $this->discardPlayedBy($nickname);
        $this->discardPlayerHand($player);
        unset($this->players[$nickname]);
        $this->roundPlayers = array_values(
            array_filter(
                $this->roundPlayers,
                static fn(string $member): bool => $member !== $nickname,
            ),
        );
        if ($this->hostNickname === $nickname && $this->players !== []) {
            $this->hostNickname = array_key_first($this->players);
        }
        if ($this->players === []) {
            return true;
        }
        if ($this->state === GameState::LOBBY) {
            return false;
        }
        if (
            $wasJudge &&
            ($this->state === GameState::PLAYING ||
                $this->state === GameState::JUDGING)
        ) {
            $this->judgeIndex = min(
                $removedIndex,
                max(0, count($this->players) - 1),
            );
            $this->finishRoundStatistics();
            $this->returnAllPlayedCards();
            $this->discardCurrentBlackCard();
            $this->scheduleCancelledRound("game:judgeLeft", false);
        } elseif ($wasJudge && $this->state === GameState::ROUND_OVER) {
            $this->judgeIndex =
                ($removedIndex - 1 + count($this->players)) %
                count($this->players);
        } elseif ($removedIndex < $this->judgeIndex) {
            $this->judgeIndex--;
        }
        if (count($this->players) < 3) {
            $this->reset(true);
            return false;
        }
        if (
            !$wasJudge &&
            $this->state === GameState::PLAYING &&
            $this->allRoundPlayersPlayed()
        ) {
            $this->enterJudging();
        }
        return false;
    }

    private function scheduleCancelledRound(
        string $event,
        bool $advanceJudge,
    ): void {
        $this->cancelTimers();
        $this->state = GameState::ROUND_OVER;
        $this->emit($event, [
            "intermission" => (int) (self::ROUND_INTERMISSION_SECONDS * 1000),
        ]);
        $this->emit("game:stateChange", ["state" => $this->state->value]);
        $round = $this->roundNumber;
        $this->schedule(self::ROUND_INTERMISSION_SECONDS, function () use (
            $round,
            $advanceJudge,
        ): void {
            if (
                $round === $this->roundNumber &&
                $this->state === GameState::ROUND_OVER &&
                count($this->players) >= 3
            ) {
                $this->startRound($advanceJudge);
            }
        });
    }

    private function cancelRoundForJudge(
        string $event,
        bool $advanceJudge,
    ): void {
        $this->finishRoundStatistics();
        $this->returnAllPlayedCards();
        $this->discardCurrentBlackCard();
        $this->scheduleCancelledRound($event, $advanceJudge);
    }

    private function returnPlayedCardsTo(string $nickname): void
    {
        if (!isset($this->players[$nickname])) {
            return;
        }
        foreach ($this->playedCards[$nickname] ?? [] as $card) {
            $this->players[$nickname]->hand->add($card->clearWriteIn());
        }
        unset($this->playedCards[$nickname]);
    }

    private function returnAllPlayedCards(): void
    {
        foreach (array_keys($this->playedCards) as $nickname) {
            $this->returnPlayedCardsTo($nickname);
        }
    }

    private function discardPlayedBy(string $nickname): void
    {
        if ($this->whiteDeck === null) {
            return;
        }
        foreach ($this->playedCards[$nickname] ?? [] as $card) {
            $this->whiteDeck->discard($card);
        }
        unset($this->playedCards[$nickname]);
    }

    private function discardRoundCards(): void
    {
        foreach (array_keys($this->playedCards) as $nickname) {
            $this->discardPlayedBy($nickname);
        }
    }

    private function discardPlayerHand(Player $player): void
    {
        if ($this->whiteDeck === null) {
            $player->hand->clear();
            return;
        }
        foreach ($player->hand->clear() as $card) {
            $this->whiteDeck->discard($card);
        }
    }

    private function discardCurrentBlackCard(): void
    {
        if ($this->blackCard !== null) {
            $this->blackDeck?->discard($this->blackCard);
            $this->blackCard = null;
        }
    }

    private function reset(bool $lostPlayer): void
    {
        $this->cancelTimers();
        $this->finishRoundStatistics();
        $this->previousGameScores = array_map(
            static fn(Player $player): int => $player->score,
            $this->players,
        );
        $this->previousGameWinner =
            $this->roundWinner !== null &&
            isset($this->players[$this->roundWinner]) &&
            $this->players[$this->roundWinner]->score >=
                $this->options->scoreGoal
                ? $this->roundWinner
                : null;
        foreach ($this->players as $player) {
            $player->score = 0;
            $player->skipCount = 0;
            $player->hand->clear();
        }
        $this->state = GameState::LOBBY;
        $this->roundNumber = 0;
        $this->judgeIndex = 0;
        $this->roundPlayers = [];
        $this->playedCards = [];
        $this->judgingCardSets = [];
        $this->roundWinner = null;
        $this->winningCardId = null;
        $this->winningCardIds = [];
        $this->completedBlackCard = null;
        $this->blackCard = null;
        $this->whiteDeck = null;
        $this->blackDeck = null;
        $this->emit("game:reset", ["lostPlayer" => $lostPlayer]);
        $this->emit("game:stateChange", ["state" => $this->state->value]);
    }

    private function finishRoundStatistics(?string $winner = null): void
    {
        if (
            $this->statsGameId === null ||
            $this->blackCard === null ||
            $this->statsRoundRecorded
        ) {
            return;
        }
        $plays = [];
        foreach ($this->statsRoundPlays as $index => $play) {
            $plays[] = new StatsPlay(
                $index,
                $play["card"],
                $winner !== null && $play["nickname"] === $winner,
            );
        }
        $this->statistics->roundFinished(
            new StatsRoundFinished(
                $this->statsGameId,
                $this->roundNumber,
                StatsCard::black($this->blackCard),
                $plays,
            ),
        );
        $this->statsRoundRecorded = true;
    }

    private function assertLobby(): void
    {
        if ($this->state !== GameState::LOBBY) {
            throw new GameException(ErrorCode::ALREADY_STARTED);
        }
    }

    private function assertHost(string $nickname): void
    {
        if ($nickname !== $this->hostNickname) {
            throw new GameException(ErrorCode::NOT_GAME_HOST);
        }
    }

    private function playerForAction(string $nickname): Player
    {
        return $this->players[$nickname] ??
            throw new GameException(ErrorCode::NOT_IN_THAT_GAME);
    }

    private function requireMember(string $nickname): void
    {
        if (!$this->isMember($nickname)) {
            throw new GameException(ErrorCode::NOT_IN_THAT_GAME);
        }
    }

    private function hasSpectator(string $nickname): bool
    {
        foreach ($this->spectators as $spectator) {
            if ($spectator->nickname === $nickname) {
                return true;
            }
        }
        return false;
    }

    /** @return array{N:string,sc:int,st:string} */
    private function playerInfo(string $nickname): array
    {
        $player = $this->players[$nickname];
        return [
            "N" => $nickname,
            "sc" => $player->score,
            "st" => $this->statusFor($nickname)->value,
        ];
    }

    private function statusFor(string $nickname): PlayerStatus
    {
        if ($this->state === GameState::LOBBY) {
            return $nickname === $this->hostNickname
                ? PlayerStatus::HOST
                : PlayerStatus::IDLE;
        }
        if (
            $this->state === GameState::ROUND_OVER &&
            $this->roundWinner === $nickname
        ) {
            return PlayerStatus::WINNER;
        }
        if ($nickname === $this->judgeNickname()) {
            return $this->state === GameState::JUDGING
                ? PlayerStatus::JUDGING
                : PlayerStatus::JUDGE;
        }
        if (
            $this->state === GameState::PLAYING &&
            in_array($nickname, $this->roundPlayers, true) &&
            count($this->playedCards[$nickname] ?? []) <
                ($this->blackCard?->pick ?? 0)
        ) {
            return PlayerStatus::PLAYING;
        }
        return PlayerStatus::IDLE;
    }

    /** @param array<string,mixed> $data @param list<string>|null $recipients */
    private function emit(
        string $name,
        array $data = [],
        ?array $recipients = null,
    ): void {
        $this->events->publish(
            new GameEvent(
                $this->id,
                $name,
                array_merge(["gameId" => $this->id], $data),
                $recipients,
            ),
        );
    }
}
