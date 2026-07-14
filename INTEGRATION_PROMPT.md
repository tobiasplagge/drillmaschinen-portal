# ESP32 → Portal Integration: Vollständige Analyse & Umsetzungs-Prompt

**Stand:** 2026-06-30
**Quellen:** `drillmaschinen-automation` (Branch `gps`, `src/main.cpp`) + `drillmaschinen-portal` (alle Quelldateien)

---

## 1. Was das ESP32-Gerät aufzeichnet (Ist-Zustand)

### Gerätekonstanten (aus `main.cpp`)

| Konstante | Wert |
|---|---|
| `DEVICE_ID` | `"waveshare-8di8do-01"` |
| `DEVICE_NAME` | `"Drillmaschinenüberwachung"` |
| `MODULE_ID` | `"M01"` (NVS-konfigurierbar, M01–M04 geplant) |
| `FIRMWARE_VERSION` | `"1.5.0"` |

### Fahrt-ID-Format

```
{MODULE_ID}-B{bootCounter:06d}-F{tripCounter:04d}
Beispiel: M01-B000001-F0001
```

### Dateien, die das ESP32 auf LittleFS speichert

| Datei | Inhalt |
|---|---|
| `/trip-{tripId}-gps.csv` | GPS-Trackpunkte |
| `/trip-{tripId}-sensor.csv` | Sensor-Auslösungen |
| `/trip-{tripId}-meta.txt` | Metadaten als Key=Value |

> **WICHTIG**: Die Metadaten-Datei ist **kein JSON**, sondern ein Key=Value-Textformat.

---

## 2. Exakte CSV-Spalten (String-Literale aus Quellcode)

### GPS-Log (`/trip-{tripId}-gps.csv`)

```
index,uptime_ms,crop_name,latitude,longitude,accuracy_m,speed_mps,heading_deg,satellites,source,live_mask,main_mask
```

| Spalte | Typ | Bedeutung |
|---|---|---|
| `index` | int | Laufende Nummer des GPS-Punkts |
| `uptime_ms` | uint32 | Millisekunden seit Systemstart |
| `crop_name` | string | Fruchtart (z.B. "Winterweizen") |
| `latitude` | double | Breitengrad (WGS84) |
| `longitude` | double | Längengrad (WGS84) |
| `accuracy_m` | float | GNSS-Genauigkeit in Metern |
| `speed_mps` | float | Geschwindigkeit in m/s (÷ 3.6 → km/h) |
| `heading_deg` | float | Fahrtrichtung in Grad |
| `satellites` | uint8 | Anzahl verwendeter Satelliten |
| `source` | string | GPS-Quelle ("gnss" / "browser" / "") |
| `live_mask` | uint8 | Bitmask: welche Kanäle aktuell aktiv sind |
| `main_mask` | uint8 | Bitmask: erkannte Hauptsignale |

> **Derzeit NICHT im GPS-CSV**: `field_name`, `blower_rpm`, `blower_pressure_mbar`, `seed_rate_kgha`
> **Derzeit NICHT gespeichert im Portal**: `index`, `accuracy_m`, `heading_deg`, `satellites`, `source`, `live_mask`

---

### Main Events (`/api/main-events.csv` – In-Memory, nicht auf LittleFS)

```
index,uptime_ms,channel,detected,crop_name,latitude,longitude,accuracy_m,live_mask,main_mask
```

| Spalte | Typ | Bedeutung |
|---|---|---|
| `index` | int | Laufende Nummer |
| `uptime_ms` | uint32 | Zeitstempel (ms seit Start) |
| `channel` | uint8 | Kanal 1–8 |
| `detected` | 0/1 | 1 = erkannt (nur diese werden als fault gespeichert) |
| `crop_name` | string | Fruchtart |
| `latitude` | double | Position bei Erkennung (0 wenn kein GPS) |
| `longitude` | double | Position bei Erkennung |
| `accuracy_m` | float | GNSS-Genauigkeit |
| `live_mask` | uint8 | Aktive Kanäle |
| `main_mask` | uint8 | Erkannte Hauptsignale |

> **Achtung**: Main Events liegen **nur im RAM**, werden bei Neustart gelöscht. Kein Persistenz-File.
> Der Portal-Parser filtert bereits korrekt auf `detected == 1`.

---

### Sensor Events (`/trip-{tripId}-sensor.csv`)

```
index,start_uptime_ms,end_uptime_ms,duration_ms,duration_s,channel,channel_name,crop_name,start_latitude,start_longitude,start_accuracy_m,end_latitude,end_longitude,end_accuracy_m,live_mask_start,main_mask_start,live_mask_end,main_mask_end
```

