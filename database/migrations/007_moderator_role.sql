ALTER TABLE users
    MODIFY role ENUM('user','moderator','admin') NOT NULL DEFAULT 'user';

ALTER TABLE admin_moderation_actions
    DROP FOREIGN KEY fk_admin_moderation_moderator,
    MODIFY moderator_id BIGINT UNSIGNED NULL,
    ADD CONSTRAINT fk_admin_moderation_moderator_set_null
        FOREIGN KEY (moderator_id) REFERENCES users(id) ON DELETE SET NULL;

INSERT IGNORE INTO schema_migrations (version) VALUES ('007_moderator_role');
