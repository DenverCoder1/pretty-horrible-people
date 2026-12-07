<?php
declare(strict_types=1);

namespace Pyx\Stats;

interface StatsRecorder
{
    public function gameStarted(StatsGameStarted $event): void;

    public function roundFinished(StatsRoundFinished $event): void;
}