| Spalte | Typ | Bedeutung |
|---|---|---|
| `index` | int | Laufende Nummer |
| `start_uptime_ms` | uint32 | Beginn der Auslösung |
| `end_uptime_ms` | uint32 | Ende der Auslösung |
| `duration_ms` | uint32 | Dauer in Millisekunden |
| `duration_s` | float | Dauer in Sekunden |
| `channel` | uint8 | Kanal 1–8 |
| `channel_name` | string | Konfigurierter Kanalname |
| `crop_name` | string | Fruchtart |
| `start_latitude` | double | GPS-Position bei Start |
| `start_longitude` | double | GPS-Position bei Start |
| `start_accuracy_m` | float | Genauigkeit bei Start |
| `end_latitude` | double | GPS-Position bei Ende |
| `end_longitude` | double | GPS-Position bei Ende |
| `end_accuracy_m` | float | Genauigkeit bei Ende |
| `live_mask_start` | uint8 | Aktive Kanäle bei Start |
| `main_mask_start` | uint8 | Hauptsignale bei Start |
| `live_mask_end` | uint8 | Aktive Kanäle bei Ende |
| `main_mask_end` | uint8 | Hauptsignale bei Ende |

---

### Metadaten-Datei (`/trip-{tripId}-meta.txt`) – Key=Value Format

```
trip_id=M01-B000001-F0001
module=M01
field=Nordfeld
crop=Winterweizen
start_uptime_ms=12345678
status=completed
end_uptime_ms=23456789
```

> **Kein JSON!** Das Portal erwartet aktuell JSON – das ist eine Fehlanpassung (siehe Abschnitt 4).

---

## 3. API-Endpunkte des ESP32-Geräts (vollständig)

Basis-URL: `http://192.168.4.1` (WLAN-AP) oder IP im lokalen Netz (Ethernet)

| Methode | Pfad | Beschreibung |
|---|---|---|
| GET | `/` | HTML-Dashboard |
| GET | `/api/status` | Gerätestatus als JSON |
| POST | `/api/channel-name` | Kanalnamen ändern |
| POST | `/api/crop` | Fruchtart setzen |
| POST | `/api/field` | Feldname setzen |
| POST | `/api/recording` | Aufzeichnung starten/stoppen |
| GET | `/api/track` | Live GPS-Track (RAM) |
| GET | `/api/gps-log.csv` | GPS-CSV (aktive Fahrt) |
| GET | `/api/gps-log.geojson` | GeoJSON (aktive Fahrt) |
| GET | `/api/main-events.csv` | Hauptsignal-Events CSV |
| GET | `/api/main-events.geojson` | Hauptsignal-Events GeoJSON |
| GET | `/api/sensor-events.csv` | Sensor-Auslösungen CSV |
| GET | `/api/sensor-events.txt` | Sensor-Auslösungen Klartext |
| GET | `/api/combined.geojson` | Route + Sensoren kombiniert |
| GET | `/api/archive` | Liste aller gespeicherten Fahrten |
| GET | `/api/archive/download?path=...` | Datei herunterladen (LittleFS) |
| POST | `/api/gps-log/clear` | GPS-Log im RAM löschen |

### `/api/status` JSON-Response (alle Felder)

```json
{
  "device_id": "waveshare-8di8do-01",
  "device_name": "Drillmaschinenüberwachung",
  "firmware_version": "1.5.0",
  "module_id": "M01",
  "crop_name": "Winterweizen",
  "field_name": "Nordfeld",
  "trip_id": "M01-B000001-F0001",
  "recording_active": true,
  "auto_start_enabled": false,
  "gps_log_count": 1234,
  "gps_log_capacity": 10000,
  "gps_log_total": 5678,
  "main_event_count": 5,
  "main_event_capacity": 500,
  "main_event_total": 12,
  "sensor_event_count": 3,
  "sensor_event_capacity": 200,
  "sensor_event_total": 8,
  "gnss": {
    "fix": true,
    "health": "ok",
    "latitude": 51.4823,
    "longitude": 9.2145,
    "accuracy_m": 1.2,
    "speed_mps": 2.0,
    "satellites": 12,
    "last_error": ""
  }
}
```

### `/api/archive` JSON-Response

