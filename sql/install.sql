-- ITD Landmaschinen Manager – Datenbankschema
-- Version 1.0.0
-- Ausführen: mysql -u root -p < install.sql

CREATE DATABASE IF NOT EXISTS `itd_landmaschinen`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `itd_landmaschinen`;

-- ─── Benutzer ──────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `users` (
    `id`                    INT            NOT NULL AUTO_INCREMENT,
    `username`              VARCHAR(64)    NOT NULL,
    `password_hash`         VARCHAR(255)   NOT NULL,
    `api_token_hash`        VARCHAR(64)    NULL COMMENT 'SHA-256 Hex des Raw-Tokens',
    `api_token_expires_at`  DATETIME       NULL,
    `api_last_upload_at`    DATETIME       NULL COMMENT 'Zeitpunkt des letzten API-Trip-Uploads (Rate-Limit)',
    `api_last_used_at`      DATETIME       NULL COMMENT 'Zeitpunkt der letzten erfolgreichen Token-Nutzung (Monitoring)',
    `api_last_ip`           VARCHAR(45)    NULL COMMENT 'Zuletzt gesehene Quell-IP des Tokens (Monitoring)',
    `role`                  ENUM('admin','viewer') NOT NULL DEFAULT 'viewer',
    `active`                TINYINT(1)     NOT NULL DEFAULT 1,
    `created_at`            DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_login`            DATETIME       NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─── Maschinen ─────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `machines` (
    `id`          INT          NOT NULL AUTO_INCREMENT,
    `machine_id`  VARCHAR(32)  NOT NULL COMMENT 'z.B. DR-001',
    `name`        VARCHAR(128) NOT NULL,
    `description` TEXT         NULL,
    `serial_number` VARCHAR(128) NULL COMMENT 'Hersteller-Seriennummer',
    `purchase_date` DATE         NULL COMMENT 'Kaufdatum',
    `location`      VARCHAR(255) NULL COMMENT 'Stellplatz oder Ort',
    `active`      TINYINT(1)   NOT NULL DEFAULT 1,
    `sold_at`     DATETIME     NULL COMMENT 'Verkaufsdatum, NULL = nicht verkauft',
    `created_at`  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_machine_id` (`machine_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─── Fahrten ───────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `trips` (
    `id`                    INT            NOT NULL AUTO_INCREMENT,
    `esp32_trip_id`         VARCHAR(64)    NULL COMMENT 'Fahrt-ID vom Gerät, z.B. M01-B000001-F0001',
    `machine_id`            VARCHAR(32)    NOT NULL,
    `field_name`            VARCHAR(128)   NOT NULL,
    `started_at`            DATETIME       NOT NULL,
    `ended_at`              DATETIME       NULL,
    `area_ha`               DECIMAL(8,2)   NULL,
    `seed_type`             VARCHAR(64)    NULL,
    `seed_rate_kgha`        DECIMAL(8,2)   NULL  COMMENT 'Durchschnittliche Saatmenge kg/ha',
    `working_width_m`       DECIMAL(5,2)   NULL,
    `blower_pressure_mbar`  DECIMAL(8,2)   NULL  COMMENT 'Gebl. Solldruck',
    `status`                ENUM('active','completed','error') NOT NULL DEFAULT 'completed',
    `notes`                 TEXT           NULL,
    `created_at`            DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_machine_id` (`machine_id`),
    KEY `idx_started_at` (`started_at`),
    UNIQUE KEY `uq_esp32_trip_id` (`esp32_trip_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─── GPS-Punkte ────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `gps_points` (
    `id`                    BIGINT        NOT NULL AUTO_INCREMENT,
    `trip_id`               INT           NOT NULL,
    `recorded_at`           DATETIME      NOT NULL,
    `lat`                   DECIMAL(10,7) NOT NULL,
    `lon`                   DECIMAL(10,7) NOT NULL,
    `speed_kmh`             DECIMAL(6,2)  NULL,
    `blower_rpm`            INT           NULL,
    `blower_pressure_mbar`  DECIMAL(8,2)  NULL,
    `seed_rate_kgha`        DECIMAL(8,2)  NULL,
    `working`               TINYINT(1)    NOT NULL DEFAULT 1,
    `accuracy_m`            DECIMAL(6,2)  NULL COMMENT 'GNSS-Genauigkeit in Metern',
    `heading_deg`           DECIMAL(6,2)  NULL COMMENT 'Fahrtrichtung in Grad',
    `satellites`            TINYINT       NULL COMMENT 'Anzahl verwendeter Satelliten',
    `gps_source`            TINYINT(1)    NULL COMMENT '1=GNSS-Modul, 0=Browser/unbekannt',
    PRIMARY KEY (`id`),
    KEY `idx_trip_id` (`trip_id`),
    CONSTRAINT `fk_gps_trip` FOREIGN KEY (`trip_id`) REFERENCES `trips`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─── Ereignisse ────────────────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `events` (
    `id`          INT            NOT NULL AUTO_INCREMENT,
    `trip_id`     INT            NOT NULL,
    `recorded_at` DATETIME       NOT NULL,
    `type`        ENUM('fault','blower','info','warning') NOT NULL,
    `message`     VARCHAR(512)   NOT NULL,
    `lat`         DECIMAL(10,7)  NULL,
    `lon`         DECIMAL(10,7)  NULL,
    `resolved`    TINYINT(1)     NOT NULL DEFAULT 0,
    `created_at`  DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_event_trip_id` (`trip_id`),
    CONSTRAINT `fk_event_trip` FOREIGN KEY (`trip_id`) REFERENCES `trips`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─── Nachweise signierter PDF-Exporte ─────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `trip_pdf_exports` (
    `id`                    BIGINT       NOT NULL AUTO_INCREMENT,
    `trip_id`               INT          NOT NULL,
    `exported_by_user_id`   INT          NULL,
    `exported_by_username`  VARCHAR(64)  NOT NULL,
    `exported_at`           DATETIME     NOT NULL,
    `signature`             CHAR(64)     NOT NULL COMMENT 'HMAC-SHA-256 der signierten Exportdaten',
    `pdf_sha256`            CHAR(64)     NOT NULL COMMENT 'SHA-256 der fertigen PDF-Datei',
    `filename`              VARCHAR(255) NOT NULL,
    `file_size`             BIGINT       NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_pdf_export_trip` (`trip_id`, `exported_at`),
    CONSTRAINT `fk_pdf_export_trip` FOREIGN KEY (`trip_id`) REFERENCES `trips`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pdf_export_user` FOREIGN KEY (`exported_by_user_id`) REFERENCES `users`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─── API-Rate-Limiting & Geo-Einschränkung ─────────────────────────────────────
CREATE TABLE IF NOT EXISTS `api_ip_throttle` (
    `ip_address`        VARCHAR(45) NOT NULL,
    `window_started_at` DATETIME    NOT NULL,
    `request_count`     INT         NOT NULL DEFAULT 1,
    `blocked_until`     DATETIME    NULL,
    PRIMARY KEY (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `geoip_cache` (
    `ip_address`   VARCHAR(45) NOT NULL,
    `country_code` CHAR(2)     NULL COMMENT 'ISO-3166-1 alpha-2, NULL = nicht ermittelbar',
    `resolved_at`  DATETIME    NOT NULL,
    PRIMARY KEY (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `app_settings` (
    `setting_key`   VARCHAR(64) NOT NULL,
    `setting_value` TEXT        NOT NULL,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES
    ('allowed_upload_countries', 'AT,BE,BG,HR,CY,CZ,DK,EE,FI,FR,DE,GR,HU,IE,IT,LV,LT,LU,MT,NL,PL,PT,RO,SK,SI,ES,SE');

-- ─── Standard-Maschinen (Beispieldaten) ────────────────────────────────────────
INSERT INTO `machines` (`machine_id`, `name`, `description`) VALUES
    ('DR-001', 'Drillmaschine 1', 'Hauptmaschine'),
    ('DR-002', 'Drillmaschine 2', 'Zweite Maschine'),
    ('DR-003', 'Drillmaschine 3', 'Reserve');

-- ─── Admin-Benutzer ────────────────────────────────────────────────────────────
-- Passwort wird über setup/install.php gesetzt ODER manuell:
-- PHP: echo password_hash('IhrPasswort', PASSWORD_BCRYPT, ['cost'=>12]);
-- Platzhalter für manuelles Setup:
-- INSERT INTO users (username, password_hash, role) VALUES ('admin', '$2y$12$...', 'admin');
