-- ITD Landmaschinen Manager - Migration v1.5 -> v1.6
-- In phpMyAdmin: Datenbank auswählen, dann diese Datei importieren.

CREATE TABLE `trip_pdf_exports` (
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
