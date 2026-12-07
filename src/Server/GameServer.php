<?php
declare(strict_types=1);

namespace Pyx\Server;

use Pyx\Chat\ChatGuard;
use Pyx\Db\Connection;
use Pyx\Deck\BlackCard;
use Pyx\Deck\CardSet;
use Pyx\Deck\WhiteCard;
use Pyx\Game\ErrorCode as GameError;
use Pyx\Game\Game;
use Pyx\Game\GameEvent;
use Pyx\Game\GameException;
use Pyx\Game\GameOptions;
use Pyx\Game\SecureRandomizer;
use Pyx\Game\SystemClock;
use Pyx\Stats\BestEffortStatsRecorder;
use Pyx\Stats\FileStatsRecorder;
use Pyx\Stats\StatsRecorder;
use Pyx\Support\AdminToken;
use Pyx\Support\Config;
use Pyx\Support\ErrorCode;
use Pyx\Support\PyxException;
use Pyx\Support\SessionCookie;
use Workerman\Connection\TcpConnection;
use Workerman\Protocols\Http\Request;
use Workerman\Timer;

final class GameServer
{
    /** @var array<string,UserSession> */
    private array $sessions = [];
    /** @var array<int,Game> */
    private array $games = [];
    /** @var array<int,CardSet> */
    private array $cardSets = [];
    /** @var array<string,array{expires:int,id:int,set:CardSet}> */
    private array $customDecks = [];
    /** @var array<int,array{cookieHash:string,ip:string}> */
    private array $connections = [];
    /** @var array<string,true> */
    private array $bans = [];
    /** @var array<string,int> */
    private array $connectionIds = [];
    private bool $cardsLoaded = false;
    private bool $verbose = false;
    private int $nextGameId = 0;
    private int $nextCustomId = -1;
    private int $startedAt;
    private ChatGuard $chatGuard;
    private WorkermanTimerScheduler $scheduler;
    private SystemClock $clock;
    private SecureRandomizer $randomizer;
    private StatsRecorder $statistics;

    public function __construct(
        private readonly Config $config,
        private readonly string $root,
    ) {
        $this->startedAt = time();
        $this->chatGuard = new ChatGuard($config->int("CHAT_MAX_LENGTH", 200));
        $this->scheduler = new WorkermanTimerScheduler();
        $this->clock = new SystemClock();
        $this->randomizer = new SecureRandomizer();
        $this->statistics = new BestEffortStatsRecorder(
            new FileStatsRecorder($root . "/storage/stats"),
        );
    }

    public function boot(): void
    {
        $this->loadCards();
        Timer::add(5, fn() => $this->loadCardsIfNeeded());
        Timer::add(25, fn() => $this->heartbeat());
        Timer::add(300, fn() => $this->cleanupCustomDecks());
    }

    public function handshake(TcpConnection $connection, Request $request): void
    {
        try {
            if ($request->path() !== "/ws") {
                $connection->close();
                return;
            }
            $origin = (string) $request->header("origin", "");
            $allowed = $this->config->list(
                "ALLOWED_ORIGINS",
                $this->config->string("APP_URL"),
            );
            if ($origin !== "" && !in_array($origin, $allowed, true)) {
                $connection->close();
                return;
            }
            $token = SessionCookie::verify(
                (string) $request->cookie(SessionCookie::NAME, ""),
                $this->config->string("APP_SECRET"),
            );
            if ($token === null) {
                $connection->close();
                return;
            }
            $socketIp = (string) $connection->getRemoteIp();
            $ip = ClientIp::from(
                $socketIp,
                $request,
                $this->config->list("TRUSTED_PROXIES", "127.0.0.1,::1"),
            );
            if (
                isset($this->bans[$ip]) ||
                $ip === "" ||
                count(
                    array_filter(
                        $this->sessions,
                        fn(UserSession $s) => $s->hasConnection(),
                    ),
                ) >= $this->config->int("MAX_USERS", 200)
            ) {
                $connection->close();
                return;
            }
            $connectionId = (int) $connection->id;
            $this->connections[$connectionId] = [
                "cookieHash" => hash("sha256", $token),
                "ip" => $ip,
            ];
        } catch (\Throwable $error) {
            $this->logError("Handshake failed", $error);
            $connection->close();
        }
    }

