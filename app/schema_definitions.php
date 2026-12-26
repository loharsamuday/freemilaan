<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli' && isset($_SERVER['SCRIPT_FILENAME']) && realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    http_response_code(403);
    exit('Forbidden');
}

const APP_SCHEMA_VERSION = '1.1.0';

function app_schema_migration_versions(): array
{
    return [
        '001_initial_schema',
        '002_profile_photos',
        '003_password_recovery',
        '004_admin_moderation',
        '005_saved_profiles_and_views',
        '006_partner_preferences',
        '007_moderator_role',
        '008_expanded_profile_details',
        '009_user_mobile_number',
        '010_auto_schema_manager',
        '011_deployment_logs',
    ];
}

function app_default_settings(): array
{
    return [
        'schema_version' => ['value' => APP_SCHEMA_VERSION, 'type' => 'string'],
        'app_name' => ['value' => defined('APP_NAME') ? APP_NAME : 'FreeMilaan', 'type' => 'string'],
        'auto_schema_sync' => ['value' => '1', 'type' => 'boolean'],
        'auto_approve_new_users' => ['value' => '0', 'type' => 'boolean'],
        'auto_approve_photos' => ['value' => '0', 'type' => 'boolean'],
        'initialized_at' => ['value' => gmdate('Y-m-d H:i:s'), 'type' => 'datetime'],
    ];
}

