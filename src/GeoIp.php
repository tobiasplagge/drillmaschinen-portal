<?php
declare(strict_types=1);

// Länder-Einschränkung für API-Uploads. Erlaubte Länder werden admin-seitig in
// app_settings (Schlüssel "allowed_upload_countries", Komma-Liste ISO-3166-1 alpha-2)
// gepflegt, Default siehe sql/install.sql bzw. migrate_v1.7.sql (EU-Länder).
//
// Auflösung erfolgt über einen kostenlosen externen GeoIP-Dienst (ip-api.com) und wird
// dauerhaft in geoip_cache zwischengespeichert (IP-Zuordnungen ändern sich selten).
// Schlägt der externe Lookup fehl (Timeout, Dienst nicht erreichbar), wird NICHT blockiert:
// Geräte im Feld dürfen nicht ausgesperrt werden, nur weil ein Drittanbieter-Dienst
// vorübergehend nicht antwortet.
class GeoIp
{
    private const CACHE_TTL_SECONDS      = 30 * 24 * 3600; // 30 Tage
    private const LOOKUP_TIMEOUT_SECONDS = 3;
    private const SETTING_KEY            = 'allowed_upload_countries';

    public static function isUploadAllowed(string $ip): bool
    {
        if ($ip === '' || !self::isPublicIp($ip)) {
            return true; // lokale/private/reservierte Adressen sind nicht geolokalisierbar
        }

        $allowedList = self::allowedCountries();
        if (empty($allowedList)) {
            return true; // keine Einschränkung konfiguriert
        }

        $country = self::resolveCountry($ip);
        if ($country === null) {
            error_log("GeoIp: Länderauflösung für {$ip} fehlgeschlagen, Anfrage wird durchgelassen (fail-open).");
            return true;
        }

        return in_array(strtoupper($country), $allowedList, true);
    }

    /** @return string[] */
    public static function allowedCountries(): array
    {
        $raw = AppSettings::get(self::SETTING_KEY, '');
        return array_values(array_filter(array_map('trim', explode(',', strtoupper($raw)))));
    }

    public static function setAllowedCountries(array $codes): void
    {
        $codes = array_values(array_unique(array_filter(array_map(
            static fn($c) => strtoupper(trim((string)$c)),
            $codes
        ))));
        AppSettings::set(self::SETTING_KEY, implode(',', $codes));
    }

    public static function resolveCountry(string $ip): ?string
    {
        $cached = Database::fetchOne('SELECT country_code, resolved_at FROM geoip_cache WHERE ip_address = ?', [$ip]);
        if ($cached && (time() - strtotime($cached['resolved_at'])) < self::CACHE_TTL_SECONDS) {
            return $cached['country_code'] ?: null;
        }

        $country = self::lookupRemote($ip);

        Database::query(
            'INSERT INTO geoip_cache (ip_address, country_code, resolved_at) VALUES (?, ?, NOW())
             ON DUPLICATE KEY UPDATE country_code = VALUES(country_code), resolved_at = NOW()',
            [$ip, $country]
        );

        return $country;
    }

    private static function lookupRemote(string $ip): ?string
    {
        $ctx = stream_context_create([
            'http' => ['timeout' => self::LOOKUP_TIMEOUT_SECONDS, 'ignore_errors' => true],
        ]);
        $url = 'http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,countryCode';
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            return null;
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || ($data['status'] ?? '') !== 'success' || empty($data['countryCode'])) {
            return null;
        }

        return strtoupper((string)$data['countryCode']);
    }

    private static function isPublicIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
}