```json
{
  "files": [
    {"name": "trip-M01-B000001-F0001-gps.csv", "path": "/trip-M01-B000001-F0001-gps.csv", "size": 45678},
    {"name": "trip-M01-B000001-F0001-sensor.csv", "path": "/trip-M01-B000001-F0001-sensor.csv", "size": 1234},
    {"name": "trip-M01-B000001-F0001-meta.txt", "path": "/trip-M01-B000001-F0001-meta.txt", "size": 120}
  ]
}
```

---

## 4. Abweichungen zwischen Portal-Parser und ESP32-Realität

Diese Punkte müssen bei der Implementierung berücksichtigt werden:

### 4a. Metadaten-Format: Fehlanpassung ⚠️

**Portal erwartet** (in `handleEsp32Upload()`):
```php
$metadata = json_decode(file_get_contents($_FILES['metadata']['tmp_name']), true);
$metadata['field_name']        // → nicht vorhanden
$metadata['crop_name']         // → nicht vorhanden (heißt im ESP32: 'crop')
$metadata['firmware_version']  // → nicht vorhanden
$metadata['uploaded_at']       // → nicht vorhanden
```

**ESP32 liefert** (Key=Value Text):
```
field=Nordfeld       ← Portal liest 'field_name', heißt aber 'field'
crop=Winterweizen    ← Portal liest 'crop_name', heißt aber 'crop'
module=M01           ← wird nicht gelesen
```

**Fix nötig**: Portal-Parser muss `meta.txt` als Key=Value parsen, NICHT als JSON.
Oder: Upload-Mechanismus wandelt meta.txt vor dem Senden in JSON um.

### 4b. Zeitstempel: Nur uptime_ms, kein absoluter GPS-Timestamp ⚠️

ESP32 schreibt ausschließlich `uptime_ms` (Millisekunden seit Systemstart).
Das Portal berechnet: `baseTs = strtotime(uploaded_at) - max(uptime_ms) / 1000`

**Problem**: Wenn Upload zeitverzögert stattfindet (z.B. erst abends), sind alle Zeitstempel falsch.

**Mögliche Lösungen**:
1. ESP32 schreibt bei Fahrtstart `start_real_time` (Unix-Timestamp aus GNSS-Zeit) in die meta.txt → Portal nutzt diesen als Basiszeit
2. Upload-Mechanismus liest GNSS-Zeit aus `/api/status` kurz vor dem Upload und übergibt sie als `base_timestamp` Parameter
3. Fahrtende-Timestamp aus meta.txt (`end_uptime_ms`) + bekanntem Endzeit-Zeitpunkt

**Empfehlung**: `start_real_time` und `end_real_time` (Unix-Timestamp aus GNSS) in meta.txt ergänzen.

### 4c. GPS-CSV hat `field_name` NICHT

Der Portal-Parser liest `$col['field_name']` aus dem GPS-CSV – diese Spalte existiert **nicht**.
Der Feldname ist nur in meta.txt (`field=...`).

### 4d. Neu im GPS-CSV: `source`-Spalte

Das ESP32 schreibt eine `source`-Spalte (`"gnss"` / `"browser"` / `""`).
Empfehlung: In der DB speichern, um Punkte ohne echten GPS-Fix zu markieren.

### 4e. Main Events: Nur RAM, gehen bei Neustart verloren

Wenn das Gerät während der Fahrt neu startet oder der Upload erst nach Stunden erfolgt und zwischendurch Strom weg war, gehen alle Main Events verloren. Sensor Events sind auf LittleFS persistent.

### 4f. Kein Upload-Endpunkt im ESP32 vorhanden

Das ESP32 hat **keinen POST-Upload**. Daten müssen aktiv vom Portal abgerufen werden (Pull), oder die Firmware muss einen Push implementieren.

---

## 5. Upload-Strategien (Optionen)

### Option A: Portal zieht Daten aktiv vom ESP32 (Pull)
- Portal ruft `/api/status` auf → prüft ob `recording_active == false` und `trip_id` neu
- Portal ruft `/api/archive` auf → lädt unbekannte Trip-Files via `/api/archive/download`
- Vorteil: Keine Firmware-Änderung nötig
- Nachteil: Portal muss im gleichen Netzwerk wie ESP32 sein (lokales Netz oder VPN)
- Umsetzung: Neuer PHP-Controller `PullController.php` + Cron-Job oder manueller Trigger in Settings-UI

### Option B: ESP32 sendet nach Fahrtende (Push)
- Firmware ergänzt Upload-Funktion nach `recording_active → false`
- Sendet multipart/form-data an konfigurierbarem Server-Endpunkt
- Portal-Endpunkt `/api/trips/upload` ist bereits vorhanden
- Vorteil: Vollautomatisch, kein Netzwerk-Zugriff vom Portal nötig
- Nachteil: Firmware-Änderung im ESP32-Repo erforderlich