    public function message(TcpConnection $connection, string $raw): void
    {
        $session = $this->sessionForConnection($connection);
        $requestId = null;
        try {
            $message = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (
                !is_array($message) ||
                !isset($message["event"]) ||
                !is_string($message["event"])
            ) {
                throw new PyxException(ErrorCode::BadRequest);
            }
            if (isset($message["id"])) {
                if (!is_int($message["id"])) {
                    throw new PyxException(ErrorCode::BadRequest);
                }
                $requestId = $message["id"];
            }
            $data = $message["data"] ?? [];
            if (!is_array($data)) {
                throw new PyxException(ErrorCode::BadRequest);
            }
            if ($session !== null) {
                $session->lastSeen = time();
                $this->rateLimit($session);
            }
            if ($message["event"] === "register") {
                $result = $this->register($connection, $data);
                $this->reply($connection, $requestId, true, $result);
                return;
            }
            if ($message["event"] === "pong") {
                return;
            }
            if ($session === null) {
                throw new PyxException(ErrorCode::NotRegistered);
            }
            $session->lastAction = time();
            $result = $this->dispatch($session, $message["event"], $data);
            $this->reply($connection, $requestId, true, $result);
        } catch (PyxException $error) {
            $this->reply($connection, $requestId, false, null, $error->error);
        } catch (GameException $error) {
            $wire =
                ErrorCode::tryFrom($error->errorCode->value) ??
                ErrorCode::BadRequest;
            $this->reply($connection, $requestId, false, null, $wire);
        } catch (\JsonException) {
            $this->reply(
                $connection,
                $requestId,
                false,
                null,
                ErrorCode::BadRequest,
            );
        } catch (\Throwable $error) {
            $this->logError("Message failed", $error);
            $this->reply(
                $connection,
                $requestId,
                false,
                null,
                ErrorCode::ServerError,
            );
        }
    }

    public function disconnected(TcpConnection $connection): void
    {
        $id = (int) $connection->id;
        $session = $this->sessionForConnection($connection);
        unset($this->connections[$id], $this->connectionIds[$id]);
        if ($session !== null) {
            $session->disconnect($connection);
            $session->lastSeen = time();
        }
    }

    public function publishGameEvent(GameEvent $event): void
    {
        if ($event->name === "kickedFromGame") {
            foreach ($event->recipients ?? [] as $nickname) {
                foreach ($this->sessions as $session) {
                    if (
                        $session->nickname === $nickname &&
                        $session->currentGameId === $event->gameId
                    ) {
                        $session->currentGameId = null;
                    }
                }
            }
        }
        if ($event->name === "game:stateChange") {
            $this->queueGameListRefresh();
        }
        $game = $this->games[$event->gameId] ?? null;
        if ($game === null) {
            return;
        }
        $recipients = $event->recipients ?? [
            ...$game->playerNicknames(),
            ...$game->spectatorNicknames(),
        ];
        $data = $event->data;
        if (isset($data["playTimer"]) && is_numeric($data["playTimer"])) {
            $data["playTimer"] = (int) round((float) $data["playTimer"] * 1000);
        }
        $this->pushToNicknames($recipients, $event->name, $data);
    }

