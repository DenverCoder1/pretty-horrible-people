<?php
declare(strict_types=1);

namespace Pyx\Stats;

final class FileStatsRecorder implements StatsRecorder
{
    public function __construct(
        private readonly string $directory,
        private readonly int $maxBytes = 10_485_760,
    ) {}

    public function gameStarted(StatsGameStarted $event): void
    {
        $this->append("gameStarted", $event->toArray());
    }

    public function roundFinished(StatsRoundFinished $event): void
    {
        $this->append("roundFinished", $event->toArray());
    }

    /** @param array<string,mixed> $data */
    private function append(string $type, array $data): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0770, true)) {
            throw new \RuntimeException("Cannot create the statistics spool.");
        }
        $lock = fopen($this->directory . "/writer.lock", "c");
        if ($lock === false || !flock($lock, LOCK_EX)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new \RuntimeException("Cannot lock the statistics spool.");
        }
        try {
            $path = $this->directory . "/pending.ndjson";
            clearstatcache(true, $path);
            $size = is_file($path) ? filesize($path) : 0;
            if ($size === false || $size >= $this->maxBytes) {
                throw new \RuntimeException("The statistics spool is full.");
            }
            $line = json_encode(
                ["version" => 1, "type" => $type, "data" => $data],
                JSON_UNESCAPED_SLASHES |
                    JSON_UNESCAPED_UNICODE |
                    JSON_THROW_ON_ERROR,
            );
            $written = file_put_contents($path, $line . "\n", FILE_APPEND);
            if ($written === false) {
                throw new \RuntimeException(
                    "Cannot append to the statistics spool.",
                );
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
