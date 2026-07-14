<?php
declare(strict_types=1);

if (!function_exists('renderBrandLogo')) {
    function renderBrandLogo(bool $compact = false): void
    {
        $width  = $compact ? 44 : 56;
        $height = $compact ? 44 : 56;
        $labelClass = $compact ? 'itd-brand-wordmark--compact' : 'itd-brand-wordmark';
        ?>
        <img class="itd-brand-mark" src="/assets/brand-mark.svg"
             width="<?= $width ?>" height="<?= $height ?>" alt="">
        <span class="itd-brand-text">
          <strong class="<?= $labelClass ?>">Landmaschinenmanager</strong>
          <span class="itd-brand-sub">von IT-Design</span>
        </span>
        <?php
    }
}