    /** @param array<string,mixed> $data @return array<string,mixed> */
    private function register(TcpConnection $connection, array $data): array
    {
        if (!$this->cardsLoaded) {
            throw new PyxException(ErrorCode::ServerError);
        }
        $connectionMeta =
            $this->connections[(int) $connection->id] ??
            throw new PyxException(ErrorCode::AccessDenied);
        $persistentId = $data["persistentId"] ?? null;
        if ($persistentId !== null && !is_string($persistentId)) {
            throw new PyxException(ErrorCode::BadRequest);
        }
        $nickname = $data["nickname"] ?? null;
        if (
            !is_string($nickname) ||
            preg_match('/^[\p{L}_][\p{L}0-9_]{2,29}$/u', $nickname) !== 1
        ) {
            throw new PyxException(ErrorCode::InvalidNick);
        }
        if (
            is_string($persistentId) &&
            ($persistentId = $this->normalizeUuid($persistentId)) !== null
        ) {
            foreach ($this->sessions as $index => $session) {
                if (
                    !hash_equals($session->persistentId, $persistentId) ||
                    !hash_equals(
                        $session->cookieHash,
                        $connectionMeta["cookieHash"],
                    )
                ) {
                    continue;
                }
                return $this->reconnect($connection, $session, $index, $data);
            }
        }
        foreach ($this->sessions as $index => $session) {
            if (
                $session->nickname === $nickname &&
                hash_equals($session->cookieHash, $connectionMeta["cookieHash"])
            ) {
                return $this->reconnect($connection, $session, $index, $data);
            }
        }
        $capsThreshold = 10;
        if (
            mb_strlen($nickname) > $capsThreshold &&
            preg_match('/^[A-Z_]+$/', $nickname)
        ) {
            throw new PyxException(ErrorCode::Capslock);
        }
        if (
            in_array($nickname, $this->config->list("BANNED_NICKS"), true) ||
            array_any(
                $this->sessions,
                static fn(UserSession $s): bool => $s->nickname === $nickname,
            )
        ) {
            throw new PyxException(ErrorCode::NickInUse);
        }
        $idCode = $this->config->bool("ID_CODE_ENABLED", true)
            ? $data["idCode"] ?? ""
            : "";
        if (
            !is_string($idCode) ||
            ($idCode !== "" &&
                (mb_strlen($idCode) < 8 || mb_strlen($idCode) > 100))
        ) {
            throw new PyxException(ErrorCode::InvalidIdCode);
        }
        $idHash =
            $idCode === ""
                ? ""
                : hash_hmac(
                    "sha256",
                    $idCode,
                    $this->config->string("ID_CODE_SALT"),
                );
        $persistent = $this->uuid();
        $session = new UserSession(
            $nickname,
            $this->uuid(),
            $connectionMeta["cookieHash"],
            $persistent,
            $idHash,
            false,
            $connectionMeta["ip"],
            time(),
        );
        $clientId = $this->clientId($data, $connection);
        $session->connect($clientId, $connection);
        $this->sessions[$session->sessionId] = $session;
        $this->connectionIds[(int) $connection->id] = $session->sessionId;
        if ($this->config->bool("BROADCAST_CONNECTS", true)) {
            $this->broadcast("newPlayer", [
                "nickname" => $nickname,
                "sigil" => $session->sigil(),
            ]);
        }
        return $this->registrationPayload($session);
    }

    /** @return array<string,mixed> */
    private function reconnect(
        TcpConnection $connection,
        UserSession $session,
        string $sessionId,
        array $data,
    ): array {
        $old = $session->connect(
            $this->clientId($data, $connection),
            $connection,
        );
        if ($old !== null) {
            $old->close();
        }
        $session->lastSeen = time();
        $this->connectionIds[(int) $connection->id] = $sessionId;
        return $this->registrationPayload($session);
    }

    /** @param array<string,mixed> $data @return mixed */
    private function dispatch(
        UserSession $session,
        string $event,
        array $data,
    ): mixed {
        return match ($event) {
            "logout" => $this->logout($session),
            "users:list" => array_values(
                array_map(
                    static fn(UserSession $user): string => $user->nickname,
                    array_filter(
                        $this->sessions,
                        static fn(
                            UserSession $user,
                        ): bool => $user->hasConnection(),
                    ),
                ),
            ),
            "chat" => $this->chat($session, $data),
            "game:list" => $this->gameList(),
            "game:create" => $this->createGame($session, $data),
            "game:join" => $this->joinGame($session, $data, false),
            "game:spectate" => $this->joinGame($session, $data, true),
            "game:leave",
            "game:start",
            "game:stop",
            "game:options",
            "game:info",
            "game:cards",
            "game:scores",
            "game:play",
            "game:judge",
            "game:chat",
            "deck:add",
            "deck:remove"
                => $this->gameAction($session, $event, $data),
            "deck:list" => array_map(
                static fn(CardSet $set): array => $set->toArray(),
                array_values($this->cardSets),
            ),
            "server:stats" => $this->stats($session),
            "admin:login", "admin:authenticate" => $this->adminLogin(
                $session,
                $data,
            ),
            "admin:kick",
            "admin:ban",
            "admin:whois",
            "admin:verboseLog",
            "admin:reloadCards"
                => $this->admin($session, $event, $data),
            default => throw new PyxException(ErrorCode::BadOp),
        };
    }

    /** @param array<string,mixed> $data @return array<string,mixed> */
    private function adminLogin(UserSession $session, array $data): array
    {
        $password = $data["password"] ?? null;
        $expected = $this->config->string("ADMIN_PASSWORD");
        if (
            !is_string($password) ||
            $expected === "" ||
            ($this->config->bool("RESTRICT_ADMIN_IPS", true) &&
                !in_array(
                    $session->ip,
                    $this->config->list("ADMIN_IPS"),
                    true,
                )) ||
            !hash_equals($expected, $password)
        ) {
            throw new PyxException(ErrorCode::AccessDenied);
        }
        $session->isAdmin = true;
        return $this->registrationPayload($session);
    }

