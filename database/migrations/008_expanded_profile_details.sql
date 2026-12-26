ALTER TABLE profiles
    ADD family_type ENUM('nuclear','joint','extended','other') NULL AFTER community,
    ADD family_values VARCHAR(120) NULL AFTER family_type,
    ADD siblings_count TINYINT UNSIGNED NULL AFTER family_values,
    ADD languages VARCHAR(255) NULL AFTER siblings_count,
    ADD diet ENUM('vegetarian','non_vegetarian','vegan','other') NULL AFTER languages,
    ADD smoking ENUM('never','occasionally','regularly') NULL AFTER diet,
    ADD drinking ENUM('never','occasionally','regularly') NULL AFTER smoking,
    ADD partner_expectations TEXT NULL AFTER drinking,
    ADD interests TEXT NULL AFTER partner_expectations;

INSERT IGNORE INTO schema_migrations (version) VALUES ('008_expanded_profile_details');
