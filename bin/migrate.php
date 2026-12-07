#!/usr/bin/env php
<?php
declare(strict_types=1);

require dirname(__DIR__) . "/vendor/autoload.php";

use Dotenv\Dotenv;
use Pyx\Db\Connection;

$root = dirname(__DIR__);
if (is_file($root . "/.env.local")) {
    Dotenv::createImmutable($root, ".env.local")->load();
}
if (is_file($root . "/.env.admin")) {
    Dotenv::createImmutable($root, ".env.admin")->load();
}
$get = static fn(string $key, string $default = ""): string => (string) ($_ENV[
    $key
] ?? getenv($key) ?:
$default);
$pdo = Connection::open(
    $get("DB_HOST"),
    (int) $get("DB_PORT", "3306"),
    $get("DB_NAME", "pyx"),
    $get("DB_ADMIN_USER"),
    $get("DB_ADMIN_PASSWORD"),
    $get("DB_SSL_CA"),
);
$database = $get("DB_NAME", "pyx");
$hasLegacyColumn = $pdo->prepare(
    "SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'card_sets' AND COLUMN_NAME = 'watermark'",
);
$hasLegacyColumn->execute([$database]);
if ($hasLegacyColumn->fetchColumn() !== false) {
    $pdo->exec("ALTER TABLE card_sets RENAME COLUMN watermark TO code");
}
$hasLegacyIndex = $pdo->prepare(
    "SELECT 1 FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'card_sets' AND INDEX_NAME = 'card_sets_name_watermark'",
);
$hasLegacyIndex->execute([$database]);
if ($hasLegacyIndex->fetchColumn() !== false) {
    $pdo->exec(
        "ALTER TABLE card_sets RENAME INDEX card_sets_name_watermark TO card_sets_name_code",
    );
}
$binaryStatsId = $pdo->prepare(
    "SELECT 1 FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'stats_games'
       AND COLUMN_NAME = 'id' AND DATA_TYPE = 'binary'",
);
$binaryStatsId->execute([$database]);
if ($binaryStatsId->fetchColumn() !== false) {
    $statements = [
        "ALTER TABLE stats_round_plays DROP FOREIGN KEY stats_round_plays_round_fk",
        "ALTER TABLE stats_rounds DROP FOREIGN KEY stats_rounds_game_fk",
        "ALTER TABLE stats_game_decks DROP FOREIGN KEY stats_game_decks_game_fk",
        "ALTER TABLE stats_games ADD COLUMN id_text CHAR(32) NULL",
        "ALTER TABLE stats_game_decks ADD COLUMN game_id_text CHAR(32) NULL",
        "ALTER TABLE stats_rounds ADD COLUMN game_id_text CHAR(32) NULL",
        "ALTER TABLE stats_round_plays ADD COLUMN game_id_text CHAR(32) NULL",
        "UPDATE stats_games SET id_text = LOWER(HEX(id))",
        "UPDATE stats_game_decks SET game_id_text = LOWER(HEX(game_id))",
        "UPDATE stats_rounds SET game_id_text = LOWER(HEX(game_id))",
        "UPDATE stats_round_plays SET game_id_text = LOWER(HEX(game_id))",
        "ALTER TABLE stats_games DROP PRIMARY KEY,
            DROP COLUMN id,
            CHANGE COLUMN id_text id CHAR(32) NOT NULL,
            ADD PRIMARY KEY (id)",
        "ALTER TABLE stats_game_decks DROP PRIMARY KEY,
            DROP COLUMN game_id,
            CHANGE COLUMN game_id_text game_id CHAR(32) NOT NULL,
            ADD PRIMARY KEY (game_id, deck_index),
            ADD CONSTRAINT stats_game_decks_game_fk FOREIGN KEY (game_id)
                REFERENCES stats_games (id) ON DELETE CASCADE",
        "ALTER TABLE stats_rounds DROP PRIMARY KEY,
            DROP COLUMN game_id,
            CHANGE COLUMN game_id_text game_id CHAR(32) NOT NULL,
            ADD PRIMARY KEY (game_id, round_number),
            ADD CONSTRAINT stats_rounds_game_fk FOREIGN KEY (game_id)
                REFERENCES stats_games (id) ON DELETE CASCADE",
        "ALTER TABLE stats_round_plays DROP PRIMARY KEY,
            DROP COLUMN game_id,
            CHANGE COLUMN game_id_text game_id CHAR(32) NOT NULL,
            ADD PRIMARY KEY (game_id, round_number, play_index),
            ADD CONSTRAINT stats_round_plays_round_fk
                FOREIGN KEY (game_id, round_number)
                REFERENCES stats_rounds (game_id, round_number) ON DELETE CASCADE",
    ];
    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }
}
$schema = file_get_contents($root . "/database/schema.sql");
if ($schema === false) {
    throw new RuntimeException("Cannot read database/schema.sql");
}
foreach (array_filter(array_map("trim", explode(";", $schema))) as $statement) {
    $pdo->exec($statement);
}
echo "Database schema is up to date.\n";