    /** @return array{users:int,games:int,uptime:int,memory:int} */
    private function stats(UserSession $session): array
    {
        if (!$session->isAdmin) {
            throw new PyxException(ErrorCode::AccessDenied);
        }
        return [
            "users" => count($this->sessions),
            "games" => count($this->games),
            "uptime" => time() - $this->startedAt,
            "memory" => memory_get_usage(true),
        ];
    }

    /** @param array<string,mixed> $data @return array<string,mixed> */
    private function createGame(UserSession $session, array $data): array
    {
        if ($session->currentGameId !== null) {
            throw new PyxException(ErrorCode::CannotJoinAnotherGame);
        }
        if (count($this->games) >= $this->config->int("MAX_GAMES", 25)) {
            throw new PyxException(ErrorCode::TooManyGames);
        }
        $raw = $data["options"] ?? [];
        if (!is_array($raw)) {
            throw new PyxException(ErrorCode::BadRequest);
        }
        $raw += [
            "playerLimit" => $this->config->int("DEFAULT_PLAYER_LIMIT", 10),
            "spectatorLimit" => $this->config->int(
                "DEFAULT_SPECTATOR_LIMIT",
                10,
            ),
            "scoreGoal" => $this->config->int("DEFAULT_SCORE_LIMIT", 8),
            "blanksInDeck" => $this->config->int("DEFAULT_BLANK_CARDS", 0),
        ];
        try {
            $options = GameOptions::fromArray($raw);
        } catch (\InvalidArgumentException) {
            throw new PyxException(ErrorCode::BadRequest);
        }
        $id = ++$this->nextGameId;
        $game = new Game(
            $id,
            $session->nickname,
            $options,
            $this->randomizer,
            new ServerEventPublisher($this),
            $this->scheduler,
            $this->clock,
            $this->statistics,
        );
        foreach ($options->cardSetIds as $deckId) {
            if (isset($this->cardSets[$deckId])) {
                $game->addDeck($session->nickname, $this->cardSets[$deckId]);
            }
        }
        $this->games[$id] = $game;
        $session->currentGameId = $id;
        $this->queueGameListRefresh();
        return ["gameId" => $id, "gameInfo" => $game->gameInfo(true)];
    }

    /** @param array<string,mixed> $data @return array<string,mixed> */
    private function joinGame(
        UserSession $session,
        array $data,
        bool $spectator,
    ): array {
        $game = $this->gameFrom($data);
        if (
            $session->currentGameId !== null &&
            $session->currentGameId !== $game->id
        ) {
            throw new PyxException(ErrorCode::CannotJoinAnotherGame);
        }
        $password = $data["password"] ?? "";
        if (!is_string($password)) {
            throw new PyxException(ErrorCode::BadRequest);
        }
        if ($spectator) {
            $game->spectate($session->nickname, $password);
        } else {
            $game->join($session->nickname, $password);
        }
        $session->currentGameId = $game->id;
        $this->queueGameListRefresh();
        return ["gameId" => $game->id, "gameInfo" => $game->gameInfo(true)];
    }

    /** @param array<string,mixed> $data @return mixed */
    private function gameAction(
        UserSession $session,
        string $event,
        array $data,
    ): mixed {
        $game = $this->gameFrom($data);
        if ($event !== "game:leave" && $session->currentGameId !== $game->id) {
            throw new PyxException(ErrorCode::NotInThatGame);
        }
        return match ($event) {
            "game:leave" => $this->leaveGame($session, $game),
            "game:start" => $this->startGame($game, $session),
            "game:stop" => tap(null, fn() => $game->stop($session->nickname)),
            "game:options" => $this->updateOptions($game, $session, $data),
            "game:info" => $game->gameInfo(true),
            "game:cards" => $game->cardView($session->nickname),
            "game:scores" => $game->scores(),
            "game:play" => $this->play($game, $session, $data),
            "game:judge" => tap(
                null,
                fn() => $game->judge(
                    $session->nickname,
                    $this->integer($data, "cardId"),
                ),
            ),
            "game:chat" => $this->gameChat($game, $session, $data),
            "deck:add" => $this->addDeck($game, $session, $data),
            "deck:remove" => tap(
                null,
                fn() => $game->removeDeck(
                    $session->nickname,
                    $this->integer($data, "deckId"),
                ),
            ),
            default => throw new \LogicException(),
        };
    }

