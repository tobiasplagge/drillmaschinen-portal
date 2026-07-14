<?php
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/config/config.php';
require BASE_PATH . '/src/Database.php';
require BASE_PATH . '/src/Auth.php';
require BASE_PATH . '/src/Totp.php';
require BASE_PATH . '/src/TripRepository.php';
require BASE_PATH . '/src/AppSettings.php';
require BASE_PATH . '/src/RateLimiter.php';
require BASE_PATH . '/src/GeoIp.php';
require BASE_PATH . '/src/ApiController.php';
require BASE_PATH . '/src/TripPdfExporter.php';

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// ─── Session starten (außer bei API-Aufrufen) ─────────────────────────────────
$uri   = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$isApi = str_starts_with($uri, '/api/');

if (!$isApi) {
    Auth::startSession();
}

// ─── Routing ──────────────────────────────────────────────────────────────────
$path = rtrim($uri, '/') ?: '/';

// API
if ($isApi) {
    ApiController::handle();
    exit;
}

// Login
if ($path === '/login' || $path === '/') {
    if (Auth::isLoggedIn()) {
        header('Location: /dashboard');
        exit;
    }

    $loginError = '';
    $mfaError   = '';
    $showMfa    = !empty($_SESSION['mfa_pending']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        Auth::verifyCsrf();
        $action = $_POST['action'] ?? 'login';

        if ($action === 'cancel_mfa') {
            unset($_SESSION['mfa_pending']);
            header('Location: /login');
            exit;
        }

        if ($action === 'verify_mfa') {
            if (Auth::verifyMfa(trim($_POST['totp_code'] ?? ''))) {
                header('Location: /dashboard');
                exit;
            }
            $mfaError = 'Ungültiger Code. Bitte erneut versuchen.';
            $showMfa  = true;
        } else {
            $result = Auth::login($_POST['username'] ?? '', $_POST['password'] ?? '');
            if ($result === 'ok') {
                header('Location: /dashboard');
                exit;
            }
            if ($result === 'mfa_required') {
                $showMfa = true;
            } else {
                $loginError = 'Ungültiger Benutzername oder Passwort.';
            }
        }
    }

    require BASE_PATH . '/templates/login.php';
    exit;
}

// Abmelden
if ($path === '/logout') {
    Auth::logout();
    header('Location: /login');
    exit;
}

// Wartungsmodus: öffentliche Seiten zeigen einen Status-Screen,
// Admins dürfen nach Login weiterarbeiten.
if (defined('APP_MAINTENANCE_MODE') && APP_MAINTENANCE_MODE && $path !== '/login' && $path !== '/logout') {
    if (!Auth::isLoggedIn() || (Auth::currentUser()['role'] ?? '') !== 'admin') {
        $portalStatus  = TripRepository::portalStatus();
        // Live-Betriebsdaten (Maschine, Feld, Fehler) nur für angemeldete Nutzer –
        // unangemeldete Besucher sehen nur den statischen Wartungsstatus.
        $activeMachine = Auth::isLoggedIn() ? TripRepository::currentMachineStatus() : null;
        require BASE_PATH . '/templates/maintenance.php';
        exit;
    }
}

// Ab hier: Anmeldung erforderlich
Auth::requireLogin();
$currentUser = Auth::currentUser();

// Dashboard
if ($path === '/dashboard') {
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $perPage = 20;
    $filters = array_filter([
        'machine_id' => $_GET['machine_id'] ?? '',
        'status'     => $_GET['status']     ?? '',
        'date_from'  => $_GET['date_from']  ?? '',
        'date_to'    => $_GET['date_to']    ?? '',
        'search'     => $_GET['search']     ?? '',
    ]);
    $total    = TripRepository::countAll($filters);
    $trips    = TripRepository::list($filters, $perPage, ($page - 1) * $perPage);
    $kpis     = TripRepository::kpis();
    $machines = TripRepository::allMachines();
    $pages    = (int)ceil($total / $perPage);
    require BASE_PATH . '/templates/dashboard.php';
    exit;
}

// Signierter PDF-Export einer Fahrt
if (preg_match('#^/trips/(\d+)/pdf$#', $path, $m)) {
    $tripId = (int)$m[1];
    $trip = TripRepository::find($tripId);
    if (!$trip) {
        http_response_code(404);
        exit('Fahrt nicht gefunden.');
    }
    TripPdfExporter::download(
        $trip,
        TripRepository::gpsPoints($tripId),
        TripRepository::events($tripId),
        $currentUser
    );
}

