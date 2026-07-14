-- ITD Landmaschinen Manager – Migration v1.1 → v1.2
-- In phpMyAdmin: Datenbank auswählen, dann diese Datei importieren.
-- Fügt TOTP-MFA-Spalte zur users-Tabelle hinzu.

ALTER TABLE `users`
    ADD COLUMN `totp_secret` VARCHAR(32) NULL COMMENT 'TOTP-Geheimschlüssel (Base32), NULL = MFA deaktiviert' AFTER `password_hash`;