    private function startGame(Game $game, UserSession $session): mixed
    {
        foreach ($game->options()->cardSetIds as $id) {
            if ($id >= 0) {
                continue;
            }
            $entry = array_find(
                $this->customDecks,
                static fn(array $candidate): bool => $candidate["id"] === $id,
            );
            if ($entry === null || $entry["expires"] < time()) {
                throw new PyxException(ErrorCode::CustomSetCannotFind);
            }
        }
        if (
            !$this->config->bool("ALLOW_BLANK_CARDS", true) &&
            $game->options()->blanksInDeck > 0
        ) {
            throw new PyxException(ErrorCode::BadRequest);
        }
        $game->start($session->nickname);
        return null;
    }

    private function leaveGame(UserSession $session, Game $game): mixed
    {
        if ($session->currentGameId !== $game->id) {
            throw new PyxException(ErrorCode::NotInThatGame);
        }
        $destroy = $game->leave($session->nickname);
        $session->currentGameId = null;
        if ($destroy) {
            unset($this->games[$game->id]);
        }
        $this->queueGameListRefresh();
        return ["left" => true];
    }

    /** @param array<string,mixed> $data */
    private function updateOptions(
        Game $game,
        UserSession $session,
        array $data,
    ): mixed {
        $options = $data["options"] ?? null;
        if (!is_array($options)) {
            throw new PyxException(ErrorCode::BadRequest);
        }
        if (
            !array_key_exists("cardSetIds", $options) &&
            !array_key_exists("css", $options)
        ) {
            $options["cardSetIds"] = $game->options()->cardSetIds;
        }
        if (
            !array_key_exists("allowMidGameJoin", $options) &&
            !array_key_exists("aj", $options)
        ) {
            $options["allowMidGameJoin"] = $game->options()->allowMidGameJoin;
        }
        try {
            $game->updateOptions(
                $session->nickname,
                GameOptions::fromArray($options),
            );
        } catch (\InvalidArgumentException) {
            throw new PyxException(ErrorCode::BadRequest);
        }
        return ["gameInfo" => $game->gameInfo(true)];
    }

    /** @param array<string,mixed> $data */
    private function play(Game $game, UserSession $session, array $data): mixed
    {
        $text = $data["cardText"] ?? null;
        if ($text !== null && !is_string($text)) {
            throw new PyxException(ErrorCode::BadRequest);
        }
        $game->play($session->nickname, $this->integer($data, "cardId"), $text);
        return null;
    }

    /** @param array<string,mixed> $data */
    private function addDeck(
        Game $game,
        UserSession $session,
        array $data,
    ): mixed {
        if (isset($data["deckId"])) {
            $deck =
                $this->cardSets[$this->integer($data, "deckId")] ??
                throw new PyxException(ErrorCode::CustomSetCannotFind);
        } elseif (
            isset($data["deckToken"]) &&
            is_string($data["deckToken"]) &&
            preg_match('/^[a-f0-9]{64}$/', $data["deckToken"])
        ) {
            $deck = $this->customDeck($data["deckToken"]);
        } else {
            throw new PyxException(ErrorCode::BadRequest);
        }
        $game->addDeck($session->nickname, $deck);
        return $deck->toArray();
    }

    private function customDeck(string $token): CardSet
    {
        $now = time();
        $existing = $this->customDecks[$token] ?? null;
        if ($existing !== null && $existing["expires"] >= $now) {
            return $existing["set"];
        }
        $path = $this->root . "/storage/decks/" . $token . ".json";
        if (!is_file($path) || filemtime($path) < $now) {
            throw new PyxException(ErrorCode::CustomSetCannotFind);
        }
        try {
            $data = json_decode(
                (string) file_get_contents($path),
                true,
                512,
                JSON_THROW_ON_ERROR,
            );
            $id = $this->nextCustomId--;
            $black = [];
            $white = [];
            $cardId = $id * 1000000 - 1;
            foreach ($data["calls"] as $call) {
                $segments = $call["text"];
                $pick = (int) ($call["pick"] ?? count($segments) - 1);
                $black[] = new BlackCard(
                    $cardId--,
                    \Pyx\Support\DeckLoader::callText($segments),
                    $pick,
                    max(0, $pick - 1),
                    $data["code"],
                );
            }
            foreach ($data["responses"] as $response) {
                $white[] = new WhiteCard(
                    $cardId--,
                    $response["text"][0],
                    $data["code"],
                );
            }
            $set = new CardSet(
                $id,
                $data["name"],
                $data["description"],
                $data["code"],
                $black,
                $white,
                false,
                0,
                $token,
            );
            $this->customDecks[$token] = [
                "expires" => (int) filemtime($path),
                "id" => $id,
                "set" => $set,
            ];
            return $set;
        } catch (\Throwable $error) {
            $this->logError("Custom deck load failed", $error);
            throw new PyxException(ErrorCode::CustomSetCannotFind);
        }
    }

