<?php
declare(strict_types=1);
$pageTitle = ($pageTitle ?? '') ? e($pageTitle) . ' – ' . APP_NAME : APP_NAME;
$user      = $currentUser ?? ['username' => '', 'role' => ''];
$uri       = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $pageTitle ?></title>
<meta name="theme-color" content="#20381f">
<link rel="icon" href="/assets/brand-mark.svg" type="image/svg+xml">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Sora:wght@500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/assets/css/app.css?v=<?= filemtime(BASE_PATH . '/public/assets/css/app.css') ?>">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
</head>
<body>

<nav class="itd-navbar">
  <a class="itd-brand" href="/dashboard">
    <?php require BASE_PATH . '/templates/partials/brand_logo.php'; renderBrandLogo(true); ?>
  </a>

  <button class="itd-nav-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu"
          aria-expanded="false" aria-controls="navMenu" aria-label="Navigation öffnen" title="Menü">
    <span></span><span></span><span></span>
  </button>

  <div class="collapse d-xl-flex itd-nav-menu" id="navMenu">
    <?php
    $isDashboard = str_starts_with($uri, '/dashboard');
    $isTrips     = str_starts_with($uri, '/trips');
    $isUpload    = $uri === '/upload';
    $isSettings  = str_starts_with($uri, '/settings');
    $isArchive   = str_starts_with($uri, '/archive');
    ?>
    <a href="/dashboard" class="itd-nav-link <?= $isDashboard ? 'active' : '' ?>">
      📊 Übersicht
    </a>
    <?php if ($user['role'] === 'admin'): ?>
    <a href="/upload" class="itd-nav-link <?= $isUpload ? 'active' : '' ?>">
      📤 Upload
    </a>
    <a href="/archive" class="itd-nav-link <?= $isArchive ? 'active' : '' ?>">
      📦 Archiv
    </a>
    <a href="/settings" class="itd-nav-link <?= $isSettings ? 'active' : '' ?>">
      ⚙️ Einstellungen
    </a>
    <?php endif; ?>
  </div>

  <div class="itd-nav-right">
    <span class="itd-user-badge">👤 <?= e($user['username']) ?></span>
    <a href="/logout" class="itd-btn-logout">Abmelden</a>
  </div>
</nav>

<footer class="itd-footer">
  <?php $currentYear = (int)date('Y'); ?>
  <span><?= APP_NAME ?> &copy; <?= $currentYear > 2026 ? '2026–' . $currentYear : '2026' ?></span>
  <span>Hostet und bereitgestellt von <strong><?= defined('APP_PROVIDER') ? e(APP_PROVIDER) : 'IT-Design' ?></strong> · v<?= APP_VERSION ?></span>
</footer>

<div class="itd-page">
