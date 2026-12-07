<?php
declare(strict_types=1);

namespace Pyx\Stats;

final readonly class StatsGameStarted
{
    /** @param list<StatsDeck> $decks */
    public function __construct(
        public string $gameId,
        public float $startedAt,
        public string $hostNickname,
        public int $playerCount,
        public array $decks,
    ) {}

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            "gameId" => $this->gameId,
            "startedAt" => $this->startedAt,
            "hostNickname" => $this->hostNickname,
            "playerCount" => $this->playerCount,
            "decks" => array_map(
                static fn(StatsDeck $deck): array => $deck->toArray(),
                $this->decks,
            ),
        ];
    }
}
