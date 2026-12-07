#!/usr/bin/env php
<?php
declare(strict_types=1);

require dirname(__DIR__) . "/vendor/autoload.php";

use Pyx\Db\Connection;
use Pyx\Stats\MySqlStatsWriter;
use Pyx\Support\Config;

$root = dirname(__DIR__);
$config = Config::load($root, true, true);
$directory = $root . "/storage/stats";
if (!is_dir($directory) && !mkdir($directory, 0770, true)) {
    throw new \RuntimeException("Cannot create the statistics spool.");
}

$running = true;
if (function_exists("pcntl_async_signals")) {
    pcntl_async_signals(true);
    pcntl_signal(SIGTERM, static function () use (&$running): void {
        $running = false;
    });
    pcntl_signal(SIGINT, static function () use (&$running): void {
        $running = false;
    });
}

while ($running) {
    $pending = $directory . "/pending.ndjson";
    if (is_file($pending)) {
        $lock = fopen($directory . "/writer.lock", "c");
        if ($lock === false || !flock($lock, LOCK_EX)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            error_log("Cannot lock the statistics spool.");
            sleep(1);
            continue;
        }
        try {
            $batch =
                $directory .
                "/processing-" .
                getmypid() .
                "-" .
                bin2hex(random_bytes(4)) .
                ".ndjson";
            if (!rename($pending, $batch)) {
                error_log("Cannot claim the statistics spool.");
                sleep(1);
                continue;
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
    $files = glob($directory . "/processing-*.ndjson") ?: [];
    foreach ($files as $file) {
        try {
            $pdo = Connection::open(
                $config->string("DB_HOST"),
                $config->int("DB_PORT", 3306),
                $config->string("DB_NAME", "pyx"),
                $config->string("DB_ADMIN_USER"),
                $config->string("DB_ADMIN_PASSWORD"),
                $config->string("DB_SSL_CA"),
            );
        } catch (\Throwable $error) {
            error_log(
                "Statistics worker cannot connect; events remain queued: " .
                    $error->getMessage(),
            );
            sleep(2);
            continue 2;
        }
        $writer = new MySqlStatsWriter($pdo);
        $contents = file_get_contents($file);
        if ($contents === false) {
            error_log("Cannot read statistics batch " . basename($file));
            continue;
        }
        foreach (preg_split("/\R/", trim($contents)) ?: [] as $index => $line) {
            if ($line === "") {
                continue;
            }
            try {
                $event = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
                if (!is_array($event)) {
                    throw new \UnexpectedValueException(
                        "Statistics event is not an object.",
                    );
                }
                $writer->write($event);
            } catch (\Throwable $error) {
                error_log(
                    sprintf(
                        "Statistics event %d in %s failed and was skipped: %s",
                        $index + 1,
                        basename($file),
                        $error->getMessage(),
                    ),
                );
            }
        }
        if (!unlink($file)) {
            error_log(
                "Cannot remove completed statistics batch " . basename($file),
            );
        }
        $pdo = null;
    }
    sleep(1);
}

