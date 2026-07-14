<?php
declare(strict_types=1);

class UploadController
{
    public static function handle(): array
    {
        if (empty($_FILES['gps_csv']['tmp_name'])) {
            return [null, 'Fehler: GPS-CSV ist erforderlich.'];
        }

        // Metadaten: aus Datei oder aus Formularfeldern
        $metadata = self::resolveMetadata();

        $tripId   = trim($_POST['trip_id']  ?? $metadata['trip_id']  ?? '');
        $deviceId = trim($_POST['device_id'] ?? $metadata['device_id'] ?? $metadata['module'] ?? 'Manuell');
        $fieldName = trim($_POST['field_name'] ?? $metadata['field_name'] ?? $metadata['field'] ?? 'Unbekannt');
        $cropName  = trim($_POST['crop_name']  ?? $metadata['crop_name']  ?? $metadata['crop']  ?? '');

        // Eindeutige Fahrt-ID erzeugen wenn leer
        if ($tripId === '') {
            $tripId = 'MAN-' . date('Ymd-His');
        }

        // Duplikat-Check
        $existing = Database::fetchOne(
            "SELECT id FROM trips WHERE esp32_trip_id = ?",
            [$tripId]
        );
        if ($existing) {
            return [
                ['trip_id' => (int)$existing['id'], 'skipped' => true],
                'Fahrt mit dieser ID ist bereits vorhanden (Fahrt #' . $existing['id'] . ').',
            ];
        }

        // GPS-CSV parsen
        $gpsPoints = ApiController::parseGpsCsvPublic($_FILES['gps_csv']['tmp_name']);
        $maxUptimeMs = !empty($gpsPoints) ? max(array_column($gpsPoints, '_uptime_ms')) : 0;

        // Zeitbasis
        $baseTs        = ApiController::resolveBaseTimestampPublic($metadata, $maxUptimeMs);
        $startUptimeMs = !empty($gpsPoints) ? $gpsPoints[0]['_uptime_ms'] : 0;

        foreach ($gpsPoints as &$pt) {
            $ts = $baseTs + (int)(($pt['_uptime_ms'] - $startUptimeMs) / 1000);
            $pt['timestamp'] = date('Y-m-d H:i:s', $ts);
            unset($pt['_uptime_ms']);
        }
        unset($pt);

        $startedAt = $gpsPoints ? $gpsPoints[0]['timestamp']  : date('Y-m-d H:i:s', $baseTs);
        $endedAt   = $gpsPoints ? end($gpsPoints)['timestamp'] : date('Y-m-d H:i:s');

        // Events parsen
        $events = [];
        if (!empty($_FILES['main_events_csv']['tmp_name'])) {
            $events = array_merge($events,
                ApiController::parseMainEventsCsvPublic($_FILES['main_events_csv']['tmp_name'], $baseTs, $startUptimeMs)
            );
        }
        if (!empty($_FILES['sensor_events_csv']['tmp_name'])) {
            $events = array_merge($events,
                ApiController::parseSensorEventsCsvPublic($_FILES['sensor_events_csv']['tmp_name'], $baseTs, $startUptimeMs)
            );
        }

        $tripData = [
            'esp32_trip_id' => $tripId,
            'machine_id'    => $deviceId,
            'field_name'    => $fieldName ?: 'Unbekannt',
            'started_at'    => $startedAt,
            'ended_at'      => $endedAt,
            'area_ha'       => null,
            'seed_type'     => $cropName ?: null,
            'status'        => 'completed',
            'notes'         => 'Manuell hochgeladen am ' . date('d.m.Y H:i'),
            'gps_points'    => $gpsPoints,
            'events'        => $events,
        ];

        try {
            $newTripId = TripRepository::createTrip($tripData);
            return [
                [
                    'trip_id'    => $newTripId,
                    'gps_points' => count($gpsPoints),
                    'events'     => count($events),
                ],
                'Fahrt erfolgreich importiert.',
            ];
        } catch (Throwable $e) {
            $msg = APP_DEBUG ? $e->getMessage() : 'Datenbankfehler beim Speichern.';
            return [null, 'Fehler: ' . $msg];
        }
    }

    private static function resolveMetadata(): array
    {
        if (!empty($_FILES['meta_txt']['tmp_name'])) {
            $raw = file_get_contents($_FILES['meta_txt']['tmp_name']);
            return ApiController::parseMetadataPublic($raw);
        }
        return [];
    }
}
