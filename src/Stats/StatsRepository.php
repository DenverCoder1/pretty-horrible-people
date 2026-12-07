<?php
declare(strict_types=1);

namespace Pyx\Stats;

use PDO;

final class StatsRepository
{
    private const PAGE_SIZE = 50;
    private const CARD_PAGE_SIZE = 100;

    public function __construct(private readonly PDO $pdo) {}

    /** @return array<string,mixed> */
    public function dashboard(
        int $gamesPage = 1,
        int $roundsPage = 1,
        int $cardsPage = 1,
        string $cardSearch = "",
    ): array {
        $gamesPage = max(1, $gamesPage);
        $roundsPage = max(1, $roundsPage);
        $cardsPage = max(1, $cardsPage);
        return [
            "gamesPlayed" => (int) $this->pdo
                ->query("SELECT COUNT(*) FROM stats_games")
                ->fetchColumn(),
            "roundsPlayed" => (int) $this->pdo
                ->query("SELECT COUNT(*) FROM stats_rounds")
                ->fetchColumn(),
            "games" => $this->games($gamesPage),
            "gamesPagination" => $this->pagination(
                "stats_games",
                self::PAGE_SIZE,
                $gamesPage,
            ),
            "rounds" => $this->rounds($roundsPage),
            "roundsPagination" => $this->pagination(
                "stats_rounds",
                self::PAGE_SIZE,
                $roundsPage,
                true,
            ),
            "cards" => $this->cards($cardsPage, $cardSearch),
            "cardsPagination" => $this->cardPagination($cardsPage, $cardSearch),
        ];
    }

    /** @return list<array<string,mixed>> */
    private function games(int $page): array
    {
        $statement = $this->pdo->prepare(
            "SELECT g.id,
                    DATE_FORMAT(g.started_at, '%Y-%m-%dT%H:%i:%s.%fZ') AS startedAt,
                    g.host_nickname AS hostNickname,
                    g.player_count AS playerCount,
                    d.deck_index,
                    d.card_set_id AS cardSetId,
                    d.card_set_code AS cardSetCode,
                    d.card_set_name AS cardSetName
             FROM stats_games g
             LEFT JOIN stats_game_decks d ON d.game_id = g.id
             WHERE g.id IN (
                 SELECT id FROM (
                     SELECT id
                     FROM stats_games
                     ORDER BY started_at DESC, id DESC
                     LIMIT :limit OFFSET :offset
                 ) page_games
             )
             ORDER BY g.started_at DESC, g.id DESC, d.deck_index",
        );
        $statement->bindValue(":limit", self::PAGE_SIZE, PDO::PARAM_INT);
        $statement->bindValue(
            ":offset",
            ($page - 1) * self::PAGE_SIZE,
            PDO::PARAM_INT,
        );
        $statement->execute();
        $games = [];
        foreach ($statement->fetchAll() as $row) {
            $id = (string) $row["id"];
            if (!isset($games[$id])) {
                $games[$id] = [
                    "id" => $id,
                    "startedAt" => $row["startedAt"],
                    "hostNickname" => $row["hostNickname"],
                    "playerCount" => (int) $row["playerCount"],
                    "decks" => [],
                ];
            }
            if ($row["deck_index"] !== null) {
                $games[$id]["decks"][] = [
                    "id" =>
                        $row["cardSetId"] === null
                            ? null
                            : (int) $row["cardSetId"],
                    "code" => $row["cardSetCode"],
                    "name" => $row["cardSetName"],
                ];
            }
        }
        return array_values($games);
    }

    /** @return list<array<string,mixed>> */
    private function rounds(int $page): array
    {
        $statement = $this->pdo->prepare(
            "SELECT r.game_id AS gameId,
                    r.round_number AS roundNumber,
                    DATE_FORMAT(g.started_at, '%Y-%m-%dT%H:%i:%s.%fZ') AS startedAt,
                    r.black_card_id AS blackCardId,
                    COALESCE(b.text, r.black_card_text) AS blackCardText,
                    p.play_index,
                    p.white_card_id AS whiteCardId,
                    COALESCE(w.text, p.white_card_text) AS whiteCardText,
                    p.is_winner AS isWinner
             FROM (
                 SELECT recent_rounds.game_id, recent_rounds.round_number
                 FROM stats_rounds recent_rounds
                 JOIN stats_games recent_games
                   ON recent_games.id = recent_rounds.game_id
                 WHERE EXISTS (
                     SELECT 1
                     FROM stats_round_plays recent_plays
                     WHERE recent_plays.game_id = recent_rounds.game_id
                       AND recent_plays.round_number = recent_rounds.round_number
                 )
                 ORDER BY recent_games.started_at DESC,
                          recent_rounds.round_number DESC
                 LIMIT :limit OFFSET :offset
             ) recent
             JOIN stats_rounds r
               ON r.game_id = recent.game_id
              AND r.round_number = recent.round_number
             JOIN stats_games g ON g.id = r.game_id
             LEFT JOIN black_cards b ON b.id = r.black_card_id
             LEFT JOIN stats_round_plays p
               ON p.game_id = r.game_id
              AND p.round_number = r.round_number
             LEFT JOIN white_cards w ON w.id = p.white_card_id
             ORDER BY g.started_at DESC, r.round_number DESC, p.play_index",
        );
        $statement->bindValue(":limit", self::PAGE_SIZE, PDO::PARAM_INT);
        $statement->bindValue(
            ":offset",
            ($page - 1) * self::PAGE_SIZE,
            PDO::PARAM_INT,
        );
        $statement->execute();
        $rounds = [];
        foreach ($statement->fetchAll() as $row) {
            $key = $row["gameId"] . ":" . $row["roundNumber"];
            if (!isset($rounds[$key])) {
                $rounds[$key] = [
                    "gameId" => $row["gameId"],
                    "roundNumber" => (int) $row["roundNumber"],
                    "startedAt" => $row["startedAt"],
                    "blackCard" => $this->cardPayload(
                        $row["blackCardId"],
                        $row["blackCardText"],
                    ),
                    "plays" => [],
                ];
            }
            if ($row["play_index"] !== null) {
                $rounds[$key]["plays"][] = [
                    "card" => $this->cardPayload(
                        $row["whiteCardId"],
                        $row["whiteCardText"],
                    ),
                    "isWinner" => (bool) $row["isWinner"],
                ];
            }
        }
        return array_values($rounds);
    }

