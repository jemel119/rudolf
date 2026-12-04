-- Rudolf | Jeremy Henry-Atohengbe | CSC 6370
-- Run inside your assigned Codd database after schema.sql.

CREATE TABLE IF NOT EXISTS rudolf_appearance (
    user_id INT UNSIGNED PRIMARY KEY,
    transition_mode VARCHAR(12) NOT NULL DEFAULT 'manual',
    palette VARCHAR(12) NOT NULL DEFAULT 'evergreen',
    revision INT UNSIGNED NOT NULL DEFAULT 1,
    CONSTRAINT fk_rudolf_appearance_user
        FOREIGN KEY (user_id) REFERENCES rudolf_users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_achievements (
    user_id INT UNSIGNED NOT NULL,
    achievement_code VARCHAR(30) NOT NULL,
    earned_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, achievement_code),
    CONSTRAINT fk_rudolf_achievement_user
        FOREIGN KEY (user_id) REFERENCES rudolf_users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rudolf_gift_shares (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id INT UNSIGNED NOT NULL,
    recipient_id INT UNSIGNED NOT NULL,
    achievement_code VARCHAR(30) NOT NULL,
    shared_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rudolf_gift_share (
        owner_id,
        recipient_id,
        achievement_code
    ),
    KEY idx_rudolf_gift_recipient (recipient_id, shared_at),
    CONSTRAINT fk_rudolf_share_achievement
        FOREIGN KEY (owner_id, achievement_code)
        REFERENCES rudolf_achievements(user_id, achievement_code),
    CONSTRAINT fk_rudolf_share_recipient
        FOREIGN KEY (recipient_id) REFERENCES rudolf_users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;