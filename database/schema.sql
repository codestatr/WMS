-- ============================================================
-- East Africa WMS — Full Database Schema
-- MySQL 8 / MariaDB 10.6+  |  utf8mb4  |  InnoDB
-- ============================================================
-- Money: stored as INTEGER in minor units (cents/fils/etc.)
-- Tenant isolation: tenant_id on every business table
-- Soft deletes: deleted_at DATETIME NULL
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;
SET sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO';

-- ============================================================
-- SECTION 1: TENANCY
-- ============================================================

CREATE TABLE IF NOT EXISTS `tenants` (
  `id`              INT UNSIGNED    NOT NULL AUTO_INCREMENT,
  `uuid`            CHAR(36)        NOT NULL,
  `name`            VARCHAR(255)    NOT NULL,
  `slug`            VARCHAR(100)    NOT NULL COMMENT 'URL path slug or subdomain prefix',
  `domain`          VARCHAR(255)    NULL     COMMENT 'custom domain if any',
  `type`            ENUM('operator','county','platform') NOT NULL DEFAULT 'operator',
  `country`         CHAR(2)         NOT NULL COMMENT 'ISO2 country code',
  `admin_area_id`   INT UNSIGNED    NULL     COMMENT 'county/region this tenant belongs to',
  `plan`            VARCHAR(50)     NOT NULL DEFAULT 'standard',
  `status`          ENUM('active','suspended','trial','cancelled') NOT NULL DEFAULT 'trial',
  `logo_path`       VARCHAR(500)    NULL,
  `primary_color`   CHAR(7)         NULL     COMMENT 'hex, NULL = default brand green',
  `product_name`    VARCHAR(100)    NULL,
  `footer_credit_visible` TINYINT(1) NOT NULL DEFAULT 1,
  `default_locale`  VARCHAR(10)     NOT NULL DEFAULT 'en',
  `timezone`        VARCHAR(50)     NOT NULL DEFAULT 'UTC',
  `currency_code`   CHAR(3)         NOT NULL DEFAULT 'KES',
  `invoice_prefix`  VARCHAR(20)     NOT NULL DEFAULT 'INV',
  `invoice_next_seq` INT UNSIGNED   NOT NULL DEFAULT 1,
  `created_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`      DATETIME        NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tenants_uuid`   (`uuid`),
  UNIQUE KEY `uq_tenants_slug`   (`slug`),
  UNIQUE KEY `uq_tenants_domain` (`domain`),
  KEY `idx_tenants_country` (`country`),
  KEY `idx_tenants_status`  (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tenant_settings` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`  INT UNSIGNED NOT NULL,
  `key`        VARCHAR(100) NOT NULL,
  `value`      TEXT         NULL,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tenant_setting` (`tenant_id`,`key`),
  CONSTRAINT `fk_ts_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tenant_secrets` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`   INT UNSIGNED NOT NULL,
  `key`         VARCHAR(100) NOT NULL,
  `ciphertext`  TEXT         NOT NULL COMMENT 'sodium_crypto_secretbox output, base64',
  `nonce`       CHAR(48)     NOT NULL COMMENT 'base64 nonce',
  `rotated_at`  DATETIME     NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tenant_secret` (`tenant_id`,`key`),
  CONSTRAINT `fk_tsec_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `feature_flags` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`  INT UNSIGNED NULL COMMENT 'NULL = global default',
  `flag`       VARCHAR(100) NOT NULL,
  `enabled`    TINYINT(1)   NOT NULL DEFAULT 0,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ff` (`tenant_id`,`flag`),
  CONSTRAINT `fk_ff_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 2: AUTH, USERS, ROLES, PERMISSIONS
-- ============================================================

CREATE TABLE IF NOT EXISTS `roles` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`   INT UNSIGNED NULL COMMENT 'NULL = global/system role',
  `name`        VARCHAR(80)  NOT NULL,
  `slug`        VARCHAR(80)  NOT NULL,
  `description` VARCHAR(255) NULL,
  `is_system`   TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_role_tenant_slug` (`tenant_id`,`slug`),
  CONSTRAINT `fk_roles_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permissions` (
  `id`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug`  VARCHAR(120) NOT NULL,
  `group` VARCHAR(60)  NOT NULL,
  `label` VARCHAR(150) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_perm_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_permissions` (
  `role_id`       INT UNSIGNED NOT NULL,
  `permission_id` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`role_id`,`permission_id`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rp_perm` FOREIGN KEY (`permission_id`) REFERENCES `permissions`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `users` (
  `id`                    INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`             INT UNSIGNED  NOT NULL,
  `uuid`                  CHAR(36)      NOT NULL,
  `name`                  VARCHAR(150)  NOT NULL,
  `email`                 VARCHAR(254)  NULL,
  `phone`                 VARCHAR(30)   NULL COMMENT 'E.164 normalised',
  `password_hash`         VARCHAR(255)  NOT NULL,
  `role_id`               INT UNSIGNED  NOT NULL,
  `status`                ENUM('pending','active','suspended','closed') NOT NULL DEFAULT 'pending',
  `email_verified_at`     DATETIME      NULL,
  `phone_verified_at`     DATETIME      NULL,
  `two_factor_method`     ENUM('none','email','sms') NOT NULL DEFAULT 'none',
  `two_factor_secret`     VARCHAR(255)  NULL,
  `preferred_locale`      VARCHAR(10)   NOT NULL DEFAULT 'en',
  `timezone`              VARCHAR(50)   NULL,
  `last_login_at`         DATETIME      NULL,
  `last_login_ip`         VARCHAR(45)   NULL,
  `password_changed_at`   DATETIME      NULL,
  `must_change_password`  TINYINT(1)    NOT NULL DEFAULT 0,
  `created_at`            DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`            DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`            DATETIME      NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_uuid`           (`uuid`),
  UNIQUE KEY `uq_user_tenant_email`   (`tenant_id`,`email`),
  UNIQUE KEY `uq_user_tenant_phone`   (`tenant_id`,`phone`),
  KEY `idx_users_role`     (`role_id`),
  KEY `idx_users_status`   (`status`),
  CONSTRAINT `fk_users_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_users_role`   FOREIGN KEY (`role_id`)   REFERENCES `roles`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sessions` (
  `id`           VARCHAR(128)  NOT NULL,
  `tenant_id`    INT UNSIGNED  NOT NULL,
  `user_id`      INT UNSIGNED  NOT NULL,
  `ip_address`   VARCHAR(45)   NOT NULL,
  `user_agent`   VARCHAR(512)  NULL,
  `payload`      MEDIUMTEXT    NOT NULL,
  `last_activity` INT UNSIGNED NOT NULL,
  `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sessions_user`     (`user_id`),
  KEY `idx_sessions_tenant`   (`tenant_id`),
  KEY `idx_sessions_activity` (`last_activity`),
  CONSTRAINT `fk_sess_user`   FOREIGN KEY (`user_id`)   REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sess_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `login_attempts` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`  INT UNSIGNED NULL,
  `identifier` VARCHAR(254) NOT NULL COMMENT 'email, phone, or IP',
  `type`       ENUM('email','phone','ip') NOT NULL,
  `success`    TINYINT(1)   NOT NULL DEFAULT 0,
  `ip_address` VARCHAR(45)  NOT NULL,
  `attempted_at` DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_la_identifier` (`identifier`,`attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `password_resets` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`  INT UNSIGNED NOT NULL,
  `user_id`    INT UNSIGNED NOT NULL,
  `token_hash` VARCHAR(255) NOT NULL COMMENT 'SHA-256 of the raw token',
  `used`       TINYINT(1)   NOT NULL DEFAULT 0,
  `expires_at` DATETIME     NOT NULL,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pr_token`   (`token_hash`),
  KEY `idx_pr_user`    (`user_id`),
  CONSTRAINT `fk_pr_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `api_tokens` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`   INT UNSIGNED NOT NULL,
  `user_id`     INT UNSIGNED NULL COMMENT 'NULL = service token',
  `name`        VARCHAR(100) NOT NULL,
  `token_hash`  VARCHAR(255) NOT NULL,
  `scopes`      JSON         NOT NULL,
  `last_used_at` DATETIME    NULL,
  `expires_at`  DATETIME     NULL,
  `revoked_at`  DATETIME     NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_api_token` (`token_hash`),
  KEY `idx_api_tenant` (`tenant_id`),
  CONSTRAINT `fk_api_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_api_user`   FOREIGN KEY (`user_id`)   REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 3: I18N
-- ============================================================

CREATE TABLE IF NOT EXISTS `locales` (
  `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `code`          VARCHAR(10)   NOT NULL COMMENT 'BCP-47 e.g. en, sw, rw',
  `name_en`       VARCHAR(80)   NOT NULL,
  `name_native`   VARCHAR(80)   NOT NULL,
  `script`        VARCHAR(10)   NOT NULL DEFAULT 'Latn',
  `direction`     ENUM('ltr','rtl') NOT NULL DEFAULT 'ltr',
  `tier`          TINYINT       NOT NULL DEFAULT 3 COMMENT '1=full, 2=UI+SMS, 3=skeleton',
  `plural_forms`  VARCHAR(200)  NOT NULL DEFAULT 'nplurals=2 plural=(n!=1)',
  `font_override` VARCHAR(80)   NULL,
  `enabled`       TINYINT(1)    NOT NULL DEFAULT 1,
  `created_at`    DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_locale_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `translation_strings` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `domain`      VARCHAR(60)  NOT NULL COMMENT 'common|auth|billing|driver|ussd|sms|email|pdf|errors|sorting_guide',
  `key`         VARCHAR(200) NOT NULL,
  `source_text` TEXT         NOT NULL COMMENT 'English source, changing this auto-sets translations to outdated',
  `context_note` TEXT        NULL,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ts_domain_key` (`domain`,`key`(180))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `translations` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `string_id`   INT UNSIGNED NOT NULL,
  `locale_code` VARCHAR(10)  NOT NULL,
  `tenant_id`   INT UNSIGNED NULL COMMENT 'NULL = global, set for tenant overrides',
  `value`       TEXT         NOT NULL,
  `plural_values` JSON       NULL COMMENT 'CLDR plural forms as {zero,one,two,few,many,other}',
  `status`      ENUM('machine_draft','needs_review','approved','outdated') NOT NULL DEFAULT 'machine_draft',
  `translator_id` INT UNSIGNED NULL,
  `reviewed_by`   INT UNSIGNED NULL,
  `approved_at`   DATETIME   NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_trans_str_locale_tenant` (`string_id`,`locale_code`,`tenant_id`),
  KEY `idx_trans_locale`  (`locale_code`),
  KEY `idx_trans_status`  (`status`),
  CONSTRAINT `fk_trans_string` FOREIGN KEY (`string_id`) REFERENCES `translation_strings`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `translation_history` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `string_id`   INT UNSIGNED NOT NULL,
  `locale_code` VARCHAR(10)  NOT NULL,
  `tenant_id`   INT UNSIGNED NULL,
  `old_value`   TEXT         NULL,
  `new_value`   TEXT         NOT NULL,
  `old_status`  VARCHAR(20)  NULL,
  `new_status`  VARCHAR(20)  NOT NULL,
  `changed_by`  INT UNSIGNED NULL,
  `changed_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_th_string` (`string_id`,`locale_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `translation_glossary` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `locale_code` VARCHAR(10)  NOT NULL,
  `tenant_id`   INT UNSIGNED NULL,
  `term`        VARCHAR(150) NOT NULL,
  `definition`  TEXT         NOT NULL,
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tg_locale` (`locale_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `translations_missing_log` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `locale_code` VARCHAR(10)  NOT NULL,
  `domain`      VARCHAR(60)  NOT NULL,
  `key`         VARCHAR(200) NOT NULL,
  `logged_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tml_locale_key` (`locale_code`,`domain`,`key`(100))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_locale_preferences` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`  INT UNSIGNED NOT NULL,
  `user_id`    INT UNSIGNED NULL,
  `msisdn`     VARCHAR(30)  NULL COMMENT 'For USSD/SMS preference by phone',
  `locale`     VARCHAR(10)  NOT NULL,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ulp_user`   (`user_id`),
  UNIQUE KEY `uq_ulp_msisdn` (`tenant_id`,`msisdn`),
  CONSTRAINT `fk_ulp_user`   FOREIGN KEY (`user_id`)   REFERENCES `users`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ulp_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 4: GEOGRAPHY — COUNTRIES, ADMIN AREAS
-- ============================================================

CREATE TABLE IF NOT EXISTS `country_settings` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `iso2`        CHAR(2)      NOT NULL,
  `name`        VARCHAR(100) NOT NULL,
  `currency_code` CHAR(3)   NOT NULL,
  `default_locale` VARCHAR(10) NOT NULL DEFAULT 'en',
  `timezone`    VARCHAR(50)  NOT NULL DEFAULT 'UTC',
  `config_path` VARCHAR(200) NOT NULL COMMENT 'Relative path to country pack file',
  `is_skeleton` TINYINT(1)   NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cs_iso2` (`iso2`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_area_levels` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `country`     CHAR(2)      NOT NULL,
  `level`       TINYINT      NOT NULL,
  `label_key`   VARCHAR(80)  NOT NULL COMMENT 'i18n key for this level name',
  `label_en`    VARCHAR(80)  NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_aal_country_level` (`country`,`level`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admin_areas` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`   INT UNSIGNED NULL COMMENT 'NULL = global, set when tenant adds private area',
  `country`     CHAR(2)      NOT NULL,
  `parent_id`   INT UNSIGNED NULL,
  `level`       TINYINT      NOT NULL,
  `name`        VARCHAR(150) NOT NULL,
  `translations` JSON        NULL COMMENT '{"sw":"...","rw":"..."}',
  `code`        VARCHAR(50)  NULL COMMENT 'official admin code',
  `lat`         DECIMAL(10,7) NULL,
  `lng`         DECIMAL(10,7) NULL,
  `polygon`     MEDIUMTEXT   NULL COMMENT 'GeoJSON polygon',
  `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_aa_country_level` (`country`,`level`),
  KEY `idx_aa_parent`        (`parent_id`),
  KEY `idx_aa_code`          (`code`),
  CONSTRAINT `fk_aa_parent` FOREIGN KEY (`parent_id`) REFERENCES `admin_areas`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `holidays_by_country` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `country`    CHAR(2)      NOT NULL,
  `year`       SMALLINT     NULL COMMENT 'NULL = repeating annually',
  `month`      TINYINT      NOT NULL,
  `day`        TINYINT      NOT NULL,
  `name_en`    VARCHAR(150) NOT NULL,
  `translations` JSON       NULL,
  `is_moveable` TINYINT(1)  NOT NULL DEFAULT 0,
  `created_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_hbc_country_year` (`country`,`year`,`month`,`day`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 5: CUSTOMERS, PROPERTIES, LOCATIONS
-- ============================================================

CREATE TABLE IF NOT EXISTS `customers` (
  `id`              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED  NOT NULL,
  `uuid`            CHAR(36)      NOT NULL,
  `user_id`         INT UNSIGNED  NULL COMMENT 'linked portal user if any',
  `type`            ENUM('household','business','institution') NOT NULL DEFAULT 'household',
  `name`            VARCHAR(200)  NOT NULL,
  `trading_name`    VARCHAR(200)  NULL,
  `national_id`     VARCHAR(50)   NULL COMMENT 'encrypted at rest, stored in protected_fields',
  `tax_id`          VARCHAR(50)   NULL,
  `email`           VARCHAR(254)  NULL,
  `phone`           VARCHAR(30)   NOT NULL COMMENT 'E.164',
  `alt_phone`       VARCHAR(30)   NULL,
  `status`          ENUM('pending','active','suspended','closed') NOT NULL DEFAULT 'pending',
  `language`        VARCHAR(10)   NOT NULL DEFAULT 'en',
  `registered_via`  ENUM('web','ussd','sms','import','api') NOT NULL DEFAULT 'web',
  `notes`           TEXT          NULL,
  `source`          VARCHAR(30)   NOT NULL DEFAULT 'manual',
  `created_by`      INT UNSIGNED  NULL,
  `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`      DATETIME      NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cust_uuid`         (`uuid`),
  UNIQUE KEY `uq_cust_tenant_phone` (`tenant_id`,`phone`),
  KEY `idx_cust_tenant`  (`tenant_id`),
  KEY `idx_cust_user`    (`user_id`),
  KEY `idx_cust_status`  (`status`),
  CONSTRAINT `fk_cust_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_cust_user`   FOREIGN KEY (`user_id`)   REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `estates` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `name`         VARCHAR(200) NOT NULL,
  `admin_area_id` INT UNSIGNED NULL,
  `type`         ENUM('estate','plaza','village','residents_assoc','other') NOT NULL DEFAULT 'estate',
  `contact_name` VARCHAR(150) NULL,
  `contact_phone` VARCHAR(30) NULL,
  `lat`          DECIMAL(10,7) NULL,
  `lng`          DECIMAL(10,7) NULL,
  `notes`        TEXT         NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_estates_tenant` (`tenant_id`),
  CONSTRAINT `fk_estates_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `properties` (
  `id`              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED  NOT NULL,
  `customer_id`     INT UNSIGNED  NULL COMMENT 'owner/landlord',
  `caretaker_id`    INT UNSIGNED  NULL,
  `estate_id`       INT UNSIGNED  NULL,
  `admin_area_id`   INT UNSIGNED  NULL,
  `plot_number`     VARCHAR(80)   NULL,
  `lr_number`       VARCHAR(80)   NULL,
  `building_name`   VARCHAR(150)  NULL,
  `floor_unit`      VARCHAR(80)   NULL,
  `landmark`        VARCHAR(300)  NULL,
  `gate_notes`      VARCHAR(300)  NULL,
  `gate_photo_path` VARCHAR(500)  NULL,
  `caretaker_name`  VARCHAR(150)  NULL,
  `caretaker_phone` VARCHAR(30)   NULL,
  `lat`             DECIMAL(10,7) NULL,
  `lng`             DECIMAL(10,7) NULL,
  `plus_code`       VARCHAR(20)   NULL COMMENT 'Open Location Code / Plus Code',
  `total_units`     SMALLINT      NOT NULL DEFAULT 1,
  `billing_mode`    ENUM('landlord','per_unit','fee_split','bulk_account') NOT NULL DEFAULT 'landlord',
  `notes`           TEXT          NULL,
  `source`          VARCHAR(30)   NOT NULL DEFAULT 'manual',
  `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`      DATETIME      NULL,
  PRIMARY KEY (`id`),
  KEY `idx_prop_tenant`    (`tenant_id`),
  KEY `idx_prop_customer`  (`customer_id`),
  KEY `idx_prop_plus_code` (`plus_code`),
  CONSTRAINT `fk_prop_tenant`    FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_prop_customer`  FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_prop_estate`    FOREIGN KEY (`estate_id`)   REFERENCES `estates`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `property_units` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `property_id`  INT UNSIGNED NOT NULL,
  `unit_number`  VARCHAR(30)  NOT NULL,
  `floor`        VARCHAR(20)  NULL,
  `type`         VARCHAR(50)  NULL,
  `status`       ENUM('vacant','occupied') NOT NULL DEFAULT 'vacant',
  `notes`        TEXT         NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pu_prop_unit` (`property_id`,`unit_number`),
  CONSTRAINT `fk_pu_property` FOREIGN KEY (`property_id`) REFERENCES `properties`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pu_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `unit_occupancies` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `unit_id`      INT UNSIGNED NOT NULL,
  `customer_id`  INT UNSIGNED NOT NULL,
  `move_in`      DATE         NOT NULL,
  `move_out`     DATE         NULL,
  `notes`        TEXT         NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_uo_unit`     (`unit_id`),
  KEY `idx_uo_customer` (`customer_id`),
  CONSTRAINT `fk_uo_unit`     FOREIGN KEY (`unit_id`)     REFERENCES `property_units`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_uo_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  CONSTRAINT `fk_uo_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `service_locations` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED  NOT NULL,
  `customer_id`  INT UNSIGNED  NOT NULL,
  `property_id`  INT UNSIGNED  NULL,
  `unit_id`      INT UNSIGNED  NULL,
  `label`        VARCHAR(150)  NOT NULL DEFAULT 'Main',
  `lat`          DECIMAL(10,7) NULL,
  `lng`          DECIMAL(10,7) NULL,
  `plus_code`    VARCHAR(20)   NULL,
  `address_json` JSON          NULL COMMENT 'structured address fields',
  `notes`        TEXT          NULL,
  `is_primary`   TINYINT(1)    NOT NULL DEFAULT 1,
  `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sl_customer`  (`customer_id`),
  KEY `idx_sl_tenant`    (`tenant_id`),
  CONSTRAINT `fk_sl_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  CONSTRAINT `fk_sl_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 6: PLANS, SUBSCRIPTIONS, CONTRACTS
-- ============================================================

CREATE TABLE IF NOT EXISTS `service_plans` (
  `id`                INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`         INT UNSIGNED  NOT NULL,
  `name`              VARCHAR(150)  NOT NULL,
  `translations`      JSON          NULL,
  `waste_category_id` INT UNSIGNED  NULL,
  `bin_size`          VARCHAR(50)   NULL COMMENT 'e.g. 120L, 240L',
  `frequency`         ENUM('daily','weekly','biweekly','monthly','custom') NOT NULL DEFAULT 'weekly',
  `custom_days`       JSON          NULL COMMENT '[1,3,5] = Mon,Wed,Fri',
  `billing_cycle`     ENUM('daily','weekly','monthly') NOT NULL DEFAULT 'monthly',
  `payment_model`     ENUM('subscription','pay_per_pickup','pay_per_bag','prepaid_wallet') NOT NULL DEFAULT 'subscription',
  `price_minor`       BIGINT        NOT NULL DEFAULT 0 COMMENT 'in minor currency units',
  `currency_code`     CHAR(3)       NOT NULL DEFAULT 'KES',
  `min_topup_minor`   BIGINT        NULL,
  `is_active`         TINYINT(1)    NOT NULL DEFAULT 1,
  `sort_order`        SMALLINT      NOT NULL DEFAULT 0,
  `created_at`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`        DATETIME      NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sp_tenant` (`tenant_id`),
  CONSTRAINT `fk_sp_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `subscriptions` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `customer_id`     INT UNSIGNED NOT NULL,
  `plan_id`         INT UNSIGNED NOT NULL,
  `service_location_id` INT UNSIGNED NULL,
  `status`          ENUM('active','paused','cancelled','expired','pending') NOT NULL DEFAULT 'pending',
  `start_date`      DATE         NOT NULL,
  `end_date`        DATE         NULL,
  `next_billing`    DATE         NULL,
  `next_collection` DATE         NULL,
  `price_override_minor` BIGINT  NULL COMMENT 'override plan price, NULL = use plan price',
  `currency_code`   CHAR(3)      NOT NULL DEFAULT 'KES',
  `grace_days`      TINYINT      NOT NULL DEFAULT 7,
  `auto_renew`      TINYINT(1)   NOT NULL DEFAULT 1,
  `cancellation_reason` TEXT     NULL,
  `paused_until`    DATE         NULL,
  `created_by`      INT UNSIGNED NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`      DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sub_tenant`    (`tenant_id`),
  KEY `idx_sub_customer`  (`customer_id`),
  KEY `idx_sub_plan`      (`plan_id`),
  KEY `idx_sub_status`    (`status`),
  KEY `idx_sub_next_bill` (`next_billing`),
  CONSTRAINT `fk_sub_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_sub_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  CONSTRAINT `fk_sub_plan`     FOREIGN KEY (`plan_id`)     REFERENCES `service_plans`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `contracts` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NOT NULL,
  `customer_id`    INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED NULL,
  `title`          VARCHAR(200) NOT NULL,
  `start_date`     DATE         NOT NULL,
  `end_date`       DATE         NULL,
  `agreed_volume`  DECIMAL(10,2) NULL COMMENT 'tonnes/month',
  `custom_pricing_json` JSON    NULL,
  `auto_renew`     TINYINT(1)   NOT NULL DEFAULT 0,
  `renewal_reminder_days` TINYINT NOT NULL DEFAULT 30,
  `signed_doc_path` VARCHAR(500) NULL,
  `notes`          TEXT         NULL,
  `status`         ENUM('draft','active','expired','cancelled') NOT NULL DEFAULT 'draft',
  `created_by`     INT UNSIGNED NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`     DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_con_tenant`   (`tenant_id`),
  KEY `idx_con_customer` (`customer_id`),
  CONSTRAINT `fk_con_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_con_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `plan_addons` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`     INT UNSIGNED NOT NULL,
  `name`          VARCHAR(150) NOT NULL,
  `translations`  JSON         NULL,
  `type`          VARCHAR(50)  NOT NULL COMMENT 'bulky_pickup|special_waste|extra_bin',
  `price_minor`   BIGINT       NOT NULL DEFAULT 0,
  `currency_code` CHAR(3)      NOT NULL DEFAULT 'KES',
  `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pa_tenant` (`tenant_id`),
  CONSTRAINT `fk_pa_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `subscription_addons` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED NOT NULL,
  `addon_id`        INT UNSIGNED NOT NULL,
  `quantity`        SMALLINT     NOT NULL DEFAULT 1,
  `active_from`     DATE         NOT NULL,
  `active_until`    DATE         NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sa_subscription` (`subscription_id`),
  CONSTRAINT `fk_sa_sub`    FOREIGN KEY (`subscription_id`) REFERENCES `subscriptions`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sa_addon`  FOREIGN KEY (`addon_id`)        REFERENCES `plan_addons`(`id`),
  CONSTRAINT `fk_sa_tenant` FOREIGN KEY (`tenant_id`)       REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 7: ZONES, ROUTES, SCHEDULES, COLLECTION TASKS
-- ============================================================

CREATE TABLE IF NOT EXISTS `zones` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `name`         VARCHAR(150) NOT NULL,
  `admin_area_id` INT UNSIGNED NULL,
  `polygon`      MEDIUMTEXT   NULL COMMENT 'GeoJSON Polygon',
  `area_list`    TEXT         NULL COMMENT 'CSV of sub-area names if no polygon',
  `color`        CHAR(7)      NULL,
  `notes`        TEXT         NULL,
  `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_zones_tenant` (`tenant_id`),
  CONSTRAINT `fk_zones_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `vehicles` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `registration`     VARCHAR(20)  NOT NULL,
  `type`             VARCHAR(50)  NOT NULL DEFAULT 'truck',
  `make`             VARCHAR(80)  NULL,
  `model`            VARCHAR(80)  NULL,
  `year`             SMALLINT     NULL,
  `capacity_kg`      DECIMAL(10,2) NULL,
  `capacity_m3`      DECIMAL(10,2) NULL,
  `status`           ENUM('active','maintenance','retired') NOT NULL DEFAULT 'active',
  `insurance_expiry` DATE         NULL,
  `inspection_expiry` DATE        NULL,
  `fuel_type`        VARCHAR(30)  NULL,
  `notes`            TEXT         NULL,
  `iot_device_id`    INT UNSIGNED NULL COMMENT 'FK to iot_devices, nullable',
  `last_lat`         DECIMAL(10,7) NULL,
  `last_lng`         DECIMAL(10,7) NULL,
  `last_position_source` VARCHAR(20) NULL,
  `last_position_at` DATETIME    NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`       DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_vehicles_tenant` (`tenant_id`),
  CONSTRAINT `fk_veh_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `drivers` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `user_id`          INT UNSIGNED NOT NULL,
  `licence_number`   VARCHAR(50)  NULL,
  `licence_expiry`   DATE         NULL,
  `licence_class`    VARCHAR(20)  NULL,
  `phone`            VARCHAR(30)  NULL,
  `status`           ENUM('active','suspended','inactive') NOT NULL DEFAULT 'active',
  `emergency_contact_name`  VARCHAR(150) NULL,
  `emergency_contact_phone` VARCHAR(30)  NULL,
  `notes`            TEXT         NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`       DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_drivers_tenant` (`tenant_id`),
  KEY `idx_drivers_user`   (`user_id`),
  CONSTRAINT `fk_drivers_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_drivers_user`   FOREIGN KEY (`user_id`)   REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `routes` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `zone_id`      INT UNSIGNED NOT NULL,
  `name`         VARCHAR(150) NOT NULL,
  `vehicle_id`   INT UNSIGNED NULL,
  `driver_id`    INT UNSIGNED NULL,
  `estimated_duration_min` SMALLINT NULL,
  `estimated_distance_km`  DECIMAL(8,2) NULL,
  `notes`        TEXT         NULL,
  `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`   DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_routes_tenant` (`tenant_id`),
  KEY `idx_routes_zone`   (`zone_id`),
  CONSTRAINT `fk_routes_tenant`  FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_routes_zone`    FOREIGN KEY (`zone_id`)   REFERENCES `zones`(`id`),
  CONSTRAINT `fk_routes_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_routes_driver`  FOREIGN KEY (`driver_id`)  REFERENCES `drivers`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `route_stops` (
  `id`              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED  NOT NULL,
  `route_id`        INT UNSIGNED  NOT NULL,
  `service_location_id` INT UNSIGNED NOT NULL,
  `sort_order`      SMALLINT      NOT NULL DEFAULT 0,
  `estimated_arrival` TIME        NULL,
  `notes`           TEXT          NULL,
  `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rs_route`    (`route_id`),
  KEY `idx_rs_location` (`service_location_id`),
  CONSTRAINT `fk_rs_route`    FOREIGN KEY (`route_id`)    REFERENCES `routes`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rs_location` FOREIGN KEY (`service_location_id`) REFERENCES `service_locations`(`id`),
  CONSTRAINT `fk_rs_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `schedules` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `route_id`        INT UNSIGNED NOT NULL,
  `subscription_id` INT UNSIGNED NULL,
  `scheduled_date`  DATE         NOT NULL,
  `vehicle_id`      INT UNSIGNED NULL,
  `driver_id`       INT UNSIGNED NULL,
  `status`          ENUM('scheduled','completed','cancelled','rescheduled') NOT NULL DEFAULT 'scheduled',
  `rescheduled_to`  DATE         NULL,
  `reschedule_reason` VARCHAR(255) NULL,
  `is_holiday_reschedule` TINYINT(1) NOT NULL DEFAULT 0,
  `generated_by`    ENUM('cron','manual','api') NOT NULL DEFAULT 'cron',
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sched_tenant`       (`tenant_id`),
  KEY `idx_sched_route`        (`route_id`),
  KEY `idx_sched_date`         (`scheduled_date`),
  KEY `idx_sched_status`       (`status`),
  CONSTRAINT `fk_sched_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_sched_route`  FOREIGN KEY (`route_id`)  REFERENCES `routes`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `collection_tasks` (
  `id`              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED  NOT NULL,
  `schedule_id`     INT UNSIGNED  NULL,
  `route_stop_id`   INT UNSIGNED  NULL,
  `subscription_id` INT UNSIGNED  NULL,
  `service_location_id` INT UNSIGNED NOT NULL,
  `driver_id`       INT UNSIGNED  NULL,
  `collector_id`    INT UNSIGNED  NULL COMMENT 'FK to collectors table',
  `vehicle_id`      INT UNSIGNED  NULL,
  `status`          ENUM('pending','in_progress','completed','skipped','problem','missed') NOT NULL DEFAULT 'pending',
  `skip_reason`     VARCHAR(255)  NULL,
  `problem_note`    TEXT          NULL,
  `problem_photo_path` VARCHAR(500) NULL,
  `proof_photo_path` VARCHAR(500) NULL,
  `proof_confirmed_by` VARCHAR(150) NULL,
  `proof_confirmed_role` ENUM('customer','caretaker','site_manager','other','not_present') NOT NULL DEFAULT 'not_present',
  `weight_kg`       DECIMAL(10,2) NULL,
  `volume_l`        DECIMAL(10,2) NULL,
  `weight_source`   ENUM('manual','iot','import','qr','api') NOT NULL DEFAULT 'manual',
  `bag_count`       SMALLINT      NULL,
  `sorting_quality` ENUM('good','fair','poor','not_checked') NOT NULL DEFAULT 'not_checked',
  `sorting_notes`   TEXT          NULL,
  `collected_at`    DATETIME      NULL,
  `lat`             DECIMAL(10,7) NULL,
  `lng`             DECIMAL(10,7) NULL,
  `iot_device_id`   INT UNSIGNED  NULL,
  `source`          ENUM('manual','qr','iot','import','api','ussd','sms','pwa') NOT NULL DEFAULT 'manual',
  `notes`           TEXT          NULL,
  `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ct_tenant`    (`tenant_id`),
  KEY `idx_ct_driver`    (`driver_id`),
  KEY `idx_ct_status`    (`status`),
  KEY `idx_ct_schedule`  (`schedule_id`),
  KEY `idx_ct_location`  (`service_location_id`),
  CONSTRAINT `fk_ct_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_ct_location` FOREIGN KEY (`service_location_id`) REFERENCES `service_locations`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `pickup_requests` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED  NOT NULL,
  `customer_id`  INT UNSIGNED  NOT NULL,
  `service_location_id` INT UNSIGNED NULL,
  `type`         VARCHAR(80)   NOT NULL DEFAULT 'bulky' COMMENT 'bulky|e_waste|garden|construction|other',
  `description`  TEXT          NULL,
  `photo_path`   VARCHAR(500)  NULL,
  `preferred_date` DATE        NULL,
  `quote_minor`  BIGINT        NULL,
  `currency_code` CHAR(3)      NOT NULL DEFAULT 'KES',
  `status`       ENUM('requested','quoted','approved','scheduled','in_progress','completed','cancelled') NOT NULL DEFAULT 'requested',
  `collection_task_id` INT UNSIGNED NULL,
  `origin`       ENUM('web','pwa','ussd','sms','api') NOT NULL DEFAULT 'web',
  `notes`        TEXT          NULL,
  `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`   DATETIME      NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pr_tenant`   (`tenant_id`),
  KEY `idx_pr_customer` (`customer_id`),
  KEY `idx_pr_status`   (`status`),
  CONSTRAINT `fk_pureq_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_pureq_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 8: BINS, VEHICLES/DRIVERS DETAIL
-- ============================================================

CREATE TABLE IF NOT EXISTS `bins` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `code`         VARCHAR(50)  NOT NULL COMMENT 'QR code value',
  `type`         VARCHAR(50)  NOT NULL DEFAULT 'wheelie_bin',
  `size_litres`  DECIMAL(8,1) NULL,
  `material`     VARCHAR(50)  NULL,
  `color`        CHAR(7)      NULL,
  `condition`    ENUM('new','good','fair','damaged','under_repair') NOT NULL DEFAULT 'new',
  `status`       ENUM('in_stock','deployed','damaged','under_repair','retired') NOT NULL DEFAULT 'in_stock',
  `fill_level_pct` TINYINT    NULL COMMENT '0-100',
  `fill_level_source` VARCHAR(20) NULL COMMENT 'manual|iot|qr|import',
  `fill_level_at` DATETIME    NULL,
  `service_location_id` INT UNSIGNED NULL,
  `deployed_at`  DATETIME     NULL,
  `iot_device_id` INT UNSIGNED NULL,
  `notes`        TEXT         NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`   DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bin_tenant_code` (`tenant_id`,`code`),
  KEY `idx_bins_tenant`   (`tenant_id`),
  KEY `idx_bins_status`   (`status`),
  CONSTRAINT `fk_bins_tenant`    FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_bins_location`  FOREIGN KEY (`service_location_id`) REFERENCES `service_locations`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bin_assignments` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `bin_id`       INT UNSIGNED NOT NULL,
  `service_location_id` INT UNSIGNED NOT NULL,
  `assigned_at`  DATETIME     NOT NULL,
  `returned_at`  DATETIME     NULL,
  `notes`        TEXT         NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ba_bin`      (`bin_id`),
  KEY `idx_ba_location` (`service_location_id`),
  CONSTRAINT `fk_ba_bin`      FOREIGN KEY (`bin_id`)       REFERENCES `bins`(`id`),
  CONSTRAINT `fk_ba_location` FOREIGN KEY (`service_location_id`) REFERENCES `service_locations`(`id`),
  CONSTRAINT `fk_ba_tenant`   FOREIGN KEY (`tenant_id`)    REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `vehicle_maintenance` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `vehicle_id`   INT UNSIGNED NOT NULL,
  `type`         VARCHAR(80)  NOT NULL,
  `description`  TEXT         NULL,
  `performed_at` DATE         NOT NULL,
  `next_due_at`  DATE         NULL,
  `odometer_km`  INT          NULL,
  `cost_minor`   BIGINT       NULL,
  `currency_code` CHAR(3)     NULL,
  `vendor`       VARCHAR(150) NULL,
  `notes`        TEXT         NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_vm_vehicle` (`vehicle_id`),
  CONSTRAINT `fk_vm_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_vm_tenant`  FOREIGN KEY (`tenant_id`)  REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `fuel_logs` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `vehicle_id`   INT UNSIGNED NOT NULL,
  `driver_id`    INT UNSIGNED NULL,
  `litres`       DECIMAL(8,2) NOT NULL,
  `cost_minor`   BIGINT       NOT NULL,
  `currency_code` CHAR(3)     NOT NULL DEFAULT 'KES',
  `odometer_km`  INT          NULL,
  `fuelled_at`   DATETIME     NOT NULL,
  `station`      VARCHAR(150) NULL,
  `notes`        TEXT         NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_fl_vehicle` (`vehicle_id`),
  CONSTRAINT `fk_fl_vehicle` FOREIGN KEY (`vehicle_id`) REFERENCES `vehicles`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_fl_tenant`  FOREIGN KEY (`tenant_id`)  REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `driver_safety_records` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `driver_id`    INT UNSIGNED NOT NULL,
  `type`         ENUM('ppe_issue','training','medical') NOT NULL,
  `description`  VARCHAR(255) NOT NULL,
  `issued_at`    DATE         NOT NULL,
  `expires_at`   DATE         NULL,
  `issued_by`    INT UNSIGNED NULL,
  `document_path` VARCHAR(500) NULL,
  `notes`        TEXT         NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dsr_driver` (`driver_id`),
  CONSTRAINT `fk_dsr_driver` FOREIGN KEY (`driver_id`) REFERENCES `drivers`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_dsr_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 9: WASTE CATEGORIES, RECORDS, COMPLIANCE
-- ============================================================

CREATE TABLE IF NOT EXISTS `waste_categories` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NULL COMMENT 'NULL = global default',
  `name`         VARCHAR(100) NOT NULL,
  `translations` JSON         NULL,
  `slug`         VARCHAR(80)  NOT NULL,
  `parent_id`    INT UNSIGNED NULL,
  `color`        CHAR(7)      NOT NULL DEFAULT '#6B7280',
  `icon`         VARCHAR(80)  NOT NULL DEFAULT 'trash',
  `emission_factor` DECIMAL(10,6) NULL COMMENT 'kgCO2e per tonne diverted',
  `is_hazardous` TINYINT(1)   NOT NULL DEFAULT 0,
  `sort_order`   SMALLINT     NOT NULL DEFAULT 0,
  `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wc_tenant`  (`tenant_id`),
  KEY `idx_wc_parent`  (`parent_id`),
  CONSTRAINT `fk_wc_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_wc_parent` FOREIGN KEY (`parent_id`) REFERENCES `waste_categories`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `disposal_facilities` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED  NULL,
  `name`         VARCHAR(200)  NOT NULL,
  `type`         VARCHAR(60)   NOT NULL DEFAULT 'landfill',
  `admin_area_id` INT UNSIGNED NULL,
  `lat`          DECIMAL(10,7) NULL,
  `lng`          DECIMAL(10,7) NULL,
  `contact_name` VARCHAR(150)  NULL,
  `contact_phone` VARCHAR(30)  NULL,
  `licence_number` VARCHAR(80) NULL,
  `licence_expiry` DATE        NULL,
  `accepted_categories` JSON   NULL COMMENT '[1,2,5] waste_category ids',
  `notes`        TEXT          NULL,
  `is_active`    TINYINT(1)    NOT NULL DEFAULT 1,
  `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_df_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `waste_records` (
  `id`                INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`         INT UNSIGNED  NOT NULL,
  `collection_task_id` INT UNSIGNED NULL,
  `facility_id`       INT UNSIGNED  NULL,
  `waste_category_id` INT UNSIGNED  NOT NULL,
  `trip_date`         DATE          NOT NULL,
  `vehicle_id`        INT UNSIGNED  NULL,
  `driver_id`         INT UNSIGNED  NULL,
  `weight_kg`         DECIMAL(10,2) NULL,
  `weight_source`     ENUM('manual','iot','import','qr','api') NOT NULL DEFAULT 'manual',
  `iot_device_id`     INT UNSIGNED  NULL,
  `weighbridge_slip_no` VARCHAR(80) NULL,
  `slip_photo_path`   VARCHAR(500)  NULL,
  `co2e_diverted_kg`  DECIMAL(12,4) NULL COMMENT 'computed from emission_factor',
  `levy_amount_minor` BIGINT NOT NULL DEFAULT 0,
  `levy_rule_id` INT UNSIGNED NULL,
  `levy_calculated_at` DATETIME NULL,
  `notes`             TEXT          NULL,
  `source`            VARCHAR(30)   NOT NULL DEFAULT 'manual',
  `created_by`        INT UNSIGNED  NULL,
  `created_at`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wr_tenant`    (`tenant_id`),
  KEY `idx_wr_category`  (`waste_category_id`),
  KEY `idx_wr_date`      (`trip_date`),
  KEY `idx_wr_task`      (`collection_task_id`),
  CONSTRAINT `fk_wr_tenant`    FOREIGN KEY (`tenant_id`)     REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_wr_category`  FOREIGN KEY (`waste_category_id`) REFERENCES `waste_categories`(`id`),
  CONSTRAINT `fk_wr_facility`  FOREIGN KEY (`facility_id`)   REFERENCES `disposal_facilities`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `hazard_manifests` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `waste_record_id` INT UNSIGNED NULL,
  `consignment_no`  VARCHAR(50)  NOT NULL,
  `generator_name`  VARCHAR(200) NOT NULL,
  `generator_address` TEXT       NULL,
  `transporter_id`  INT UNSIGNED NULL COMMENT 'FK drivers.id',
  `facility_id`     INT UNSIGNED NULL,
  `waste_category_id` INT UNSIGNED NOT NULL,
  `description`     TEXT         NOT NULL,
  `quantity_kg`     DECIMAL(10,2) NOT NULL,
  `manifest_date`   DATE         NOT NULL,
  `driver_ack_at`   DATETIME     NULL,
  `status`          ENUM('draft','issued','in_transit','disposed','cancelled') NOT NULL DEFAULT 'draft',
  `pdf_path`        VARCHAR(500) NULL,
  `notes`           TEXT         NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_hm_consignment` (`tenant_id`,`consignment_no`),
  KEY `idx_hm_tenant` (`tenant_id`),
  CONSTRAINT `fk_hm_tenant`    FOREIGN KEY (`tenant_id`)     REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_hm_category`  FOREIGN KEY (`waste_category_id`) REFERENCES `waste_categories`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `compliance_templates` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NULL COMMENT 'NULL = global/country default',
  `country`        CHAR(2)      NOT NULL,
  `name`           VARCHAR(200) NOT NULL,
  `slug`           VARCHAR(100) NOT NULL,
  `category`       VARCHAR(80)  NOT NULL,
  `renewal_days`   SMALLINT     NOT NULL DEFAULT 365,
  `reminder_days`  VARCHAR(50)  NOT NULL DEFAULT '90,60,30,7',
  `required_docs`  JSON         NULL,
  `verify_note`    VARCHAR(255) NOT NULL DEFAULT 'Verify with your regulator before go-live',
  `is_active`      TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ct2_tenant`  (`tenant_id`),
  KEY `idx_ct2_country` (`country`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `compliance_instances` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NOT NULL,
  `template_id`    INT UNSIGNED NOT NULL,
  `reference_type` VARCHAR(50)  NULL COMMENT 'vehicle|driver|tenant',
  `reference_id`   INT UNSIGNED NULL,
  `licence_number` VARCHAR(100) NULL,
  `issue_date`     DATE         NULL,
  `expiry_date`    DATE         NULL,
  `status`         ENUM('current','expiring_soon','expired','pending','exempted') NOT NULL DEFAULT 'pending',
  `notes`          TEXT         NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ci_tenant`   (`tenant_id`),
  KEY `idx_ci_template` (`template_id`),
  KEY `idx_ci_expiry`   (`expiry_date`),
  CONSTRAINT `fk_ci_tenant`    FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_ci_template`  FOREIGN KEY (`template_id`) REFERENCES `compliance_templates`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `compliance_documents` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NOT NULL,
  `instance_id`    INT UNSIGNED NOT NULL,
  `name`           VARCHAR(200) NOT NULL,
  `file_path`      VARCHAR(500) NOT NULL,
  `uploaded_by`    INT UNSIGNED NULL,
  `uploaded_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cd_instance` (`instance_id`),
  CONSTRAINT `fk_cd_instance` FOREIGN KEY (`instance_id`) REFERENCES `compliance_instances`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cd_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `incidents` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `type`            ENUM('spill','accident','injury','complaint','dumping','other') NOT NULL,
  `title`           VARCHAR(255) NOT NULL,
  `description`     TEXT         NOT NULL,
  `severity`        ENUM('low','medium','high','critical') NOT NULL DEFAULT 'medium',
  `occurred_at`     DATETIME     NOT NULL,
  `location_text`   VARCHAR(300) NULL,
  `lat`             DECIMAL(10,7) NULL,
  `lng`             DECIMAL(10,7) NULL,
  `reported_by`     INT UNSIGNED NULL,
  `assigned_to`     INT UNSIGNED NULL,
  `status`          ENUM('open','in_progress','closed') NOT NULL DEFAULT 'open',
  `corrective_actions` TEXT      NULL,
  `closed_at`       DATETIME     NULL,
  `notes`           TEXT         NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_inc_tenant`  (`tenant_id`),
  KEY `idx_inc_status`  (`status`),
  KEY `idx_inc_type`    (`type`),
  CONSTRAINT `fk_inc_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 10: BILLING, WALLET, PAYMENTS
-- ============================================================

CREATE TABLE IF NOT EXISTS `tax_rates` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NOT NULL,
  `name`           VARCHAR(100) NOT NULL,
  `slug`           VARCHAR(80)  NOT NULL,
  `rate_pct`       DECIMAL(6,4) NOT NULL COMMENT 'e.g. 16.0000 for 16%',
  `applies_to`     VARCHAR(50)  NOT NULL DEFAULT 'all',
  `effective_from` DATE         NOT NULL,
  `effective_until` DATE        NULL,
  `is_compound`    TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tr_tenant` (`tenant_id`),
  CONSTRAINT `fk_tr_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `invoices` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED  NOT NULL,
  `uuid`           CHAR(36)      NOT NULL,
  `invoice_number` VARCHAR(30)   NOT NULL,
  `customer_id`    INT UNSIGNED  NOT NULL,
  `subscription_id` INT UNSIGNED NULL,
  `currency_code`  CHAR(3)       NOT NULL DEFAULT 'KES',
  `subtotal_minor` BIGINT        NOT NULL DEFAULT 0,
  `tax_minor`      BIGINT        NOT NULL DEFAULT 0,
  `discount_minor` BIGINT        NOT NULL DEFAULT 0,
  `total_minor`    BIGINT        NOT NULL DEFAULT 0,
  `paid_minor`     BIGINT        NOT NULL DEFAULT 0,
  `status`         ENUM('draft','sent','partially_paid','paid','overdue','void','refunded') NOT NULL DEFAULT 'draft',
  `due_date`       DATE          NULL,
  `issued_at`      DATETIME      NULL,
  `paid_at`        DATETIME      NULL,
  `voided_at`      DATETIME      NULL,
  `void_reason`    TEXT          NULL,
  `billing_period_start` DATE    NULL,
  `billing_period_end`   DATE    NULL,
  `tax_invoice_ref` VARCHAR(100) NULL COMMENT 'Control unit reference from tax authority',
  `tax_invoice_qr`  TEXT         NULL,
  `tax_invoice_status` ENUM('not_applicable','pending','submitted','accepted','failed') NOT NULL DEFAULT 'not_applicable',
  `notes`          TEXT          NULL,
  `pdf_path`       VARCHAR(500)  NULL,
  `locale`         VARCHAR(10)   NOT NULL DEFAULT 'en',
  `created_by`     INT UNSIGNED  NULL,
  `created_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`     DATETIME      NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inv_uuid`           (`uuid`),
  UNIQUE KEY `uq_inv_tenant_number`  (`tenant_id`,`invoice_number`),
  KEY `idx_inv_customer`  (`customer_id`),
  KEY `idx_inv_status`    (`status`),
  KEY `idx_inv_due_date`  (`due_date`),
  CONSTRAINT `fk_inv_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_inv_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `invoice_items` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`     INT UNSIGNED NOT NULL,
  `invoice_id`    INT UNSIGNED NOT NULL,
  `description`   VARCHAR(300) NOT NULL,
  `quantity`      DECIMAL(10,3) NOT NULL DEFAULT 1.000,
  `unit_price_minor` BIGINT   NOT NULL,
  `discount_minor` BIGINT     NOT NULL DEFAULT 0,
  `tax_rate_id`   INT UNSIGNED NULL,
  `tax_minor`     BIGINT       NOT NULL DEFAULT 0,
  `total_minor`   BIGINT       NOT NULL,
  `sort_order`    SMALLINT     NOT NULL DEFAULT 0,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ii_invoice` (`invoice_id`),
  CONSTRAINT `fk_ii_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ii_tenant`  FOREIGN KEY (`tenant_id`)  REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_ii_taxrate` FOREIGN KEY (`tax_rate_id`) REFERENCES `tax_rates`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quotations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `quote_number` VARCHAR(40) NULL,
  `prospect_name` VARCHAR(200) NOT NULL,
  `prospect_email` VARCHAR(254) NOT NULL,
  `currency_code` CHAR(3) NOT NULL DEFAULT 'KES',
  `subtotal_minor` BIGINT NOT NULL DEFAULT 0,
  `total_minor` BIGINT NOT NULL DEFAULT 0,
  `message` TEXT NULL,
  `status` ENUM('draft','sent','accepted','declined','expired') NOT NULL DEFAULT 'draft',
  `valid_until` DATE NULL,
  `email_queued_at` DATETIME NULL,
  `created_by` INT UNSIGNED NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_quotation_number` (`tenant_id`,`quote_number`),
  KEY `idx_quotation_tenant_status` (`tenant_id`,`status`),
  CONSTRAINT `fk_quotation_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `quotation_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `quotation_id` INT UNSIGNED NOT NULL,
  `description` VARCHAR(300) NOT NULL,
  `quantity` DECIMAL(10,3) NOT NULL DEFAULT 1.000,
  `unit_price_minor` BIGINT NOT NULL,
  `total_minor` BIGINT NOT NULL,
  `sort_order` SMALLINT NOT NULL DEFAULT 0,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_quotation_item_quote` (`quotation_id`),
  CONSTRAINT `fk_quotation_item_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_quotation_item_quote` FOREIGN KEY (`quotation_id`) REFERENCES `quotations`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `credit_notes` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NOT NULL,
  `uuid`           CHAR(36)     NOT NULL,
  `invoice_id`     INT UNSIGNED NOT NULL,
  `amount_minor`   BIGINT       NOT NULL,
  `currency_code`  CHAR(3)      NOT NULL DEFAULT 'KES',
  `reason`         TEXT         NOT NULL,
  `issued_by`      INT UNSIGNED NULL,
  `issued_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cn_uuid` (`uuid`),
  KEY `idx_cn_invoice` (`invoice_id`),
  CONSTRAINT `fk_cn_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`),
  CONSTRAINT `fk_cn_tenant`  FOREIGN KEY (`tenant_id`)  REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `wallets` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NOT NULL,
  `customer_id`    INT UNSIGNED NOT NULL,
  `currency_code`  CHAR(3)      NOT NULL DEFAULT 'KES',
  `balance_minor`  BIGINT       NOT NULL DEFAULT 0 COMMENT 'Must equal SUM of ledger entries, verified nightly',
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_wallet_customer` (`tenant_id`,`customer_id`,`currency_code`),
  CONSTRAINT `fk_wallet_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  CONSTRAINT `fk_wallet_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `wallet_ledger` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED    NOT NULL,
  `wallet_id`      INT UNSIGNED    NOT NULL,
  `type`           VARCHAR(60)     NOT NULL COMMENT 'credit|debit|reversal|adjustment|fee|refund',
  `amount_minor`   BIGINT          NOT NULL COMMENT 'positive = credit, negative = debit',
  `balance_after`  BIGINT          NOT NULL COMMENT 'wallet balance after this entry',
  `reference_type` VARCHAR(60)     NULL COMMENT 'invoice|payment|payout|manual',
  `reference_id`   INT UNSIGNED    NULL,
  `description`    VARCHAR(300)    NOT NULL,
  `reversal_of`    BIGINT UNSIGNED NULL COMMENT 'points to ledger entry being reversed',
  `created_by`     INT UNSIGNED    NULL,
  `created_at`     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wl_wallet`    (`wallet_id`),
  KEY `idx_wl_tenant`    (`tenant_id`),
  KEY `idx_wl_reference` (`reference_type`,`reference_id`),
  CONSTRAINT `fk_wl_wallet` FOREIGN KEY (`wallet_id`) REFERENCES `wallets`(`id`),
  CONSTRAINT `fk_wl_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Immutable append-only ledger. Never UPDATE or DELETE rows. Use reversal entries.';

CREATE TABLE IF NOT EXISTS `payments` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL,
  `uuid`             CHAR(36)     NOT NULL,
  `customer_id`      INT UNSIGNED NOT NULL,
  `invoice_id`       INT UNSIGNED NULL,
  `amount_minor`     BIGINT       NOT NULL,
  `currency_code`    CHAR(3)      NOT NULL DEFAULT 'KES',
  `method`           VARCHAR(50)  NOT NULL COMMENT 'cash|bank|mpesa|airtel|mtn_momo|card|wallet',
  `provider`         VARCHAR(80)  NULL,
  `provider_ref`     VARCHAR(200) NULL COMMENT 'Provider transaction ID',
  `account_ref`      VARCHAR(100) NULL COMMENT 'Paybill account number entered by customer',
  `status`           ENUM('pending','completed','failed','reversed','refunded') NOT NULL DEFAULT 'pending',
  `received_at`      DATETIME     NULL,
  `recorded_by`      INT UNSIGNED NULL COMMENT 'NULL = automated',
  `wallet_ledger_id` BIGINT UNSIGNED NULL,
  `receipt_pdf_path` VARCHAR(500) NULL,
  `notes`            TEXT         NULL,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pay_uuid`             (`uuid`),
  UNIQUE KEY `uq_pay_provider_ref`     (`tenant_id`,`provider`,`provider_ref`),
  KEY `idx_pay_customer`   (`customer_id`),
  KEY `idx_pay_invoice`    (`invoice_id`),
  KEY `idx_pay_status`     (`status`),
  KEY `idx_pay_method`     (`method`),
  CONSTRAINT `fk_pay_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_pay_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  CONSTRAINT `fk_pay_invoice`  FOREIGN KEY (`invoice_id`)  REFERENCES `invoices`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `momo_requests` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `provider`        VARCHAR(80)  NOT NULL,
  `type`            ENUM('stk_push','c2b','b2c','status_query','reversal','balance') NOT NULL,
  `msisdn`          VARCHAR(30)  NULL,
  `amount_minor`    BIGINT       NOT NULL DEFAULT 0,
  `currency_code`   CHAR(3)      NOT NULL,
  `account_ref`     VARCHAR(100) NULL,
  `description`     VARCHAR(150) NULL,
  `provider_request_id` VARCHAR(200) NULL,
  `status`          ENUM('pending','success','failed','cancelled','timeout','duplicate') NOT NULL DEFAULT 'pending',
  `callback_received_at` DATETIME NULL,
  `result_code`     VARCHAR(20)  NULL,
  `result_desc`     VARCHAR(300) NULL,
  `payment_id`      INT UNSIGNED NULL,
  `retry_count`     TINYINT      NOT NULL DEFAULT 0,
  `retry_after`     DATETIME     NULL,
  `expires_at`      DATETIME     NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mr_tenant`    (`tenant_id`),
  KEY `idx_mr_provider_ref` (`provider`,`provider_request_id`),
  KEY `idx_mr_status`    (`status`),
  CONSTRAINT `fk_mr_tenant`  FOREIGN KEY (`tenant_id`)  REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_mr_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `momo_callbacks_log` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`     INT UNSIGNED    NOT NULL,
  `provider`      VARCHAR(80)     NOT NULL,
  `request_id`    INT UNSIGNED    NULL,
  `raw_body`      MEDIUMTEXT      NOT NULL,
  `ip_address`    VARCHAR(45)     NOT NULL,
  `verified`      TINYINT(1)      NOT NULL DEFAULT 0,
  `processed`     TINYINT(1)      NOT NULL DEFAULT 0,
  `error`         TEXT            NULL,
  `received_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mcl_request` (`request_id`),
  KEY `idx_mcl_tenant`  (`tenant_id`),
  CONSTRAINT `fk_mcl_tenant`  FOREIGN KEY (`tenant_id`)  REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_mcl_request` FOREIGN KEY (`request_id`) REFERENCES `momo_requests`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `unallocated_payments` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NOT NULL,
  `payment_id`     INT UNSIGNED NOT NULL,
  `reason`         VARCHAR(200) NOT NULL COMMENT 'wrong_ref|no_match|duplicate|other',
  `raw_account_ref` VARCHAR(100) NULL,
  `sender_msisdn`  VARCHAR(30)  NULL,
  `allocated_at`   DATETIME     NULL,
  `allocated_by`   INT UNSIGNED NULL,
  `allocated_to_invoice_id` INT UNSIGNED NULL,
  `allocated_to_customer_id` INT UNSIGNED NULL,
  `allocation_notes` TEXT       NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_up_tenant`  (`tenant_id`),
  KEY `idx_up_payment` (`payment_id`),
  CONSTRAINT `fk_up_tenant`  FOREIGN KEY (`tenant_id`)  REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_up_payment` FOREIGN KEY (`payment_id`) REFERENCES `payments`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `cash_handovers` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NOT NULL,
  `driver_id`      INT UNSIGNED NULL,
  `collector_id`   INT UNSIGNED NULL,
  `route_id`       INT UNSIGNED NULL,
  `handover_date`  DATE         NOT NULL,
  `expected_minor` BIGINT       NOT NULL,
  `actual_minor`   BIGINT       NOT NULL,
  `variance_minor` BIGINT       NOT NULL COMMENT 'actual - expected, can be negative',
  `currency_code`  CHAR(3)      NOT NULL DEFAULT 'KES',
  `received_by`    INT UNSIGNED NULL,
  `signed_at`      DATETIME     NULL,
  `notes`          TEXT         NULL,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ch_tenant` (`tenant_id`),
  KEY `idx_ch_date`   (`handover_date`),
  CONSTRAINT `fk_ch_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payout_batches` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `provider`        VARCHAR(80)  NOT NULL,
  `status`          ENUM('draft','pending_approval','approved','processing','completed','paid','partial','failed','cancelled') NOT NULL DEFAULT 'draft',
  `reference`       VARCHAR(80) NULL,
  `period_start`    DATE NULL,
  `period_end`      DATE NULL,
  `paid_at`         DATETIME NULL,
  `total_minor`     BIGINT       NOT NULL DEFAULT 0,
  `currency_code`   CHAR(3)      NOT NULL DEFAULT 'KES',
  `item_count`      INT          NOT NULL DEFAULT 0,
  `created_by`      INT UNSIGNED NOT NULL,
  `approved_by`     INT UNSIGNED NULL COMMENT 'Maker-checker: approver != creator',
  `approved_at`     DATETIME     NULL,
  `submitted_at`    DATETIME     NULL,
  `completed_at`    DATETIME     NULL,
  `provider_batch_ref` VARCHAR(200) NULL,
  `notes`           TEXT         NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pb_tenant`  (`tenant_id`),
  KEY `idx_pb_status`  (`status`),
  CONSTRAINT `fk_pb_tenant`    FOREIGN KEY (`tenant_id`)  REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_pb_creator`   FOREIGN KEY (`created_by`) REFERENCES `users`(`id`),
  CONSTRAINT `fk_pb_approver`  FOREIGN KEY (`approved_by`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payout_items` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `batch_id`        INT UNSIGNED NOT NULL,
  `collector_id`    INT UNSIGNED NULL,
  `driver_id`       INT UNSIGNED NULL,
  `msisdn`          VARCHAR(30)  NOT NULL,
  `recipient_name`  VARCHAR(150) NOT NULL,
  `amount_minor`    BIGINT       NOT NULL,
  `currency_code`   CHAR(3)      NOT NULL DEFAULT 'KES',
  `description`     VARCHAR(255) NULL,
  `status`          ENUM('pending','processing','sent','paid','completed','failed','reversed') NOT NULL DEFAULT 'pending',
  `payout_batch_id` INT UNSIGNED NULL,
  `collector_phone` VARCHAR(30) NULL,
  `earning_ids`     TEXT NULL,
  `error_message`   VARCHAR(500) NULL,
  `paid_at`         DATETIME NULL,
  `payment_method`  VARCHAR(40) NULL,
  `paid_by`         INT UNSIGNED NULL,
  `provider_ref`    VARCHAR(200) NULL,
  `result_code`     VARCHAR(20)  NULL,
  `result_desc`     VARCHAR(300) NULL,
  `completed_at`    DATETIME     NULL,
  `sms_receipt_sent` TINYINT(1)  NOT NULL DEFAULT 0,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pi_batch`   (`batch_id`),
  KEY `idx_pi_tenant`  (`tenant_id`),
  CONSTRAINT `fk_pi_batch`  FOREIGN KEY (`batch_id`)  REFERENCES `payout_batches`(`id`),
  CONSTRAINT `fk_pi_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tax_invoice_queue` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `invoice_id`   INT UNSIGNED NOT NULL,
  `adapter_key`  VARCHAR(50)  NOT NULL,
  `status`       ENUM('pending','processing','submitted','accepted','failed','manual_export') NOT NULL DEFAULT 'pending',
  `attempts`     TINYINT      NOT NULL DEFAULT 0,
  `next_retry`   DATETIME     NULL,
  `last_error`   TEXT         NULL,
  `response_raw` MEDIUMTEXT   NULL,
  `control_unit_data` JSON    NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tiq_invoice` (`invoice_id`),
  KEY `idx_tiq_status`  (`status`),
  CONSTRAINT `fk_tiq_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`),
  CONSTRAINT `fk_tiq_tenant`  FOREIGN KEY (`tenant_id`)  REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `exchange_rates` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `base_currency` CHAR(3)     NOT NULL,
  `quote_currency` CHAR(3)    NOT NULL,
  `rate`         DECIMAL(20,8) NOT NULL,
  `source`       VARCHAR(50)  NOT NULL DEFAULT 'manual',
  `fetched_at`   DATETIME     NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_er_pair` (`base_currency`,`quote_currency`,`fetched_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Platform reporting only. Never used for billing calculations.';


-- ============================================================
-- SECTION 11: NOTIFICATIONS, SMS, USSD, TICKETS, DUMPING
-- ============================================================

CREATE TABLE IF NOT EXISTS `notification_templates` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NULL,
  `slug`         VARCHAR(120) NOT NULL,
  `channel`      ENUM('email','sms','in_app','push','whatsapp') NOT NULL,
  `locale_code`  VARCHAR(10)  NOT NULL DEFAULT 'en',
  `subject`      VARCHAR(255) NULL,
  `body`         TEXT         NOT NULL,
  `status`       ENUM('machine_draft','needs_review','approved') NOT NULL DEFAULT 'approved',
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_nt_tenant_slug_channel_locale` (`tenant_id`,`slug`,`channel`,`locale_code`),
  KEY `idx_nt_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED    NOT NULL,
  `user_id`      INT UNSIGNED    NULL,
  `customer_id`  INT UNSIGNED    NULL,
  `channel`      ENUM('email','sms','in_app','push','whatsapp') NOT NULL,
  `subject`      VARCHAR(255)    NULL,
  `body`         TEXT            NOT NULL,
  `locale`       VARCHAR(10)     NOT NULL DEFAULT 'en',
  `is_read`      TINYINT(1)      NOT NULL DEFAULT 0,
  `read_at`      DATETIME        NULL,
  `created_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_notif_user`    (`user_id`,`is_read`),
  KEY `idx_notif_customer` (`customer_id`),
  KEY `idx_notif_tenant`  (`tenant_id`),
  CONSTRAINT `fk_notif_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_notif_user`     FOREIGN KEY (`user_id`)     REFERENCES `users`(`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_notif_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notification_queue` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED    NOT NULL,
  `template_slug`   VARCHAR(120)    NULL,
  `channel`         ENUM('email','sms','push','whatsapp') NOT NULL,
  `recipient`       VARCHAR(254)    NOT NULL COMMENT 'email or E.164 phone',
  `locale`          VARCHAR(10)     NOT NULL DEFAULT 'en',
  `subject`         VARCHAR(255)    NULL,
  `body`            TEXT            NOT NULL,
  `status`          ENUM('pending','processing','sent','failed','cancelled') NOT NULL DEFAULT 'pending',
  `attempts`        TINYINT         NOT NULL DEFAULT 0,
  `next_attempt_at` DATETIME        NULL,
  `sent_at`         DATETIME        NULL,
  `error`           TEXT            NULL,
  `reference_type`  VARCHAR(60)     NULL,
  `reference_id`    INT UNSIGNED    NULL,
  `created_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_nq_status`  (`status`,`next_attempt_at`),
  KEY `idx_nq_tenant`  (`tenant_id`),
  CONSTRAINT `fk_nq_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sms_outbox` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`     INT UNSIGNED    NOT NULL,
  `queue_id`      BIGINT UNSIGNED NULL,
  `msisdn`        VARCHAR(30)     NOT NULL,
  `sender_id`     VARCHAR(20)     NULL,
  `body`          TEXT            NOT NULL,
  `locale`        VARCHAR(10)     NOT NULL DEFAULT 'en',
  `encoding`      ENUM('gsm7','ucs2') NOT NULL DEFAULT 'gsm7',
  `segment_count` TINYINT         NOT NULL DEFAULT 1,
  `provider`      VARCHAR(80)     NULL,
  `provider_ref`  VARCHAR(200)    NULL,
  `status`        ENUM('pending','sent','delivered','failed','opted_out') NOT NULL DEFAULT 'pending',
  `sent_at`       DATETIME        NULL,
  `delivered_at`  DATETIME        NULL,
  `cost_minor`    BIGINT          NULL,
  `currency_code` CHAR(3)         NULL,
  `error`         TEXT            NULL,
  `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sms_out_msisdn`  (`msisdn`),
  KEY `idx_sms_out_tenant`  (`tenant_id`),
  KEY `idx_sms_out_status`  (`status`),
  CONSTRAINT `fk_sout_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sms_inbox` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`     INT UNSIGNED    NOT NULL,
  `msisdn`        VARCHAR(30)     NOT NULL,
  `body`          TEXT            NOT NULL,
  `provider`      VARCHAR(80)     NULL,
  `provider_ref`  VARCHAR(200)    NULL,
  `keyword`       VARCHAR(50)     NULL COMMENT 'matched inbound keyword',
  `processed`     TINYINT(1)      NOT NULL DEFAULT 0,
  `received_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sms_in_tenant`   (`tenant_id`),
  KEY `idx_sms_in_msisdn`   (`msisdn`),
  KEY `idx_sms_in_processed` (`processed`),
  CONSTRAINT `fk_sinbox_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sms_delivery_reports` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`     INT UNSIGNED    NOT NULL,
  `outbox_id`     BIGINT UNSIGNED NULL,
  `provider_ref`  VARCHAR(200)    NOT NULL,
  `status`        VARCHAR(30)     NOT NULL,
  `received_at`   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `raw_payload`   TEXT            NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sdr_outbox`  (`outbox_id`),
  KEY `idx_sdr_tenant`  (`tenant_id`),
  CONSTRAINT `fk_sdr_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ussd_sessions` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED  NOT NULL,
  `session_id`   VARCHAR(100)  NOT NULL COMMENT 'Provider session ID',
  `msisdn`       VARCHAR(30)   NOT NULL,
  `service_code` VARCHAR(20)   NULL,
  `state`        VARCHAR(100)  NOT NULL DEFAULT 'start',
  `data`         JSON          NULL COMMENT 'session context bag',
  `locale`       VARCHAR(10)   NOT NULL DEFAULT 'en',
  `input_history` TEXT         NULL COMMENT 'for back navigation',
  `is_active`    TINYINT(1)    NOT NULL DEFAULT 1,
  `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `expires_at`   DATETIME      NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ussd_session_id` (`session_id`),
  KEY `idx_ussd_msisdn`  (`tenant_id`,`msisdn`),
  KEY `idx_ussd_expires` (`expires_at`),
  CONSTRAINT `fk_ussd_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ussd_menus` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NULL,
  `menu_key`     VARCHAR(100) NOT NULL,
  `locale_code`  VARCHAR(10)  NOT NULL DEFAULT 'en',
  `title`        VARCHAR(200) NOT NULL,
  `options`      JSON         NOT NULL COMMENT '[{key,label,next_state,condition}]',
  `max_length`   SMALLINT     NOT NULL DEFAULT 160,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ussd_menu` (`tenant_id`,`menu_key`,`locale_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `keyword_aliases` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NULL,
  `locale_code`  VARCHAR(10)  NOT NULL,
  `action`       VARCHAR(60)  NOT NULL COMMENT 'pay|balance|missed|stop|register|...',
  `keyword`      VARCHAR(50)  NOT NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ka_tenant_locale` (`tenant_id`,`locale_code`,`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `tickets` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `reference`       VARCHAR(30)  NOT NULL,
  `customer_id`     INT UNSIGNED NULL,
  `user_id`         INT UNSIGNED NULL COMMENT 'internal user if raised internally',
  `category`        VARCHAR(80)  NOT NULL,
  `priority`        ENUM('low','medium','high','urgent') NOT NULL DEFAULT 'medium',
  `subject`         VARCHAR(255) NOT NULL,
  `status`          ENUM('open','in_progress','pending_customer','resolved','closed') NOT NULL DEFAULT 'open',
  `assigned_to`     INT UNSIGNED NULL,
  `sla_deadline`    DATETIME     NULL,
  `resolved_at`     DATETIME     NULL,
  `closed_at`       DATETIME     NULL,
  `satisfaction`    TINYINT      NULL COMMENT '1-5 rating',
  `origin`          ENUM('web','ussd','sms','email','api') NOT NULL DEFAULT 'web',
  `locale`          VARCHAR(10)  NOT NULL DEFAULT 'en',
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`      DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ticket_ref` (`tenant_id`,`reference`),
  KEY `idx_ticket_customer`  (`customer_id`),
  KEY `idx_ticket_status`    (`status`),
  KEY `idx_ticket_tenant`    (`tenant_id`),
  CONSTRAINT `fk_tick_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_tick_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ticket_replies` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `ticket_id`    INT UNSIGNED NOT NULL,
  `user_id`      INT UNSIGNED NULL,
  `customer_id`  INT UNSIGNED NULL,
  `body`         TEXT         NOT NULL,
  `is_internal`  TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tr_ticket` (`ticket_id`),
  CONSTRAINT `fk_tr_ticket` FOREIGN KEY (`ticket_id`) REFERENCES `tickets`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_treply_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `dumping_reports` (
  `id`              INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED  NOT NULL,
  `reference`       VARCHAR(30)   NOT NULL,
  `reported_by_user_id` INT UNSIGNED NULL,
  `reported_by_phone` VARCHAR(30) NULL,
  `description`     TEXT          NOT NULL,
  `photo_path`      VARCHAR(500)  NULL,
  `after_photo_path` VARCHAR(500) NULL,
  `lat`             DECIMAL(10,7) NULL,
  `lng`             DECIMAL(10,7) NULL,
  `plus_code`       VARCHAR(20)   NULL,
  `landmark`        VARCHAR(300)  NULL,
  `status`          ENUM('reported','assigned','in_progress','cleaned','closed') NOT NULL DEFAULT 'reported',
  `assigned_to`     INT UNSIGNED  NULL,
  `origin`          ENUM('web','ussd','sms','api') NOT NULL DEFAULT 'web',
  `created_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_dr_ref` (`tenant_id`,`reference`),
  KEY `idx_dr_tenant` (`tenant_id`),
  KEY `idx_dr_status` (`status`),
  CONSTRAINT `fk_dr_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 12: COMMUNITY, REWARDS, CONTENT
-- ============================================================

CREATE TABLE IF NOT EXISTS `announcements` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `title`        VARCHAR(255) NOT NULL,
  `translations` JSON         NULL,
  `body`         TEXT         NOT NULL,
  `type`         ENUM('general','disruption','alert') NOT NULL DEFAULT 'general',
  `audience`     ENUM('all','customers','drivers','collectors') NOT NULL DEFAULT 'all',
  `published_at` DATETIME     NULL,
  `expires_at`   DATETIME     NULL,
  `is_pinned`    TINYINT(1)   NOT NULL DEFAULT 0,
  `created_by`   INT UNSIGNED NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ann_tenant` (`tenant_id`),
  KEY `idx_ann_pinned` (`is_pinned`),
  CONSTRAINT `fk_ann_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `faqs` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NULL,
  `locale_code`  VARCHAR(10)  NOT NULL DEFAULT 'en',
  `question`     VARCHAR(500) NOT NULL,
  `answer`       TEXT         NOT NULL,
  `translations` JSON         NULL,
  `category`     VARCHAR(80)  NULL,
  `sort_order`   SMALLINT     NOT NULL DEFAULT 0,
  `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_faq_tenant_locale` (`tenant_id`,`locale_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `sorting_guide_items` (
  `id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`         INT UNSIGNED NULL,
  `locale_code`       VARCHAR(10)  NOT NULL DEFAULT 'en',
  `waste_category_id` INT UNSIGNED NOT NULL,
  `item_name`         VARCHAR(200) NOT NULL,
  `translations`      JSON         NULL,
  `synonyms`          JSON         NULL COMMENT '["plastic bottle","PET bottle"]',
  `pictogram_key`     VARCHAR(80)  NULL,
  `how_to_dispose`    TEXT         NOT NULL,
  `is_recyclable`     TINYINT(1)   NOT NULL DEFAULT 0,
  `is_hazardous`      TINYINT(1)   NOT NULL DEFAULT 0,
  `sort_order`        SMALLINT     NOT NULL DEFAULT 0,
  `is_active`         TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sgi_category`     (`waste_category_id`),
  KEY `idx_sgi_tenant_locale` (`tenant_id`,`locale_code`),
  FULLTEXT KEY `ft_sgi_item` (`item_name`,`how_to_dispose`),
  CONSTRAINT `fk_sgi_category` FOREIGN KEY (`waste_category_id`) REFERENCES `waste_categories`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reward_rules` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `name`         VARCHAR(150) NOT NULL,
  `trigger`      VARCHAR(80)  NOT NULL COMMENT 'collection_verified|sorting_bonus|referral|...',
  `points`       INT          NOT NULL DEFAULT 0,
  `conditions`   JSON         NULL,
  `valid_from`   DATE         NULL,
  `valid_until`  DATE         NULL,
  `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rr_tenant` (`tenant_id`),
  CONSTRAINT `fk_rr_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reward_points` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED    NOT NULL,
  `customer_id`     INT UNSIGNED    NOT NULL,
  `rule_id`         INT UNSIGNED    NULL,
  `type`            ENUM('earn','redeem','expire','adjust') NOT NULL DEFAULT 'earn',
  `points`          INT             NOT NULL,
  `balance_after`   INT             NOT NULL,
  `reference_type`  VARCHAR(60)     NULL,
  `reference_id`    INT UNSIGNED    NULL,
  `expires_at`      DATE            NULL,
  `notes`           TEXT            NULL,
  `created_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rp_customer` (`tenant_id`,`customer_id`),
  CONSTRAINT `fk_rp_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  CONSTRAINT `fk_rp_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reward_catalogue` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `name`         VARCHAR(200) NOT NULL,
  `translations` JSON         NULL,
  `type`         ENUM('bill_credit','voucher','other') NOT NULL DEFAULT 'bill_credit',
  `points_cost`  INT          NOT NULL,
  `value_minor`  BIGINT       NULL COMMENT 'monetary value if type=bill_credit',
  `currency_code` CHAR(3)     NULL,
  `stock`        INT          NULL COMMENT 'NULL = unlimited',
  `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rc_tenant` (`tenant_id`),
  CONSTRAINT `fk_rc_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `redemptions` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `customer_id`     INT UNSIGNED NOT NULL,
  `catalogue_id`    INT UNSIGNED NOT NULL,
  `points_spent`    INT          NOT NULL,
  `status`          ENUM('pending','fulfilled','cancelled') NOT NULL DEFAULT 'pending',
  `fulfilled_at`    DATETIME     NULL,
  `notes`           TEXT         NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_red_customer` (`tenant_id`,`customer_id`),
  CONSTRAINT `fk_red_customer`   FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`),
  CONSTRAINT `fk_red_catalogue`  FOREIGN KEY (`catalogue_id`) REFERENCES `reward_catalogue`(`id`),
  CONSTRAINT `fk_red_tenant`     FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 13: COLLECTORS, AGGREGATION, EPR, CUSTODY
-- ============================================================

CREATE TABLE IF NOT EXISTS `collectors` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `user_id`         INT UNSIGNED NOT NULL,
  `type`            ENUM('individual','group','cbo','company') NOT NULL DEFAULT 'individual',
  `phone`           VARCHAR(30)  NOT NULL COMMENT 'E.164',
  `alt_phone`       VARCHAR(30)  NULL,
  `national_id`     VARCHAR(50)  NULL,
  `momo_number`     VARCHAR(30)  NULL COMMENT 'Payout number, E.164',
  `momo_name`       VARCHAR(150) NULL,
  `momo_provider`   VARCHAR(80)  NULL,
  `permit_number`   VARCHAR(100) NULL,
  `zones`           JSON         NULL COMMENT '[zone_id, ...]',
  `status`          ENUM('pending','active','suspended','inactive') NOT NULL DEFAULT 'pending',
  `approved_by`     INT UNSIGNED NULL,
  `approved_at`     DATETIME     NULL,
  `quality_score`   DECIMAL(5,2) NOT NULL DEFAULT 0.00 COMMENT '0-100',
  `registered_via`  ENUM('web','ussd','import') NOT NULL DEFAULT 'web',
  `notes`           TEXT         NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at`      DATETIME     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_coll_tenant_phone` (`tenant_id`,`phone`),
  KEY `idx_coll_tenant`  (`tenant_id`),
  KEY `idx_coll_user`    (`user_id`),
  KEY `idx_coll_status`  (`status`),
  CONSTRAINT `fk_coll_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_coll_user`   FOREIGN KEY (`user_id`)   REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `collector_assignments` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `collector_id`    INT UNSIGNED NOT NULL,
  `collection_task_id` INT UNSIGNED NOT NULL,
  `status`          ENUM('assigned','accepted','completed','cancelled') NOT NULL DEFAULT 'assigned',
  `assigned_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `accepted_at`     DATETIME     NULL,
  `completed_at`    DATETIME     NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ca_collector` (`collector_id`),
  KEY `idx_ca_task`      (`collection_task_id`),
  CONSTRAINT `fk_ca_collector` FOREIGN KEY (`collector_id`) REFERENCES `collectors`(`id`),
  CONSTRAINT `fk_ca_task`      FOREIGN KEY (`collection_task_id`) REFERENCES `collection_tasks`(`id`),
  CONSTRAINT `fk_ca_tenant`    FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `collector_earnings` (
  `id`               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED    NOT NULL,
  `collector_id`     INT UNSIGNED    NOT NULL,
  `type`             VARCHAR(60)     NOT NULL COMMENT 'per_pickup|per_kg|per_material|quality_bonus',
  `amount_minor`     BIGINT          NOT NULL,
  `currency_code`    CHAR(3)         NOT NULL DEFAULT 'KES',
  `balance_after`    BIGINT          NOT NULL,
  `status`           ENUM('pending','approved','paid','reversed') NOT NULL DEFAULT 'pending',
  `reference_type`   VARCHAR(60)     NULL,
  `reference_id`     INT UNSIGNED    NULL,
  `payout_item_id`   INT UNSIGNED    NULL,
  `payout_batch_id`  INT UNSIGNED    NULL,
  `approved_by`      INT UNSIGNED    NULL,
  `approved_at`      DATETIME        NULL,
  `paid_at`          DATETIME        NULL,
  `description`      VARCHAR(255)    NULL,
  `created_at`       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ce_collector` (`tenant_id`,`collector_id`),
  KEY `idx_ce_status`    (`status`),
  CONSTRAINT `fk_ce_collector` FOREIGN KEY (`collector_id`) REFERENCES `collectors`(`id`),
  CONSTRAINT `fk_ce_tenant`    FOREIGN KEY (`tenant_id`)    REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `collector_scores` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NOT NULL,
  `collector_id`   INT UNSIGNED NOT NULL,
  `period_start`   DATE         NOT NULL,
  `period_end`     DATE         NOT NULL,
  `completion_pct` DECIMAL(5,2) NOT NULL DEFAULT 0,
  `complaint_count` SMALLINT    NOT NULL DEFAULT 0,
  `sorting_quality_avg` DECIMAL(5,2) NULL,
  `overall_score`  DECIMAL(5,2) NOT NULL DEFAULT 0,
  `calculated_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cs_collector` (`tenant_id`,`collector_id`),
  CONSTRAINT `fk_cs_collector` FOREIGN KEY (`collector_id`) REFERENCES `collectors`(`id`),
  CONSTRAINT `fk_cs_tenant`    FOREIGN KEY (`tenant_id`)    REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `aggregation_centres` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED  NOT NULL,
  `name`         VARCHAR(200)  NOT NULL,
  `admin_area_id` INT UNSIGNED NULL,
  `lat`          DECIMAL(10,7) NULL,
  `lng`          DECIMAL(10,7) NULL,
  `contact_name` VARCHAR(150)  NULL,
  `contact_phone` VARCHAR(30)  NULL,
  `capacity_tons` DECIMAL(8,2) NULL,
  `is_active`    TINYINT(1)    NOT NULL DEFAULT 1,
  `notes`        TEXT          NULL,
  `created_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ac_tenant` (`tenant_id`),
  CONSTRAINT `fk_ac_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `material_price_lists` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NOT NULL,
  `centre_id`      INT UNSIGNED NULL,
  `waste_category_id` INT UNSIGNED NOT NULL,
  `material_name`  VARCHAR(100) NOT NULL,
  `price_per_kg_minor` BIGINT   NOT NULL,
  `currency_code`  CHAR(3)      NOT NULL DEFAULT 'KES',
  `valid_from`     DATE         NOT NULL,
  `valid_until`    DATE         NULL,
  `is_active`      TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mpl_tenant`   (`tenant_id`),
  KEY `idx_mpl_category` (`waste_category_id`),
  CONSTRAINT `fk_mpl_tenant`    FOREIGN KEY (`tenant_id`)       REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_mpl_category`  FOREIGN KEY (`waste_category_id`) REFERENCES `waste_categories`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `material_stock` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `centre_id`       INT UNSIGNED NOT NULL,
  `waste_category_id` INT UNSIGNED NOT NULL,
  `material_name`   VARCHAR(100) NOT NULL,
  `quantity_kg`     DECIMAL(12,3) NOT NULL DEFAULT 0,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ms_centre_material` (`centre_id`,`waste_category_id`,`material_name`),
  CONSTRAINT `fk_ms_centre`   FOREIGN KEY (`centre_id`)  REFERENCES `aggregation_centres`(`id`),
  CONSTRAINT `fk_ms_tenant`   FOREIGN KEY (`tenant_id`)  REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_ms_category` FOREIGN KEY (`waste_category_id`) REFERENCES `waste_categories`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `buyback_transactions` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `centre_id`       INT UNSIGNED NOT NULL,
  `collector_id`    INT UNSIGNED NULL,
  `waste_category_id` INT UNSIGNED NOT NULL,
  `material_name`   VARCHAR(100) NOT NULL,
  `weight_kg`       DECIMAL(10,3) NOT NULL,
  `price_per_kg_minor` BIGINT    NOT NULL,
  `total_minor`     BIGINT        NOT NULL,
  `currency_code`   CHAR(3)      NOT NULL DEFAULT 'KES',
  `payment_method`  VARCHAR(50)  NOT NULL DEFAULT 'cash',
  `payment_ref`     VARCHAR(200) NULL,
  `slip_photo_path` VARCHAR(500) NULL,
  `recorded_by`     INT UNSIGNED NULL,
  `weighed_at`      DATETIME     NOT NULL,
  `notes`           TEXT         NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_bt_tenant`    (`tenant_id`),
  KEY `idx_bt_collector` (`collector_id`),
  CONSTRAINT `fk_bt_centre`    FOREIGN KEY (`centre_id`)  REFERENCES `aggregation_centres`(`id`),
  CONSTRAINT `fk_bt_tenant`    FOREIGN KEY (`tenant_id`)  REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `custody_records` (
  `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED    NOT NULL,
  `chain_id`        CHAR(36)        NOT NULL COMMENT 'UUID grouping a chain',
  `sequence`        SMALLINT        NOT NULL COMMENT 'position in chain 1,2,3...',
  `from_entity_type` VARCHAR(50)    NULL COMMENT 'collector|aggregation_centre|recycler',
  `from_entity_id`  INT UNSIGNED    NULL,
  `to_entity_type`  VARCHAR(50)     NULL,
  `to_entity_id`    INT UNSIGNED    NULL,
  `waste_category_id` INT UNSIGNED  NOT NULL,
  `material_name`   VARCHAR(100)    NULL,
  `weight_kg`       DECIMAL(12,3)   NOT NULL,
  `transfer_date`   DATETIME        NOT NULL,
  `photo_path`      VARCHAR(500)    NULL,
  `notes`           TEXT            NULL,
  `content_hash`    CHAR(64)        NOT NULL COMMENT 'SHA-256 of this record content',
  `prev_hash`       CHAR(64)        NULL     COMMENT 'SHA-256 of previous record in chain',
  `created_by`      INT UNSIGNED    NULL,
  `created_at`      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cr_chain`    (`chain_id`,`sequence`),
  KEY `idx_cr_tenant`   (`tenant_id`),
  KEY `idx_cr_category` (`waste_category_id`),
  CONSTRAINT `fk_cr_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_cr_category` FOREIGN KEY (`waste_category_id`) REFERENCES `waste_categories`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `producers` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NULL,
  `name`         VARCHAR(200) NOT NULL,
  `tax_id`       VARCHAR(80)  NULL,
  `contact_email` VARCHAR(254) NULL,
  `contact_phone` VARCHAR(30) NULL,
  `product_categories` JSON   NULL,
  `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_prod_tenant` (`tenant_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `epr_reports` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `producer_id`     INT UNSIGNED NOT NULL,
  `period_start`    DATE         NOT NULL,
  `period_end`      DATE         NOT NULL,
  `totals_json`     JSON         NOT NULL COMMENT '{material: {collected_kg, recycled_kg}}',
  `chain_ids`       JSON         NULL COMMENT '[uuid, ...]',
  `status`          ENUM('draft','submitted','accepted','rejected') NOT NULL DEFAULT 'draft',
  `submitted_at`    DATETIME     NULL,
  `notes`           TEXT         NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_epr_tenant`    (`tenant_id`),
  KEY `idx_epr_producer`  (`producer_id`),
  CONSTRAINT `fk_epr_tenant`    FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_epr_producer`  FOREIGN KEY (`producer_id`) REFERENCES `producers`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `epr_certificates` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL,
  `report_id`       INT UNSIGNED NOT NULL,
  `verify_code`     CHAR(32)     NOT NULL COMMENT 'unique token for public verification URL',
  `pdf_path`        VARCHAR(500) NULL,
  `issued_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `issued_by`       INT UNSIGNED NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_eprc_verify` (`verify_code`),
  KEY `idx_eprc_report` (`report_id`),
  CONSTRAINT `fk_eprc_report` FOREIGN KEY (`report_id`) REFERENCES `epr_reports`(`id`),
  CONSTRAINT `fk_eprc_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `permits` (
  `id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`       INT UNSIGNED NOT NULL COMMENT 'Regulating county tenant',
  `operator_tenant_id` INT UNSIGNED NOT NULL COMMENT 'Operator being licensed',
  `permit_type`     VARCHAR(80)  NOT NULL,
  `permit_number`   VARCHAR(100) NOT NULL,
  `issued_at`       DATE         NOT NULL,
  `expires_at`      DATE         NULL,
  `status`          ENUM('active','expired','revoked','suspended') NOT NULL DEFAULT 'active',
  `conditions`      TEXT         NULL,
  `issued_by`       INT UNSIGNED NULL,
  `revoked_by`      INT UNSIGNED NULL,
  `revoked_at`      DATETIME     NULL,
  `notes`           TEXT         NULL,
  `created_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_permit_no` (`tenant_id`,`permit_number`),
  KEY `idx_permit_tenant`    (`tenant_id`),
  KEY `idx_permit_operator`  (`operator_tenant_id`),
  CONSTRAINT `fk_permit_tenant`   FOREIGN KEY (`tenant_id`)          REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_permit_operator` FOREIGN KEY (`operator_tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `county_levies` (
  `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`        INT UNSIGNED NOT NULL COMMENT 'County tenant',
  `operator_tenant_id` INT UNSIGNED NOT NULL,
  `type`             ENUM('percentage','fixed') NOT NULL DEFAULT 'percentage',
  `rate`             DECIMAL(8,4) NOT NULL COMMENT 'pct or minor-unit amount',
  `currency_code`    CHAR(3)      NULL,
  `applies_to`       VARCHAR(80)  NOT NULL DEFAULT 'all_payments',
  `effective_from`   DATE         NOT NULL,
  `effective_until`  DATE         NULL,
  `is_active`        TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cl_tenant`    (`tenant_id`),
  KEY `idx_cl_operator`  (`operator_tenant_id`),
  CONSTRAINT `fk_cl_tenant`   FOREIGN KEY (`tenant_id`)          REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_cl_operator` FOREIGN KEY (`operator_tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `driver_end_of_day_reports` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `driver_id` INT UNSIGNED NOT NULL,
  `report_date` DATE NOT NULL,
  `odometer_end` DECIMAL(10,1) NULL,
  `cash_collected_minor` BIGINT NOT NULL DEFAULT 0,
  `notes` TEXT NULL,
  `submitted_by` INT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_driver_eod` (`tenant_id`,`driver_id`,`report_date`),
  KEY `idx_driver_eod_date` (`tenant_id`,`report_date`),
  CONSTRAINT `fk_deod_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_deod_driver` FOREIGN KEY (`driver_id`) REFERENCES `drivers`(`id`),
  CONSTRAINT `fk_deod_user` FOREIGN KEY (`submitted_by`) REFERENCES `users`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `platform_subscriptions` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `amount_minor` BIGINT NOT NULL DEFAULT 0,
  `currency_code` CHAR(3) NOT NULL DEFAULT 'KES',
  `next_invoice_date` DATE NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_platform_subscription_tenant` (`tenant_id`),
  CONSTRAINT `fk_platform_subscription_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `platform_invoices` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `period_start` DATE NOT NULL,
  `period_end` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `amount_minor` BIGINT NOT NULL,
  `currency_code` CHAR(3) NOT NULL DEFAULT 'KES',
  `status` ENUM('unpaid','paid','void') NOT NULL DEFAULT 'unpaid',
  `payment_reference` VARCHAR(150) NULL,
  `paid_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`), UNIQUE KEY `uq_platform_invoice_period` (`tenant_id`,`period_start`),
  CONSTRAINT `fk_platform_invoice_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 14: PRIVACY, WEBHOOKS, ATTACHMENTS, AUDIT
-- ============================================================

CREATE TABLE IF NOT EXISTS `consents` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`     INT UNSIGNED NOT NULL,
  `customer_id`   INT UNSIGNED NULL,
  `user_id`       INT UNSIGNED NULL,
  `purpose`       ENUM('sms','whatsapp','marketing','data_processing','data_sharing') NOT NULL,
  `granted`       TINYINT(1)   NOT NULL DEFAULT 1,
  `locale`        VARCHAR(10)  NOT NULL DEFAULT 'en',
  `version`       VARCHAR(20)  NOT NULL COMMENT 'Privacy policy version',
  `ip_address`    VARCHAR(45)  NULL,
  `channel`       ENUM('web','ussd','sms','api') NOT NULL DEFAULT 'web',
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cons_customer` (`customer_id`,`purpose`),
  KEY `idx_cons_tenant`   (`tenant_id`),
  CONSTRAINT `fk_cons_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_cons_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `data_requests` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `customer_id`  INT UNSIGNED NOT NULL,
  `type`         ENUM('export','erasure','correction','restriction') NOT NULL,
  `status`       ENUM('received','in_progress','completed','rejected') NOT NULL DEFAULT 'received',
  `requested_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `completed_at` DATETIME     NULL,
  `handled_by`   INT UNSIGNED NULL,
  `notes`        TEXT         NULL,
  `export_path`  VARCHAR(500) NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dr2_customer` (`customer_id`),
  KEY `idx_dr2_tenant`   (`tenant_id`),
  CONSTRAINT `fk_dr2_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_dr2_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `attachments` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NOT NULL,
  `reference_type` VARCHAR(60)  NOT NULL,
  `reference_id`   INT UNSIGNED NOT NULL,
  `filename`       VARCHAR(255) NOT NULL,
  `disk`           VARCHAR(30)  NOT NULL DEFAULT 'private',
  `path`           VARCHAR(500) NOT NULL,
  `mime_type`      VARCHAR(80)  NOT NULL,
  `size_bytes`     INT UNSIGNED NOT NULL,
  `is_sensitive`   TINYINT(1)   NOT NULL DEFAULT 0,
  `uploaded_by`    INT UNSIGNED NULL,
  `uploaded_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_att_ref`    (`reference_type`,`reference_id`),
  KEY `idx_att_tenant` (`tenant_id`),
  CONSTRAINT `fk_att_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `webhooks` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`     INT UNSIGNED NOT NULL,
  `url`           VARCHAR(500) NOT NULL,
  `events`        JSON         NOT NULL COMMENT '["invoice.paid","pickup.completed",...]',
  `secret`        VARCHAR(100) NULL COMMENT 'HMAC signing secret',
  `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
  `last_success_at` DATETIME   NULL,
  `last_failure_at` DATETIME   NULL,
  `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wh_tenant` (`tenant_id`),
  CONSTRAINT `fk_wh_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `webhook_deliveries` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`     INT UNSIGNED    NOT NULL,
  `webhook_id`    INT UNSIGNED    NOT NULL,
  `event`         VARCHAR(80)     NOT NULL,
  `payload`       MEDIUMTEXT      NOT NULL,
  `status`        ENUM('pending','sent','failed','cancelled') NOT NULL DEFAULT 'pending',
  `response_code` SMALLINT        NULL,
  `response_body` TEXT            NULL,
  `attempts`      TINYINT         NOT NULL DEFAULT 0,
  `next_retry`    DATETIME        NULL,
  `sent_at`       DATETIME        NULL,
  `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_wd_webhook`  (`webhook_id`),
  KEY `idx_wd_status`   (`status`,`next_retry`),
  CONSTRAINT `fk_wd_webhook` FOREIGN KEY (`webhook_id`) REFERENCES `webhooks`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_wd_tenant`  FOREIGN KEY (`tenant_id`)  REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED    NULL,
  `user_id`        INT UNSIGNED    NULL,
  `ip_address`     VARCHAR(45)     NOT NULL,
  `action`         VARCHAR(120)    NOT NULL,
  `subject_type`   VARCHAR(60)     NULL,
  `subject_id`     INT UNSIGNED    NULL,
  `before_json`    MEDIUMTEXT      NULL,
  `after_json`     MEDIUMTEXT      NULL,
  `notes`          TEXT            NULL,
  `created_at`     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_al_tenant`  (`tenant_id`),
  KEY `idx_al_user`    (`user_id`),
  KEY `idx_al_action`  (`action`),
  KEY `idx_al_subject` (`subject_type`,`subject_id`),
  KEY `idx_al_time`    (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `settings` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`  INT UNSIGNED NULL COMMENT 'NULL = global system setting',
  `group`      VARCHAR(60)  NOT NULL,
  `key`        VARCHAR(100) NOT NULL,
  `value`      TEXT         NULL,
  `type`       VARCHAR(20)  NOT NULL DEFAULT 'string',
  `updated_by` INT UNSIGNED NULL,
  `updated_at` DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_settings` (`tenant_id`,`group`,`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `migrations` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `migration`   VARCHAR(255) NOT NULL,
  `batch`       INT          NOT NULL,
  `run_at`      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_migration` (`migration`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================
-- SECTION 15: IOT EXTENSION LAYER
-- (Tables created now; populated only when iot_enabled=true)
-- ============================================================

CREATE TABLE IF NOT EXISTS `iot_gateways` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `uuid`         CHAR(36)     NOT NULL,
  `name`         VARCHAR(150) NOT NULL,
  `location`     VARCHAR(300) NULL,
  `lat`          DECIMAL(10,7) NULL,
  `lng`          DECIMAL(10,7) NULL,
  `protocol`     VARCHAR(50)  NOT NULL DEFAULT 'http',
  `status`       ENUM('active','inactive','error') NOT NULL DEFAULT 'active',
  `last_seen_at` DATETIME     NULL,
  `config_json`  JSON         NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_igw_uuid` (`uuid`),
  KEY `idx_igw_tenant` (`tenant_id`),
  CONSTRAINT `fk_igw_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `iot_device_types` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NULL,
  `name`         VARCHAR(100) NOT NULL,
  `driver_class` VARCHAR(150) NOT NULL,
  `metrics`      JSON         NULL COMMENT '["fill_level","temperature","battery"]',
  `config_schema` JSON        NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `iot_devices` (
  `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`           INT UNSIGNED NOT NULL,
  `uuid`                CHAR(36)     NOT NULL,
  `device_type_id`      INT UNSIGNED NOT NULL,
  `gateway_id`          INT UNSIGNED NULL,
  `name`                VARCHAR(150) NOT NULL,
  `serial`              VARCHAR(100) NULL,
  `status`              ENUM('active','inactive','error','decommissioned') NOT NULL DEFAULT 'inactive',
  `firmware_version`    VARCHAR(50)  NULL,
  `battery_pct`         TINYINT      NULL,
  `last_seen_at`        DATETIME     NULL,
  `linked_entity_type`  VARCHAR(30)  NULL COMMENT 'bin|vehicle|facility|location',
  `linked_entity_id`    INT UNSIGNED NULL,
  `config_json`         JSON         NULL,
  `created_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_iotdev_uuid` (`uuid`),
  KEY `idx_iotdev_tenant`  (`tenant_id`),
  KEY `idx_iotdev_type`    (`device_type_id`),
  KEY `idx_iotdev_gateway` (`gateway_id`),
  CONSTRAINT `fk_iotdev_tenant`  FOREIGN KEY (`tenant_id`)      REFERENCES `tenants`(`id`),
  CONSTRAINT `fk_iotdev_type`    FOREIGN KEY (`device_type_id`) REFERENCES `iot_device_types`(`id`),
  CONSTRAINT `fk_iotdev_gateway` FOREIGN KEY (`gateway_id`)     REFERENCES `iot_gateways`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `iot_device_credentials` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `device_id`    INT UNSIGNED NOT NULL,
  `key_id`       CHAR(36)     NOT NULL,
  `secret_hash`  VARCHAR(255) NOT NULL COMMENT 'Argon2id hash of the secret',
  `ip_allowlist` JSON         NULL COMMENT '["1.2.3.4","10.0.0.0/8"]',
  `rotated_at`   DATETIME     NULL,
  `revoked_at`   DATETIME     NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_idc_key_id` (`key_id`),
  KEY `idx_idc_device` (`device_id`),
  CONSTRAINT `fk_idc_device` FOREIGN KEY (`device_id`) REFERENCES `iot_devices`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_idc_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `iot_telemetry` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`     INT UNSIGNED    NOT NULL,
  `device_id`     INT UNSIGNED    NOT NULL,
  `metric`        VARCHAR(60)     NOT NULL,
  `value`         DECIMAL(18,6)   NOT NULL,
  `unit`          VARCHAR(20)     NULL,
  `recorded_at`   DATETIME(3)     NOT NULL COMMENT 'Device timestamp',
  `received_at`   DATETIME(3)     NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  KEY `idx_iot_tel_device_metric_time` (`device_id`,`metric`,`recorded_at`),
  KEY `idx_iot_tel_tenant`  (`tenant_id`),
  CONSTRAINT `fk_iot_tel_device` FOREIGN KEY (`device_id`) REFERENCES `iot_devices`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Time-series; partition monthly by recorded_at for scale.';

CREATE TABLE IF NOT EXISTS `iot_telemetry_hourly` (
  `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`     INT UNSIGNED    NOT NULL,
  `device_id`     INT UNSIGNED    NOT NULL,
  `metric`        VARCHAR(60)     NOT NULL,
  `hour_start`    DATETIME        NOT NULL,
  `avg_value`     DECIMAL(18,6)   NULL,
  `min_value`     DECIMAL(18,6)   NULL,
  `max_value`     DECIMAL(18,6)   NULL,
  `sample_count`  INT UNSIGNED    NOT NULL DEFAULT 0,
  `unit`          VARCHAR(20)     NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_iot_hourly` (`device_id`,`metric`,`hour_start`),
  CONSTRAINT `fk_iot_hourly_device` FOREIGN KEY (`device_id`) REFERENCES `iot_devices`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `iot_latest_state` (
  `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`     INT UNSIGNED NOT NULL,
  `device_id`     INT UNSIGNED NOT NULL,
  `metric`        VARCHAR(60)  NOT NULL,
  `value`         DECIMAL(18,6) NOT NULL,
  `unit`          VARCHAR(20)  NULL,
  `recorded_at`   DATETIME(3)  NOT NULL,
  `updated_at`    DATETIME(3)  NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ils` (`device_id`,`metric`),
  CONSTRAINT `fk_ils_device` FOREIGN KEY (`device_id`) REFERENCES `iot_devices`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `iot_events` (
  `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`   INT UNSIGNED    NOT NULL,
  `device_id`   INT UNSIGNED    NOT NULL,
  `type`        VARCHAR(60)     NOT NULL,
  `payload`     JSON            NOT NULL,
  `processed`   TINYINT(1)      NOT NULL DEFAULT 0,
  `received_at` DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_iotev_device` (`device_id`,`processed`),
  CONSTRAINT `fk_iotev_device` FOREIGN KEY (`device_id`) REFERENCES `iot_devices`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `iot_alert_rules` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `name`         VARCHAR(150) NOT NULL,
  `device_type_id` INT UNSIGNED NULL COMMENT 'NULL = all types',
  `device_id`    INT UNSIGNED NULL COMMENT 'NULL = all devices of type',
  `metric`       VARCHAR(60)  NOT NULL,
  `operator`     ENUM('gt','lt','gte','lte','eq','neq') NOT NULL DEFAULT 'gt',
  `threshold`    DECIMAL(18,6) NOT NULL,
  `duration_min` SMALLINT     NOT NULL DEFAULT 0 COMMENT 'sustained N minutes',
  `severity`     ENUM('info','warning','critical') NOT NULL DEFAULT 'warning',
  `actions`      JSON         NOT NULL COMMENT '[{type,target,template}]',
  `is_enabled`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_iar_tenant` (`tenant_id`),
  CONSTRAINT `fk_iar_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `iot_alerts` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `rule_id`      INT UNSIGNED NOT NULL,
  `device_id`    INT UNSIGNED NOT NULL,
  `status`       ENUM('open','acknowledged','resolved') NOT NULL DEFAULT 'open',
  `triggered_at` DATETIME     NOT NULL,
  `ack_by`       INT UNSIGNED NULL,
  `ack_at`       DATETIME     NULL,
  `resolved_at`  DATETIME     NULL,
  `details`      JSON         NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ioal_tenant`  (`tenant_id`),
  KEY `idx_ioal_rule`    (`rule_id`),
  KEY `idx_ioal_device`  (`device_id`),
  KEY `idx_ioal_status`  (`status`),
  CONSTRAINT `fk_ioal_rule`   FOREIGN KEY (`rule_id`)   REFERENCES `iot_alert_rules`(`id`),
  CONSTRAINT `fk_ioal_device` FOREIGN KEY (`device_id`) REFERENCES `iot_devices`(`id`),
  CONSTRAINT `fk_ioal_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `iot_commands` (
  `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED NOT NULL,
  `device_id`    INT UNSIGNED NOT NULL,
  `command`      VARCHAR(80)  NOT NULL,
  `payload`      JSON         NULL,
  `status`       ENUM('pending','sent','acked','failed','expired') NOT NULL DEFAULT 'pending',
  `sent_at`      DATETIME     NULL,
  `acked_at`     DATETIME     NULL,
  `expires_at`   DATETIME     NULL,
  `error`        TEXT         NULL,
  `created_by`   INT UNSIGNED NULL,
  `created_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_iocmd_device` (`device_id`,`status`),
  KEY `idx_iocmd_tenant` (`tenant_id`),
  CONSTRAINT `fk_iocmd_device` FOREIGN KEY (`device_id`) REFERENCES `iot_devices`(`id`),
  CONSTRAINT `fk_iocmd_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `iot_firmware_releases` (
  `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED NULL,
  `device_type_id` INT UNSIGNED NOT NULL,
  `version`        VARCHAR(50)  NOT NULL,
  `file_path`      VARCHAR(500) NOT NULL,
  `checksum`       CHAR(64)     NOT NULL COMMENT 'SHA-256',
  `release_notes`  TEXT         NULL,
  `is_stable`      TINYINT(1)   NOT NULL DEFAULT 0,
  `released_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ifr_type` (`device_type_id`),
  CONSTRAINT `fk_ifr_type` FOREIGN KEY (`device_type_id`) REFERENCES `iot_device_types`(`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `iot_ingest_log` (
  `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`      INT UNSIGNED    NOT NULL,
  `device_id`      INT UNSIGNED    NULL,
  `payload_hash`   CHAR(64)        NOT NULL COMMENT 'SHA-256, idempotency key',
  `result`         ENUM('accepted','rejected','duplicate','rate_limited') NOT NULL,
  `error`          TEXT            NULL,
  `received_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_iil_hash` (`payload_hash`),
  KEY `idx_iil_device` (`device_id`),
  KEY `idx_iil_result` (`result`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `iot_dead_letter` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id`    INT UNSIGNED    NULL,
  `key_id`       CHAR(36)        NULL,
  `raw_payload`  MEDIUMTEXT      NOT NULL,
  `error`        TEXT            NOT NULL,
  `ip_address`   VARCHAR(45)     NULL,
  `received_at`  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
-- End of schema.sql
-- ============================================================

-- ============================================================
-- PHASE 12: CUSTOMER PORTAL OTP TABLE
-- ============================================================

CREATE TABLE IF NOT EXISTS `portal_otps` (
  `id`          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `tenant_id`   INT UNSIGNED  NOT NULL,
  `customer_id` INT UNSIGNED  NOT NULL,
  `phone`       VARCHAR(30)   NOT NULL,
  `otp_hash`    VARCHAR(255)  NOT NULL COMMENT 'bcrypt hash of 6-digit code',
  `attempts`    TINYINT       NOT NULL DEFAULT 0,
  `used`        TINYINT(1)    NOT NULL DEFAULT 0,
  `expires_at`  DATETIME      NOT NULL,
  `created_at`  DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_potps_phone_tenant` (`tenant_id`,`phone`,`expires_at`),
  CONSTRAINT `fk_potps_tenant`   FOREIGN KEY (`tenant_id`)   REFERENCES `tenants`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_potps_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- EQUIPMENT INVENTORY
-- ============================================================

CREATE TABLE IF NOT EXISTS `equipment_inventory` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `item_name` VARCHAR(150) NOT NULL,
  `category` VARCHAR(80) NOT NULL,
  `asset_tag` VARCHAR(80) NULL,
  `quantity_total` INT UNSIGNED NOT NULL DEFAULT 0,
  `quantity_assigned` INT UNSIGNED NOT NULL DEFAULT 0,
  `reorder_level` INT UNSIGNED NOT NULL DEFAULT 0,
  `condition_status` ENUM('good','fair','needs_repair','damaged') NOT NULL DEFAULT 'good',
  `storage_location` VARCHAR(150) NULL,
  `notes` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_equipment_asset_tag` (`tenant_id`,`asset_tag`),
  KEY `idx_equipment_tenant_active` (`tenant_id`,`is_active`,`category`),
  CONSTRAINT `fk_equipment_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `equipment_inventory_events` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `tenant_id` INT UNSIGNED NOT NULL,
  `inventory_id` INT UNSIGNED NOT NULL,
  `user_id` INT UNSIGNED NULL,
  `action` ENUM('received','issued','returned','adjusted') NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `assigned_to` VARCHAR(150) NULL,
  `notes` VARCHAR(500) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_equipment_events_item` (`tenant_id`,`inventory_id`,`created_at`),
  CONSTRAINT `fk_equipment_event_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_equipment_event_item` FOREIGN KEY (`inventory_id`) REFERENCES `equipment_inventory`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_equipment_event_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
