ALTER TABLE profiles
    ADD COLUMN moderation_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved';

ALTER TABLE profile_photos
    ADD COLUMN moderation_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'approved';

ALTER TABLE profiles
    MODIFY moderation_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending';

ALTER TABLE profile_photos
    MODIFY moderation_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending';

CREATE TABLE IF NOT EXISTS admin_moderation_actions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    moderator_id BIGINT UNSIGNED NOT NULL,
    target_user_id BIGINT UNSIGNED NULL,
    report_id BIGINT UNSIGNED NULL,
    profile_id BIGINT UNSIGNED NULL,
    photo_id BIGINT UNSIGNED NULL,
    action_type VARCHAR(40) NOT NULL,
    note VARCHAR(1500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_admin_moderation_created (created_at),
    KEY idx_admin_moderation_target (target_user_id, created_at),
    CONSTRAINT fk_admin_moderation_moderator FOREIGN KEY (moderator_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_admin_moderation_user FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_admin_moderation_report FOREIGN KEY (report_id) REFERENCES abuse_reports(id) ON DELETE SET NULL,
    CONSTRAINT fk_admin_moderation_profile FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE SET NULL,
    CONSTRAINT fk_admin_moderation_photo FOREIGN KEY (photo_id) REFERENCES profile_photos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('004_admin_moderation');
