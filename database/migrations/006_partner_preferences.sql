ALTER TABLE profiles
    ADD COLUMN height_cm SMALLINT UNSIGNED NULL AFTER birth_date,
    ADD COLUMN marital_status ENUM('never_married','divorced','widowed','annulled') NULL AFTER height_cm;

CREATE TABLE IF NOT EXISTS partner_preferences (
    user_id BIGINT UNSIGNED NOT NULL,
    gender ENUM('any','woman','man','nonbinary') NOT NULL DEFAULT 'any',
    min_age TINYINT UNSIGNED NULL,
    max_age TINYINT UNSIGNED NULL,
    min_height_cm SMALLINT UNSIGNED NULL,
    max_height_cm SMALLINT UNSIGNED NULL,
    country VARCHAR(100) NULL,
    education VARCHAR(120) NULL,
    occupation VARCHAR(120) NULL,
    marital_status ENUM('any','never_married','divorced','widowed','annulled') NOT NULL DEFAULT 'any',
    religion VARCHAR(100) NULL,
    community VARCHAR(100) NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_partner_preferences_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('006_partner_preferences');