### Option C: Manueller Upload über Portal-UI
- User lädt CSV-Dateien von ESP32 herunter (via Browser auf 192.168.4.1)
- Lädt sie dann im Portal hoch (neue Upload-Seite)
- Vorteil: Keine Infrastruktur nötig
- Nachteil: Manuell, fehleranfällig

**Empfehlung für erste Version**: Option C (manuell) als sofortiger Fallback + Option B (Push) für vollautomatischen Betrieb.

---

## 6. Prompt für die spätere ESP32-Firmware-Anpassung

> **NICHT in diesem Projekt umsetzen** – nur für das ESP32-Repo (`drillmaschinen-automation`).

```
KONTEXT:
Das Portal "drillmaschinen-portal" (PHP/MySQL) hat einen Upload-Endpunkt:
  POST https://{domain}/api/trips/upload
  Authorization: Bearer {token}
  Content-Type: multipart/form-data

FELDER die das Portal erwartet:
  trip_id          (string)   Pflicht: Fahrt-ID z.B. "M01-B000001-F0001"
  device_id        (string)   Pflicht: Geräte-ID z.B. "waveshare-8di8do-01"
  metadata         (JSON-Datei) Pflicht: Metadaten der Fahrt als JSON
  gps_csv          (CSV-Datei)  Pflicht: GPS-Spur
  main_events_csv  (CSV-Datei)  Optional: Hauptsignal-Ereignisse
  sensor_events_csv(CSV-Datei)  Optional: Sensor-Auslösungen
  combined_geojson (Datei)      Optional: wird akzeptiert aber ignoriert

AUFGABE FÜR DIE FIRMWARE:
Nach Beendigung einer Fahrt (recording_active → false) soll das ESP32
automatisch die Dateien per HTTP POST an eine konfigurierbare Upload-URL senden.

ANPASSUNGEN IN DER FIRMWARE (src/main.cpp im Branch 'gps'):

1. NEUE NVS-Konfigurationsfelder hinzufügen:
   - upload_url    (string, max 128 Zeichen) z.B. "https://portal.domain.de/api/trips/upload"
   - upload_token  (string, max 128 Zeichen) Bearer Token
   - auto_upload   (bool) Upload automatisch nach Fahrtende?

2. NEUE API-Endpunkte für Konfiguration:
   POST /api/upload-config
   Body: {"upload_url": "...", "upload_token": "...", "auto_upload": true}

   GET /api/upload-config
   Response: {"upload_url": "...", "auto_upload": true}  (Token NICHT zurückgeben)

3. METADATEN-FORMAT ändern auf JSON (für Portal-Kompatibilität):
   Statt Key=Value meta.txt soll eine JSON-Struktur erzeugt werden:
   {
     "trip_id": "M01-B000001-F0001",
     "device_id": "waveshare-8di8do-01",
     "module_id": "M01",
     "firmware_version": "1.5.0",
     "field_name": "Nordfeld",          ← Feld 'field' als 'field_name'
     "crop_name": "Winterweizen",        ← Feld 'crop' als 'crop_name'
     "start_real_time": 1750000000,      ← Unix-Timestamp (GNSS) Fahrtstart
     "end_real_time": 1750014400,        ← Unix-Timestamp (GNSS) Fahrtende
     "uploaded_at": "2026-06-25T10:00:00Z",
     "gps_points": 1234,
     "sensor_events": 8,
     "main_events": 5
   }

4. UPLOAD-FUNKTION (neue Funktion `uploadTripToServer()`):
   Wird aufgerufen wenn:
   a) auto_upload == true UND recording_active wird false
   b) Manuell über POST /api/upload-now (Button in der Web-UI)

   Ablauf:
   a) Lese Dateien von LittleFS: gps.csv, sensor.csv, meta.txt (→ JSON umwandeln)
   b) Lese RAM-Daten: main_events (→ als CSV-String erzeugen)
   c) HTTP POST an upload_url mit multipart/form-data
   d) Authorization: Bearer {upload_token} Header setzen
   e) Bei Erfolg (HTTP 201): Log-Eintrag + optional Dateien auf LittleFS löschen
   f) Bei Fehler: In system-events.log schreiben, Retry nach 60s (max 3x)

5. WICHTIG - CSV-Timestamp-Problem lösen:
   Das Portal braucht absolute Zeitstempel. Dafür:
   - start_real_time in meta.json = Unix-Timestamp des ersten GPS-Fixes beim Fahrtstart
   - Das Portal berechnet: absoluter_ts = start_real_time + (uptime_ms - start_uptime_ms) / 1000
   - Alternativ: Spalte 'real_time' (Unix-Timestamp) zum GPS-CSV hinzufügen wenn GNSS-Fix vorhanden

PORTAL-SEITIG NOTWENDIGE ANPASSUNGEN (drillmaschinen-portal):
Wenn die Firmware diese Änderungen hat, müssen im Portal folgende Anpassungen gemacht werden:

1. ApiController.php → handleEsp32Upload() → parseGpsCsv():
   - Spalte 'source' aus CSV lesen und in GPS-Punkt speichern (GPS-Qualität)
   - Spalte 'accuracy_m' lesen (optional speichern)
   - Zeitstempel: start_real_time aus metadata.json nutzen statt uploaded_at

2. ApiController.php → handleEsp32Upload() → Metadaten:
   - JSON-Format (nach Firmware-Änderung): field_name, crop_name direkt lesen
   - start_real_time als Zeitbasis verwenden

3. sql/install.sql + TripRepository.php:
   - Spalte esp32_trip_id VARCHAR(64) UNIQUE in trips-Tabelle (Duplikat-Schutz)
   - Spalte gps_source TINYINT(1) in gps_points (1=GNSS, 0=browser/unbekannt)

4. settings.php: Upload-URL anzeigen mit Kopier-Button für ESP32-Konfiguration
```

