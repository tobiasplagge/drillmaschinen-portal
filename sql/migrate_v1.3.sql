-- ITD Landmaschinen Manager – Migration v1.2 → v1.3
-- In phpMyAdmin: Datenbank auswählen, dann diese Datei importieren.
-- Fügt verschlüsselte Token-Speicherung hinzu (für "Token ansehen"-Funktion).

ALTER TABLE `users`
    ADD COLUMN `api_token_enc` VARCHAR(512) NULL COMMENT 'AES-256-verschlüsselter Raw-Token (IV+Ciphertext, Base64)' AFTER `api_token_hash`;
