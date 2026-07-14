<?php
declare(strict_types=1);

// Härtung für dauerhaft gültige API-Token (die nicht mehr automatisch ablaufen):
// begrenzt Upload-Frequenz je Token und sperrt Quell-IPs bei auffällig vielen Anfragen.
class RateLimiter
{
    private const IP_WINDOW_SECONDS  = 600;   // Zeitfenster für die Zählung
    private const IP_MAX_REQUESTS    = 60;    // max. API-Requests je IP und Zeitfenster
    private const IP_BLOCK_SECONDS   = 3600;  // Sperrdauer bei Überschreitung

    private const UPLOAD_MIN_INTERVAL_SECONDS = 3600; // max. 1 Trip-Upload je Token und Stunde

    // Global für alle /api/*-Aufrufe: bricht mit 429 ab, wenn die IP gesperrt ist
    // oder das Anfragelimit im aktuellen Zeitfenster überschreitet.
    public static function enforceIpThrottle(string $ip): void
    {
        if ($ip === '') return;

        $row = Database::fetchOne('SELECT * FROM api_ip_throttle WHERE ip_address = ?', [$ip]);
        $now = time();

        if ($row && $row['blocked_until'] !== null && strtotime($row['blocked_until']) > $now) {
            self::reject429('IP-Adresse vorübergehend gesperrt (zu viele Anfragen). Bitte später erneut versuchen.');
        }

        if (!$row) {
            Database::query(
                'INSERT INTO api_ip_throttle (ip_address, window_started_at, request_count) VALUES (?, NOW(), 1)',
                [$ip]
            );
            return;
        }

        $windowAge = $now - strtotime($row['window_started_at']);
        if ($windowAge > self::IP_WINDOW_SECONDS) {
            Database::query(
                'UPDATE api_ip_throttle SET window_started_at = NOW(), request_count = 1, blocked_until = NULL WHERE ip_address = ?',
                [$ip]
            );
            return;
        }

        $newCount = (int)$row['request_count'] + 1;
        if ($newCount > self::IP_MAX_REQUESTS) {
            $blockedUntil = date('Y-m-d H:i:s', $now + self::IP_BLOCK_SECONDS);
            Database::query(
                'UPDATE api_ip_throttle SET request_count = ?, blocked_until = ? WHERE ip_address = ?',
                [$newCount, $blockedUntil, $ip]
            );
            self::reject429('IP-Adresse vorübergehend gesperrt (zu viele Anfragen). Bitte später erneut versuchen.');
        }

        Database::query('UPDATE api_ip_throttle SET request_count = ? WHERE ip_address = ?', [$newCount, $ip]);
    }

    // Je Token/Benutzer max. 1 Trip-Upload pro Stunde.
    public static function enforceUploadInterval(int $userId): void
    {
        $row = Database::fetchOne('SELECT api_last_upload_at FROM users WHERE id = ?', [$userId]);
        if (!$row || !$row['api_last_upload_at']) {
            return;
        }

        $elapsed = time() - strtotime($row['api_last_upload_at']);
        if ($elapsed < self::UPLOAD_MIN_INTERVAL_SECONDS) {
            $wait = self::UPLOAD_MIN_INTERVAL_SECONDS - $elapsed;
            http_response_code(429);
            header('Content-Type: application/json');
            header('Retry-After: ' . $wait);
            echo json_encode([
                'error' => "Zu häufiger Upload: maximal 1 Fahrt-Upload pro Stunde je Token. Bitte in {$wait}s erneut versuchen.",
            ], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }

    public static function markUpload(int $userId): void
    {
        Database::query('UPDATE users SET api_last_upload_at = NOW() WHERE id = ?', [$userId]);
    }

    private static function reject429(string $message): never
    {
        http_response_code(429);
        header('Content-Type: application/json');
        echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