---

## 7. Sofortige Portal-Verbesserungen (ohne ESP32-Änderung)

Diese Änderungen können **jetzt** im Portal umgesetzt werden, unabhängig von der Firmware:

### 7a. Manueller CSV-Upload (Option C oben)
Neue Seite `/upload` mit Dateiupload-Formular:
- Felder: `trip_id`, `device_id`, `gps_csv`, `main_events_csv`, `sensor_events_csv`, optionale `meta_txt`
- Parst meta.txt als Key=Value (statt JSON) – kompatibel mit aktueller Firmware

### 7b. Datenbank: `esp32_trip_id`-Spalte
```sql
ALTER TABLE trips ADD COLUMN esp32_trip_id VARCHAR(64) NULL AFTER id;
ALTER TABLE trips ADD UNIQUE KEY uq_esp32_trip_id (esp32_trip_id);
```
→ Ersetzt den LIKE-Hack auf dem notes-Feld

### 7c. Einstellungen: Benutzerverwaltung
- Neue Benutzer anlegen (admin-only)
- Benutzer deaktivieren

### 7d. API-Token-Ablauf in DB tracken
```sql
ALTER TABLE users ADD COLUMN api_token_expires_at DATETIME NULL;
```

### 7e. GPS-Felder erweitern
```sql
ALTER TABLE gps_points ADD COLUMN accuracy_m DECIMAL(6,2) NULL;
ALTER TABLE gps_points ADD COLUMN heading_deg DECIMAL(6,2) NULL;
ALTER TABLE gps_points ADD COLUMN satellites TINYINT NULL;
ALTER TABLE gps_points ADD COLUMN gps_source TINYINT(1) NULL COMMENT '1=gnss, 0=other';
```

---

## 8. Zusammenfassung: Was stimmt schon, was nicht

| Komponente | Status | Anmerkung |
|---|---|---|
| GPS-CSV Spalten `lat`, `lon`, `speed_mps`→`kmh`, `main_mask`→`working` | ✅ | Parser funktioniert |
| Main Events: `uptime_ms`, `detected`, `channel`, `lat`, `lon` | ✅ | Parser funktioniert |
| Sensor Events: alle Kernspalten | ✅ | Parser funktioniert |
| Metadaten: Format JSON vs. Key=Value | ❌ | **Fehlanpassung** – braucht Fix |
| Metadaten: Feldnamen `field` vs. `field_name` | ❌ | **Fehlanpassung** – braucht Fix |
| Zeitstempel-Berechnung (uploaded_at basiert) | ⚠️ | Ungenau bei verzögertem Upload |
| Duplikat-Erkennung (LIKE auf notes) | ⚠️ | Ersetzen durch `esp32_trip_id`-Spalte |
| Upload-Mechanismus ESP32 → Portal | ❌ | **Fehlt komplett** – muss implementiert werden |
| GPS-Felder `heading`, `accuracy`, `satellites` | ⚠️ | Vom ESP32 geliefert, aber Portal speichert sie nicht |