// Fahrt-Detail
if (preg_match('#^/trips/(\d+)$#', $path, $m)) {
    $tripId = (int)$m[1];
    $trip   = TripRepository::find($tripId);
    if (!$trip) {
        http_response_code(404);
        echo '<h1>Fahrt nicht gefunden</h1>';
        exit;
    }
    $gpsPoints = TripRepository::gpsPoints($tripId);
    $events    = TripRepository::events($tripId);
    $pdfExports = TripRepository::pdfExports($tripId);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        Auth::verifyCsrf();
        if (isset($_POST['resolve_event'])) {
            TripRepository::resolveEvent((int)$_POST['resolve_event']);
            header("Location: /trips/$tripId");
            exit;
        }
        if (($_POST['action'] ?? '') === 'delete_trip' && $currentUser['role'] === 'admin') {
            TripRepository::deleteTrip($tripId);
            header('Location: /dashboard?msg=trip_deleted');
            exit;
        }
        if (($_POST['action'] ?? '') === 'archive_trip' && $currentUser['role'] === 'admin') {
            Database::query("UPDATE trips SET archived_at = NOW() WHERE id = ?", [$tripId]);
            header('Location: /dashboard?msg=trip_archived');
            exit;
        }
    }

    require BASE_PATH . '/templates/trip_detail.php';
    exit;
}

