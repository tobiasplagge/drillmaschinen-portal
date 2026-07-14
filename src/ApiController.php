<?php
declare(strict_types=1);

class ApiController
{
    public static function handle(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PATCH, OPTIONS');
        header('Access-Control-Allow-Headers: Authorization, Content-Type');

        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        // Globale Drosselung je Quell-IP – schützt u.a. /auth/token vor Brute-Force,
        // da API-Token seit v1.5 nicht mehr automatisch ablaufen.
        RateLimiter::enforceIpThrottle($_SERVER['REMOTE_ADDR'] ?? '');

        $path   = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $method = $_SERVER['REQUEST_METHOD'];

        try {
            // POST /api/trips/upload – ESP32-Kompatibilitäts-Endpunkt (multipart/form-data)
            if ($method === 'POST' && rtrim($path, '/') === '/api/trips/upload') {
                $apiUser = Auth::authenticateApi();
                self::handleEsp32Upload($apiUser);
                return;
            }

            // Basis-Pfad /api/v1 entfernen
            $path = preg_replace('#^/api/v1#', '', $path);
            $path = rtrim($path, '/') ?: '/';

            // POST /auth/token – Token ausstellen
            if ($method === 'POST' && $path === '/auth/token') {
                self::handleAuthToken();
                return;
            }

            // Ab hier: Bearer-Token erforderlich
            $apiUser = Auth::authenticateApi();

            // POST /trips – Fahrt mit Batch-Daten anlegen
            if ($method === 'POST' && $path === '/trips') {
                self::handleCreateTrip($apiUser);
                return;
            }

            // GET /trips – Fahrten abrufen
            if ($method === 'GET' && $path === '/trips') {
                self::handleListTrips();
                return;
            }

            // GET /trips/{id}
            if ($method === 'GET' && preg_match('#^/trips/(\d+)$#', $path, $m)) {
                self::handleGetTrip((int)$m[1]);
                return;
            }

            // POST /trips/{id}/events – Einzelnes Ereignis hinzufügen
            if ($method === 'POST' && preg_match('#^/trips/(\d+)/events$#', $path, $m)) {
                self::handleAddEvent((int)$m[1]);
                return;
            }

            // PATCH /trips/{id}/finish – Fahrt abschließen
            if ($method === 'PATCH' && preg_match('#^/trips/(\d+)/finish$#', $path, $m)) {
                self::handleFinishTrip((int)$m[1]);
                return;
            }

            self::error(404, 'Endpunkt nicht gefunden');
        } catch (Throwable $e) {
            $msg = APP_DEBUG ? $e->getMessage() : 'Interner Serverfehler';
            self::error(500, $msg);
        }
    }

    // ─── POST /auth/token ─────────────────────────────────────────────────────

    private static function handleAuthToken(): void
    {
        $body = self::readJson();
        $username = trim($body['username'] ?? '');
        $password = $body['password'] ?? '';

        if (!$username || !$password) {
            self::error(400, 'username und password erforderlich');
        }

        $row = Database::fetchOne(
            'SELECT id, password_hash FROM users WHERE username = ? AND active = 1',
            [$username]
        );
        if (!$row || !password_verify($password, $row['password_hash'])) {
            self::error(401, 'Ungültige Zugangsdaten');
        }

        $rawToken  = Auth::generateApiToken();
        $hash      = Auth::hashToken($rawToken);
        Database::query(
            'UPDATE users SET api_token_hash = ?, api_token_expires_at = NULL WHERE id = ?',
            [$hash, $row['id']]
        );

        self::json([
            'token'      => $rawToken,
            'expires_at' => null,
            'validity'   => 'unlimited',
            'note'       => 'Token im Header senden: Authorization: Bearer <token>',
        ], 200);
    }

    // ─── POST /trips ──────────────────────────────────────────────────────────

