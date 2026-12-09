-- Rudolf | Jeremy Henry-Atohengbe | CSC 6370

CREATE TABLE IF NOT EXISTS rudolf_friendships (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_low INT UNSIGNED NOT NULL,
    user_high INT UNSIGNED NOT NULL,
    requester_id INT UNSIGNED NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    accepted_at DATETIME NULL,
    UNIQUE KEY uq_rudolf_friend_pair (user_low, user_high),
    KEY idx_rudolf_friend_high (user_high, status),
    CONSTRAINT fk_rudolf_friend_low
        FOREIGN KEY (user_low) REFERENCES rudolf_users(id),
    CONSTRAINT fk_rudolf_friend_high
        FOREIGN KEY (user_high) REFERENCES rudolf_users(id),
    CONSTRAINT fk_rudolf_friend_requester
        FOREIGN KEY (requester_id) REFERENCES rudolf_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_shared_challenges (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id INT UNSIGNED NOT NULL,
    recipient_id INT UNSIGNED NOT NULL,
    puzzle_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(12) NOT NULL DEFAULT 'invited',
    board_state MEDIUMTEXT NOT NULL,
    move_history MEDIUMTEXT NOT NULL,
    moves INT UNSIGNED NOT NULL DEFAULT 0,
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at DATETIME(3) NULL,
    finished_at DATETIME(3) NULL,
    elapsed_ms BIGINT UNSIGNED NULL,
    KEY idx_rudolf_challenge_owner (owner_id, id),
    KEY idx_rudolf_challenge_recipient (recipient_id, id),
    CONSTRAINT fk_rudolf_challenge_owner
        FOREIGN KEY (owner_id) REFERENCES rudolf_users(id),
    CONSTRAINT fk_rudolf_challenge_recipient
        FOREIGN KEY (recipient_id) REFERENCES rudolf_users(id),
    CONSTRAINT fk_rudolf_challenge_puzzle
        FOREIGN KEY (puzzle_id) REFERENCES rudolf_puzzles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;