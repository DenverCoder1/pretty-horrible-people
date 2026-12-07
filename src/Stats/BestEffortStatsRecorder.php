<?php
declare(strict_types=1);

namespace Pyx\Stats;

final class BestEffortStatsRecorder implements StatsRecorder
{
    public function __construct(private readonly StatsRecorder $recorder) {}

    public function gameStarted(StatsGameStarted $event): void
    {
        $this->record("game", fn() => $this->recorder->gameStarted($event));
    }

    public function roundFinished(StatsRoundFinished $event): void
    {
        $this->record("round", fn() => $this->recorder->roundFinished($event));
    }

    private function record(string $kind, callable $operation): void
    {
        try {
            $operation();
        } catch (\Throwable $error) {
            error_log(
                sprintf(
                    "Statistics %s event failed and was skipped: %s",
                    $kind,
                    $error->getMessage(),
                ),
            );
        }
    }
}