// Einstellungen
if ($path === '/settings') {
    Auth::requireAdmin();
    $machines = TripRepository::allMachines(includeSold: true, soldWithinDays: 30);
    $portalStatus = TripRepository::portalStatus();
    $message   = '';
    $newToken  = null;
    $viewToken = null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        Auth::verifyCsrf();

        switch ($_POST['action'] ?? '') {
            case 'generate_token':
                $userId    = (int)$_POST['user_id'];
                $rawToken  = Auth::generateApiToken();
                Database::query(
                    'UPDATE users SET api_token_hash = ?, api_token_enc = ?, api_token_expires_at = NULL WHERE id = ?',
                    [Auth::hashToken($rawToken), Auth::encryptToken($rawToken), $userId]
                );
                $newToken = $rawToken;
                break;

            case 'view_token':
                $targetId = (int)$_POST['user_id'];
                $authRow  = Database::fetchOne('SELECT password_hash FROM users WHERE id = ?', [$currentUser['id']]);
                if ($authRow && password_verify($_POST['confirm_password'] ?? '', $authRow['password_hash'])) {
                    if ($targetId === $currentUser['id'] || $currentUser['role'] === 'admin') {
                        $tokenRow = Database::fetchOne('SELECT api_token_enc FROM users WHERE id = ?', [$targetId]);
                        if (!empty($tokenRow['api_token_enc'])) {
                            $dec = Auth::decryptToken($tokenRow['api_token_enc']);
                            if ($dec !== false) {
                                $viewToken = $dec;
                            } else {
                                $message = 'Fehler: Token konnte nicht entschlüsselt werden.';
                            }
                        } else {
                            $message = 'Fehler: Kein Token vorhanden oder mit älterer Version generiert (neu generieren).';
                        }
                    }
                } else {
                    $message = 'Fehler: Falsches Passwort.';
                }
                break;

            case 'delete_token':
                $targetId = (int)$_POST['user_id'];
                if ($targetId === $currentUser['id'] || $currentUser['role'] === 'admin') {
                    Database::query(
                        'UPDATE users SET api_token_hash = NULL, api_token_enc = NULL, api_token_expires_at = NULL WHERE id = ?',
                        [$targetId]
                    );
                    $message = 'API-Token gelöscht.';
                }
                break;

            case 'save_machine':
                TripRepository::saveMachine(
                    trim($_POST['machine_id']),
                    trim($_POST['machine_name']),
                    trim($_POST['machine_desc'] ?? ''),
                    trim($_POST['machine_serial_number'] ?? ''),
                    ($_POST['machine_purchase_date'] ?? '') ?: null,
                    trim($_POST['machine_location'] ?? '')
                );
                $message = 'Maschine gespeichert.';
                break;

            case 'toggle_machine':
                TripRepository::toggleMachineActive(
                    trim($_POST['machine_id']),
                    (bool)(int)$_POST['machine_active']
                );
                $message = 'Maschinenstatus geändert.';
                break;

            case 'mark_machine_sold':
                TripRepository::markMachineSold(trim($_POST['machine_id']));
                $message = 'Maschine als "Verkauft" markiert.';
                break;

            case 'restore_machine':
                TripRepository::restoreMachine(trim($_POST['machine_id']));
                $message = 'Maschine wiederhergestellt.';
                break;

            case 'run_archive':
                $archived = TripRepository::archiveOldTrips();
                $purged   = TripRepository::purgeExpiredArchive();
                $message  = "Archivierung abgeschlossen: {$archived} Fahrt(en) archiviert, {$purged} Fahrt(en) dauerhaft gelöscht (Aufbewahrung überschritten).";
                break;

            case 'create_user':
                $newUsername = trim($_POST['new_username'] ?? '');
                $newPassword = $_POST['new_password'] ?? '';
                $newRole     = in_array($_POST['new_role'] ?? '', ['admin', 'viewer']) ? $_POST['new_role'] : 'viewer';
                if (strlen($newUsername) < 3 || strlen($newPassword) < 8) {
                    $message = 'Fehler: Benutzername zu kurz (min. 3) oder Passwort zu kurz (min. 8 Zeichen).';
                } else {
                    $exists = Database::fetchOne('SELECT id FROM users WHERE username = ?', [$newUsername]);
                    if ($exists) {
                        $message = 'Fehler: Benutzername "' . e($newUsername) . '" ist bereits vergeben.';
                    } else {
                        Database::query(
                            'INSERT INTO users (username, password_hash, role) VALUES (?, ?, ?)',
                            [$newUsername, password_hash($newPassword, PASSWORD_BCRYPT, ['cost' => 12]), $newRole]
                        );
                        $message = 'Benutzer "' . e($newUsername) . '" wurde angelegt.';
                    }
                }
                break;

            case 'toggle_user':
                $userId     = (int)$_POST['user_id'];
                $userActive = (int)$_POST['user_active'];
                if ($userId !== $currentUser['id']) {
                    Database::query('UPDATE users SET active = ? WHERE id = ?', [$userActive, $userId]);
                    $message = 'Benutzerstatus geändert.';
                }
                break;

            case 'change_password':
                $old = $_POST['old_password'] ?? '';
                $new = $_POST['new_password'] ?? '';
                $row = Database::fetchOne(
                    'SELECT password_hash FROM users WHERE id = ?',
                    [$currentUser['id']]
                );
                if ($row && password_verify($old, $row['password_hash']) && strlen($new) >= 8) {
                    Database::query(
                        'UPDATE users SET password_hash = ? WHERE id = ?',
                        [password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]), $currentUser['id']]
                    );
                    $message = 'Passwort geändert.';
                } else {
                    $message = 'Fehler: Altes Passwort falsch oder neues Passwort zu kurz (min. 8 Zeichen).';
                }
                break;

            case 'begin_mfa_setup':
                $_SESSION['totp_setup_secret'] = Totp::generateSecret();
                header('Location: /settings#mfa');
                exit;

            case 'confirm_mfa_setup':
                $secret = $_SESSION['totp_setup_secret'] ?? '';
                if ($secret && Totp::verify($secret, trim($_POST['totp_code'] ?? ''))) {
                    Database::query(
                        'UPDATE users SET totp_secret = ? WHERE id = ?',
                        [$secret, $currentUser['id']]
                    );
                    unset($_SESSION['totp_setup_secret']);
                    $message = '2FA erfolgreich aktiviert. Du wirst beim nächsten Login nach dem Code gefragt.';
                } else {
                    $message = 'Fehler: Ungültiger Code. QR-Code erneut scannen oder manuell eingeben.';
                }
                break;

            case 'delete_user':
                $targetId = (int)$_POST['user_id'];
                if ($targetId !== $currentUser['id']) {
                    // Letzten Admin nicht löschen
                    $adminCount = (int)(Database::fetchOne('SELECT COUNT(*) AS n FROM users WHERE role = ?', ['admin'])['n'] ?? 0);
                    $targetRow  = Database::fetchOne('SELECT role FROM users WHERE id = ?', [$targetId]);
                    if ($targetRow && $targetRow['role'] === 'admin' && $adminCount <= 1) {
                        $message = 'Fehler: Der letzte Administrator kann nicht gelöscht werden.';
                    } else {
                        Database::query('DELETE FROM users WHERE id = ?', [$targetId]);
                        $message = 'Benutzer wurde gelöscht.';
                    }
                }
                break;

            case 'disable_mfa':
                $targetId = (int)$_POST['user_id'];
                if ($targetId === $currentUser['id'] || $currentUser['role'] === 'admin') {
                    Database::query('UPDATE users SET totp_secret = NULL WHERE id = ?', [$targetId]);
                    if ($targetId === $currentUser['id']) {
                        unset($_SESSION['totp_setup_secret']);
                    }
                    $message = '2FA wurde deaktiviert.';
                }
                break;

            case 'rotate_token_key':
                $rows = Database::fetchAll('SELECT id, api_token_enc FROM users WHERE api_token_enc IS NOT NULL');
                $rotated = 0;
                $current = 0;
                $reset   = 0;
                foreach ($rows as $row) {
                    // Bereits mit dem aktuellen TOKEN_ENC_KEY verschlüsselt? Überspringen (idempotent).
                    if (Auth::decryptToken($row['api_token_enc']) !== false) {
                        $current++;
                        continue;
                    }
                    $raw = Auth::decryptTokenLegacy($row['api_token_enc']);
                    if ($raw === false) {
                        Database::query('UPDATE users SET api_token_enc = NULL WHERE id = ?', [$row['id']]);
                        $reset++;
                        continue;
                    }
                    Database::query('UPDATE users SET api_token_enc = ? WHERE id = ?', [Auth::encryptToken($raw), $row['id']]);
                    $rotated++;
                }
                $message = "Token-Schlüsselmigration: {$rotated} umgeschlüsselt, {$current} bereits aktuell"
                    . ($reset > 0 ? ", {$reset} zurückgesetzt (betroffene Nutzer müssen Token neu generieren)." : '.');
                break;

            case 'save_geo_settings':
                $codes = preg_split('/[,\s]+/', strtoupper(trim($_POST['allowed_countries'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
                $codes = array_values(array_filter($codes, static fn($c) => (bool)preg_match('/^[A-Z]{2}$/', $c)));
                GeoIp::setAllowedCountries($codes);
                $message = empty($codes)
                    ? 'Geo-Einschränkung deaktiviert: Uploads aus allen Ländern zugelassen.'
                    : 'Geo-Einschränkung gespeichert: Uploads nur aus ' . implode(', ', $codes) . ' zugelassen.';
                break;
        }

        $machines = TripRepository::allMachines(includeSold: true, soldWithinDays: 30);
    }

    $archiveStats = TripRepository::archiveStats();
    $users = Database::fetchAll(
        'SELECT id, username, role, active, last_login, api_token_enc, api_token_hash,
                api_last_used_at, api_last_ip, api_last_upload_at,
                (totp_secret IS NOT NULL) AS mfa_enabled
         FROM users ORDER BY id'
    );
    $allowedUploadCountries = GeoIp::allowedCountries();

    $currentUserMfaEnabled = false;
    foreach ($users as $u) {
        if ((int)$u['id'] === $currentUser['id']) {
            $currentUserMfaEnabled = (bool)$u['mfa_enabled'];
            break;
        }
    }

    $mfaSetup = null;
    if (!empty($_SESSION['totp_setup_secret'])) {
        $mfaSetup = [
            'secret' => $_SESSION['totp_setup_secret'],
            'uri'    => Totp::uri($_SESSION['totp_setup_secret'], $currentUser['username'], APP_NAME),
        ];
    }

    require BASE_PATH . '/templates/settings.php';
    exit;
}

// Manueller CSV-Upload
if ($path === '/upload') {
    Auth::requireAdmin();
    $uploadMessage = '';
    $uploadResult  = null;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        Auth::verifyCsrf();
        require_once BASE_PATH . '/src/UploadController.php';
        [$uploadResult, $uploadMessage] = UploadController::handle();
    }

    require BASE_PATH . '/templates/upload.php';
    exit;
}

