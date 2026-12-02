-- Rudolf: Jeremy Henry-Atohengbe; CSC 6370
-- Execute inside your course-assigned database.
-- No CREATE DATABASE or USE statement is included.

CREATE TABLE IF NOT EXISTS rudolf_users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(30) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rudolf_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_profiles (
    user_id INT UNSIGNED PRIMARY KEY,
    display_name VARCHAR(60) NOT NULL,
    bio VARCHAR(250) NOT NULL DEFAULT '',
    CONSTRAINT fk_rudolf_profile_user
        FOREIGN KEY (user_id) REFERENCES rudolf_users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_preferences (
    user_id INT UNSIGNED PRIMARY KEY,
    theme VARCHAR(10) NOT NULL DEFAULT 'day',
    scene VARCHAR(20) NOT NULL DEFAULT 'forest',
    board_size TINYINT UNSIGNED NOT NULL DEFAULT 4,
    music_enabled TINYINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rudolf_preferences_user
        FOREIGN KEY (user_id) REFERENCES rudolf_users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_puzzles (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    board_size TINYINT UNSIGNED NOT NULL,
    scene VARCHAR(20) NOT NULL,
    difficulty VARCHAR(10) NOT NULL,
    difficulty_rating INT UNSIGNED NOT NULL,
    starting_board MEDIUMTEXT NOT NULL,
    solution_path MEDIUMTEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_rudolf_puzzle_group (
        board_size,
        scene,
        difficulty
    )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_matches (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    puzzle_id BIGINT UNSIGNED NOT NULL,
    creator_id INT UNSIGNED NOT NULL,
    competition VARCHAR(10) NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'waiting',
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at DATETIME(3) NULL,
    finished_at DATETIME(3) NULL,
    KEY idx_rudolf_matchmaking (
        status,
        competition,
        puzzle_id,
        created_at
    ),
    CONSTRAINT fk_rudolf_match_puzzle
        FOREIGN KEY (puzzle_id) REFERENCES rudolf_puzzles(id),
    CONSTRAINT fk_rudolf_match_creator
        FOREIGN KEY (creator_id) REFERENCES rudolf_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_match_players (
    match_id BIGINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    joined_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (match_id, user_id),
    KEY idx_rudolf_player_matches (user_id, match_id),
    CONSTRAINT fk_rudolf_player_match
        FOREIGN KEY (match_id) REFERENCES rudolf_matches(id),
    CONSTRAINT fk_rudolf_player_user
        FOREIGN KEY (user_id) REFERENCES rudolf_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_game_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    puzzle_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'playing',
    board_state MEDIUMTEXT NOT NULL,
    move_history MEDIUMTEXT NOT NULL,
    moves INT UNSIGNED NOT NULL DEFAULT 0,
    assisted TINYINT UNSIGNED NOT NULL DEFAULT 0,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    started_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    finished_at DATETIME(3) NULL,
    elapsed_ms BIGINT UNSIGNED NULL,
    UNIQUE KEY uq_rudolf_match_session (match_id, user_id),
    KEY idx_rudolf_session_history (user_id, started_at),
    CONSTRAINT fk_rudolf_session_user
        FOREIGN KEY (user_id) REFERENCES rudolf_users(id),
    CONSTRAINT fk_rudolf_session_puzzle
        FOREIGN KEY (puzzle_id) REFERENCES rudolf_puzzles(id),
    CONSTRAINT fk_rudolf_session_match
        FOREIGN KEY (match_id) REFERENCES rudolf_matches(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_results (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id BIGINT UNSIGNED NOT NULL,
    match_id BIGINT UNSIGNED NULL,
    user_id INT UNSIGNED NOT NULL,
    board_size TINYINT UNSIGNED NOT NULL,
    scene VARCHAR(20) NOT NULL,
    difficulty VARCHAR(10) NOT NULL,
    competition VARCHAR(10) NOT NULL,
    assisted TINYINT UNSIGNED NOT NULL,
    moves INT UNSIGNED NOT NULL,
    elapsed_ms BIGINT UNSIGNED NOT NULL,
    completed_at DATETIME(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
    UNIQUE KEY uq_rudolf_result_session (session_id),
    UNIQUE KEY uq_rudolf_result_match_player (match_id, user_id),
    KEY idx_rudolf_speed_ranking (
        board_size,
        difficulty,
        competition,
        assisted,
        elapsed_ms,
        moves,
        id
    ),
    KEY idx_rudolf_moves_ranking (
        board_size,
        difficulty,
        competition,
        assisted,
        moves,
        elapsed_ms,
        id
    ),
    KEY idx_rudolf_user_results (user_id, completed_at),
    CONSTRAINT fk_rudolf_result_session
        FOREIGN KEY (session_id) REFERENCES rudolf_game_sessions(id),
    CONSTRAINT fk_rudolf_result_match
        FOREIGN KEY (match_id) REFERENCES rudolf_matches(id),
    CONSTRAINT fk_rudolf_result_user
        FOREIGN KEY (user_id) REFERENCES rudolf_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_analytics (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    session_id BIGINT UNSIGNED NULL,
    event_name VARCHAR(40) NOT NULL,
    event_data TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_rudolf_analytics_user (user_id, created_at),
    KEY idx_rudolf_analytics_event (event_name, created_at),
    CONSTRAINT fk_rudolf_analytics_user
        FOREIGN KEY (user_id) REFERENCES rudolf_users(id),
    CONSTRAINT fk_rudolf_analytics_session
        FOREIGN KEY (session_id) REFERENCES rudolf_game_sessions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_login_attempts (
    attempt_key CHAR(64) PRIMARY KEY,
    failures INT UNSIGNED NOT NULL DEFAULT 0,
    window_started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_rudolf_login_window (window_started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;