    private static function handleCreateTrip(array $apiUser): void
    {
        self::enforceUploadHardening((int)$apiUser['id']);

        $body = self::readJson();

        $required = ['machine_id', 'field_name', 'started_at'];
        foreach ($required as $f) {
            if (empty($body[$f])) {
                self::error(400, "Pflichtfeld fehlt: $f");
            }
        }

        foreach (['started_at', 'ended_at'] as $f) {
            if (!empty($body[$f]) && !self::isValidDatetime($body[$f])) {
                self::error(400, "Ungültiges Datumsformat für $f (ISO 8601 erwartet)");
            }
        }

        if (!empty($body['gps_points'])) {
            foreach ($body['gps_points'] as $i => $p) {
                if (!isset($p['timestamp'], $p['lat'], $p['lon'])) {
                    self::error(400, "gps_points[$i]: timestamp, lat, lon erforderlich");
                }
                if (!is_numeric($p['lat']) || !is_numeric($p['lon'])) {
                    self::error(400, "gps_points[$i]: lat/lon müssen numerisch sein");
                }
            }
        }

        $allowedTypes = ['fault', 'blower', 'info', 'warning'];
        if (!empty($body['events'])) {
            foreach ($body['events'] as $i => $ev) {
                if (!isset($ev['timestamp'], $ev['type'], $ev['message'])) {
                    self::error(400, "events[$i]: timestamp, type, message erforderlich");
                }
                if (!in_array($ev['type'], $allowedTypes, true)) {
                    self::error(400, "events[$i]: type muss eine von " . implode(', ', $allowedTypes) . " sein");
                }
            }
        }

        $tripId = TripRepository::createTrip($body);
        RateLimiter::markUpload((int)$apiUser['id']);

        self::json([
            'trip_id' => $tripId,
            'message' => 'Fahrt erfolgreich übermittelt',
        ], 201);
    }

    // ─── GET /trips ───────────────────────────────────────────────────────────

    private static function handleListTrips(): void
    {
        $page    = max(1, (int)($_GET['page'] ?? 1));
        $limit   = min(100, max(1, (int)($_GET['limit'] ?? 50)));
        $offset  = ($page - 1) * $limit;
        $filters = array_intersect_key($_GET, array_flip(['machine_id', 'status', 'date_from', 'date_to', 'search']));

        $total = TripRepository::countAll($filters);
        $trips = TripRepository::list($filters, $limit, $offset);

        self::json([
            'total'  => $total,
            'page'   => $page,
            'limit'  => $limit,
            'trips'  => $trips,
        ]);
    }

    // ─── GET /trips/{id} ──────────────────────────────────────────────────────

    private static function handleGetTrip(int $id): void
    {
        $trip = TripRepository::find($id);
        if (!$trip) {
            self::error(404, 'Fahrt nicht gefunden');
        }
        $trip['gps_points'] = TripRepository::gpsPoints($id);
        $trip['events']     = TripRepository::events($id);

        self::json($trip);
    }

    // ─── POST /trips/{id}/events ──────────────────────────────────────────────

    private static function handleAddEvent(int $tripId): void
    {
        $trip = TripRepository::find($tripId);
        if (!$trip) {
            self::error(404, 'Fahrt nicht gefunden');
        }

        $body = self::readJson();
        if (empty($body['type']) || empty($body['message']) || empty($body['timestamp'])) {
            self::error(400, 'type, message und timestamp erforderlich');
        }

        Database::query(
            "INSERT INTO events (trip_id, recorded_at, type, message, lat, lon)
             VALUES (?, ?, ?, ?, ?, ?)",
            [$tripId, $body['timestamp'], $body['type'], $body['message'],
             $body['lat'] ?? null, $body['lon'] ?? null]
        );

        self::json(['message' => 'Ereignis gespeichert'], 201);
    }

    // ─── PATCH /trips/{id}/finish ─────────────────────────────────────────────

    private static function handleFinishTrip(int $tripId): void
    {
        $trip = TripRepository::find($tripId);
        if (!$trip) {
            self::error(404, 'Fahrt nicht gefunden');
        }

        $body = self::readJson();
        Database::query(
            "UPDATE trips SET ended_at = ?, area_ha = ?, status = 'completed' WHERE id = ?",
            [$body['ended_at'] ?? date('Y-m-d H:i:s'), $body['area_ha'] ?? null, $tripId]
        );

        self::json(['message' => 'Fahrt abgeschlossen']);
    }

    // ─── POST /api/trips/upload – ESP32 multipart/form-data Upload ────────────
    //
    // Unterstützt:
    //   trip_id           (string)    Fahrt-ID, z.B. "M01-B000001-F0001"
    //   device_id         (string)    Geräte-ID
    //   metadata          (Datei)     JSON oder Key=Value Text (ESP32 meta.txt)
    //   gps_csv           (CSV-Datei) GPS-Spur
    //   main_events_csv   (CSV-Datei) Hauptsignal-Ereignisse
    //   sensor_events_csv (CSV-Datei) Sensor-Auslösungen
    //   combined_geojson  (Datei)     wird ignoriert

