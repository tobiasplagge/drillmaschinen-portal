<?php
declare(strict_types=1);

class Auth
{
    // ─── Web-Session ─────────────────────────────────────────────────────────

    public static function startSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_set_cookie_params([
                'lifetime' => SESSION_LIFETIME,
                'path'     => '/',
                'secure'   => !empty($_SERVER['HTTPS']),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_name(SESSION_NAME);
            session_start();
        }
    }

    public static function login(string $username, string $password): string|false
    {
        $row = Database::fetchOne(
            'SELECT id, username, password_hash, role, totp_secret FROM users WHERE username = ? AND active = 1',
            [$username]
        );
        if (!$row || !password_verify($password, $row['password_hash'])) {
            return false;
        }
        if (!empty($row['totp_secret'])) {
            $_SESSION['mfa_pending'] = [
                'id'       => (int)$row['id'],
                'username' => $row['username'],
                'role'     => $row['role'],
            ];
            return 'mfa_required';
        }
        self::finalizeLogin((int)$row['id'], $row['username'], $row['role']);
        return 'ok';
    }

    private static function finalizeLogin(int $id, string $username, string $role): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id']   = $id;
        $_SESSION['username']  = $username;
        $_SESSION['role']      = $role;
        $_SESSION['logged_in'] = true;
        Database::query('UPDATE users SET last_login = NOW() WHERE id = ?', [$id]);
    }

    public static function verifyMfa(string $code): bool
    {
        $pending = $_SESSION['mfa_pending'] ?? null;
        if (!$pending) return false;
        $row = Database::fetchOne(
            'SELECT totp_secret FROM users WHERE id = ? AND active = 1',
            [$pending['id']]
        );
        if (!$row || !Totp::verify((string)$row['totp_secret'], $code)) {
            return false;
        }
        self::finalizeLogin($pending['id'], $pending['username'], $pending['role']);
        unset($_SESSION['mfa_pending']);
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public static function isLoggedIn(): bool
    {
        return !empty($_SESSION['logged_in']) && !empty($_SESSION['user_id']);
    }

    public static function requireLogin(): void
    {
        if (!self::isLoggedIn()) {
            header('Location: /login');
            exit;
        }
    }

    public static function requireAdmin(): void
    {
        self::requireLogin();
        if (($_SESSION['role'] ?? '') !== 'admin') {
            http_response_code(403);
            exit('Kein Zugriff.');
        }
    }

    public static function currentUser(): array
    {
        return [
            'id'       => $_SESSION['user_id'] ?? 0,
            'username' => $_SESSION['username'] ?? '',
            'role'     => $_SESSION['role'] ?? '',
        ];
    }

    // ─── API-Token ───────────────────────────────────────────────────────────

    public static function generateApiToken(): string
    {
        return bin2hex(random_bytes(32));
    }

    public static function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    private static function tokenEncKey(): string
    {
        if (!defined('TOKEN_ENC_KEY') || strlen((string)TOKEN_ENC_KEY) !== 64) {
            throw new RuntimeException('TOKEN_ENC_KEY ist nicht konfiguriert (siehe config.php.example).');
        }
        return hex2bin(TOKEN_ENC_KEY);
    }

    public static function encryptToken(string $raw): string
    {
        $key = self::tokenEncKey();
        $iv  = random_bytes(16);
        $enc = openssl_encrypt($raw, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        return base64_encode($iv . $enc);
    }

    public static function decryptToken(string $stored): string|false
    {
        $data = base64_decode($stored, true);
        if ($data === false || strlen($data) < 17) return false;
        $key = self::tokenEncKey();
        $iv  = substr($data, 0, 16);
        $dec = openssl_decrypt(substr($data, 16), 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        return $dec === false ? false : $dec;
    }

    // Einmalige Migrationshilfe für die "Token-Schlüssel migrieren"-Aktion in den
    // Einstellungen: entschlüsselt mit dem alten, aus DB_PASS abgeleiteten Schlüssel
    // (vor dem TOKEN_ENC_KEY-Fix). Kann entfernt werden, sobald keine Bestandsdaten
    // mehr mit dem alten Schlüssel verschlüsselt sind.
    public static function decryptTokenLegacy(string $stored): string|false
    {
        $data = base64_decode($stored, true);
        if ($data === false || strlen($data) < 17) return false;
        $key = hex2bin(hash('sha256', DB_PASS . ':itd-lm-token-enc-v1'));
        $iv  = substr($data, 0, 16);
        $dec = openssl_decrypt(substr($data, 16), 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        return $dec === false ? false : $dec;
    }

    public static function validateApiToken(string $rawToken): array|false
    {
        $hash = self::hashToken($rawToken);
        return Database::fetchOne(
            'SELECT id, username, role FROM users
             WHERE api_token_hash = ? AND active = 1
               AND (api_token_expires_at IS NULL OR api_token_expires_at > NOW())',
            [$hash]
        );
    }

    // Aktualisiert Monitoring-Felder bei jeder erfolgreichen Token-Nutzung
    // (kein Ablauf mehr vorgesehen – dient nur der Sichtbarkeit ungewöhnlicher Nutzung).
    public static function recordApiUsage(int $userId): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        Database::query(
            'UPDATE users SET api_last_used_at = NOW(), api_last_ip = ? WHERE id = ?',
            [$ip, $userId]
        );
    }

    public static function authenticateApi(): array
    {
        // Apache/PHP-FPM may pass the header under different keys depending on setup
        $allHeaders = function_exists('getallheaders') ? array_change_key_case(getallheaders(), CASE_LOWER) : [];
        $header = $_SERVER['HTTP_AUTHORIZATION']
               ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
               ?? $allHeaders['authorization']
               ?? '';
        if (preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            $user = self::validateApiToken(trim($m[1]));
            if ($user) {
                self::recordApiUsage((int)$user['id']);
                return $user;
            }
        }
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Unauthorized: ungültiger oder fehlender Bearer Token']);
        exit;
    }

    // ─── CSRF ────────────────────────────────────────────────────────────────

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(): void
    {
        $token = $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
            http_response_code(403);
            exit('CSRF-Fehler: ungültiges Token.');
        }
    }
}