// Archiv
if ($path === '/archive') {
    Auth::requireAdmin();
    $archFilters = array_filter([
        'machine_id' => $_GET['machine_id'] ?? '',
        'search'     => $_GET['search']     ?? '',
    ]);
    $archPage    = max(1, (int)($_GET['page'] ?? 1));
    $archPerPage = 25;
    $archMessage = '';

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        Auth::verifyCsrf();
        switch ($_POST['action'] ?? '') {
            case 'restore_trip':
                TripRepository::restoreTrip((int)$_POST['trip_id']);
                $archMessage = 'Fahrt wiederhergestellt.';
                break;
            case 'delete_trip':
                TripRepository::deleteTrip((int)$_POST['trip_id']);
                $archMessage = 'Fahrt dauerhaft gelöscht.';
                break;
        }
    }

    $archTotal = TripRepository::countArchived($archFilters);
    $archTrips = TripRepository::listArchived($archFilters, $archPerPage, ($archPage - 1) * $archPerPage);
    $archPages = (int)ceil($archTotal / $archPerPage);
    $archMachines = TripRepository::allMachines(includeSold: true);

    require BASE_PATH . '/templates/archive.php';
    exit;
}

// 404
http_response_code(404);
require BASE_PATH . '/templates/layout.php';
echo '<div class="container" style="padding-top:60px; text-align:center;">
    <h1 style="font-size:64px; color:#ccc;">404</h1>
    <p>Seite nicht gefunden. <a href="/dashboard">Zurück zur Übersicht</a></p>
</div>';
echo '</main></div></body></html>';