    private static function handleEsp32Upload(array $apiUser): void
    {
        self::enforceUploadHardening((int)$apiUser['id']);

        // Metadaten lesen – unterstützt JSON und Key=Value (ESP32 meta.txt)
        $metadata = [];
        if (!empty($_FILES['metadata']['tmp_name'])) {
            $raw      = file_get_contents($_FILES['metadata']['tmp_name']);
            $metadata = self::parseMetadata($raw);
        }

        $tripId   = trim($_POST['trip_id']  ?? $metadata['trip_id']  ?? '');
        $deviceId = trim($_POST['device_id'] ?? $metadata['device_id'] ?? $metadata['module'] ?? 'ESP32');

        if (!$tripId) {
            self::error(400, 'trip_id fehlt');
        }

        // Duplikat-Check über esp32_trip_id-Spalte
        $existing = Database::fetchOne(
            "SELECT id FROM trips WHERE esp32_trip_id = ?",
            [$tripId]
        );
        if ($existing) {
            RateLimiter::markUpload((int)$apiUser['id']);
            self::json([
                'trip_id' => (int)$existing['id'],
                'message' => 'Fahrt bereits vorhanden (doppelter Upload ignoriert)',
                'skipped' => true,
            ], 200);
        }

        // GPS-CSV parsen
        $gpsPoints   = [];
        $maxUptimeMs = 0;
        if (!empty($_FILES['gps_csv']['tmp_name'])) {
            $gpsPoints   = self::parseGpsCsv($_FILES['gps_csv']['tmp_name']);
            $maxUptimeMs = !empty($gpsPoints) ? max(array_column($gpsPoints, '_uptime_ms')) : 0;
        }

        // Zeitbasis bestimmen: bevorzuge echten GNSS-Timestamp aus Metadaten
        $baseTs = self::resolveBaseTimestamp($metadata, $maxUptimeMs);

        // GPS-Punkte mit echten Timestamps versehen, _uptime_ms entfernen
        $startUptimeMs = !empty($gpsPoints) ? $gpsPoints[0]['_uptime_ms'] : 0;
        foreach ($gpsPoints as &$pt) {
            $ts = $baseTs + (int)(($pt['_uptime_ms'] - $startUptimeMs) / 1000);
            $pt['timestamp'] = date('Y-m-d H:i:s', $ts);
            unset($pt['_uptime_ms']);
        }
        unset($pt);

        // Trip-Start/-Ende
        $startedAt = $gpsPoints ? $gpsPoints[0]['timestamp']  : date('Y-m-d H:i:s', $baseTs);
        $endedAt   = $gpsPoints ? end($gpsPoints)['timestamp'] : date('Y-m-d H:i:s');

        // Hauptsignal-Ereignisse parsen
        $events = [];
        if (!empty($_FILES['main_events_csv']['tmp_name'])) {
            $events = array_merge($events,
                self::parseMainEventsCsv($_FILES['main_events_csv']['tmp_name'], $baseTs, $startUptimeMs)
            );
        }

        // Sensor-Ereignisse parsen
        if (!empty($_FILES['sensor_events_csv']['tmp_name'])) {
            $events = array_merge($events,
                self::parseSensorEventsCsv($_FILES['sensor_events_csv']['tmp_name'], $baseTs, $startUptimeMs)
            );
        }

        // Fahrt speichern
        $tripData = [
            'esp32_trip_id' => $tripId,
            'machine_id'    => $deviceId,
            'field_name'    => $metadata['field_name'] ?? $metadata['field'] ?? 'Unbekannt',
            'started_at'    => $startedAt,
            'ended_at'      => $endedAt,
            'area_ha'       => null,
            'seed_type'     => $metadata['crop_name'] ?? $metadata['crop'] ?? null,
            'status'        => 'completed',
            'notes'         => sprintf(
                "firmware=%s\ngps_points=%d\nuploaded_at=%s",
                $metadata['firmware_version'] ?? '',
                count($gpsPoints),
                date('Y-m-d\TH:i:s\Z')
            ),
            'gps_points' => $gpsPoints,
            'events'     => $events,
        ];

        $newTripId = TripRepository::createTrip($tripData);
        RateLimiter::markUpload((int)$apiUser['id']);

        self::json([
            'trip_id' => $newTripId,
            'message' => 'Fahrt erfolgreich übermittelt',
            'stats'   => [
                'gps_points' => count($gpsPoints),
                'events'     => count($events),
            ],
        ], 201);
    }

    // ─── Metadaten-Parser: JSON oder ESP32 Key=Value Text ─────────────────────

    public static function parseMetadataPublic(string $raw): array
    {
        return self::parseMetadata($raw);
    }

    public static function parseGpsCsvPublic(string $file): array
    {
        return self::parseGpsCsv($file);
    }

