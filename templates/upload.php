<?php
declare(strict_types=1);
$pageTitle = 'CSV-Upload';
require BASE_PATH . '/templates/layout.php';
?>

<div class="container-fluid itd-container">
  <div class="itd-page-header">
    <div class="itd-page-actions">
      <h1 class="itd-page-title">📤 Manueller CSV-Upload</h1>
      <p class="itd-page-sub">ESP32-Dateien direkt ins Portal importieren · GPS-CSV ist Pflicht, alle anderen Dateien optional</p>
    </div>
    <div>
      <a href="/dashboard" class="btn btn-sm itd-btn-outline">← Zurück zur Übersicht</a>
    </div>
  </div>

  <?php if (!empty($uploadMessage)): ?>
  <div class="alert <?= str_starts_with($uploadMessage, 'Fehler') ? 'alert-danger' : 'alert-success' ?> alert-dismissible fade show">
    <?= e($uploadMessage) ?>
    <?php if (!empty($uploadResult['trip_id']) && empty($uploadResult['skipped'])): ?>
      · <a href="/trips/<?= $uploadResult['trip_id'] ?>" class="alert-link">Fahrt #<?= $uploadResult['trip_id'] ?> ansehen →</a>
    <?php endif; ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
  <?php if (!empty($uploadResult) && empty($uploadResult['skipped'])): ?>
  <div class="itd-card p-3 mb-4">
    <div class="itd-info-title mb-2">📊 Import-Ergebnis</div>
    <div class="itd-info-row"><span>Neue Fahrt-ID</span><strong><a href="/trips/<?= $uploadResult['trip_id'] ?>">#<?= $uploadResult['trip_id'] ?></a></strong></div>
    <div class="itd-info-row"><span>GPS-Punkte importiert</span><strong><?= number_format($uploadResult['gps_points']) ?></strong></div>
    <div class="itd-info-row"><span>Ereignisse importiert</span><strong><?= number_format($uploadResult['events']) ?></strong></div>
  </div>
  <?php endif; ?>
  <?php endif; ?>

  <div class="row g-4">

    <div class="col-lg-8">
      <div class="itd-card">
        <div class="itd-card-header"><span class="itd-card-title">📂 Dateien hochladen</span></div>
        <div class="p-3">
          <form method="post" action="/upload" enctype="multipart/form-data">
            <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">

            <!-- GPS-CSV -->
            <div class="mb-3">
              <label class="form-label fw-semibold">
                GPS-Log CSV <span class="text-danger">*</span>
              </label>
              <input type="file" name="gps_csv" class="form-control form-control-sm" accept=".csv" required>
              <div class="form-text text-muted">
                Spalten: <code>index, uptime_ms, crop_name, latitude, longitude, accuracy_m, speed_mps, heading_deg, satellites, source, live_mask, main_mask</code>
              </div>
            </div>

            <!-- Main Events CSV -->
            <div class="mb-3">
              <label class="form-label fw-semibold">
                Hauptsignal-Ereignisse CSV <span class="text-muted fw-normal">(optional)</span>
              </label>
              <input type="file" name="main_events_csv" class="form-control form-control-sm" accept=".csv">
              <div class="form-text text-muted">
                Spalten: <code>index, uptime_ms, channel, detected, crop_name, latitude, longitude, accuracy_m, live_mask, main_mask</code>
              </div>
            </div>

            <!-- Sensor Events CSV -->
            <div class="mb-3">
              <label class="form-label fw-semibold">
                Sensor-Auslösungen CSV <span class="text-muted fw-normal">(optional)</span>
              </label>
              <input type="file" name="sensor_events_csv" class="form-control form-control-sm" accept=".csv">
              <div class="form-text text-muted">
                Spalten: <code>index, start_uptime_ms, end_uptime_ms, duration_ms, duration_s, channel, channel_name, crop_name, start_latitude, start_longitude, …</code>
              </div>
            </div>

            <!-- Meta TXT -->
            <div class="mb-4">
              <label class="form-label fw-semibold">
                Metadaten-Datei <span class="text-muted fw-normal">(optional, meta.txt oder JSON)</span>
              </label>
              <input type="file" name="meta_txt" class="form-control form-control-sm" accept=".txt,.json">
              <div class="form-text text-muted">
                ESP32 Format (Key=Value): <code>trip_id=M01-B000001-F0001</code>, <code>field=Nordfeld</code>, <code>crop=Winterweizen</code>, <code>module=M01</code>
              </div>
            </div>

            <hr>

            <!-- Manuelle Felder -->
            <p class="fw-semibold mb-2">Manuelle Eingabe <span class="text-muted fw-normal small">(werden überschrieben wenn Metadaten-Datei vorhanden)</span></p>
            <div class="row g-2 mb-3">
              <div class="col-sm-4">
                <label class="form-label small">Fahrt-ID</label>
                <input type="text" name="trip_id" class="form-control form-control-sm"
                       placeholder="Auto (leer lassen)">
              </div>
              <div class="col-sm-4">
                <label class="form-label small">Geräte-ID / Maschine</label>
                <input type="text" name="device_id" class="form-control form-control-sm"
                       placeholder="z.B. M01 oder DR-001">
              </div>
              <div class="col-sm-4">
                <label class="form-label small">Feldname</label>
                <input type="text" name="field_name" class="form-control form-control-sm"
                       placeholder="z.B. Nordfeld">
              </div>
              <div class="col-sm-4">
                <label class="form-label small">Fruchtart</label>
                <input type="text" name="crop_name" class="form-control form-control-sm"
                       placeholder="z.B. Winterweizen">
              </div>
            </div>

            <button type="submit" class="btn itd-btn-primary">
              📤 Importieren
            </button>
          </form>
        </div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="itd-card">
        <div class="itd-card-header"><span class="itd-card-title">ℹ️ Anleitung</span></div>
        <div class="p-3">
          <ol class="small text-muted ps-3">
            <li class="mb-2">
              Öffne das ESP32-Webinterface unter<br>
              <code>http://192.168.4.1</code>
            </li>
            <li class="mb-2">
              Gehe zu <strong>Archiv</strong> und wähle die gewünschte Fahrt
            </li>
            <li class="mb-2">
              Lade die Dateien herunter:<br>
              <code>trip-*-gps.csv</code><br>
              <code>trip-*-sensor.csv</code><br>
              <code>trip-*-meta.txt</code>
            </li>
            <li class="mb-2">
              Lade die Hauptsignal-Events herunter:<br>
              <code>/api/main-events.csv</code>
              <br><span class="text-warning">⚠️ Nur im RAM – vor Neustart herunterladen!</span>
            </li>
            <li>
              Wähle alle Dateien hier aus und klicke <strong>Importieren</strong>
            </li>
          </ol>
          <hr>
          <p class="small text-muted mb-0">
            <strong>Hinweis Zeitstempel:</strong> Die GPS-Zeitangaben basieren auf der Geräte-Laufzeit (uptime_ms).
            Das Portal berechnet die absoluten Uhrzeiten aus dem Datei-Hochladezeitpunkt.
            Für exakte Uhrzeiten: Dateien möglichst zeitnah nach der Fahrt hochladen oder
            <code>start_real_time</code> in der meta.txt ergänzen.
          </p>
        </div>
      </div>
    </div>

  </div>
</div>

</div><!-- .itd-page -->
</body>
</html>
