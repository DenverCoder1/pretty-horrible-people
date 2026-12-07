<?php
declare(strict_types=1);

namespace Pyx\Stats;

use PDO;

final class MySqlStatsWriter
{
    public function __construct(private readonly PDO $pdo) {}

    /** @param array<string,mixed> $event */
    public function write(array $event): void
    {
        $type = $event["type"] ?? null;
        $data = $event["data"] ?? null;
        if (
            !is_string($type) ||
            !is_array($data) ||
            ($event["version"] ?? null) !== 1
        ) {
            throw new \UnexpectedValueException(
                "Invalid statistics spool event.",
            );
        }
        match ($type) {
            "gameStarted" => $this->gameStarted($data),
            "roundFinished" => $this->roundFinished($data),
            default => throw new \UnexpectedValueException(
                "Unknown statistics spool event.",
            ),
        };
    }

    /** @param array<string,mixed> $data */
    private function gameStarted(array $data): void
    {
        $id = $this->gameId($data);
        $startedAt = $data["startedAt"] ?? null;
        $host = $data["hostNickname"] ?? null;
        $playerCount = $data["playerCount"] ?? null;
        $decks = $data["decks"] ?? null;
        if (
            (!is_float($startedAt) && !is_int($startedAt)) ||
            !is_string($host) ||
            !is_int($playerCount) ||
            !is_array($decks)
        ) {
            throw new \UnexpectedValueException(
                "Invalid game-start statistics event.",
            );
        }

        $this->pdo->beginTransaction();
        try {
            $game = $this->pdo->prepare(
                "INSERT IGNORE INTO stats_games
                    (id, started_at, host_nickname, player_count)
                 VALUES (?, ?, ?, ?)",
            );
            $game->execute([
                $id,
                $this->timestamp((float) $startedAt),
                $host,
                $playerCount,
            ]);
            $deck = $this->pdo->prepare(
                "INSERT IGNORE INTO stats_game_decks
                    (game_id, deck_index, card_set_id, card_set_code, card_set_name)
                 VALUES (?, ?, ?, ?, ?)",
            );
            foreach ($decks as $entry) {
                if (
                    !is_array($entry) ||
                    !is_int($entry["index"] ?? null) ||
                    !(
                        is_int($entry["cardSetId"] ?? null) ||
                        ($entry["cardSetId"] ?? null) === null
                    ) ||
                    !is_string($entry["code"] ?? null) ||
                    !is_string($entry["name"] ?? null)
                ) {
                    throw new \UnexpectedValueException(
                        "Invalid deck statistics entry.",
                    );
                }
                $deck->execute([
                    $id,
                    $entry["index"],
                    $entry["cardSetId"],
                    $entry["code"],
                    $entry["name"],
                ]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    /** @param array<string,mixed> $data */
    private function roundFinished(array $data): void
    {
        $id = $this->gameId($data);
        $roundNumber = $data["roundNumber"] ?? null;
        $blackCard = $data["blackCard"] ?? null;
        $plays = $data["plays"] ?? null;
        if (
            !is_int($roundNumber) ||
            !is_array($blackCard) ||
            !is_array($plays)
        ) {
            throw new \UnexpectedValueException(
                "Invalid finished-round statistics event.",
            );
        }
        [$blackId, $blackText] = $this->card($blackCard, "black");

        $this->pdo->beginTransaction();
        try {
            $round = $this->pdo->prepare(
                "INSERT IGNORE INTO stats_rounds
                    (game_id, round_number, black_card_id, black_card_text)
                 VALUES (?, ?, ?, ?)",
            );
            $round->execute([$id, $roundNumber, $blackId, $blackText]);
            $play = $this->pdo->prepare(
                "INSERT IGNORE INTO stats_round_plays
                    (game_id, round_number, play_index, white_card_id,
                     white_card_text, is_winner)
                 VALUES (?, ?, ?, ?, ?, ?)",
            );
            foreach ($plays as $entry) {
                if (
                    !is_array($entry) ||
                    !is_int($entry["index"] ?? null) ||
                    !is_bool($entry["isWinner"] ?? null)
                ) {
                    throw new \UnexpectedValueException(
                        "Invalid round-play statistics entry.",
                    );
                }
                [$cardId, $cardText] = $this->card($entry, "white");
                $play->execute([
                    $id,
                    $roundNumber,
                    $entry["index"],
                    $cardId,
                    $cardText,
                    $entry["isWinner"] ? 1 : 0,
                ]);
            }
            $this->pdo->commit();
        } catch (\Throwable $error) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $error;
        }
    }

    /** @param array<string,mixed> $data */
    private function gameId(array $data): string
    {
        $id = $data["gameId"] ?? null;
        if (!is_string($id) || preg_match("/\A[0-9a-f]{32}\z/", $id) !== 1) {
            throw new \UnexpectedValueException("Invalid statistics game ID.");
        }
        return $id;
    }

    /** @param array<string,mixed> $data @return array{int|null,string|null} */
    private function card(array $data, string $color): array
    {
        $id = $data["cardId"] ?? null;
        $text = $data["cardText"] ?? null;
        if (
            (is_int($id) && $text === null) ||
            ($id === null && is_string($text))
        ) {
            return [$id, $text];
        }
        throw new \UnexpectedValueException(
            "Invalid {$color}-card statistics entry.",
        );
    }

    private function timestamp(float $value): string
    {
        $seconds = (int) floor($value);
        $microseconds = (int) round(($value - $seconds) * 1_000_000);
        if ($microseconds >= 1_000_000) {
            $seconds++;
            $microseconds = 0;
        }
        return gmdate("Y-m-d H:i:s", $seconds) .
            "." .
            str_pad((string) $microseconds, 6, "0", STR_PAD_LEFT);
    }
}