    /** @param array<string,mixed> $data */
    private function chat(UserSession $session, array $data): mixed
    {
        if (!$this->config->bool("GLOBAL_CHAT_ENABLED", true)) {
            throw new PyxException(ErrorCode::AccessDenied);
        }
        $message = $this->chatGuard->check(
            $session,
            $data["message"] ?? null,
            false,
        );
        $wall = ($data["wall"] ?? false) === true;
        if ($wall && !$session->isAdmin) {
            throw new PyxException(ErrorCode::AccessDenied);
        }
        $payload = [
            "from" => $session->nickname,
            "message" => $message,
            "idCode" => $session->idCode,
            "sigil" => $session->sigil(),
        ];
        if ($session->isAdmin) {
            $payload["fromAdmin"] = true;
        }
        if ($wall) {
            $payload["wall"] = true;
        }
        if ($this->shadowBanned($message)) {
            $this->pushToSessions(
                array_filter(
                    $this->sessions,
                    static fn(UserSession $s): bool => $s->isAdmin,
                ),
                "filteredChat",
                $payload,
            );
            return null;
        }
        $this->broadcast("chat", $payload);
        return null;
    }

    /** @param array<string,mixed> $data */
    private function gameChat(
        Game $game,
        UserSession $session,
        array $data,
    ): mixed {
        if (
            !$this->config->bool("GAME_CHAT_ENABLED", true) ||
            !$game->isMember($session->nickname)
        ) {
            throw new PyxException(ErrorCode::AccessDenied);
        }
        $message = $this->chatGuard->check(
            $session,
            $data["message"] ?? null,
            true,
        );
        $payload = [
            "gameId" => $game->id,
            "from" => $session->nickname,
            "message" => $message,
            "sigil" => $session->sigil(),
        ];
        $this->pushToNicknames(
            [...$game->playerNicknames(), ...$game->spectatorNicknames()],
            "game:chat",
            $payload,
        );
        return null;
    }

    /** @param array<string,mixed> $data */
    private function admin(
        UserSession $admin,
        string $event,
        array $data,
    ): mixed {
        if (!$admin->isAdmin) {
            throw new PyxException(ErrorCode::AccessDenied);
        }
        if ($event === "admin:verboseLog") {
            if (!is_bool($data["enabled"] ?? null)) {
                throw new PyxException(ErrorCode::BadRequest);
            }
            $this->verbose = $data["enabled"];
            return ["enabled" => $this->verbose];
        }
        if ($event === "admin:reloadCards") {
            $this->loadCards(true);
            return ["cardSets" => count($this->cardSets)];
        }
        $nickname = $data["nickname"] ?? null;
        if (!is_string($nickname)) {
            throw new PyxException(ErrorCode::BadRequest);
        }
        $target = array_find(
            $this->sessions,
            static fn(UserSession $s): bool => $s->nickname === $nickname,
        );
        if ($target === null) {
            throw new PyxException(ErrorCode::InvalidNick);
        }
        if ($event === "admin:whois") {
            return [
                "nickname" => $target->nickname,
                "ip" => $target->ip,
                "sessionId" => $target->sessionId,
                "connectedAt" => $target->connectedAt,
                "currentGameId" => $target->currentGameId,
            ];
        }
        if ($event === "admin:ban") {
            $this->bans[$target->ip] = true;
        }
        foreach ($target->connections() as $connection) {
            $this->push(
                $connection,
                $event === "admin:ban" ? "banned" : "kicked",
                ["reason" => strtoupper(substr($event, 6))],
            );
        }
        $this->removeSession($target, "ADMIN_KICK");
        return null;
    }

    private function logout(UserSession $session): array
    {
        $this->removeSession($session, "LOGOUT");
        return ["loggedOut" => true];
    }

    private function removeSession(UserSession $session, string $reason): void
    {
        if (
            $session->currentGameId !== null &&
            isset($this->games[$session->currentGameId])
        ) {
            $game = $this->games[$session->currentGameId];
            try {
                if ($game->leave($session->nickname)) {
                    unset($this->games[$game->id]);
                }
            } catch (\Throwable $error) {
                $this->logError("Could not remove session from game", $error);
            }
        }
        foreach ($session->connections() as $connection) {
            $connection->close();
        }
        unset($this->sessions[$session->sessionId]);
        if ($this->config->bool("BROADCAST_CONNECTS", true)) {
            $this->broadcast("playerLeave", [
                "nickname" => $session->nickname,
                "reason" => $reason,
            ]);
        }
        $this->queueGameListRefresh();
    }

