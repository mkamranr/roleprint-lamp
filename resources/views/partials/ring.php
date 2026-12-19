<?php $size ??= 116; $stroke ??= 10; $r = ($size - $stroke) / 2; $c = 2 * M_PI * $r; $pct = max(0, min(100, (int) $value)); ?>
<div class="ring <?= e($class ?? '') ?>" style="width:<?= $size ?>px;height:<?= $size ?>px" role="img" aria-label="<?= e(($label ?? 'Progress') . ': ' . $pct . '%') ?>">
    <svg width="<?= $size ?>" height="<?= $size ?>" viewBox="0 0 <?= $size ?> <?= $size ?>"><circle class="ring-track" cx="<?= $size / 2 ?>" cy="<?= $size / 2 ?>" r="<?= $r ?>" fill="none" stroke-width="<?= $stroke ?>"/><circle class="ring-bar" cx="<?= $size / 2 ?>" cy="<?= $size / 2 ?>" r="<?= $r ?>" fill="none" stroke-width="<?= $stroke ?>" stroke-linecap="round" stroke-dasharray="<?= round($c, 2) ?>" stroke-dashoffset="<?= round($c * (1 - $pct / 100), 2) ?>"/></svg>
    <span class="value"><?= $pct ?>%</span>
</div>
