<?php
declare(strict_types=1);

use Pyx\Db\Connection;
use Pyx\Server\ClientIp;
use Pyx\Stats\StatsRepository;
use Pyx\Support\Config;
use Pyx\Support\ErrorCode;
use Pyx\Support\Http;
use Pyx\Support\AdminToken;

require dirname(__DIR__, 2) . "/vendor/autoload.php";

try {
    $config = Config::load(dirname(__DIR__, 2), true, true);
    Http::checkOrigin($config);
    if ($_SERVER["REQUEST_METHOD"] !== "GET") {
        header("Allow: GET");
        Http::json(
            ["ok" => false, "error" => ErrorCode::BadRequest->value],
            405,
        );
    }
    $token = (string) ($_SERVER["HTTP_X_PYX_ADMIN_TOKEN"] ?? "");
    $ip = ClientIp::fromHeaders(
        (string) ($_SERVER["REMOTE_ADDR"] ?? ""),
        (string) ($_SERVER["HTTP_X_FORWARDED_FOR"] ?? ""),
        $config->list("TRUSTED_PROXIES", "127.0.0.1,::1"),
    );
    if (
        $token === "" ||
        !AdminToken::verify($token, $config->string("APP_SECRET")) ||
        ($config->bool("RESTRICT_ADMIN_IPS", true) &&
            !in_array($ip, $config->list("ADMIN_IPS"), true))
    ) {
        Http::json(
            ["ok" => false, "error" => ErrorCode::AccessDenied->value],
            403,
        );
    }
    $page = static fn(string $key): int => max(
        1,
        min(10_000, (int) ($_GET[$key] ?? 1)),
    );
    $search = mb_substr(trim((string) ($_GET["cardSearch"] ?? "")), 0, 200);
    $pdo = Connection::open(
        $config->string("DB_HOST"),
        $config->int("DB_PORT", 3306),
        $config->string("DB_NAME", "pyx"),
        $config->string("DB_ADMIN_USER"),
        $config->string("DB_ADMIN_PASSWORD"),
        $config->string("DB_SSL_CA"),
    );
    $data = new StatsRepository($pdo)->dashboard(
        $page("gamesPage"),
        $page("roundsPage"),
        $page("cardsPage"),
        $search,
    );
    Http::json(["ok" => true, ...$data]);
} catch (\Throwable $error) {
    error_log("Statistics dashboard failed: " . $error->getMessage());
    Http::json(["ok" => false, "error" => ErrorCode::ServerError->value], 503);
}