    private function loadCardsIfNeeded(): void
    {
        if (!$this->cardsLoaded) {
            $this->loadCards();
        }
    }

    private function loadCards(bool $force = false): void
    {
        if ($this->cardsLoaded && !$force) {
            return;
        }
        try {
            $pdo = Connection::open(
                $this->config->string("DB_HOST"),
                $this->config->int("DB_PORT", 3306),
                $this->config->string("DB_NAME", "pyx"),
                $this->config->string("DB_USER"),
                $this->config->string("DB_PASSWORD"),
                $this->config->string("DB_SSL_CA"),
            );
            $loaded = CardLoader::load(
                $pdo,
                $this->config->bool("INCLUDE_INACTIVE_CARDSETS", true),
            );
            $this->cardSets = $loaded;
            $this->cardsLoaded = true;
            $pdo = null;
            $counts = array_reduce(
                $loaded,
                static fn(array $sum, CardSet $set): array => [
                    $sum[0] + count($set->blackCards),
                    $sum[1] + count($set->whiteCards),
                ],
                [0, 0],
            );
            error_log(
                sprintf(
                    "Loaded %d card sets, %d black cards, %d white cards.",
                    count($loaded),
                    $counts[0],
                    $counts[1],
                ),
            );
        } catch (\Throwable $error) {
            $this->logError("Card load failed; retrying in 5 seconds", $error);
            if (!$this->cardsLoaded && $force) {
                throw new PyxException(ErrorCode::ServerError);
            }
        }
    }

    private function heartbeat(): void
    {
        $now = time();
        foreach ($this->sessions as $session) {
            if (!$session->hasConnection()) {
                if (
                    $now - $session->lastSeen >=
                    $this->config->int("PING_TIMEOUT_SECONDS", 60)
                ) {
                    $this->removeSession($session, "PING_TIMEOUT");
                }
                continue;
            }
            if (
                $now - $session->lastSeen >=
                $this->config->int("PING_TIMEOUT_SECONDS", 60)
            ) {
                foreach ($session->connections() as $connection) {
                    $this->push($connection, "kicked", [
                        "reason" => "PING_TIMEOUT",
                    ]);
                    $connection->close();
                }
                continue;
            }
            if (
                $now - $session->lastAction >=
                $this->config->int("IDLE_TIMEOUT_SECONDS", 3600)
            ) {
                foreach ($session->connections() as $connection) {
                    $this->push($connection, "kicked", [
                        "reason" => "IDLE_TIMEOUT",
                    ]);
                }
                $this->removeSession($session, "IDLE_TIMEOUT");
                continue;
            }
            foreach ($session->connections() as $connection) {
                $this->push($connection, "ping");
            }
        }
    }

    private function cleanupCustomDecks(): void
    {
        foreach (glob($this->root . "/storage/decks/*.json") ?: [] as $path) {
            if (filemtime($path) < time()) {
                @unlink($path);
            }
        }
        foreach ($this->customDecks as $token => $entry) {
            if ($entry["expires"] < time()) {
                foreach ($this->games as $game) {
                    if (
                        in_array(
                            $entry["id"],
                            $game->options()->cardSetIds,
                            true,
                        )
                    ) {
                        continue 2;
                    }
                }
                unset($this->customDecks[$token]);
            }
        }
    }

    /** @return array<string,mixed> */
    private function registrationPayload(UserSession $session): array
    {
        $result = [
            "nickname" => $session->nickname,
            "persistentId" => $session->persistentId,
            "sessionId" => $session->sessionId,
            "sigil" => $session->sigil(),
            "isAdmin" => $session->isAdmin,
            "maxGames" => $this->config->int("MAX_GAMES", 25),
            "inProgress" => $session->currentGameId !== null,
            ...$session->currentGameId !== null
                ? ["next" => "game", "gameId" => $session->currentGameId]
                : [],
        ];
        if ($session->isAdmin) {
            $result["adminToken"] = AdminToken::issue(
                $this->config->string("APP_SECRET"),
                $session->sessionId,
            );
        }
        return $result;
    }

    /** @return list<array<string,mixed>> */
    private function gameList(): array
    {
        return array_map(
            static fn(Game $game): array => [
                ...$game->gameInfo(false),
                "playerCount" => $game->playerCount(),
                "spectatorCount" => $game->spectatorCount(),
                "cardSetNames" => array_column(
                    $game->gameInfo(false)["ccs"],
                    "name",
                ),
            ],
            array_values($this->games),
        );
    }

