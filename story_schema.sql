-- Rudolf | Jeremy Henry-Atohengbe | CSC 6370
-- Execute inside your assigned Codd database.

CREATE TABLE IF NOT EXISTS rudolf_story_progress (
    user_id INT UNSIGNED PRIMARY KEY,
    chapter TINYINT UNSIGNED NOT NULL DEFAULT 0,
    first_branch VARCHAR(20) NULL,
    second_branch VARCHAR(20) NULL,
    active_session_id BIGINT UNSIGNED NULL,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rudolf_story_user
        FOREIGN KEY (user_id) REFERENCES rudolf_users(id),
    CONSTRAINT fk_rudolf_story_active_session
        FOREIGN KEY (active_session_id)
        REFERENCES rudolf_game_sessions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_story_runs (
    session_id BIGINT UNSIGNED PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    chapter TINYINT UNSIGNED NOT NULL,
    branch_code VARCHAR(20) NOT NULL,
    UNIQUE KEY uq_rudolf_story_chapter (user_id, chapter),
    CONSTRAINT fk_rudolf_story_run_session
        FOREIGN KEY (session_id) REFERENCES rudolf_game_sessions(id),
    CONSTRAINT fk_rudolf_story_run_user
        FOREIGN KEY (user_id) REFERENCES rudolf_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_magic_spends (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    session_id BIGINT UNSIGNED NOT NULL,
    request_id CHAR(32) NOT NULL,
    power VARCHAR(12) NOT NULL,
    cost TINYINT UNSIGNED NOT NULL,
    session_revision INT UNSIGNED NOT NULL,
    effect_data TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rudolf_magic_request (user_id, request_id),
    KEY idx_rudolf_magic_balance (user_id),
    KEY idx_rudolf_magic_session (session_id, id),
    CONSTRAINT fk_rudolf_magic_user
        FOREIGN KEY (user_id) REFERENCES rudolf_users(id),
    CONSTRAINT fk_rudolf_magic_session
        FOREIGN KEY (session_id) REFERENCES rudolf_game_sessions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;