    /** @return list<array<string,mixed>> */
    private function cards(int $page, string $search): array
    {
        $where = "";
        $parameters = [];
        if ($search !== "") {
            $where = "WHERE w.id = :cardId OR w.text LIKE :search";
            $parameters[":cardId"] = ctype_digit($search) ? (int) $search : 0;
            $parameters[":search"] = "%" . $search . "%";
        }
        $statement = $this->pdo->prepare(
            "SELECT w.id, w.text,
                    COUNT(p.white_card_id) AS playCount,
                    COALESCE(SUM(p.is_winner), 0) AS winCount
             FROM white_cards w
             LEFT JOIN stats_round_plays p ON p.white_card_id = w.id
             {$where}
             GROUP BY w.id, w.text
             HAVING COUNT(p.white_card_id) > 0
             ORDER BY playCount DESC, winCount DESC, w.id
             LIMIT :limit OFFSET :offset",
        );
        foreach ($parameters as $key => $value) {
            $statement->bindValue(
                $key,
                $value,
                is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR,
            );
        }
        $statement->bindValue(":limit", self::CARD_PAGE_SIZE, PDO::PARAM_INT);
        $statement->bindValue(
            ":offset",
            ($page - 1) * self::CARD_PAGE_SIZE,
            PDO::PARAM_INT,
        );
        $statement->execute();
        return array_map(
            static fn(array $row): array => [
                "id" => (int) $row["id"],
                "text" => $row["text"],
                "plays" => (int) $row["playCount"],
                "wins" => (int) $row["winCount"],
            ],
            $statement->fetchAll(),
        );
    }

    /** @return array{page:int,pageSize:int,total:int,pages:int} */
    private function pagination(
        string $table,
        int $pageSize,
        int $page,
        bool $withPlays = false,
    ): array {
        $where = $withPlays
            ? "WHERE EXISTS (
                 SELECT 1
                 FROM stats_round_plays p
                 WHERE p.game_id = stats_rounds.game_id
                   AND p.round_number = stats_rounds.round_number
               )"
            : "";
        $total = (int) $this->pdo
            ->query("SELECT COUNT(*) FROM {$table} {$where}")
            ->fetchColumn();
        return [
            "page" => $page,
            "pageSize" => $pageSize,
            "total" => $total,
            "pages" => max(1, (int) ceil($total / $pageSize)),
        ];
    }

    /** @return array{page:int,pageSize:int,total:int,pages:int} */
    private function cardPagination(int $page, string $search): array
    {
        $where = "";
        $parameters = [];
        if ($search !== "") {
            $where = "AND (w.id = :cardId OR w.text LIKE :search)";
            $parameters[":cardId"] = ctype_digit($search) ? (int) $search : 0;
            $parameters[":search"] = "%" . $search . "%";
        }
        $statement = $this->pdo->prepare(
            "SELECT COUNT(DISTINCT w.id)
             FROM white_cards w
             JOIN stats_round_plays p ON p.white_card_id = w.id
             WHERE 1 = 1 {$where}",
        );
        $statement->execute($parameters);
        $total = (int) $statement->fetchColumn();
        return [
            "page" => $page,
            "pageSize" => self::CARD_PAGE_SIZE,
            "total" => $total,
            "pages" => max(1, (int) ceil($total / self::CARD_PAGE_SIZE)),
        ];
    }

    /** @return array{id:int|null,text:string} */
    private function cardPayload(mixed $id, mixed $text): array
    {
        return [
            "id" => $id === null ? null : (int) $id,
            "text" => (string) ($text ?? "Card unavailable"),
        ];
    }
}