    /** @param array<string,mixed> $data */
    private function gameFrom(array $data): Game
    {
        return $this->games[$this->integer($data, "gameId")] ??
            throw new PyxException(ErrorCode::InvalidGame);
    }

    /** @param array<string,mixed> $data */
    private function integer(array $data, string $key): int
    {
        if (!isset($data[$key]) || !is_int($data[$key])) {
            throw new PyxException(ErrorCode::BadRequest);
        }
        return $data[$key];
    }

    private function sessionForConnection(
        TcpConnection $connection,
    ): ?UserSession {
        $id = $this->connectionIds[(int) $connection->id] ?? null;
        return $id === null ? null : $this->sessions[$id] ?? null;
    }

    private function rateLimit(UserSession $session): void
    {
        $window = intdiv(time(), 1);
        if ($session->connectionMessageWindow !== $window) {
            $session->connectionMessageWindow = $window;
            $session->connectionMessages = 0;
        }
        if (++$session->connectionMessages > 20) {
            throw new PyxException(ErrorCode::TooFast);
        }
    }

    private function reply(
        TcpConnection $connection,
        ?int $id,
        bool $ok,
        mixed $data = null,
        ?ErrorCode $error = null,
    ): void {
        if ($id === null) {
            return;
        }
        $payload = ["id" => $id, "ok" => $ok];
        if ($ok) {
            $payload["data"] = $data;
        } else {
            $payload["error"] = ($error ?? ErrorCode::ServerError)->value;
        }
        $connection->send(
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    /** @param array<string,mixed> $data */
    private function push(
        TcpConnection $connection,
        string $event,
        array $data = [],
    ): void {
        $connection->send(
            json_encode(
                ["event" => $event, "data" => $data],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
            ),
        );
    }

    /** @param array<string,mixed> $data */
    private function broadcast(string $event, array $data = []): void
    {
        $this->pushToSessions($this->sessions, $event, $data);
    }

    /** @param list<string> $nicknames @param array<string,mixed> $data */
    private function pushToNicknames(
        array $nicknames,
        string $event,
        array $data,
    ): void {
        $wanted = array_fill_keys(array_unique($nicknames), true);
        $this->pushToSessions(
            array_filter(
                $this->sessions,
                static fn(UserSession $session): bool => isset(
                    $wanted[$session->nickname],
                ),
            ),
            $event,
            $data,
        );
    }

    /** @param iterable<UserSession> $sessions @param array<string,mixed> $data */
    private function pushToSessions(
        iterable $sessions,
        string $event,
        array $data,
    ): void {
        foreach ($sessions as $session) {
            foreach ($session->connections() as $connection) {
                $this->push($connection, $event, $data);
            }
        }
    }

    private bool $gameListRefreshQueued = false;

    private function queueGameListRefresh(): void
    {
        if ($this->gameListRefreshQueued) {
            return;
        }
        $this->gameListRefreshQueued = true;
        Timer::add(
            1,
            function (): void {
                $this->gameListRefreshQueued = false;
                $this->broadcast("gameListRefresh");
            },
            [],
            false,
        );
    }

    private function shadowBanned(string $message): bool
    {
        foreach ($this->config->list("SHADOW_BAN_PATTERNS") as $pattern) {
            if (stripos($message, $pattern) !== false) {
                return true;
            }
        }
        return false;
    }

    private function logError(string $message, \Throwable $error): void
    {
        error_log(
            $message . ": " . $error::class . ": " . $error->getMessage(),
        );
        if ($this->verbose) {
            error_log($error->getTraceAsString());
        }
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);
        return substr($hex, 0, 8) .
            "-" .
            substr($hex, 8, 4) .
            "-" .
            substr($hex, 12, 4) .
            "-" .
            substr($hex, 16, 4) .
            "-" .
            substr($hex, 20);
    }

    private function normalizeUuid(mixed $value): ?string
    {
        return is_string($value) &&
            preg_match(
                '/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/',
                strtolower($value),
            )
            ? strtolower($value)
            : null;
    }

    /** @param array<string,mixed> $data */
    private function clientId(array $data, TcpConnection $connection): string
    {
        $clientId = $data["clientId"] ?? null;
        if ($clientId === null) {
            return "connection-" . (int) $connection->id;
        }
        if (
            !is_string($clientId) ||
            preg_match('/^[a-zA-Z0-9_-]{8,100}$/', $clientId) !== 1
        ) {
            throw new PyxException(ErrorCode::BadRequest);
        }
        return $clientId;
    }
}

function tap(mixed $value, callable $callback): mixed
{
    $callback();
    return $value;
}