function app_expected_schema(): array
{
    return [
        'users' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'full_name' => 'VARCHAR(100) NOT NULL',
                'email' => 'VARCHAR(190) NOT NULL',
                'mobile_number' => 'VARCHAR(20) NULL',
                'password_hash' => 'VARCHAR(255) NOT NULL',
                'role' => "ENUM('user','moderator','admin') NOT NULL DEFAULT 'user'",
                'status' => "ENUM('active','suspended','deactivated') NOT NULL DEFAULT 'active'",
                'session_version' => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
                'updated_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'uq_users_email' => 'UNIQUE KEY uq_users_email (email)',
                'idx_users_status_created' => 'KEY idx_users_status_created (status, created_at)',
            ],
            'foreign_keys' => [],
        ],
        'profiles' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'user_id' => 'BIGINT UNSIGNED NOT NULL',
                'gender' => "ENUM('woman','man','nonbinary') NOT NULL",
                'birth_date' => 'DATE NOT NULL',
                'height_cm' => 'SMALLINT UNSIGNED NULL',
                'marital_status' => "ENUM('never_married','divorced','widowed','annulled') NULL",
                'city' => 'VARCHAR(100) NULL',
                'country' => 'VARCHAR(100) NULL',
                'education' => 'VARCHAR(120) NULL',
                'occupation' => 'VARCHAR(120) NULL',
                'religion' => 'VARCHAR(100) NULL',
                'community' => 'VARCHAR(100) NULL',
                'family_type' => "ENUM('nuclear','joint','extended','other') NULL",
                'family_values' => 'VARCHAR(120) NULL',
                'siblings_count' => 'TINYINT UNSIGNED NULL',
                'languages' => 'VARCHAR(255) NULL',
                'diet' => "ENUM('vegetarian','non_vegetarian','vegan','other') NULL",
                'smoking' => "ENUM('never','occasionally','regularly') NULL",
                'drinking' => "ENUM('never','occasionally','regularly') NULL",
                'partner_expectations' => 'TEXT NULL',
                'interests' => 'TEXT NULL',
                'about_me' => 'TEXT NULL',
                'visibility' => "ENUM('visible','hidden') NOT NULL DEFAULT 'visible'",
                'moderation_status' => "ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending'",
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
                'updated_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'uq_profiles_user' => 'UNIQUE KEY uq_profiles_user (user_id)',
                'idx_profiles_location' => 'KEY idx_profiles_location (country, city)',
                'idx_profiles_gender' => 'KEY idx_profiles_gender (gender)',
            ],
            'foreign_keys' => [
                'fk_profiles_user' => 'CONSTRAINT fk_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE',
            ],
        ],
        'profile_photos' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'user_id' => 'BIGINT UNSIGNED NOT NULL',
                'file_name' => 'VARCHAR(80) NOT NULL',
                'mime_type' => 'VARCHAR(30) NOT NULL',
                'file_size' => 'INT UNSIGNED NOT NULL',
                'moderation_status' => "ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending'",
                'is_primary' => 'TINYINT(1) NOT NULL DEFAULT 0',
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'uq_profile_photos_file' => 'UNIQUE KEY uq_profile_photos_file (file_name)',
                'idx_profile_photos_user_primary' => 'KEY idx_profile_photos_user_primary (user_id, is_primary, id)',
            ],
            'foreign_keys' => [
                'fk_profile_photos_user' => 'CONSTRAINT fk_profile_photos_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE',
            ],
        ],
        'interests' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'sender_id' => 'BIGINT UNSIGNED NOT NULL',
                'recipient_id' => 'BIGINT UNSIGNED NOT NULL',
                'status' => "ENUM('pending','accepted','rejected','withdrawn') NOT NULL DEFAULT 'pending'",
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
                'updated_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'uq_interest_pair' => 'UNIQUE KEY uq_interest_pair (sender_id, recipient_id)',
                'idx_interests_recipient_status' => 'KEY idx_interests_recipient_status (recipient_id, status)',
            ],
            'foreign_keys' => [
                'fk_interests_sender' => 'CONSTRAINT fk_interests_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE',
                'fk_interests_recipient' => 'CONSTRAINT fk_interests_recipient FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE CASCADE',
            ],
        ],
        'connections' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'user_one_id' => 'BIGINT UNSIGNED NOT NULL',
                'user_two_id' => 'BIGINT UNSIGNED NOT NULL',
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'uq_connection_pair' => 'UNIQUE KEY uq_connection_pair (user_one_id, user_two_id)',
            ],
            'foreign_keys' => [
                'fk_connections_one' => 'CONSTRAINT fk_connections_one FOREIGN KEY (user_one_id) REFERENCES users(id) ON DELETE CASCADE',
                'fk_connections_two' => 'CONSTRAINT fk_connections_two FOREIGN KEY (user_two_id) REFERENCES users(id) ON DELETE CASCADE',
            ],
        ],
        'messages' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'sender_id' => 'BIGINT UNSIGNED NOT NULL',
                'recipient_id' => 'BIGINT UNSIGNED NOT NULL',
                'body' => 'TEXT NOT NULL',
                'read_at' => 'DATETIME NULL',
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'idx_messages_inbox' => 'KEY idx_messages_inbox (recipient_id, read_at, created_at)',
                'idx_messages_pair' => 'KEY idx_messages_pair (sender_id, recipient_id, created_at)',
            ],
            'foreign_keys' => [
                'fk_messages_sender' => 'CONSTRAINT fk_messages_sender FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE',
                'fk_messages_recipient' => 'CONSTRAINT fk_messages_recipient FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE CASCADE',
            ],
        ],
        'blocked_users' => [
            'columns' => [
                'blocker_id' => 'BIGINT UNSIGNED NOT NULL',
                'blocked_id' => 'BIGINT UNSIGNED NOT NULL',
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (blocker_id, blocked_id)',
            'indexes' => [],
            'foreign_keys' => [
                'fk_blocks_blocker' => 'CONSTRAINT fk_blocks_blocker FOREIGN KEY (blocker_id) REFERENCES users(id) ON DELETE CASCADE',
                'fk_blocks_blocked' => 'CONSTRAINT fk_blocks_blocked FOREIGN KEY (blocked_id) REFERENCES users(id) ON DELETE CASCADE',
            ],
        ],
        'abuse_reports' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'reporter_id' => 'BIGINT UNSIGNED NOT NULL',
                'reported_id' => 'BIGINT UNSIGNED NOT NULL',
                'reason' => 'VARCHAR(1000) NOT NULL',
                'status' => "ENUM('open','reviewing','resolved','dismissed') NOT NULL DEFAULT 'open'",
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'idx_reports_status_created' => 'KEY idx_reports_status_created (status, created_at)',
            ],
            'foreign_keys' => [
                'fk_reports_reporter' => 'CONSTRAINT fk_reports_reporter FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE',
                'fk_reports_reported' => 'CONSTRAINT fk_reports_reported FOREIGN KEY (reported_id) REFERENCES users(id) ON DELETE CASCADE',
            ],
        ],
        'login_attempts' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'email' => 'VARCHAR(190) NOT NULL',
                'ip_address' => 'VARCHAR(45) NOT NULL',
                'attempted_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'idx_login_attempts_email_time' => 'KEY idx_login_attempts_email_time (email, attempted_at)',
            ],
            'foreign_keys' => [],
        ],
        'password_reset_tokens' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'user_id' => 'BIGINT UNSIGNED NOT NULL',
                'token_hash' => 'CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL',
                'expires_at' => 'DATETIME NOT NULL',
                'used_at' => 'DATETIME NULL',
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'uq_password_reset_token_hash' => 'UNIQUE KEY uq_password_reset_token_hash (token_hash)',
                'idx_password_reset_user_created' => 'KEY idx_password_reset_user_created (user_id, created_at)',
                'idx_password_reset_expiry' => 'KEY idx_password_reset_expiry (expires_at)',
            ],
            'foreign_keys' => [
                'fk_password_reset_user' => 'CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE',
            ],
        ],
        'admin_moderation_actions' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'moderator_id' => 'BIGINT UNSIGNED NULL',
                'target_user_id' => 'BIGINT UNSIGNED NULL',
                'report_id' => 'BIGINT UNSIGNED NULL',
                'profile_id' => 'BIGINT UNSIGNED NULL',
                'photo_id' => 'BIGINT UNSIGNED NULL',
                'action_type' => 'VARCHAR(40) NOT NULL',
                'note' => 'VARCHAR(1500) NULL',
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'idx_admin_moderation_created' => 'KEY idx_admin_moderation_created (created_at)',
                'idx_admin_moderation_target' => 'KEY idx_admin_moderation_target (target_user_id, created_at)',
            ],
            'foreign_keys' => [
                'fk_admin_moderation_moderator_set_null' => 'CONSTRAINT fk_admin_moderation_moderator_set_null FOREIGN KEY (moderator_id) REFERENCES users(id) ON DELETE SET NULL',
                'fk_admin_moderation_user' => 'CONSTRAINT fk_admin_moderation_user FOREIGN KEY (target_user_id) REFERENCES users(id) ON DELETE SET NULL',
                'fk_admin_moderation_report' => 'CONSTRAINT fk_admin_moderation_report FOREIGN KEY (report_id) REFERENCES abuse_reports(id) ON DELETE SET NULL',
                'fk_admin_moderation_profile' => 'CONSTRAINT fk_admin_moderation_profile FOREIGN KEY (profile_id) REFERENCES profiles(id) ON DELETE SET NULL',
                'fk_admin_moderation_photo' => 'CONSTRAINT fk_admin_moderation_photo FOREIGN KEY (photo_id) REFERENCES profile_photos(id) ON DELETE SET NULL',
            ],
        ],
        'saved_profiles' => [
            'columns' => [
                'user_id' => 'BIGINT UNSIGNED NOT NULL',
                'profile_user_id' => 'BIGINT UNSIGNED NOT NULL',
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (user_id, profile_user_id)',
            'indexes' => [
                'idx_saved_profiles_profile' => 'KEY idx_saved_profiles_profile (profile_user_id, created_at)',
            ],
            'foreign_keys' => [
                'fk_saved_profiles_user' => 'CONSTRAINT fk_saved_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE',
                'fk_saved_profiles_profile' => 'CONSTRAINT fk_saved_profiles_profile FOREIGN KEY (profile_user_id) REFERENCES users(id) ON DELETE CASCADE',
            ],
        ],
        'profile_views' => [
            'columns' => [
                'viewer_id' => 'BIGINT UNSIGNED NOT NULL',
                'profile_user_id' => 'BIGINT UNSIGNED NOT NULL',
                'last_viewed_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (viewer_id, profile_user_id)',
            'indexes' => [
                'idx_profile_views_profile' => 'KEY idx_profile_views_profile (profile_user_id, last_viewed_at)',
                'idx_profile_views_viewer' => 'KEY idx_profile_views_viewer (viewer_id, last_viewed_at)',
            ],
            'foreign_keys' => [
                'fk_profile_views_viewer' => 'CONSTRAINT fk_profile_views_viewer FOREIGN KEY (viewer_id) REFERENCES users(id) ON DELETE CASCADE',
                'fk_profile_views_profile' => 'CONSTRAINT fk_profile_views_profile FOREIGN KEY (profile_user_id) REFERENCES users(id) ON DELETE CASCADE',
            ],
        ],
        'partner_preferences' => [
            'columns' => [
                'user_id' => 'BIGINT UNSIGNED NOT NULL',
                'gender' => "ENUM('any','woman','man','nonbinary') NOT NULL DEFAULT 'any'",
                'min_age' => 'TINYINT UNSIGNED NULL',
                'max_age' => 'TINYINT UNSIGNED NULL',
                'min_height_cm' => 'SMALLINT UNSIGNED NULL',
                'max_height_cm' => 'SMALLINT UNSIGNED NULL',
                'country' => 'VARCHAR(100) NULL',
                'education' => 'VARCHAR(120) NULL',
                'occupation' => 'VARCHAR(120) NULL',
                'marital_status' => "ENUM('any','never_married','divorced','widowed','annulled') NOT NULL DEFAULT 'any'",
                'religion' => 'VARCHAR(100) NULL',
                'community' => 'VARCHAR(100) NULL',
                'updated_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (user_id)',
            'indexes' => [],
            'foreign_keys' => [
                'fk_partner_preferences_user' => 'CONSTRAINT fk_partner_preferences_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE',
            ],
        ],
        'schema_migrations' => [
            'columns' => [
                'version' => 'VARCHAR(50) NOT NULL',
                'applied_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (version)',
            'indexes' => [],
            'foreign_keys' => [],
        ],
        'app_settings' => [
            'columns' => [
                'setting_key' => 'VARCHAR(80) NOT NULL',
                'setting_value' => 'TEXT NULL',
                'value_type' => "VARCHAR(20) NOT NULL DEFAULT 'string'",
                'updated_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (setting_key)',
            'indexes' => [],
            'foreign_keys' => [],
        ],
        'database_migrations' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'migration_key' => 'VARCHAR(120) NOT NULL',
                'batch' => 'INT UNSIGNED NOT NULL DEFAULT 1',
                'source_type' => "ENUM('auto_init','sync','scheme_upload','sql_import','rollback','restore','data_transfer') NOT NULL",
                'source_name' => 'VARCHAR(255) NULL',
                'status' => "ENUM('applied','failed','rolled_back') NOT NULL DEFAULT 'applied'",
                'summary' => 'VARCHAR(500) NOT NULL',
                'executed_sql' => 'LONGTEXT NULL',
                'rollback_sql' => 'LONGTEXT NULL',
                'tables_affected' => 'TEXT NULL',
                'tables_created' => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'columns_added' => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'backup_file' => 'VARCHAR(255) NULL',
                'executed_by' => 'BIGINT UNSIGNED NULL',
                'error_message' => 'TEXT NULL',
                'duration_ms' => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'uq_db_migrations_key' => 'UNIQUE KEY uq_db_migrations_key (migration_key)',
                'idx_db_migrations_created' => 'KEY idx_db_migrations_created (created_at)',
                'idx_db_migrations_batch' => 'KEY idx_db_migrations_batch (batch, id)',
            ],
            'foreign_keys' => [
                'fk_db_migrations_user' => 'CONSTRAINT fk_db_migrations_user FOREIGN KEY (executed_by) REFERENCES users(id) ON DELETE SET NULL',
            ],
        ],
        'dynamic_schemes' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'scheme_name' => 'VARCHAR(120) NOT NULL',
                'table_name' => 'VARCHAR(64) NOT NULL',
                'source_file' => 'VARCHAR(255) NULL',
                'source_format' => 'VARCHAR(20) NOT NULL',
                'columns_json' => 'LONGTEXT NOT NULL',
                'created_by' => 'BIGINT UNSIGNED NULL',
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
                'updated_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'uq_dynamic_schemes_table' => 'UNIQUE KEY uq_dynamic_schemes_table (table_name)',
            ],
            'foreign_keys' => [
                'fk_dynamic_schemes_user' => 'CONSTRAINT fk_dynamic_schemes_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL',
            ],
        ],
        'deployment_logs' => [
            'columns' => [
                'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT',
                'deploy_key' => 'VARCHAR(80) NOT NULL',
                'method' => "ENUM('manual_ftp','git_push','rollback','backup','verify') NOT NULL",
                'branch' => 'VARCHAR(80) NULL',
                'commit_sha' => 'VARCHAR(64) NULL',
                'previous_commit_sha' => 'VARCHAR(64) NULL',
                'status' => "ENUM('success','failed','partial','cancelled') NOT NULL",
                'summary' => 'VARCHAR(500) NOT NULL',
                'files_added' => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'files_modified' => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'files_deleted' => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'files_uploaded' => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'backup_file' => 'VARCHAR(255) NULL',
                'details_json' => 'LONGTEXT NULL',
                'error_message' => 'TEXT NULL',
                'executed_by' => 'BIGINT UNSIGNED NULL',
                'duration_ms' => 'INT UNSIGNED NOT NULL DEFAULT 0',
                'created_at' => 'TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
            ],
            'primary' => 'PRIMARY KEY (id)',
            'indexes' => [
                'uq_deployment_logs_key' => 'UNIQUE KEY uq_deployment_logs_key (deploy_key)',
                'idx_deployment_logs_created' => 'KEY idx_deployment_logs_created (created_at)',
            ],
            'foreign_keys' => [
                'fk_deployment_logs_user' => 'CONSTRAINT fk_deployment_logs_user FOREIGN KEY (executed_by) REFERENCES users(id) ON DELETE SET NULL',
            ],
        ],
    ];
}
