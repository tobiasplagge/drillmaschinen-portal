<?php
declare(strict_types=1);
$pageTitle = 'Archiv';
require BASE_PATH . '/templates/layout.php';
?>

<div class="container-fluid itd-container">
  <div class="itd-page-header">
    <div>
      <h1 class="itd-page-title">📦 Fahrtenarchiv</h1>
      <p class="itd-page-sub">
        Archivierte Fahrten · Aufbewahrung 5 Jahre · Gesamt: <?= $archTotal ?>
      </p>
    </div>
    <div class="d-flex gap-2 itd-page-actions">
      <a href="/settings" class="btn btn-sm itd-btn-outline">⚙️ Einstellungen</a>
    </div>
  </div>

  <?php if (!empty($archMessage)): ?>
  <div class="alert <?= str_starts_with($archMessage, 'Fehler') ? 'alert-danger' : 'alert-success' ?> alert-dismissible fade show">
    <?= e($archMessage) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
  <?php endif; ?>

  <!-- Filter -->
  <form method="get" action="/archive" class="itd-filter-bar mb-4">
    <select name="machine_id" class="form-select form-select-sm" style="max-width:200px;">
      <option value="">Alle Maschinen</option>
      <?php foreach ($archMachines as $mc): ?>
      <option value="<?= e($mc['machine_id']) ?>"
        <?= ($archFilters['machine_id'] ?? '') === $mc['machine_id'] ? 'selected' : '' ?>>
        <?= e($mc['name'] ?: $mc['machine_id']) ?>
        <?php if (!empty($mc['sold_at'])): ?>(Verkauft)<?php endif; ?>
      </option>
      <?php endforeach; ?>
    </select>
    <input type="text" name="search" class="form-control form-control-sm" style="max-width:220px;"
           placeholder="Schlag oder Maschine …"
           value="<?= e($archFilters['search'] ?? '') ?>">
    <button type="submit" class="btn btn-sm itd-btn-primary">Suchen</button>
    <?php if (!empty($archFilters)): ?>
    <a href="/archive" class="btn btn-sm itd-btn-outline">Zurücksetzen</a>
    <?php endif; ?>
  </form>

  <?php if (empty($archTrips)): ?>
  <div class="itd-card p-5 text-center">
    <p class="text-muted mb-0" style="font-size:1.1rem;">
      📭 Keine archivierten Fahrten <?= !empty($archFilters) ? 'für diesen Filter' : 'vorhanden' ?>.
    </p>
    <?php if (empty($archFilters)): ?>
    <p class="text-muted small mt-2 mb-0">
      Fahrten werden in den Einstellungen unter <strong>Archivverwaltung</strong> archiviert.
    </p>
    <?php endif; ?>
  </div>
  <?php else: ?>
  <div class="itd-card">
    <div class="table-responsive">
      <table class="itd-table">
        <thead>
          <tr>
            <th>#</th>
            <th>Maschine</th>
            <th>Schlag</th>
            <th>Datum</th>
            <th>Fläche</th>
            <th>Störungen</th>
            <th>Archiviert am</th>
            <th>Löscht automatisch</th>
            <th>Aktionen</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($archTrips as $t): ?>
          <?php
            $archivedAt  = new DateTime($t['archived_at']);
            $deletesAt   = (clone $archivedAt)->modify('+5 years');
            $daysLeft    = (int)ceil(($deletesAt->getTimestamp() - time()) / 86400);
            $deleteClass = $daysLeft < 180 ? 'itd-color-red' : ($daysLeft < 365 ? 'itd-color-amber' : 'text-muted');
          ?>
          <tr>
            <td class="text-muted small">#<?= $t['id'] ?></td>
            <td class="fw-semibold"><?= e($t['machine_name']) ?></td>
            <td>
              <a href="/trips/<?= $t['id'] ?>" class="itd-link"><?= e($t['field_name']) ?></a>
            </td>
            <td class="text-muted small">
              <?= (new DateTime($t['started_at']))->format('d.m.Y') ?>
            </td>
            <td class="text-muted small">
              <?= $t['area_ha'] ? number_format((float)$t['area_ha'], 1, ',', '.') . ' ha' : '–' ?>
            </td>
            <td>
              <?php if ($t['fault_count'] > 0): ?>
                <span class="itd-badge itd-badge-error"><?= $t['fault_count'] ?> Störung<?= $t['fault_count'] > 1 ? 'en' : '' ?></span>
              <?php else: ?>
                <span class="text-muted small">–</span>
              <?php endif; ?>
            </td>
            <td class="text-muted small"><?= $archivedAt->format('d.m.Y') ?></td>
            <td class="small <?= $deleteClass ?>">
              <?= $deletesAt->format('d.m.Y') ?>
              <span class="text-muted">(<?= $daysLeft ?> Tage)</span>
            </td>
            <td>
              <div class="d-flex gap-1">
                <!-- Wiederherstellen -->
                <form method="post" action="/archive" class="d-inline">
                  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                  <input type="hidden" name="action" value="restore_trip">
                  <input type="hidden" name="trip_id" value="<?= $t['id'] ?>">
                  <button type="submit" class="btn btn-xs itd-btn-primary"
                          onclick="return confirm('Fahrt #<?= $t['id'] ?> wiederherstellen und aus dem Archiv entfernen?')">
                    Wiederherstellen
                  </button>
                </form>
                <!-- Dauerhaft löschen -->
                <form method="post" action="/archive" class="d-inline">
                  <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
                  <input type="hidden" name="action" value="delete_trip">
                  <input type="hidden" name="trip_id" value="<?= $t['id'] ?>">
                  <button type="submit" class="btn btn-xs btn-outline-danger"
                          onclick="return confirm('Fahrt #<?= $t['id'] ?> dauerhaft löschen?\n\nDieser Vorgang kann nicht rückgängig gemacht werden.')">
                    🗑
                  </button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Pagination -->
  <?php if ($archPages > 1): ?>
  <nav class="itd-pagination mt-4">
    <?php for ($p = 1; $p <= $archPages; $p++): ?>
    <a href="?<?= http_build_query(array_merge($archFilters, ['page' => $p])) ?>"
       class="itd-page-btn <?= $p === $archPage ? 'active' : '' ?>">
      <?= $p ?>
    </a>
    <?php endfor; ?>
  </nav>
  <?php endif; ?>
  <?php endif; ?>

</div>

</div><!-- .itd-page -->
</body>
</html>
