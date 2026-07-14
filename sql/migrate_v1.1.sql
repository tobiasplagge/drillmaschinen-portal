-- ITD Landmaschinen Manager – Migration v1.0 → v1.1
-- In phpMyAdmin: Datenbank auswählen, dann diese Datei importieren.
--
-- HINWEIS: Die Spalte api_token_expires_at in users wurde bereits angelegt.
-- Diese Datei enthält nur die noch fehlenden Änderungen.

-- trips: ESP32-Fahrt-ID für zuverlässigen Duplikatschutz
ALTER TABLE `trips`
    ADD COLUMN `esp32_trip_id` VARCHAR(64) NULL COMMENT 'Fahrt-ID vom Gerät, z.B. M01-B000001-F0001' AFTER `id`,
    ADD UNIQUE KEY `uq_esp32_trip_id` (`esp32_trip_id`);

-- gps_points: erweiterte GNSS-Qualitätsfelder
ALTER TABLE `gps_points`
    ADD COLUMN `accuracy_m`  DECIMAL(6,2) NULL COMMENT 'GNSS-Genauigkeit in Metern' AFTER `working`,
    ADD COLUMN `heading_deg` DECIMAL(6,2) NULL COMMENT 'Fahrtrichtung in Grad'      AFTER `accuracy_m`,
    ADD COLUMN `satellites`  TINYINT      NULL COMMENT 'Anzahl Satelliten'           AFTER `heading_deg`,
    ADD COLUMN `gps_source`  TINYINT(1)   NULL COMMENT '1=GNSS-Modul, 0=Browser/unbekannt' AFTER `satellites`;
