<?php
declare(strict_types=1);
$pageTitle = 'Einstellungen';
require BASE_PATH . '/templates/layout.php';

$uploadUrl = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'ihre-domain.de') . '/api/trips/upload';
?>

<div class="container-fluid itd-container">
  <div class="itd-page-header">
    <div>
      <h1 class="itd-page-title">⚙️ Einstellungen</h1>
      <p class="itd-page-sub">Benutzerverwaltung, Maschinen und API-Zugangsdaten</p>
    </div>
  </div>

  <?php if (!empty($message)): ?>
  <div class="alert <?= str_starts_with($message, 'Fehler') ? 'alert-danger' : 'alert-success' ?> alert-dismissible fade show">
    <?= e($message) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
  <?php endif; ?>

  <?php if (!empty($newToken)): ?>
  <div class="alert alert-warning">
    <strong>Neuer API-Token generiert:</strong><br>
    <code class="user-select-all fs-6"><?= e($newToken) ?></code><br>
    <small>Token in der Drillmaschinen-Software eintragen. Danach jederzeit über "Token ansehen" abrufbar.</small>
  </div>
  <?php endif; ?>

  <?php if (!empty($viewToken)): ?>
  <div class="alert alert-info d-flex align-items-start gap-3">
    <div class="flex-grow-1">
      <strong>API-Token:</strong><br>
      <code class="user-select-all fs-6"><?= e($viewToken) ?></code>
    </div>
    <button type="button" class="btn-close" onclick="this.closest('.alert').remove()"></button>
  </div>
  <?php endif; ?>

  <div class="itd-status-grid mb-4">
    <div class="itd-status-card">
      <div class="itd-status-card__top">
        <div>
          <div class="itd-card-title">Portalstatus</div>
          <div class="itd-status-card__headline"><?= e($portalStatus['portal']['label']) ?></div>
        </div>
        <span class="itd-status-pill <?= e('itd-status-pill--' . $portalStatus['portal']['state']) ?>">
          <span class="itd-status-dot"></span>
          <?= e($portalStatus['portal']['label']) ?>
        </span>
      </div>
      <p class="itd-status-card__text"><?= e($portalStatus['portal']['detail']) ?></p>
      <div class="itd-status-meta">
        <span><strong>Datenbank</strong> <?= e($portalStatus['database']['label']) ?></span>
        <span><strong>Wartung</strong> <?= APP_MAINTENANCE_MODE ? 'Aktiv' : 'Aus' ?></span>
        <span><strong>Stand</strong> <?= e($portalStatus['updated_at']) ?></span>
      </div>
    </div>

  </div>

  <div class="row g-4">

    <!-- ─── ESP32 Upload-Konfiguration ───────────────────────────────────────── -->
    <div class="col-12">
      <div class="itd-card">
        <div class="itd-card-header"><span class="itd-card-title">📡 ESP32 Upload-Konfiguration</span></div>
        <div class="p-3">
          <p class="text-muted small mb-3">
            Diese URL und einen API-Token im ESP32-Webinterface unter <strong>Einstellungen → Upload</strong> eintragen.
          </p>
          <div class="row g-2 align-items-end">
            <div class="col-12 col-md-8">
              <label class="form-label small fw-semibold">Upload-URL</label>
              <div class="input-group">
                <input type="text" id="uploadUrl" class="form-control form-control-sm font-monospace"
                       value="<?= e($uploadUrl) ?>" readonly>
                <button class="btn btn-sm itd-btn-outline"
                        onclick="navigator.clipboard.writeText(document.getElementById('uploadUrl').value).then(()=>{this.textContent='✓ Kopiert';setTimeout(()=>{this.textContent='📋 Kopieren'},2000})}"
                        type="button">📋 Kopieren</button>
              </div>
            </div>
            <div class="col-12 col-md-4">
              <label class="form-label small fw-semibold">API-Token</label>
              <p class="text-muted small mb-0">Token unter <em>Benutzer &amp; API-Token</em> generieren und in ESP32 eintragen.</p>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ─── Maschinen ──────────────────────────────────────────────────────── -->
    <div class="col-lg-6">
      <div class="itd-card">
        <div class="itd-card-header"><span class="itd-card-title">🚜 Maschinen verwalten</span></div>
        <div class="p-3">
          <div class="table-responsive">
          <table class="itd-table mb-3">
            <thead>
              <tr><th>Kennung</th><th>Name</th><th>Status</th><th>Aktionen</th></tr>
            </thead>
            <tbody>
              <?php foreach ($machines as $mc): ?>
              <?php $isSold = !empty($mc['sold_at']); ?>
              <tr class="<?= $isSold ? 'opacity-75' : '' ?>">
                <td class="fw-semibold"><?= e($mc['machine_id']) ?></td>
                <td>
                  <?= e($mc['name']) ?>
                  <?php if (!$isSold && ($mc['serial_number'] || $mc['purchase_date'] || $mc['location'])): ?>
                  <small class="text-muted d-block mt-1">
                    <?php if ($mc['serial_number']): ?>SN: <?= e($mc['serial_number']) ?><?php endif; ?>
                    <?php if ($mc['purchase_date']): ?> · Kauf: <?= (new DateTime($mc['purchase_date']))->format('d.m.Y') ?><?php endif; ?>
                    <?php if ($mc['location']): ?> · Ort: <?= e($mc['location']) ?><?php endif; ?>
                  </small>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($isSold): ?>
                    <span class="itd-badge itd-badge-error">Verkauft</span>
                    <small class="text-muted d-block"><?= (new DateTime($mc['sold_at']))->format('d.m.Y') ?></small>
                  <?php elseif ($mc['active']): ?>
                    <span class="itd-badge itd-badge-ok">Aktiv</span>
                  <?php else: ?>
                    <span class="itd-badge">Inaktiv</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="d-flex gap-1 flex-wrap">
                    <?php if ($isSold): ?>
                    <form method="post" action="/settings" class="d-inline">
                      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                      <input type="hidden" name="action" value="restore_machine">
                      <input type="hidden" name="machine_id" value="<?= e($mc['machine_id']) ?>">
                      <button type="submit" class="btn btn-xs itd-btn-primary"
                              onclick="return confirm('Maschine &quot;<?= e(addslashes($mc['machine_id'])) ?>&quot; wiederherstellen?')">
                        Wiederherstellen
                      </button>
                    </form>
                    <?php else: ?>
                    <button type="button" class="btn btn-xs itd-btn-outline"
                            onclick='editMachine(<?= e(json_encode([
                                'machine_id' => $mc['machine_id'],
                                'name' => $mc['name'],
                                'description' => $mc['description'] ?? '',
                                'serial_number' => $mc['serial_number'] ?? '',
                                'purchase_date' => $mc['purchase_date'] ?? '',
                                'location' => $mc['location'] ?? '',
                            ], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP)) ?>)'>
                      Bearbeiten
                    </button>
                    <form method="post" action="/settings" class="d-inline">
                      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                      <input type="hidden" name="action" value="toggle_machine">
                      <input type="hidden" name="machine_id" value="<?= e($mc['machine_id']) ?>">
                      <input type="hidden" name="machine_active" value="<?= $mc['active'] ? '0' : '1' ?>">
                      <button type="submit" class="btn btn-xs itd-btn-outline">
                        <?= $mc['active'] ? 'Deaktivieren' : 'Aktivieren' ?>
                      </button>
                    </form>
                    <form method="post" action="/settings" class="d-inline">
                      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                      <input type="hidden" name="action" value="mark_machine_sold">
                      <input type="hidden" name="machine_id" value="<?= e($mc['machine_id']) ?>">
                      <button type="submit" class="btn btn-xs btn-outline-danger"
                              onclick="return confirm('Maschine &quot;<?= e(addslashes($mc['machine_id'])) ?>&quot; als verkauft markieren? Sie wird aus dem Dashboard ausgeblendet.')">
                        Verkauft
                      </button>
                    </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          </div>
          <p class="text-muted small">Verkaufte Maschinen bleiben 30 Tage zur Wiederherstellung sichtbar und werden danach automatisch aus dieser Liste ausgeblendet.</p>

          <hr>
          <p class="fw-semibold mb-2">Maschine hinzufügen / aktualisieren</p>
          <form method="post" action="/settings" id="machineForm">
            <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
            <input type="hidden" name="action" value="save_machine">
            <div class="row g-2">
              <div class="col-12 col-sm-4">
                <input type="text" name="machine_id" class="form-control form-control-sm"
                       placeholder="Kennung z.B. DR-004" required>
              </div>
              <div class="col-12 col-sm-5">
                <input type="text" name="machine_name" class="form-control form-control-sm"
                       placeholder="Name" required>
              </div>
              <div class="col-12 col-sm-3">
                <button type="submit" class="btn btn-sm itd-btn-primary w-100">Speichern</button>
              </div>
              <div class="col-12">
                <input type="text" name="machine_desc" class="form-control form-control-sm"
                       placeholder="Beschreibung (optional)">
              </div>
              <div class="col-md-4">
                <input type="text" name="machine_serial_number" class="form-control form-control-sm"
                       placeholder="Seriennummer (optional)">
              </div>
              <div class="col-md-4">
                <input type="date" name="machine_purchase_date" class="form-control form-control-sm"
                       aria-label="Kaufdatum" title="Kaufdatum">
              </div>
              <div class="col-md-4">
                <input type="text" name="machine_location" class="form-control form-control-sm"
                       placeholder="Stellplatz / Ort (optional)">
              </div>
            </div>
          </form>
          <script>
            function editMachine(machine) {
              const form = document.getElementById('machineForm');
              form.elements.machine_id.value = machine.machine_id || '';
              form.elements.machine_name.value = machine.name || '';
              form.elements.machine_desc.value = machine.description || '';
              form.elements.machine_serial_number.value = machine.serial_number || '';
              form.elements.machine_purchase_date.value = machine.purchase_date || '';
              form.elements.machine_location.value = machine.location || '';
              form.scrollIntoView({behavior: 'smooth', block: 'center'});
              form.elements.machine_name.focus();
            }
          </script>
        </div>
      </div>
    </div>

    <!-- ─── Benutzer & API-Token ────────────────────────────────────────────── -->
    <div class="col-lg-6">
      <div class="itd-card">
        <div class="itd-card-header"><span class="itd-card-title">👤 Benutzer &amp; API-Token</span></div>
        <div class="p-3">
          <div class="table-responsive">
          <table class="itd-table mb-3">
            <thead>
              <tr><th>Benutzer</th><th>Rolle</th><th>Letzter Login</th><th>Token</th><th>2FA</th><th>Aktionen</th></tr>
            </thead>
            <tbody>
              <?php foreach ($users as $u): ?>
              <tr>
                <td class="fw-semibold"><?= e($u['username']) ?></td>
                <td><?= e($u['role']) ?></td>
                <td class="text-muted small">
                  <?= $u['last_login'] ? (new DateTime($u['last_login']))->format('d.m.Y H:i') : '–' ?>
                </td>
                <td class="text-muted small">
                  <?php if (!empty($u['api_token_hash'])): ?>
                    <span class="itd-color-green">Dauerhaft gültig</span>
                    <?php if ($u['api_last_used_at']): ?>
                      <br><span title="Letzte IP: <?= e($u['api_last_ip'] ?? 'unbekannt') ?>">
                        Genutzt: <?= e((new DateTime($u['api_last_used_at']))->format('d.m.Y H:i')) ?> Uhr
                        (<?= e($u['api_last_ip'] ?? '?') ?>)
                      </span>
                    <?php else: ?>
                      <br><span>Noch nicht genutzt</span>
                    <?php endif; ?>
                  <?php else: ?>
                    –
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($u['mfa_enabled']): ?>
                    <span class="itd-badge itd-badge-ok">✓ Aktiv</span>
                    <?php if ($u['id'] !== ($currentUser['id'] ?? 0)): ?>
                    <form method="post" action="/settings" class="d-inline ms-1">
                      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                      <input type="hidden" name="action" value="disable_mfa">
                      <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                      <button type="submit" class="btn btn-xs itd-btn-outline"
                              onclick="return confirm('2FA für <?= e($u['username']) ?> deaktivieren?')">Reset</button>
                    </form>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="text-muted small">–</span>
                  <?php endif; ?>
                </td>
                <td>
                  <div class="d-flex gap-1 flex-wrap align-items-center">
                    <!-- Token Dropdown -->
                    <div class="btn-group">
                      <button type="button"
                              class="btn btn-xs itd-btn-amber dropdown-toggle"
                              data-bs-toggle="dropdown" aria-expanded="false">
                        🔑 Token
                      </button>
                      <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                          <button type="button" class="dropdown-item small"
                                  onclick="openTokenModal('generate',<?= $u['id'] ?>,'<?= e(addslashes($u['username'])) ?>')">
                            🔄 Neu generieren
                          </button>
                        </li>
                        <?php if (!empty($u['api_token_enc']) || !empty($u['api_token_hash'])): ?>
                        <li>
                          <button type="button" class="dropdown-item small"
                                  onclick="openTokenModal('view',<?= $u['id'] ?>,'<?= e(addslashes($u['username'])) ?>')">
                            👁 Token ansehen
                          </button>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                          <button type="button" class="dropdown-item small text-danger"
                                  onclick="openTokenModal('delete',<?= $u['id'] ?>,'<?= e(addslashes($u['username'])) ?>')">
                            🗑 Token löschen
                          </button>
                        </li>
                        <?php endif; ?>
                      </ul>
                    </div>
                    <?php if ($u['id'] !== ($currentUser['id'] ?? 0)): ?>
                    <form method="post" action="/settings" class="d-inline">
                      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                      <input type="hidden" name="action" value="toggle_user">
                      <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                      <input type="hidden" name="user_active" value="<?= $u['active'] ? '0' : '1' ?>">
                      <button type="submit" class="btn btn-xs itd-btn-outline"
                              onclick="return confirm('Benutzer <?= e(addslashes($u['username'])) ?> <?= $u['active'] ? 'deaktivieren' : 'aktivieren' ?>?')">
                        <?= $u['active'] ? 'Deaktiv.' : 'Aktivieren' ?>
                      </button>
                    </form>
                    <form method="post" action="/settings" class="d-inline">
                      <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                      <input type="hidden" name="action" value="delete_user">
                      <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                      <button type="submit" class="btn btn-xs btn-outline-danger"
                              onclick="return confirm('Benutzer «<?= e(addslashes($u['username'])) ?>» wirklich dauerhaft löschen? Dies kann nicht rückgängig gemacht werden.')">
                        🗑
                      </button>
                    </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          </div>

          <form method="post" action="/settings" class="d-inline">
            <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
            <input type="hidden" name="action" value="rotate_token_key">
            <button type="submit" class="btn btn-xs itd-btn-outline"
                    onclick="return confirm('Bestehende gespeicherte API-Token auf den aktuellen TOKEN_ENC_KEY umschlüsseln? Nur nötig nach einem Schlüsselwechsel in config.php – kann gefahrlos mehrfach ausgeführt werden.')">
              🔁 Token-Schlüssel migrieren
            </button>
          </form>
          <p class="text-muted small mt-1 mb-0">
            Nur einmal nötig, nachdem <code>TOKEN_ENC_KEY</code> in <code>config.php</code> geändert wurde
            – schlüsselt gespeicherte Token um, damit "Token ansehen" weiter funktioniert.
          </p>

          <hr>
          <p class="fw-semibold mb-2">Neuen Benutzer anlegen</p>
          <form method="post" action="/settings">
            <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
            <input type="hidden" name="action" value="create_user">
            <div class="row g-2">
              <div class="col-12 col-sm-4">
                <input type="text" name="new_username" class="form-control form-control-sm"
                       placeholder="Benutzername" required minlength="3">
              </div>
              <div class="col-12 col-sm-4">
                <input type="password" name="new_password" class="form-control form-control-sm"
                       placeholder="Passwort (min. 8 Zeichen)" required minlength="8">
              </div>
              <div class="col-6 col-sm-2">
                <select name="new_role" class="form-select form-select-sm">
                  <option value="viewer">Betrachter</option>
                  <option value="admin">Admin</option>
                </select>
              </div>
              <div class="col-6 col-sm-2">
                <button type="submit" class="btn btn-sm itd-btn-primary w-100">Anlegen</button>
              </div>
            </div>
          </form>
        </div>
      </div>
    </div>

    <!-- ─── Geo-Einschränkung für API-Uploads ─────────────────────────────── -->
    <div class="col-lg-6">
      <div class="itd-card">
        <div class="itd-card-header"><span class="itd-card-title">🌍 Geo-Einschränkung für Uploads</span></div>
        <div class="p-3">
          <p class="small text-muted mb-2">
            Da API-Token dauerhaft gültig sind, werden Fahrt-Uploads (<code>POST /trips</code>,
            <code>POST /api/trips/upload</code>) zusätzlich anhand des Herkunftslands der IP-Adresse geprüft.
            Liste der erlaubten Länder (ISO-3166-1 alpha-2, Komma-getrennt). Leer lassen, um die
            Einschränkung zu deaktivieren.
          </p>
          <form method="post" action="/settings#geo" class="row g-2">
            <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
            <input type="hidden" name="action" value="save_geo_settings">
            <div class="col-9">
              <input type="text" name="allowed_countries" class="form-control form-control-sm"
                     value="<?= e(implode(', ', $allowedUploadCountries)) ?>"
                     placeholder="z.B. DE, AT, CH">
            </div>
            <div class="col-3">
              <button type="submit" class="btn btn-sm itd-btn-primary w-100">Speichern</button>
            </div>
          </form>
          <p class="text-muted small mt-2 mb-0">
            Aktuell: <?= empty($allowedUploadCountries) ? 'keine Einschränkung' : e(implode(', ', $allowedUploadCountries)) ?>
          </p>
        </div>
      </div>
    </div>

    <!-- ─── 2FA-Einrichtung ───────────────────────────────────────────────── -->
    <div class="col-lg-6" id="mfa">
      <div class="itd-card">
        <div class="itd-card-header"><span class="itd-card-title">🔐 Zwei-Faktor-Authentifizierung (2FA)</span></div>
        <div class="p-3">
          <?php if ($currentUserMfaEnabled): ?>
            <div class="alert alert-success py-2 mb-3">2FA ist für dein Konto aktiv.</div>
            <p class="text-muted small">Um 2FA zu deaktivieren, klicke auf den Reset-Button in der Benutzertabelle.</p>
            <form method="post" action="/settings">
              <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
              <input type="hidden" name="action" value="disable_mfa">
              <input type="hidden" name="user_id" value="<?= $currentUser['id'] ?>">
              <button type="submit" class="btn btn-sm btn-outline-danger"
                      onclick="return confirm('2FA wirklich deaktivieren?')">2FA deaktivieren</button>
            </form>

          <?php elseif ($mfaSetup): ?>
            <p class="small text-muted mb-2">
              Scanne den QR-Code mit <strong>Google Authenticator</strong>, <strong>Authy</strong> oder einer anderen TOTP-App.
              Gib dann den 6-stelligen Code zur Bestätigung ein.
            </p>
            <div id="mfa-qrcode" class="mb-3" style="width:200px;height:200px;"></div>
            <div class="mb-3">
              <label class="form-label small fw-semibold">Manuell einzugebender Schlüssel</label>
              <code class="d-block bg-light border rounded px-2 py-1 small user-select-all"><?= e($mfaSetup['secret']) ?></code>
            </div>
            <form method="post" action="/settings">
              <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
              <input type="hidden" name="action" value="confirm_mfa_setup">
              <div class="mb-2">
                <label class="form-label small fw-semibold">6-stelliger Code zur Bestätigung</label>
                <input type="text" name="totp_code" class="form-control form-control-sm font-monospace"
                       inputmode="numeric" pattern="\d{6}" maxlength="6"
                       placeholder="123456" required autofocus>
              </div>
              <button type="submit" class="btn btn-sm itd-btn-primary">Aktivieren</button>
            </form>
            <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js" defer></script>
            <script>
              document.addEventListener('DOMContentLoaded', function() {
                new QRCode(document.getElementById('mfa-qrcode'), {
                  text: <?= json_encode($mfaSetup['uri']) ?>,
                  width: 200, height: 200,
                  correctLevel: QRCode.CorrectLevel.M
                });
              });
            </script>

          <?php else: ?>
            <p class="text-muted small mb-3">
              2FA ist für dein Konto noch nicht aktiviert. Mit 2FA benötigst du beim Login zusätzlich
              einen zeitbasierten Einmalcode aus einer Authenticator-App.
            </p>
            <form method="post" action="/settings">
              <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
              <input type="hidden" name="action" value="begin_mfa_setup">
              <button type="submit" class="btn btn-sm itd-btn-primary">🔐 2FA einrichten</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- ─── Passwort ändern ─────────────────────────────────────────────────── -->
    <div class="col-lg-6">
      <div class="itd-card">
        <div class="itd-card-header"><span class="itd-card-title">🔐 Passwort ändern</span></div>
        <div class="p-3">
          <form method="post" action="/settings">
            <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
            <input type="hidden" name="action" value="change_password">
            <div class="mb-2">
              <label class="form-label small fw-semibold">Aktuelles Passwort</label>
              <input type="password" name="old_password" class="form-control form-control-sm" required>
            </div>
            <div class="mb-2">
              <label class="form-label small fw-semibold">Neues Passwort (min. 8 Zeichen)</label>
              <input type="password" name="new_password" class="form-control form-control-sm" minlength="8" required>
            </div>
            <button type="submit" class="btn btn-sm itd-btn-primary">Passwort ändern</button>
          </form>
        </div>
      </div>
    </div>

    <!-- ─── Archivverwaltung ─────────────────────────────────────────────────── -->
    <div class="col-12">
      <div class="itd-card">
        <div class="itd-card-header">
          <span class="itd-card-title">📦 Archivverwaltung</span>
          <a href="/archive" class="btn btn-xs itd-btn-outline">Archiv öffnen →</a>
        </div>
        <div class="p-3">
          <div class="row g-3 align-items-start">
            <div class="col-md-8">
              <p class="text-muted small mb-2">
                Fahrten, die älter als <strong>12 Monate</strong> sind, werden beim manuellen Ausführen ins Archiv verschoben.
                Archivierte Fahrten werden nach <strong>5 Jahren</strong> dauerhaft gelöscht.
                Aktive Fahrten (Status: laufend) werden nicht archiviert.
              </p>
              <div class="d-flex gap-3 mb-3">
                <div class="text-center">
                  <div class="fw-bold fs-5"><?= $archiveStats['total'] ?></div>
                  <div class="text-muted small">Archiviert gesamt</div>
                </div>
                <?php if ($archiveStats['expire_soon'] > 0): ?>
                <div class="text-center">
                  <div class="fw-bold fs-5 itd-color-amber"><?= $archiveStats['expire_soon'] ?></div>
                  <div class="text-muted small">Läuft bald ab (&gt; 4,5 J.)</div>
                </div>
                <?php endif; ?>
              </div>
            </div>
            <div class="col-md-4">
              <form method="post" action="/settings">
                <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                <input type="hidden" name="action" value="run_archive">
                <button type="submit" class="btn btn-sm itd-btn-primary w-100"
                        onclick="return confirm('Archivierung jetzt ausführen?\n\nFahrten älter als 12 Monate werden archiviert.\nArchiveinträge älter als 5 Jahre werden dauerhaft gelöscht.')">
                  📦 Archivierung ausführen
                </button>
              </form>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- ─── API-Dokumentation ───────────────────────────────────────────────── -->
    <div class="col-12">
      <div class="itd-card">
        <div class="itd-card-header"><span class="itd-card-title">📡 API-Dokumentation</span></div>
        <div class="p-3">
          <p class="text-muted small mb-3">
            Basis-URL: <code><?= isset($_SERVER['HTTPS']) ? 'https' : 'http' ?>://<?= e($_SERVER['HTTP_HOST']) ?>/api/v1</code>
            · Alle Anfragen mit <code>Content-Type: application/json</code>
            · Authentifizierung via <code>Authorization: Bearer &lt;token&gt;</code>
          </p>

          <?php
          $endpoints = [
              ['ESP32','../trips/upload',        'ESP32-Upload (multipart/form-data)', 'Felder: trip_id, device_id, metadata (JSON/txt), gps_csv, main_events_csv, sensor_events_csv'],
              ['POST', '/auth/token',            'Token ausstellen',              '{ "username": "...", "password": "..." }'],
              ['POST', '/trips',                 'Fahrt mit Batch-Daten anlegen', '{ "machine_id": "DR-001", "field_name": "Nordfeld", "started_at": "2026-06-25T06:12:00", "gps_points": [...], "events": [...] }'],
              ['GET',  '/trips',                 'Fahrten abrufen',               'Query-Parameter: page, limit, machine_id, status, date_from, date_to, search'],
              ['GET',  '/trips/{id}',            'Einzelne Fahrt abrufen',        '– (inkl. GPS-Punkte und Ereignisse)'],
              ['POST', '/trips/{id}/events',     'Einzelnes Ereignis hinzufügen', '{ "timestamp": "...", "type": "fault|blower|warning|info", "message": "...", "lat": 51.48, "lon": 9.21 }'],
              ['PATCH','/trips/{id}/finish',     'Fahrt abschließen',             '{ "ended_at": "...", "area_ha": 18.4 }'],
          ];
          ?>
          <div class="table-responsive">
            <table class="itd-table">
              <thead>
                <tr><th>Methode</th><th>Pfad</th><th>Beschreibung</th><th>Body / Parameter</th></tr>
              </thead>
              <tbody>
                <?php foreach ($endpoints as [$method, $path, $desc, $body]): ?>
                <tr>
                  <td><span class="itd-badge itd-badge-method-<?= strtolower($method) ?>"><?= $method ?></span></td>
                  <td><code><?= $method === 'ESP32' ? '/api' . $path : '/api/v1' . $path ?></code></td>
                  <td><?= $desc ?></td>
                  <td><small class="text-muted font-monospace"><?= e($body) ?></small></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>

          <div class="mt-3">
            <p class="fw-semibold small mb-2">Beispiel: Fahrt mit GPS-Punkten übermitteln (cURL)</p>
            <pre class="itd-code-block"><code>curl -X POST https://<?= e($_SERVER['HTTP_HOST']) ?>/api/v1/trips \
  -H "Authorization: Bearer DEIN_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{
    "machine_id": "DR-001",
    "field_name": "Schlag Nordfeld",
    "started_at": "2026-06-25T06:12:00",
    "ended_at":   "2026-06-25T09:57:00",
    "area_ha": 18.4,
    "seed_type": "Winterweizen",
    "seed_rate_kgha": 220,
    "working_width_m": 6.0,
    "blower_pressure_mbar": 35,
    "gps_points": [
      {
        "timestamp": "2026-06-25T06:12:00",
        "lat": 51.4823,
        "lon": 9.2145,
        "speed_kmh": 7.2,
        "working": true
      }
    ],
    "events": [
      {
        "timestamp": "2026-06-25T07:34:00",
        "type": "fault",
        "message": "Verstopfung Reihe 4",
        "lat": 51.4823,
        "lon": 9.2145
      }
    ]
  }'</code></pre>
          </div>
        </div>
      </div>
    </div>

  </div>
