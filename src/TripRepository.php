<?php
declare(strict_types=1);

class TripRepository
{
    // ─── Fahrten-Liste (Dashboard, nur nicht-archivierte) ─────────────────────

    public static function countAll(array $filters = []): int
    {
        [$where, $params] = self::buildWhere($filters);
        $row = Database::fetchOne(
            "SELECT COUNT(*) AS n FROM trips t $where",
            $params
        );
        return (int)($row['n'] ?? 0);
    }

    public static function list(array $filters = [], int $limit = 25, int $offset = 0): array
    {
        [$where, $params] = self::buildWhere($filters);
        $params[] = $limit;
        $params[] = $offset;

        return Database::fetchAll(
            "SELECT
                t.id,
                t.esp32_trip_id,
                t.machine_id,
                COALESCE(m.name, t.machine_id) AS machine_name,
                t.field_name,
                t.started_at,
                t.ended_at,
                t.area_ha,
                t.seed_type,
                t.status,
                COUNT(CASE WHEN e.type = 'fault'   THEN 1 END) AS fault_count,
                COUNT(CASE WHEN e.type = 'blower'  THEN 1 END) AS blower_count,
                COUNT(CASE WHEN e.type = 'warning' THEN 1 END) AS warning_count,
                COUNT(e.id) AS event_count
             FROM trips t
             LEFT JOIN machines m ON m.machine_id = t.machine_id
             LEFT JOIN events e   ON e.trip_id    = t.id
             $where
             GROUP BY t.id
             ORDER BY t.started_at DESC
             LIMIT ? OFFSET ?",
            $params
        );
    }

    // ─── KPIs ─────────────────────────────────────────────────────────────────

