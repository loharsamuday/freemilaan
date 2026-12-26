CREATE TABLE IF NOT EXISTS saved_profiles (
    user_id BIGINT UNSIGNED NOT NULL,
    profile_user_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, profile_user_id),
    KEY idx_saved_profiles_profile (profile_user_id, created_at),
    CONSTRAINT fk_saved_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_saved_profiles_profile FOREIGN KEY (profile_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS profile_views (
    viewer_id BIGINT UNSIGNED NOT NULL,
    profile_user_id BIGINT UNSIGNED NOT NULL,
    last_viewed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (viewer_id, profile_user_id),
    KEY idx_profile_views_profile (profile_user_id, last_viewed_at),
    KEY idx_profile_views_viewer (viewer_id, last_viewed_at),
    CONSTRAINT fk_profile_views_viewer FOREIGN KEY (viewer_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_profile_views_profile FOREIGN KEY (profile_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO schema_migrations (version) VALUES ('005_saved_profiles_and_views');