</div>

<!-- ─── Token-Modal ──────────────────────────────────────────────────────────── -->
<div class="modal fade" id="tokenModal" tabindex="-1" aria-labelledby="tokenModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title" id="tokenModalLabel">API-Token</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="post" action="/settings" id="tokenModalForm">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <input type="hidden" name="action"  id="tokenModalAction">
        <input type="hidden" name="user_id" id="tokenModalUserId">
        <div class="modal-body">
          <p id="tokenModalText" class="mb-3"></p>
          <div id="tokenPasswordGroup">
            <label class="form-label fw-semibold small">Dein Passwort zur Bestätigung</label>
            <input type="password" name="confirm_password" id="tokenPasswordInput"
                   class="form-control form-control-sm"
                   autocomplete="current-password"
                   placeholder="Passwort eingeben …">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-sm itd-btn-outline" data-bs-dismiss="modal">Abbrechen</button>
          <button type="submit" class="btn btn-sm itd-btn-primary" id="tokenModalConfirm">Bestätigen</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
function openTokenModal(action, userId, username) {
  const cfg = {
    generate: {
      title:    'Token neu generieren',
      text:     `Neuen API-Token für <strong>${username}</strong> generieren?<br><small class="text-muted">Der bisherige Token wird sofort ungültig.</small>`,
      password: false,
      btnCls:   'itd-btn-amber',
      btnTxt:   '🔄 Generieren',
    },
    view: {
      title:    'Token ansehen',
      text:     `Gib dein Passwort ein, um den Token von <strong>${username}</strong> anzuzeigen.`,
      password: true,
      btnCls:   'itd-btn-primary',
      btnTxt:   '👁 Anzeigen',
    },
    delete: {
      title:    'Token löschen',
      text:     `API-Token von <strong>${username}</strong> wirklich löschen?<br><small class="text-danger">Das Gerät verliert sofort den Zugang.</small>`,
      password: false,
      btnCls:   'btn-danger',
      btnTxt:   '🗑 Löschen',
    },
  };
  const c = cfg[action];
  document.getElementById('tokenModalLabel').textContent  = c.title;
  document.getElementById('tokenModalText').innerHTML     = c.text;
  document.getElementById('tokenModalAction').value       = action + '_token';
  document.getElementById('tokenModalUserId').value       = userId;

  const pwGroup = document.getElementById('tokenPasswordGroup');
  const pwInput = document.getElementById('tokenPasswordInput');
  pwGroup.style.display = c.password ? '' : 'none';
  pwInput.required      = c.password;
  pwInput.value         = '';

  const btn = document.getElementById('tokenModalConfirm');
  btn.className = 'btn btn-sm ' + c.btnCls;
  btn.textContent = c.btnTxt;

  const modalEl = document.getElementById('tokenModal');
  (bootstrap.Modal.getInstance(modalEl) ?? new bootstrap.Modal(modalEl)).show();
  if (c.password) setTimeout(() => pwInput.focus(), 300);
}
</script>

</div><!-- .itd-page -->
</body>
</html>
