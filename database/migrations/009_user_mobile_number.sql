ALTER TABLE users
    ADD mobile_number VARCHAR(20) NULL AFTER email;

INSERT IGNORE INTO schema_migrations (version) VALUES ('009_user_mobile_number');
