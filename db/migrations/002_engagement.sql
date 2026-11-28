-- Apply once to an existing database before using reminders or questions.
CREATE TABLE IF NOT EXISTS app_settings (
    name VARCHAR(64) PRIMARY KEY,
    value VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS wishlist_reminders (
    pair_id INT PRIMARY KEY,
    last_sent_at DATETIME NOT NULL,
    FOREIGN KEY (pair_id) REFERENCES secret_santa_pairs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS anonymous_questions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    pair_id INT NOT NULL,
    question TEXT NOT NULL,
    answer TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    answered_at DATETIME NULL,
    FOREIGN KEY (pair_id) REFERENCES secret_santa_pairs(id) ON DELETE CASCADE,
    INDEX idx_question_pair (pair_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