    public static function kpis(): array
    {
        $row = Database::fetchOne(
            "SELECT
                COUNT(*)          AS total_trips,
                COALESCE(SUM(area_ha), 0) AS total_area
             FROM trips
             WHERE archived_at IS NULL"
        );
        $faults = Database::fetchOne(
            "SELECT COUNT(*) AS n FROM events
             WHERE type = 'fault' AND resolved = 0
               AND recorded_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH)"
        );
        $machines = Database::fetchOne(
            "SELECT COUNT(*) AS n FROM machines WHERE active = 1 AND sold_at IS NULL"
        );
        return [
            'total_trips'     => (int)$row['total_trips'],
            'total_area'      => (float)$row['total_area'],
            'open_faults'     => (int)$faults['n'],
            'active_machines' => (int)$machines['n'],
        ];
    }

    public static function portalStatus(): array
    {
        $dbOk = false;
        try {
            $ping = Database::fetchOne('SELECT 1 AS ok');
            $dbOk = !empty($ping['ok']);
        } catch (Throwable $e) {
            $dbOk = false;
        }

        return [
            'portal' => [
                'label' => APP_MAINTENANCE_MODE ? 'Wartungsmodus' : 'Online',
                'state' => APP_MAINTENANCE_MODE ? 'maintenance' : 'online',
                'detail' => APP_MAINTENANCE_MODE
                    ? APP_MAINTENANCE_MESSAGE
                    : 'Portal antwortet normal und liefert aktuelle Daten.',
            ],
            'database' => [
                'label' => $dbOk ? 'Verbunden' : 'Nicht erreichbar',
                'state' => $dbOk ? 'online' : 'offline',
                'detail' => $dbOk
                    ? 'Die Datenbankverbindung ist aktiv.'
                    : 'Die Datenbank konnte beim Prüfen nicht erreicht werden.',
            ],
            'mode' => [
                'label' => APP_MAINTENANCE_MODE ? 'Aktiv' : 'Deaktiviert',
                'state' => APP_MAINTENANCE_MODE ? 'warn' : 'online',
                'detail' => 'Steuert, ob nicht-administrative Bereiche gesperrt werden.',
            ],
            'updated_at' => date('d.m.Y H:i'),
        ];
    }

    public static function currentMachineStatus(): ?array
    {
        $row = Database::fetchOne(
            "SELECT
                t.id,
                t.machine_id,
                COALESCE(m.name, t.machine_id) AS machine_name,
                t.field_name,
                t.status,
                t.started_at,
                t.ended_at,
                (
                    SELECT COUNT(*)
                    FROM events e
                    WHERE e.trip_id = t.id AND e.type = 'fault' AND e.resolved = 0
                ) AS open_faults,
                (
                    SELECT COUNT(*)
                    FROM events e
                    WHERE e.trip_id = t.id
                ) AS event_count,
                (
                    SELECT gp.recorded_at
                    FROM gps_points gp
                    WHERE gp.trip_id = t.id
                    ORDER BY gp.recorded_at DESC
                    LIMIT 1
                ) AS last_seen_at,
                (
                    SELECT e.message
                    FROM events e
                    WHERE e.trip_id = t.id
                    ORDER BY e.recorded_at DESC, e.id DESC
                    LIMIT 1
                ) AS last_event
             FROM trips t
             LEFT JOIN machines m ON m.machine_id = t.machine_id
             WHERE t.status = 'active'
             ORDER BY t.started_at DESC, t.id DESC
             LIMIT 1"
        );

        if (!$row) {
            return null;
        }

        $lastSeen = !empty($row['last_seen_at']) ? new DateTime((string)$row['last_seen_at']) : null;
        $ageMin   = $lastSeen ? (int) floor((time() - $lastSeen->getTimestamp()) / 60) : null;
        $state    = 'online';
        $stateLabel = 'Aktiv';
        if ((int)$row['open_faults'] > 0) {
            $state = 'warn';
            $stateLabel = 'Mit Störung';
        }
        if ($ageMin !== null && $ageMin >= 10) {
            $state = 'offline';
            $stateLabel = 'Keine Rückmeldung';
        }

        return [
            'id'          => (int)$row['id'],
            'machine_id'  => (string)$row['machine_id'],
            'machine_name'=> (string)$row['machine_name'],
            'field_name'  => (string)$row['field_name'],
            'status'      => (string)$row['status'],
            'open_faults' => (int)$row['open_faults'],
            'event_count' => (int)$row['event_count'],
            'last_seen_at'=> $row['last_seen_at'] ? (new DateTime((string)$row['last_seen_at']))->format('d.m.Y H:i') : null,
            'last_event'  => $row['last_event'] ?: null,
            'age_min'     => $ageMin,
            'state'       => $state,
            'state_label' => $stateLabel,
            'started_at'  => (new DateTime((string)$row['started_at']))->format('d.m.Y H:i'),
        ];
    }

    // ─── Einzelne Fahrt ───────────────────────────────────────────────────────

    public static function find(int $id): array|false
    {
        return Database::fetchOne(
            "SELECT t.*,
                    COALESCE(m.name, t.machine_id) AS machine_name
             FROM trips t
             LEFT JOIN machines m ON m.machine_id = t.machine_id
             WHERE t.id = ?",
            [$id]
        );
    }

    public static function gpsPoints(int $tripId): array
    {
        return Database::fetchAll(
            "SELECT recorded_at, lat, lon, speed_kmh,
                    blower_rpm, blower_pressure_mbar, seed_rate_kgha, working,
                    accuracy_m, heading_deg, satellites, gps_source
             FROM gps_points
             WHERE trip_id = ?
             ORDER BY recorded_at ASC",
            [$tripId]
        );
    }

    public static function events(int $tripId): array
    {
        return Database::fetchAll(
            "SELECT id, recorded_at, type, message, lat, lon, resolved
             FROM events
             WHERE trip_id = ?
             ORDER BY recorded_at ASC",
            [$tripId]
        );
    }

    public static function pdfExports(int $tripId): array
    {
        return Database::fetchAll(
            "SELECT id, exported_by_user_id, exported_by_username, exported_at,
                    signature, pdf_sha256, filename, file_size
             FROM trip_pdf_exports
             WHERE trip_id = ?
             ORDER BY exported_at DESC, id DESC",
            [$tripId]
        );
    }

    public static function recordPdfExport(
        int $tripId,
        int $userId,
        string $username,
        DateTimeInterface $exportedAt,
        string $signature,
        string $pdfSha256,
        string $filename,
        int $fileSize
    ): void {
        Database::query(
            "INSERT INTO trip_pdf_exports
                (trip_id, exported_by_user_id, exported_by_username, exported_at,
                 signature, pdf_sha256, filename, file_size)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            [
                $tripId, $userId, $username, $exportedAt->format('Y-m-d H:i:s'),
                $signature, $pdfSha256, $filename, $fileSize,
            ]
        );
    }

    // ─── Fahrt löschen (Hard-Delete, inkl. GPS und Ereignisse) ───────────────

    public static function deleteTrip(int $id): void
    {
        $pdo = Database::get();
        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM gps_points WHERE trip_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM events WHERE trip_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM trips WHERE id = ?")->execute([$id]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    // ─── Archivierung ─────────────────────────────────────────────────────────

    public static function archiveOldTrips(): int
    {
        $cutoff = date('Y-m-d H:i:s', strtotime('-12 months'));
        $stmt = Database::query(
            "UPDATE trips SET archived_at = NOW()
             WHERE archived_at IS NULL AND started_at < ? AND status != 'active'",
            [$cutoff]
        );
        return $stmt->rowCount();
    }

    public static function purgeExpiredArchive(): int
    {
        $cutoff = date('Y-m-d H:i:s', strtotime('-5 years'));
        $rows = Database::fetchAll(
            "SELECT id FROM trips WHERE archived_at IS NOT NULL AND archived_at < ?",
            [$cutoff]
        );
        $count = 0;
        foreach ($rows as $row) {
            self::deleteTrip((int)$row['id']);
            $count++;
        }
        return $count;
    }

    public static function restoreTrip(int $id): void
    {
        Database::query("UPDATE trips SET archived_at = NULL WHERE id = ?", [$id]);
    }

    public static function countArchived(array $filters = []): int
    {
        [$where, $params] = self::buildArchiveWhere($filters);
        $row = Database::fetchOne(
            "SELECT COUNT(*) AS n FROM trips t $where",
            $params
        );
        return (int)($row['n'] ?? 0);
    }

    public static function listArchived(array $filters = [], int $limit = 25, int $offset = 0): array
    {
        [$where, $params] = self::buildArchiveWhere($filters);
        $params[] = $limit;
        $params[] = $offset;

        return Database::fetchAll(
            "SELECT
                t.id,
                t.esp32_trip_id,
                t.machine_id,
                COALESCE(m.name, t.machine_id) AS machine_name,
                t.field_name,
                t.started_at,
                t.ended_at,
                t.area_ha,
                t.seed_type,
                t.status,
                t.archived_at,
                COUNT(CASE WHEN e.type = 'fault' THEN 1 END) AS fault_count,
                COUNT(e.id) AS event_count
             FROM trips t
             LEFT JOIN machines m ON m.machine_id = t.machine_id
             LEFT JOIN events e   ON e.trip_id    = t.id
             $where
             GROUP BY t.id
             ORDER BY t.archived_at DESC
             LIMIT ? OFFSET ?",
            $params
        );
    }

    public static function archiveStats(): array
    {
        $total = Database::fetchOne(
            "SELECT COUNT(*) AS n FROM trips WHERE archived_at IS NOT NULL"
        );
        $expireSoon = Database::fetchOne(
            "SELECT COUNT(*) AS n FROM trips
             WHERE archived_at IS NOT NULL
               AND archived_at < ?",
            [date('Y-m-d H:i:s', strtotime('-4 years 6 months'))]
        );
        return [
            'total'       => (int)($total['n'] ?? 0),
            'expire_soon' => (int)($expireSoon['n'] ?? 0),
        ];
    }

    // ─── Maschinen ────────────────────────────────────────────────────────────

    public static function allMachines(bool $includeSold = false, ?int $soldWithinDays = null): array
    {
        if (!$includeSold) {
            $where = 'WHERE sold_at IS NULL';
        } elseif ($soldWithinDays !== null) {
            $days = max(0, $soldWithinDays);
            $where = "WHERE sold_at IS NULL OR sold_at >= DATE_SUB(NOW(), INTERVAL $days DAY)";
        } else {
            $where = '';
        }
        return Database::fetchAll(
            "SELECT machine_id, name, description, active, sold_at,
                    serial_number, purchase_date, location
             FROM machines $where ORDER BY machine_id"
        );
    }

    public static function machineById(string $machineId): array|false
    {
        return Database::fetchOne(
            "SELECT * FROM machines WHERE machine_id = ?",
            [$machineId]
        );
    }

    public static function saveMachine(
        string $machineId,
        string $name,
        string $desc,
        string $serialNumber = '',
        ?string $purchaseDate = null,
        string $location = ''
    ): void
    {
        Database::query(
            "INSERT INTO machines
                (machine_id, name, description, serial_number, purchase_date, location)
             VALUES (?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                name = VALUES(name), description = VALUES(description),
                serial_number = VALUES(serial_number), purchase_date = VALUES(purchase_date),
                location = VALUES(location)",
            [$machineId, $name, $desc, $serialNumber ?: null, $purchaseDate ?: null, $location ?: null]
        );
    }

    public static function toggleMachineActive(string $machineId, bool $active): void
    {
        Database::query(
            "UPDATE machines SET active = ? WHERE machine_id = ?",
            [(int)$active, $machineId]
        );
    }

    public static function markMachineSold(string $machineId): void
    {
        Database::query(
            "UPDATE machines SET sold_at = NOW(), active = 0 WHERE machine_id = ?",
            [$machineId]
        );
    }

    public static function restoreMachine(string $machineId): void
    {
        Database::query(
            "UPDATE machines SET sold_at = NULL WHERE machine_id = ?",
            [$machineId]
        );
    }

    // ─── Fahrt anlegen (API Batch-Upload) ─────────────────────────────────────

    public static function createTrip(array $data): int
    {
        $pdo = Database::get();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                "INSERT IGNORE INTO machines (machine_id, name) VALUES (?, ?)"
            )->execute([$data['machine_id'], $data['machine_id']]);

            $pdo->prepare(
                "INSERT INTO trips
                    (esp32_trip_id, machine_id, field_name, started_at, ended_at, area_ha,
                     seed_type, seed_rate_kgha, working_width_m,
                     blower_pressure_mbar, status, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $data['esp32_trip_id']        ?? null,
                $data['machine_id'],
                $data['field_name'],
                $data['started_at'],
                $data['ended_at']             ?? null,
                $data['area_ha']              ?? null,
                $data['seed_type']            ?? null,
                $data['seed_rate_kgha']       ?? null,
                $data['working_width_m']      ?? null,
                $data['blower_pressure_mbar'] ?? null,
                $data['status']               ?? 'completed',
                $data['notes']                ?? null,
            ]);
            $tripId = (int)$pdo->lastInsertId();

            if (!empty($data['gps_points'])) {
                self::insertGpsPoints($pdo, $tripId, $data['gps_points']);
            }

            if (!empty($data['events'])) {
                $stmtEv = $pdo->prepare(
                    "INSERT INTO events (trip_id, recorded_at, type, message, lat, lon)
                     VALUES (?, ?, ?, ?, ?, ?)"
                );
                foreach ($data['events'] as $ev) {
                    $stmtEv->execute([
                        $tripId,
                        $ev['timestamp'],
                        $ev['type'],
                        $ev['message'],
                        $ev['lat'] ?? null,
                        $ev['lon'] ?? null,
                    ]);
                }
            }

            $pdo->commit();
            return $tripId;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private static function insertGpsPoints(PDO $pdo, int $tripId, array $points): void
    {
        $chunkSize = 500;
        $chunks    = array_chunk($points, $chunkSize);

        foreach ($chunks as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '(?,?,?,?,?,?,?,?,?,?,?,?,?)'));
            $stmt = $pdo->prepare(
                "INSERT INTO gps_points
                    (trip_id, recorded_at, lat, lon, speed_kmh,
                     blower_rpm, blower_pressure_mbar, seed_rate_kgha, working,
                     accuracy_m, heading_deg, satellites, gps_source)
                 VALUES $placeholders"
            );
            $values = [];
            foreach ($chunk as $p) {
                $values[] = $tripId;
                $values[] = $p['timestamp'];
                $values[] = $p['lat'];
                $values[] = $p['lon'];
                $values[] = $p['speed_kmh']            ?? null;
                $values[] = $p['blower_rpm']           ?? null;
                $values[] = $p['blower_pressure_mbar'] ?? null;
                $values[] = $p['seed_rate_kgha']       ?? null;
                $values[] = isset($p['working']) ? (int)$p['working'] : 1;
                $values[] = $p['accuracy_m']           ?? null;
                $values[] = $p['heading_deg']          ?? null;
                $values[] = $p['satellites']           ?? null;
                $values[] = $p['gps_source']           ?? null;
            }
            $stmt->execute($values);
        }
    }

    // ─── Störung als behoben markieren ────────────────────────────────────────

    public static function resolveEvent(int $eventId): void
    {
        Database::query(
            "UPDATE events SET resolved = 1 WHERE id = ?",
            [$eventId]
        );
    }

    // ─── WHERE-Builder ────────────────────────────────────────────────────────

    private static function buildWhere(array $filters): array
    {
        $conditions = ['t.archived_at IS NULL'];
        $params     = [];

        if (!empty($filters['machine_id'])) {
            $conditions[] = 't.machine_id = ?';
            $params[]     = $filters['machine_id'];
        }
        if (!empty($filters['status'])) {
            $conditions[] = 't.status = ?';
            $params[]     = $filters['status'];
        }
        if (!empty($filters['date_from'])) {
            $conditions[] = 't.started_at >= ?';
            $params[]     = $filters['date_from'] . ' 00:00:00';
        }
        if (!empty($filters['date_to'])) {
            $conditions[] = 't.started_at <= ?';
            $params[]     = $filters['date_to'] . ' 23:59:59';
        }
        if (!empty($filters['search'])) {
            $conditions[] = '(t.field_name LIKE ? OR t.machine_id LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $where = 'WHERE ' . implode(' AND ', $conditions);
        return [$where, $params];
    }

    private static function buildArchiveWhere(array $filters): array
    {
        $conditions = ['t.archived_at IS NOT NULL'];
        $params     = [];

        if (!empty($filters['machine_id'])) {
            $conditions[] = 't.machine_id = ?';
            $params[]     = $filters['machine_id'];
        }
        if (!empty($filters['search'])) {
            $conditions[] = '(t.field_name LIKE ? OR t.machine_id LIKE ?)';
            $like = '%' . $filters['search'] . '%';
            $params[] = $like;
            $params[] = $like;
        }

        $where = 'WHERE ' . implode(' AND ', $conditions);
        return [$where, $params];
    }
}
