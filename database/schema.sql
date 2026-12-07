CREATE TABLE IF NOT EXISTS card_sets (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(255) NOT NULL,
  description TEXT NOT NULL DEFAULT (''),
  code VARCHAR(20) NOT NULL,
  weight INT NOT NULL DEFAULT 0,
  base_deck BOOLEAN NOT NULL DEFAULT FALSE,
  active BOOLEAN NOT NULL DEFAULT TRUE,
  PRIMARY KEY (id),
  UNIQUE KEY card_sets_name_code (name, code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

ALTER TABLE card_sets MODIFY COLUMN code VARCHAR(20) NOT NULL;

CREATE TABLE IF NOT EXISTS black_cards (
  id INT NOT NULL AUTO_INCREMENT,
  card_set_id INT NOT NULL,
  text TEXT NOT NULL,
  pick INT NOT NULL DEFAULT 1,
  draw INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY black_cards_set_idx (card_set_id),
  CONSTRAINT black_cards_set_fk FOREIGN KEY (card_set_id)
    REFERENCES card_sets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS white_cards (
  id INT NOT NULL AUTO_INCREMENT,
  card_set_id INT NOT NULL,
  text TEXT NOT NULL,
  PRIMARY KEY (id),
  KEY white_cards_set_idx (card_set_id),
  CONSTRAINT white_cards_set_fk FOREIGN KEY (card_set_id)
    REFERENCES card_sets (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS stats_games (
  id CHAR(32) NOT NULL,
  started_at DATETIME(6) NOT NULL,
  host_nickname VARCHAR(30) NOT NULL,
  player_count TINYINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  KEY stats_games_started_idx (started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS stats_game_decks (
  game_id CHAR(32) NOT NULL,
  deck_index TINYINT UNSIGNED NOT NULL,
  card_set_id INT NULL,
  card_set_code VARCHAR(20) NOT NULL,
  card_set_name VARCHAR(255) NOT NULL,
  PRIMARY KEY (game_id, deck_index),
  CONSTRAINT stats_game_decks_game_fk FOREIGN KEY (game_id)
    REFERENCES stats_games (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS stats_rounds (
  game_id CHAR(32) NOT NULL,
  round_number SMALLINT UNSIGNED NOT NULL,
  black_card_id INT NULL,
  black_card_text TEXT NULL,
  PRIMARY KEY (game_id, round_number),
  CONSTRAINT stats_rounds_game_fk FOREIGN KEY (game_id)
    REFERENCES stats_games (id) ON DELETE CASCADE,
  CONSTRAINT stats_rounds_black_card_ck CHECK (
    (black_card_id IS NOT NULL AND black_card_text IS NULL)
    OR (black_card_id IS NULL AND black_card_text IS NOT NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE IF NOT EXISTS stats_round_plays (
  game_id CHAR(32) NOT NULL,
  round_number SMALLINT UNSIGNED NOT NULL,
  play_index TINYINT UNSIGNED NOT NULL,
  white_card_id INT NULL,
  white_card_text TEXT NULL,
  is_winner BOOLEAN NOT NULL DEFAULT FALSE,
  PRIMARY KEY (game_id, round_number, play_index),
  KEY stats_round_plays_card_win_idx (white_card_id, is_winner),
  CONSTRAINT stats_round_plays_round_fk
    FOREIGN KEY (game_id, round_number)
    REFERENCES stats_rounds (game_id, round_number) ON DELETE CASCADE,
  CONSTRAINT stats_round_plays_white_card_ck CHECK (
    (white_card_id IS NOT NULL AND white_card_text IS NULL)
    OR (white_card_id IS NULL AND white_card_text IS NOT NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
