<?php
declare(strict_types=1);

namespace Pyx\Stats;

final readonly class StatsRoundFinished
{
    /** @param list<StatsPlay> $plays */
    public function __construct(
        public string $gameId,
        public int $roundNumber,
        public StatsCard $blackCard,
        public array $plays,
    ) {}

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            "gameId" => $this->gameId,
            "roundNumber" => $this->roundNumber,
            "blackCard" => $this->blackCard->toArray(),
            "plays" => array_map(
                static fn(StatsPlay $play): array => $play->toArray(),
                $this->plays,
            ),
        ];
    }
}
