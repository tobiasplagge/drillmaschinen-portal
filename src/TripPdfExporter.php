<?php
declare(strict_types=1);

final class TripPdfExporter
{
    public static function download(array $trip, array $gpsPoints, array $events, array $user): never
    {
        $exportedAt = new DateTimeImmutable();
        $payload = json_encode([
            'trip' => $trip,
            'gps_points' => $gpsPoints,
            'events' => $events,
            'exported_at' => $exportedAt->format(DateTimeInterface::ATOM),
            'exported_by' => ['id' => (int)$user['id'], 'username' => (string)$user['username']],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);

        if ($payload === false) {
            throw new RuntimeException('Signaturdaten konnten nicht erstellt werden.');
        }

        if (!defined('PDF_SIGNING_KEY') || strlen((string)PDF_SIGNING_KEY) !== 64) {
            throw new RuntimeException('PDF_SIGNING_KEY ist nicht konfiguriert (siehe config.php.example).');
        }
        $signature = hash_hmac('sha256', $payload, (string)PDF_SIGNING_KEY);

        $filename = sprintf('Fahrt-%d-%s.pdf', (int)$trip['id'], $exportedAt->format('Ymd-His'));
        $pdf = self::build($trip, $gpsPoints, $events, $user, $exportedAt, $signature);
        TripRepository::recordPdfExport(
            (int)$trip['id'],
            (int)$user['id'],
            (string)$user['username'],
            $exportedAt,
            $signature,
            hash('sha256', $pdf),
            $filename,
            strlen($pdf)
        );

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: private, no-store, max-age=0');
        echo $pdf;
        exit;
    }

    private static function build(
        array $trip,
        array $gpsPoints,
        array $events,
        array $user,
        DateTimeImmutable $exportedAt,
        string $signature
    ): string {
        $started = new DateTime((string)$trip['started_at']);
        $ended = !empty($trip['ended_at']) ? new DateTime((string)$trip['ended_at']) : null;
        $duration = '-';
        if ($ended) {
            $minutes = max(0, (int)(($ended->getTimestamp() - $started->getTimestamp()) / 60));
            $duration = sprintf('%dh %02dmin', intdiv($minutes, 60), $minutes % 60);
        }

        $faults = count(array_filter($events, static fn(array $event): bool => $event['type'] === 'fault'));
        $warnings = count(array_filter($events, static fn(array $event): bool => $event['type'] === 'warning'));
        $speeds = array_values(array_filter(array_column($gpsPoints, 'speed_kmh'), static fn($v): bool => $v !== null));
        $avgSpeed = $speeds ? array_sum($speeds) / count($speeds) : null;
        $mapJpeg = self::createRouteMap($gpsPoints, $events);

        $lines = [
            ['title', 'FAHRTBERICHT'],
            ['subtitle', APP_NAME . ' - systemsignierter Export'],
            ['space', ''],
            ['section', 'Fahrt'],
            ['row', 'Fahrt-ID', '#' . (int)$trip['id']],
            ['row', 'Geraete-Fahrt-ID', $trip['esp32_trip_id'] ?: '-'],
            ['row', 'Maschine', ($trip['machine_name'] ?? $trip['machine_id']) . ' (' . $trip['machine_id'] . ')'],
            ['row', 'Schlag / Feld', $trip['field_name']],
            ['row', 'Status', self::statusLabel((string)$trip['status'])],
            ['row', 'Beginn', $started->format('d.m.Y H:i') . ' Uhr'],
            ['row', 'Ende', $ended ? $ended->format('d.m.Y H:i') . ' Uhr' : 'laufend'],
            ['row', 'Dauer', $duration],
            ['row', 'Flaeche', $trip['area_ha'] !== null ? self::number((float)$trip['area_ha'], 2) . ' ha' : '-'],
            ['space', ''],
            ['section', 'Arbeits- und Maschinendaten'],
            ['row', 'Saatgut', $trip['seed_type'] ?: '-'],
            ['row', 'Soll-Saatmenge', $trip['seed_rate_kgha'] !== null ? self::number((float)$trip['seed_rate_kgha'], 1) . ' kg/ha' : '-'],
            ['row', 'Arbeitsbreite', $trip['working_width_m'] !== null ? self::number((float)$trip['working_width_m'], 2) . ' m' : '-'],
            ['row', 'Geblaese-Solldruck', $trip['blower_pressure_mbar'] !== null ? self::number((float)$trip['blower_pressure_mbar'], 1) . ' mbar' : '-'],
            ['row', 'GPS-Punkte', number_format(count($gpsPoints), 0, ',', '.')],
            ['row', 'Durchschn. Geschwindigkeit', $avgSpeed !== null ? self::number($avgSpeed, 1) . ' km/h' : '-'],
            ['space', ''],
            ['section', 'Ereignisse'],
            ['row', 'Ereignisse gesamt', (string)count($events)],
            ['row', 'Stoerungen', (string)$faults],
            ['row', 'Warnungen', (string)$warnings],
            ['pagebreak', ''],
            ['title', 'ROUTE UND TOPOGRAFIE'],
            ['subtitle', 'Gefahrene Strecke auf topografischem Kartenmaterial'],
            ['map', $mapJpeg ?: ''],
            ['note', 'Kartendaten: (c) OpenStreetMap-Mitwirkende, SRTM | Kartendarstellung: (c) OpenTopoMap (CC-BY-SA)'],
            ['space', ''],
            ['section', 'Ereignisse entlang der Fahrt'],
        ];

        foreach ($events as $event) {
            $time = !empty($event['recorded_at'])
                ? (new DateTime((string)$event['recorded_at']))->format('d.m.Y H:i')
                : '-';
            $lines[] = ['event', $time . ' | ' . strtoupper((string)$event['type']) . ' | ' . (string)$event['message']];
        }
        if (!$events) {
            $lines[] = ['note', 'Für diese Fahrt wurden keine Ereignisse gespeichert.'];
        }

        $lines[] = ['pagebreak', ''];
        $lines[] = ['title', 'GPS-ROHDATEN'];
        $lines[] = ['subtitle', number_format(count($gpsPoints), 0, ',', '.') . ' vollständig exportierte Messpunkte'];
        $lines[] = ['gps_header', ''];
        foreach ($gpsPoints as $index => $point) {
            $lines[] = ['gps_row', $index + 1, $point];
        }
        if (!$gpsPoints) {
            $lines[] = ['note', 'Für diese Fahrt wurden keine GPS-Punkte gespeichert.'];
        }

        $lines = array_merge($lines, [
            ['pagebreak', ''],
            ['title', 'PRÜFNACHWEIS'],
            ['subtitle', 'Integrität und Herkunft des Exports'],
            ['space', ''],
            ['section', 'Systemsignatur'],
            ['row', 'Exportiert von', (string)$user['username'] . ' (Benutzer-ID ' . (int)$user['id'] . ')'],
            ['row', 'Exportzeitpunkt', $exportedAt->format('d.m.Y H:i:s') . ' Uhr'],
            ['row', 'Signaturverfahren', 'HMAC-SHA-256'],
            ['signature', $signature],
            ['note', 'Das Siegel bindet Fahrt-, GPS- und Ereignisdaten an den oben genannten Benutzer und Exportzeitpunkt.'],
        ]);

        return self::renderPdf($lines, sprintf('Fahrtbericht #%d', (int)$trip['id']), $exportedAt);
    }

    private static function renderPdf(array $lines, string $title, DateTimeImmutable $createdAt): string
    {
        $pages = [];
        $current = [];
        $y = 750;
        foreach ($lines as $line) {
            $height = match ($line[0]) {
                'title' => 34, 'subtitle' => 26, 'section' => 30, 'space' => 16,
                'signature' => 38, 'event', 'note' => 26, 'map' => 318,
                'gps_header' => 20, 'gps_row' => 14, 'pagebreak' => 0, default => 22,
            };
            if ($line[0] === 'pagebreak') {
                if ($current) $pages[] = $current;
                $current = [];
                $y = 750;
                continue;
            }
            if ($y - $height < 58) {
                $pages[] = $current;
                $current = [];
                $y = 750;
                if ($line[0] === 'gps_row') {
                    $current[] = [['gps_header', ''], $y];
                    $y -= 20;
                }
            }
            $current[] = [$line, $y];
            $y -= $height;
        }
        if ($current) $pages[] = $current;

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $pageIds = [];
        $contentIds = [];
        $nextId = 5;
        foreach ($pages as $_) {
            $pageIds[] = $nextId++;
            $contentIds[] = $nextId++;
        }
        $imageIds = [];
        foreach ($pages as $pageIndex => $page) {
            foreach ($page as [$line]) {
                if ($line[0] === 'map' && $line[1] !== '') {
                    $imageIds[$pageIndex] = $nextId++;
                    break;
                }
            }
        }
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', array_map(fn($id) => "$id 0 R", $pageIds)) . '] /Count ' . count($pages) . ' >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';

        foreach ($pages as $index => $page) {
            $stream = "0.18 0.27 0.20 rg\n18 785 559 38 re f\n";
            $stream .= self::text(36, 798, 9, 'Helvetica-Bold', APP_NAME);
            foreach ($page as [$line, $y]) {
                [$type, $a, $b] = array_pad($line, 3, '');
                if ($type === 'title') {
                    $stream .= self::text(42, $y, 22, 'Helvetica-Bold', $a, '0.12 0.23 0.15');
                } elseif ($type === 'subtitle') {
                    $stream .= self::text(42, $y, 11, 'Helvetica', $a, '0.35 0.42 0.36');
                } elseif ($type === 'section') {
                    $stream .= "0.91 0.95 0.88 rg\n36 " . ($y - 7) . " 523 23 re f\n";
                    $stream .= self::text(42, $y, 11, 'Helvetica-Bold', $a, '0.15 0.33 0.18');
                } elseif ($type === 'row') {
                    $stream .= self::text(42, $y, 9, 'Helvetica', $a, '0.35 0.38 0.35');
                    $stream .= self::text(210, $y, 9, 'Helvetica-Bold', self::truncate($b, 70), '0.10 0.12 0.10');
                } elseif ($type === 'event') {
                    $stream .= self::text(50, $y, 8, 'Helvetica', self::truncate($a, 105), '0.18 0.20 0.18');
                } elseif ($type === 'signature') {
                    $stream .= self::text(42, $y, 8, 'Helvetica-Bold', substr($a, 0, 32), '0.10 0.28 0.14');
                    $stream .= self::text(42, $y - 13, 8, 'Helvetica-Bold', substr($a, 32), '0.10 0.28 0.14');
                } elseif ($type === 'note') {
                    $stream .= self::text(42, $y, 8, 'Helvetica', self::truncate($a, 112), '0.38 0.42 0.38');
                } elseif ($type === 'map') {
                    if ($a !== '' && isset($imageIds[$index])) {
                        $stream .= "q 511 0 0 288 42 " . ($y - 288) . " cm /MapImage Do Q\n";
                    } else {
                        $stream .= "0.94 0.95 0.93 rg\n42 " . ($y - 288) . " 511 288 re f\n";
                        $stream .= self::text(170, $y - 145, 11, 'Helvetica-Bold', 'Keine GPS-Route verfügbar', '0.35 0.40 0.35');
                    }
                } elseif ($type === 'gps_header') {
                    $stream .= self::gpsHeader($y);
                } elseif ($type === 'gps_row') {
                    $stream .= self::gpsRow((int)$a, is_array($b) ? $b : [], $y);
                }
            }
            $stream .= self::text(42, 28, 8, 'Helvetica', 'Erstellt am ' . $createdAt->format('d.m.Y H:i:s'), '0.42 0.46 0.42');
            $stream .= self::text(500, 28, 8, 'Helvetica', 'Seite ' . ($index + 1) . ' / ' . count($pages), '0.42 0.46 0.42');

            $xObject = isset($imageIds[$index]) ? ' /XObject << /MapImage ' . $imageIds[$index] . ' 0 R >>' : '';
            $objects[$pageIds[$index]] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /Helvetica 3 0 R /Helvetica-Bold 4 0 R >>' . $xObject . ' >> /Contents ' . $contentIds[$index] . ' 0 R >>';
            $objects[$contentIds[$index]] = "<< /Length " . strlen($stream) . " >>\nstream\n$stream\nendstream";
            if (isset($imageIds[$index])) {
                $jpeg = '';
                foreach ($page as [$line]) {
                    if ($line[0] === 'map') { $jpeg = (string)$line[1]; break; }
                }
                $objects[$imageIds[$index]] = "<< /Type /XObject /Subtype /Image /Width 900 /Height 507 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length " . strlen($jpeg) . ">>\nstream\n" . $jpeg . "\nendstream";
            }
        }

        ksort($objects);
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0];
        foreach ($objects as $id => $object) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$object\nendobj\n";
        }
        $xref = strlen($pdf);
        $maxId = max(array_keys($objects));
        $pdf .= "xref\n0 " . ($maxId + 1) . "\n0000000000 65535 f \n";
        for ($id = 1; $id <= $maxId; $id++) {
            $pdf .= sprintf('%010d 00000 n ', $offsets[$id]) . "\n";
        }
        $pdf .= "trailer\n<< /Size " . ($maxId + 1) . " /Root 1 0 R /Info << /Title (" . self::escape($title) . ") /Creator (" . self::escape(APP_NAME) . ") >> >>\nstartxref\n$xref\n%%EOF";
        return $pdf;
    }

    private static function text(float $x, float $y, int|float $size, string $font, string $value, string $color = '1 1 1'): string
    {
        $encoded = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $value) ?: $value;
        return "$color rg\nBT /$font $size Tf $x $y Td (" . self::escape($encoded) . ") Tj ET\n";
    }

    private static function gpsHeader(float $y): string
    {
        $out = "0.91 0.95 0.88 rg\n36 " . ($y - 5) . " 523 16 re f\n";
        $headers = [
            [38, '#'], [55, 'Zeit'], [113, 'Breite'], [166, 'Länge'], [219, 'km/h'],
            [250, 'RPM'], [280, 'mbar'], [317, 'kg/ha'], [355, 'Arb.'], [379, 'Gen.'],
            [410, 'Kurs'], [442, 'Sat.'], [466, 'Quelle'],
        ];
        foreach ($headers as [$x, $label]) {
            $out .= self::text($x, $y, 6, 'Helvetica-Bold', $label, '0.15 0.30 0.18');
        }
        return $out;
    }

    private static function gpsRow(int $number, array $point, float $y): string
    {
        if ($number % 2 === 0) {
            $out = "0.97 0.98 0.96 rg\n36 " . ($y - 4) . " 523 13 re f\n";
        } else {
            $out = '';
        }
        $time = !empty($point['recorded_at']) ? (new DateTime((string)$point['recorded_at']))->format('d.m. H:i:s') : '-';
        $values = [
            [38, (string)$number], [55, $time],
            [113, self::rawNumber($point['lat'] ?? null, 6)], [166, self::rawNumber($point['lon'] ?? null, 6)],
            [219, self::rawNumber($point['speed_kmh'] ?? null, 1)], [250, self::rawNumber($point['blower_rpm'] ?? null, 0)],
            [280, self::rawNumber($point['blower_pressure_mbar'] ?? null, 1)], [317, self::rawNumber($point['seed_rate_kgha'] ?? null, 1)],
            [355, !empty($point['working']) ? 'Ja' : 'Nein'], [379, self::rawNumber($point['accuracy_m'] ?? null, 1)],
            [410, self::rawNumber($point['heading_deg'] ?? null, 0)], [442, self::rawNumber($point['satellites'] ?? null, 0)],
            [466, ($point['gps_source'] ?? null) == 1 ? 'GNSS' : 'Unbek.'],
        ];
        foreach ($values as [$x, $value]) {
            $out .= self::text($x, $y, 5.4, 'Helvetica', $value, '0.13 0.16 0.13');
        }
        return $out;
    }

    private static function rawNumber(mixed $value, int $decimals): string
    {
        return $value === null || $value === '' ? '-' : number_format((float)$value, $decimals, ',', '');
    }

    private static function createRouteMap(array $gpsPoints, array $events): ?string
    {
        if (!function_exists('imagecreatetruecolor')) return null;

        $points = [];
        foreach ($gpsPoints as $point) {
            $lat = isset($point['lat']) ? (float)$point['lat'] : 0.0;
            $lon = isset($point['lon']) ? (float)$point['lon'] : 0.0;
            if ($lat >= -85.0 && $lat <= 85.0 && $lon >= -180.0 && $lon <= 180.0 && ($lat !== 0.0 || $lon !== 0.0)) {
                $points[] = [$lat, $lon, !empty($point['working'])];
            }
        }
        if (!$points) return null;

        $width = 900;
        $height = 507;
        $paddingX = 85;
        $paddingY = 70;
        $lats = array_column($points, 0);
        $lons = array_column($points, 1);
        $minLat = min($lats);
        $maxLat = max($lats);
        $minLon = min($lons);
        $maxLon = max($lons);

        $zoom = 17;
        for (; $zoom >= 3; $zoom--) {
            [$westX, $northY] = self::mercatorPixel($maxLat, $minLon, $zoom);
            [$eastX, $southY] = self::mercatorPixel($minLat, $maxLon, $zoom);
            if (($eastX - $westX) <= ($width - 2 * $paddingX) && ($southY - $northY) <= ($height - 2 * $paddingY)) break;
        }
        [$westX, $northY] = self::mercatorPixel($maxLat, $minLon, $zoom);
        [$eastX, $southY] = self::mercatorPixel($minLat, $maxLon, $zoom);
        $centerX = ($westX + $eastX) / 2;
        $centerY = ($northY + $southY) / 2;
        $originX = $centerX - $width / 2;
        $originY = $centerY - $height / 2;

        $image = imagecreatetruecolor($width, $height);
        imageantialias($image, true);
        $fallback = imagecolorallocate($image, 235, 239, 230);
        imagefill($image, 0, 0, $fallback);

        $tileMinX = (int)floor($originX / 256);
        $tileMaxX = (int)floor(($originX + $width) / 256);
        $tileMinY = (int)floor($originY / 256);
        $tileMaxY = (int)floor(($originY + $height) / 256);
        $tileCount = 1 << $zoom;
        $loadedTiles = 0;
        for ($tileY = $tileMinY; $tileY <= $tileMaxY; $tileY++) {
            if ($tileY < 0 || $tileY >= $tileCount) continue;
            for ($tileX = $tileMinX; $tileX <= $tileMaxX; $tileX++) {
                $wrappedX = ($tileX % $tileCount + $tileCount) % $tileCount;
                $tileData = self::fetchTopoTile($zoom, $wrappedX, $tileY);
                $destX = (int)round($tileX * 256 - $originX);
                $destY = (int)round($tileY * 256 - $originY);
                if ($tileData === null) {
                    $missingBg = imagecolorallocate($image, 226, 232, 221);
                    $missingLine = imagecolorallocate($image, 205, 214, 201);
                    imagefilledrectangle($image, $destX, $destY, $destX + 256, $destY + 256, $missingBg);
                    for ($offset = -256; $offset < 512; $offset += 24) {
                        imageline($image, $destX + $offset, $destY, $destX + $offset + 256, $destY + 256, $missingLine);
                    }
                    continue;
                }
                $tileImage = @imagecreatefromstring($tileData);
                if ($tileImage === false) continue;
                imagecopy($image, $tileImage, $destX, $destY, 0, 0, 256, 256);
                $loadedTiles++;
            }
        }

        if ($loadedTiles === 0) {
            $grid = imagecolorallocate($image, 207, 215, 202);
            for ($x = 0; $x < $width; $x += 75) imageline($image, $x, 0, $x, $height, $grid);
            for ($y = 0; $y < $height; $y += 75) imageline($image, 0, $y, $width, $y, $grid);
            $muted = imagecolorallocate($image, 91, 105, 91);
            imagestring($image, 3, 18, 18, 'Topografischer Hintergrund nicht erreichbar - Route massstaeblich dargestellt', $muted);
        }

        $routePixels = [];
        foreach ($points as [$lat, $lon, $working]) {
            [$x, $y] = self::mercatorPixel($lat, $lon, $zoom);
            $routePixels[] = [(int)round($x - $originX), (int)round($y - $originY), $working];
        }
        $outline = imagecolorallocate($image, 255, 255, 255);
        $activeRoute = imagecolorallocate($image, 222, 145, 24);
        $inactiveRoute = imagecolorallocate($image, 73, 88, 78);
        imagesetthickness($image, 8);
        for ($i = 1, $count = count($routePixels); $i < $count; $i++) {
            imageline($image, $routePixels[$i - 1][0], $routePixels[$i - 1][1], $routePixels[$i][0], $routePixels[$i][1], $outline);
        }
        imagesetthickness($image, 4);
        for ($i = 1, $count = count($routePixels); $i < $count; $i++) {
            $color = $routePixels[$i][2] ? $activeRoute : $inactiveRoute;
            imageline($image, $routePixels[$i - 1][0], $routePixels[$i - 1][1], $routePixels[$i][0], $routePixels[$i][1], $color);
        }

        $eventColor = imagecolorallocate($image, 188, 58, 47);
        foreach ($events as $event) {
            if ($event['lat'] === null || $event['lon'] === null) continue;
            [$x, $y] = self::mercatorPixel((float)$event['lat'], (float)$event['lon'], $zoom);
            imagefilledellipse($image, (int)round($x - $originX), (int)round($y - $originY), 12, 12, $outline);
            imagefilledellipse($image, (int)round($x - $originX), (int)round($y - $originY), 7, 7, $eventColor);
        }

        $start = $routePixels[0];
        $end = $routePixels[count($routePixels) - 1];
        $startColor = imagecolorallocate($image, 37, 126, 65);
        imagefilledellipse($image, $start[0], $start[1], 20, 20, $outline);
        imagefilledellipse($image, $start[0], $start[1], 13, 13, $startColor);
        imagefilledellipse($image, $end[0], $end[1], 20, 20, $outline);
        imagefilledellipse($image, $end[0], $end[1], 13, 13, $eventColor);

        $bar = imagecolorallocatealpha($image, 255, 255, 255, 20);
        imagefilledrectangle($image, 0, $height - 28, $width, $height, $bar);
        $textColor = imagecolorallocate($image, 45, 55, 47);
        imagestring($image, 2, 10, $height - 20, '(c) OpenStreetMap-Mitwirkende, SRTM | (c) OpenTopoMap (CC-BY-SA)', $textColor);
        imagestring($image, 2, $width - 115, $height - 20, 'Zoom ' . $zoom, $textColor);

        ob_start();
        imagejpeg($image, null, 88);
        $jpeg = ob_get_clean();
        return is_string($jpeg) ? $jpeg : null;
    }

    private static function mercatorPixel(float $lat, float $lon, int $zoom): array
    {
        $scale = 256 * (1 << $zoom);
        $x = ($lon + 180.0) / 360.0 * $scale;
        $sinLat = sin(deg2rad(max(-85.05112878, min(85.05112878, $lat))));
        $y = (0.5 - log((1 + $sinLat) / (1 - $sinLat)) / (4 * M_PI)) * $scale;
        return [$x, $y];
    }

    private static function fetchTopoTile(int $zoom, int $x, int $y, bool $fallbackParent = true): ?string
    {
        if (!function_exists('curl_init')) return null;
        $cacheDir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'landmaschinenmanager-topo-cache';
        $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . "$zoom-$x-$y.png";
        if (is_file($cacheFile) && filemtime($cacheFile) > time() - 30 * 86400) {
            $cached = @file_get_contents($cacheFile);
            if ($cached !== false) return $cached;
        }

        $data = null;
        foreach (['a', 'b', 'c'] as $server) {
            $ch = curl_init("https://$server.tile.opentopomap.org/$zoom/$x/$y.png");
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 7,
                CURLOPT_USERAGENT => APP_NAME . '/' . (defined('APP_VERSION') ? APP_VERSION : '1.0') . ' PDF export',
                CURLOPT_HTTPHEADER => ['Accept: image/png'],
            ]);
            $response = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            if (is_string($response) && $status === 200 && strlen($response) >= 100) {
                $data = $response;
                break;
            }
        }
        if ($data === null && $fallbackParent && $zoom > 3) {
            $parentData = self::fetchTopoTile($zoom - 1, intdiv($x, 2), intdiv($y, 2), false);
            $parent = $parentData !== null ? @imagecreatefromstring($parentData) : false;
            if ($parent !== false) {
                $derived = imagecreatetruecolor(256, 256);
                imagecopyresampled($derived, $parent, 0, 0, ($x % 2) * 128, ($y % 2) * 128, 256, 256, 128, 128);
                ob_start();
                imagepng($derived);
                $derivedData = ob_get_clean();
                if (is_string($derivedData)) $data = $derivedData;
            }
        }
        if ($data === null) return null;

        if ((is_dir($cacheDir) || @mkdir($cacheDir, 0770, true)) && is_writable($cacheDir)) {
            @file_put_contents($cacheFile, $data, LOCK_EX);
        }
        return $data;
    }

    private static function escape(string $value): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $value);
    }

    private static function truncate(string $value, int $length): string
    {
        return mb_strlen($value) > $length ? mb_substr($value, 0, $length - 3) . '...' : $value;
    }

    private static function number(float $value, int $decimals): string
    {
        return number_format($value, $decimals, ',', '.');
    }

    private static function statusLabel(string $status): string
    {
        return match ($status) {
            'active' => 'Aktiv', 'completed' => 'Abgeschlossen', 'error' => 'Fehler', default => $status,
        };
    }
}
