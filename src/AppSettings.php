<?php
declare(strict_types=1);

class AppSettings
{
    public static function get(string $key, string $default = ''): string
    {
        $row = Database::fetchOne('SELECT setting_value FROM app_settings WHERE setting_key = ?', [$key]);
        return $row ? (string)$row['setting_value'] : $default;
    }

    public static function set(string $key, string $value): void
    {
        Database::query(
            'INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
            [$key, $value]
        );
    }
}
