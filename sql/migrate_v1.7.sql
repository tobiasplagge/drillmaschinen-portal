-- ITD Landmaschinen Manager - Migration v1.6 -> v1.7
-- In phpMyAdmin: Datenbank auswählen, dann diese Datei importieren.
-- API-Härtung: Monitoring pro Token, Upload-Rate-Limit, IP-Drosselung, Geo-Einschränkung für Uploads.
-- Hintergrund: API-Token laufen bewusst nicht mehr ab (ESP32-Geräte im Feld sind schwer zu
-- aktualisieren). Als Ausgleich werden Missbrauch/Kompromittierung hier erschwert bzw. sichtbar.

ALTER TABLE `users`
    ADD COLUMN `api_last_upload_at` DATETIME    NULL COMMENT 'Zeitpunkt des letzten API-Trip-Uploads (Rate-Limit)' AFTER `api_token_expires_at`,
    ADD COLUMN `api_last_used_at`   DATETIME    NULL COMMENT 'Zeitpunkt der letzten erfolgreichen Token-Nutzung (Monitoring)' AFTER `api_last_upload_at`,
    ADD COLUMN `api_last_ip`        VARCHAR(45) NULL COMMENT 'Zuletzt gesehene Quell-IP des Tokens (Monitoring)' AFTER `api_last_used_at`;

-- Zählt Requests je Quell-IP in einem gleitenden Zeitfenster; sperrt bei Überschreitung.
CREATE TABLE `api_ip_throttle` (
    `ip_address`        VARCHAR(45) NOT NULL,
    `window_started_at` DATETIME    NOT NULL,
    `request_count`     INT         NOT NULL DEFAULT 1,
    `blocked_until`     DATETIME    NULL,
    PRIMARY KEY (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cache für IP-zu-Land-Auflösung (vermeidet wiederholte externe Lookups je Gerät).
CREATE TABLE `geoip_cache` (
    `ip_address`   VARCHAR(45) NOT NULL,
    `country_code` CHAR(2)     NULL COMMENT 'ISO-3166-1 alpha-2, NULL = nicht ermittelbar',
    `resolved_at`  DATETIME    NOT NULL,
    PRIMARY KEY (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Einfache Key-Value-Konfiguration, admin-editierbar über die Einstellungen-Seite.
CREATE TABLE `app_settings` (
    `setting_key`   VARCHAR(64) NOT NULL,
    `setting_value` TEXT        NOT NULL,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standard: Uploads nur aus EU-Ländern zulässig (leer lassen = keine Einschränkung).
INSERT INTO `app_settings` (`setting_key`, `setting_value`) VALUES
    ('allowed_upload_countries', 'AT,BE,BG,HR,CY,CZ,DK,EE,FI,FR,DE,GR,HU,IE,IT,LV,LT,LU,MT,NL,PL,PT,RO,SK,SI,ES,SE');