    public static function parseMainEventsCsvPublic(string $file, int $baseTs, int $startUptimeMs): array
    {
        return self::parseMainEventsCsv($file, $baseTs, $startUptimeMs);
    }

    public static function parseSensorEventsCsvPublic(string $file, int $baseTs, int $startUptimeMs): array
    {
        return self::parseSensorEventsCsv($file, $baseTs, $startUptimeMs);
    }

    public static function resolveBaseTimestampPublic(array $metadata, int $maxUptimeMs): int
    {
        return self::resolveBaseTimestamp($metadata, $maxUptimeMs);
    }

    private static function parseMetadata(string $raw): array
    {
        // Versuche JSON
        $json = json_decode($raw, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($json)) {
            return $json;
        }

        // Fallback: Key=Value (ESP32 meta.txt Format)
        $meta = [];
        foreach (explode("\n", trim($raw)) as $line) {
            $line = trim($line);
            if ($line === '' || !str_contains($line, '=')) {
                continue;
            }
            [$k, $v] = explode('=', $line, 2);
            $meta[trim($k)] = trim($v);
        }
        return $meta;
    }

    // ─── Zeitbasis ermitteln ──────────────────────────────────────────────────
    // Reihenfolge: start_real_time aus Meta → uploaded_at - max_uptime → jetzt

    private static function resolveBaseTimestamp(array $metadata, int $maxUptimeMs): int
    {
        // Echter GNSS-Timestamp aus Metadaten (nach Firmware-Anpassung verfügbar)
        if (!empty($metadata['start_real_time']) && is_numeric($metadata['start_real_time'])) {
            return (int)$metadata['start_real_time'];
        }

        // uploaded_at aus Metadaten (JSON-Upload von Firmware)
        if (!empty($metadata['uploaded_at'])) {
            $ts = strtotime($metadata['uploaded_at']);
            if ($ts > 0 && $maxUptimeMs > 0) {
                return $ts - (int)($maxUptimeMs / 1000);
            }
        }

        // Fallback: Jetzt minus Fahrtdauer
        return $maxUptimeMs > 0 ? time() - (int)($maxUptimeMs / 1000) : time();
    }

    // ─── CSV-Parser: GPS-Log ──────────────────────────────────────────────────
    // Spalten: index,uptime_ms,crop_name,latitude,longitude,accuracy_m,
    //          speed_mps,heading_deg,satellites,source,live_mask,main_mask

    private static function parseGpsCsv(string $file): array
    {
        $points = [];
        $handle = fopen($file, 'r');
        if (!$handle) return $points;

        $header = fgetcsv($handle);
        if (!$header) { fclose($handle); return $points; }

        $col = array_flip(array_map('trim', $header));

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 5) continue;
            $lat = isset($col['latitude'])  ? (float)$row[$col['latitude']]  : null;
            $lon = isset($col['longitude']) ? (float)$row[$col['longitude']] : null;
            if (!$lat && !$lon) continue;

            $speedMps  = isset($col['speed_mps'])    ? (float)$row[$col['speed_mps']]    : null;
            $uptimeMs  = isset($col['uptime_ms'])    ? (int)$row[$col['uptime_ms']]      : 0;
            $mainMask  = isset($col['main_mask'])    ? (int)$row[$col['main_mask']]      : 0;
            $accuracy  = isset($col['accuracy_m'])   ? (float)$row[$col['accuracy_m']]   : null;
            $heading   = isset($col['heading_deg'])  ? (float)$row[$col['heading_deg']]  : null;
            $sats      = isset($col['satellites'])   ? (int)$row[$col['satellites']]     : null;
            $source    = isset($col['source'])       ? trim($row[$col['source']])         : null;

