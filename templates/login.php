<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= APP_NAME ?> – Anmelden</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Sora:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/app.css?v=<?= filemtime(BASE_PATH . '/public/assets/css/app.css') ?>">
</head>
<body class="itd-login-body">

<div class="itd-login-shell">
  <div class="itd-login-card">
    <div class="itd-login-head">
      <?php require BASE_PATH . '/templates/partials/brand_logo.php'; renderBrandLogo(false); ?>
        <div>
          <div class="itd-kicker">Moderne Landwirtschaft</div>
          <h1><?= APP_NAME ?></h1>
          <p>
          Entwickelt für moderne Landwirtschaft. Klar strukturiert, schnell verständlich und im Alltag einfach zu bedienen.
          </p>
        </div>
      </div>

    <div class="itd-login-highlights">
      <div class="itd-login-highlight">
        <strong>Live-Status</strong>
        <span>Aktuelle Fahrten und Maschinen im Blick</span>
      </div>
      <div class="itd-login-highlight">
        <strong>Einfach bedienbar</strong>
        <span>Reduzierte Oberfläche für schnelle Abläufe</span>
      </div>
      <div class="itd-login-highlight">
        <strong>Saubere Auswertung</strong>
        <span>Verlässliche Daten für den täglichen Betrieb</span>
      </div>
    </div>

    <?php if (defined('APP_MAINTENANCE_MODE') && APP_MAINTENANCE_MODE): ?>
    <div class="alert alert-warning itd-login-banner" role="alert">
      <strong>Wartungsmodus aktiv</strong><br>
      <?= e(APP_MAINTENANCE_MESSAGE) ?>
    </div>
    <?php endif; ?>

    <div class="itd-login-panel">
      <div class="itd-login-panel-head">
        <h2>Anmelden</h2>
        <p>Bitte Zugangsdaten eingeben, um fortzufahren.</p>
      </div>

      <?php if ($showMfa ?? false): ?>

      <?php if (!empty($mfaError)): ?>
      <div class="alert alert-danger" role="alert"><?= e($mfaError) ?></div>
      <?php endif; ?>

      <form method="post" action="/login" novalidate>
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <input type="hidden" name="action" value="verify_mfa">

        <div class="itd-login-inline-note">
          <div class="itd-login-inline-note__icon">🔐</div>
          <div>
            <strong>Zwei-Faktor-Authentifizierung</strong>
            <span>Bitte den 6-stelligen Code aus der Authenticator-App eingeben.</span>
          </div>
        </div>

        <div class="mb-4">
          <label for="totp_code" class="form-label fw-semibold">Einmalcode</label>
          <input type="text" id="totp_code" name="totp_code"
                 class="form-control form-control-lg text-center font-monospace"
                 inputmode="numeric" pattern="\d{6}" maxlength="6"
                 autocomplete="one-time-code" required autofocus
                 placeholder="000000">
        </div>

        <button type="submit" class="btn itd-btn-login w-100 mb-2">Bestätigen</button>
      </form>

      <form method="post" action="/login">
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <input type="hidden" name="action" value="cancel_mfa">
        <button type="submit" class="btn btn-sm itd-btn-outline w-100">Zurück zur Anmeldung</button>
      </form>

      <?php else: ?>

      <?php if (!empty($loginError)): ?>
      <div class="alert alert-danger" role="alert">
        <?= e($loginError) ?>
      </div>
      <?php endif; ?>

      <form method="post" action="/login" novalidate>
        <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
        <input type="hidden" name="action" value="login">

        <div class="mb-3">
          <label for="username" class="form-label fw-semibold">Benutzername</label>
          <input type="text" id="username" name="username" class="form-control form-control-lg"
                 autocomplete="username" required autofocus
                 value="<?= e($_POST['username'] ?? '') ?>"
                 placeholder="Benutzername">
        </div>

        <div class="mb-4">
          <label for="password" class="form-label fw-semibold">Passwort</label>
          <input type="password" id="password" name="password" class="form-control form-control-lg"
                 autocomplete="current-password" required
                 placeholder="Passwort">
        </div>

        <button type="submit" class="btn itd-btn-login w-100">Anmelden</button>
      </form>

      <?php endif; ?>
    </div>

    <p class="itd-login-footer">
      Hostet und bereitgestellt von <strong><?= defined('APP_PROVIDER') ? e(APP_PROVIDER) : 'IT-Design' ?></strong>
      · <?= date('Y') ?>
    </p>
  </div>
</div>

</body>
</html>
