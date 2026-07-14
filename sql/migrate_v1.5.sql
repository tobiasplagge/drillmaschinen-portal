-- ITD Landmaschinen Manager - Migration v1.4 -> v1.5
-- In phpMyAdmin: Datenbank auswählen, dann diese Datei importieren.

-- Zusätzliche Stammdaten für Maschinen
ALTER TABLE `machines`
    ADD COLUMN `serial_number` VARCHAR(128) NULL COMMENT 'Hersteller-Seriennummer' AFTER `description`,
    ADD COLUMN `purchase_date` DATE NULL COMMENT 'Kaufdatum' AFTER `serial_number`,
    ADD COLUMN `location` VARCHAR(255) NULL COMMENT 'Stellplatz oder Ort' AFTER `purchase_date`;

-- Bereits ausgestellte Token dauerhaft gültig machen.
UPDATE `users` SET `api_token_expires_at` = NULL WHERE `api_token_hash` IS NOT NULL;