            $points[] = [
                '_uptime_ms'           => $uptimeMs,
                'timestamp'            => '',
                'lat'                  => $lat,
                'lon'                  => $lon,
                'speed_kmh'            => $speedMps !== null ? round($speedMps * 3.6, 2) : null,
                'blower_rpm'           => null,
                'blower_pressure_mbar' => null,
                'seed_rate_kgha'       => null,
                'working'              => $mainMask > 0,
                'accuracy_m'           => $accuracy,
                'heading_deg'          => $heading,
                'satellites'           => $sats,
                'gps_source'           => ($source !== null) ? ($source === 'gnss' ? 1 : 0) : null,
            ];
        }
        fclose($handle);
        return $points;
    }

    // ─── CSV-Parser: Hauptsignal-Ereignisse ───────────────────────────────────
    // Spalten: index,uptime_ms,channel,detected,crop_name,
    //          latitude,longitude,accuracy_m,live_mask,main_mask

    private static function parseMainEventsCsv(string $file, int $baseTs, int $startUptimeMs): array
    {
        $events = [];
        $handle = fopen($file, 'r');
        if (!$handle) return $events;

        $header = fgetcsv($handle);
        if (!$header) { fclose($handle); return $events; }
        $col = array_flip(array_map('trim', $header));

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 4) continue;
            $detected = isset($col['detected']) ? (int)$row[$col['detected']] : 0;
            if (!$detected) continue;

            $uptimeMs = isset($col['uptime_ms']) ? (int)$row[$col['uptime_ms']] : 0;
            $channel  = isset($col['channel'])   ? (int)$row[$col['channel']]   : 0;
            $lat      = (isset($col['latitude'])  && $row[$col['latitude']] !== '')  ? (float)$row[$col['latitude']]  : null;
            $lon      = (isset($col['longitude']) && $row[$col['longitude']] !== '') ? (float)$row[$col['longitude']] : null;

            $ts = $baseTs + (int)(($uptimeMs - $startUptimeMs) / 1000);

            $events[] = [
                'timestamp' => date('Y-m-d H:i:s', $ts),
                'type'      => 'fault',
                'message'   => sprintf('Hauptsignal erkannt: Kanal %d', $channel),
                'lat'       => $lat,
                'lon'       => $lon,
            ];
        }
        fclose($handle);
        return $events;
    }

    // ─── CSV-Parser: Sensor-Ereignisse ────────────────────────────────────────
    // Spalten: index,start_uptime_ms,end_uptime_ms,duration_ms,duration_s,
    //          channel,channel_name,crop_name,start_latitude,start_longitude,
    //          start_accuracy_m,end_latitude,end_longitude,end_accuracy_m,
    //          live_mask_start,main_mask_start,live_mask_end,main_mask_end

    private static function parseSensorEventsCsv(string $file, int $baseTs, int $startUptimeMs): array
    {
        $events = [];
        $handle = fopen($file, 'r');
        if (!$handle) return $events;

        $header = fgetcsv($handle);
        if (!$header) { fclose($handle); return $events; }
        $col = array_flip(array_map('trim', $header));

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) < 6) continue;

            $startMs     = isset($col['start_uptime_ms']) ? (int)$row[$col['start_uptime_ms']]   : 0;
            $durationS   = isset($col['duration_s'])      ? (float)$row[$col['duration_s']]       : 0;
            $channelName = isset($col['channel_name'])    ? trim($row[$col['channel_name']])       : '';
            $channel     = isset($col['channel'])         ? (int)$row[$col['channel']]            : 0;
            $lat         = (isset($col['start_latitude'])  && $row[$col['start_latitude']] !== '')  ? (float)$row[$col['start_latitude']]  : null;
            $lon         = (isset($col['start_longitude']) && $row[$col['start_longitude']] !== '') ? (float)$row[$col['start_longitude']] : null;

            $label = $channelName ?: "Kanal $channel";
            $ts    = $baseTs + (int)(($startMs - $startUptimeMs) / 1000);

            $events[] = [
                'timestamp' => date('Y-m-d H:i:s', $ts),
                'type'      => 'info',
                'message'   => sprintf('Sensor ausgelöst: %s (%.1f s)', $label, $durationS),
                'lat'       => $lat,
                'lon'       => $lon,
            ];
        }
        fclose($handle);
        return $events;
    }

    // ─── Härtung für dauerhaft gültige Token ───────────────────────────────────
    // Max. 1 Upload/Stunde je Token + Geo-Einschränkung (Default: nur EU), da API-Token
    // seit v1.5 nicht mehr automatisch ablaufen (ESP32-Geräte im Feld sind schwer zu tauschen).

    private static function enforceUploadHardening(int $userId): void
    {
        RateLimiter::enforceUploadInterval($userId);

        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (!GeoIp::isUploadAllowed($ip)) {
            self::error(403, 'Upload aus diesem Land ist nicht zugelassen.');
        }
    }

    // ─── Hilfsmethoden ────────────────────────────────────────────────────────

    private static function readJson(): array
    {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            self::error(400, 'Ungültiger JSON-Body: ' . json_last_error_msg());
        }
        return $data ?? [];
    }

    private static function isValidDatetime(string $dt): bool
    {
        return (bool)preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?/', $dt);
    }

    private static function json(mixed $data, int $status = 200): never
    {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    private static function error(int $status, string $message): never
    {
        http_response_code($status);
        echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
