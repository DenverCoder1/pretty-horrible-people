<?php
declare(strict_types=1);

namespace Pyx\Stats;

final class NullStatsRecorder implements StatsRecorder
{
    public function gameStarted(StatsGameStarted $event): void
    {
        // Statistics are optional for domain-only consumers.
    }

    public function roundFinished(StatsRoundFinished $event): void
    {
        // Statistics are optional for domain-only consumers.
    }
}
