<?php
declare(strict_types=1);
$pageTitle = 'Wartungsmodus';
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= APP_NAME ?> – Wartungsmodus</title>
<meta name="theme-color" content="#1d2f1d">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Sora:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/app.css?v=<?= filemtime(BASE_PATH . '/public/assets/css/app.css') ?>">
</head>
<body class="itd-maintenance-body">
  <div class="itd-maintenance-shell">
    <div class="itd-maintenance-card">
      <div class="itd-login-logo">
        <?php require BASE_PATH . '/templates/partials/brand_logo.php'; renderBrandLogo(false); ?>
      </div>
      <div class="itd-kicker">System wartet</div>
      <h1><?= APP_NAME ?></h1>
      <p class="itd-maintenance-copy">
        <?= e(defined('APP_MAINTENANCE_MESSAGE') ? APP_MAINTENANCE_MESSAGE : 'Wir sind gleich wieder da.') ?>
      </p>

      <div class="itd-status-grid itd-status-grid--single">
        <div class="itd-status-card">
          <div class="itd-status-card__top">
            <div>
              <div class="itd-card-title">Portalstatus</div>
              <div class="itd-status-card__headline"><?= e($portalStatus['portal']['label'] ?? 'Wartung') ?></div>
            </div>
            <span class="itd-status-pill itd-status-pill--maintenance">
              <span class="itd-status-dot"></span>
              Wartung
            </span>
          </div>
          <p class="itd-status-card__text"><?= e($portalStatus['portal']['detail'] ?? 'Das Portal ist vorübergehend gesperrt.') ?></p>
          <div class="itd-status-meta">
            <span><strong>DB</strong> <?= e($portalStatus['database']['label'] ?? 'Unbekannt') ?></span>
            <span><strong>Aktualisiert</strong> <?= e($portalStatus['updated_at'] ?? date('d.m.Y H:i')) ?></span>
          </div>
        </div>

        <?php if (Auth::isLoggedIn()): ?>
        <div class="itd-status-card itd-status-card--accent">
          <div class="itd-status-card__top">
            <div>
              <div class="itd-card-title">Aktive Maschine</div>
              <div class="itd-status-card__headline">
                <?= $activeMachine ? e($activeMachine['machine_name']) : 'Keine Maschine eingewählt' ?>
              </div>
            </div>
            <span class="itd-status-pill <?= $activeMachine ? 'itd-status-pill--online' : 'itd-status-pill--neutral' ?>">
              <span class="itd-status-dot"></span>
              <?= $activeMachine ? e($activeMachine['state_label']) : 'Inaktiv' ?>
            </span>
          </div>
          <?php if ($activeMachine): ?>
          <p class="itd-status-card__text">
            <?= e($activeMachine['machine_id']) ?> · <?= e($activeMachine['field_name']) ?>
            <?php if ($activeMachine['last_seen_at']): ?>
              · Letztes Signal <?= e($activeMachine['last_seen_at']) ?> Uhr
            <?php endif; ?>
          </p>
          <div class="itd-status-meta">
            <span><strong>Fahrt</strong> #<?= $activeMachine['id'] ?></span>
            <span><strong>Fehler</strong> <?= $activeMachine['open_faults'] ?></span>
          </div>
          <?php else: ?>
          <p class="itd-status-card__text">Sobald eine Maschine ein aktives Signal sendet, erscheint ihr Status hier.</p>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>

      <div class="itd-maintenance-actions">
        <a href="/login" class="btn itd-btn-primary">Zum Login</a>
        <button type="button" class="btn itd-btn-outline" onclick="location.reload()">Status neu laden</button>
      </div>

      <div class="itd-maintenance-note">
        Hostet und bereitgestellt von <strong><?= defined('APP_PROVIDER') ? e(APP_PROVIDER) : 'IT-Design' ?></strong>
      </div>
    </div>
  </div>
</body>
</html>
