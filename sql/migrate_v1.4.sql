-- ITD Landmaschinen Manager – Migration v1.3 → v1.4
-- In phpMyAdmin: Datenbank auswählen, dann diese Datei importieren.

-- Archiv-Spalte in trips
ALTER TABLE `trips`
    ADD COLUMN `archived_at` DATETIME NULL COMMENT 'NULL = aktiv, gesetzt = im Archiv' AFTER `status`;

-- Verkaufsstatus für Maschinen
ALTER TABLE `machines`
    ADD COLUMN `sold_at` DATETIME NULL COMMENT 'Verkaufsdatum, NULL = nicht verkauft' AFTER `active`;
