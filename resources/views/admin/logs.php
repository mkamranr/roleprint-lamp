<div class="page-head"><div><h1>Error log</h1><p class="lead">PHP errors from <code>storage/logs/php-error.log</code>, newest first. Only administrators can see this page.</p></div>
<?php if ($lines): ?><div class="actions"><form method="post" action="<?= url('admin/logs/clear') ?>" data-confirm="Clear the error log?"><?= csrf_field() ?><button class="btn btn-secondary" type="submit">Clear log</button></form></div><?php endif ?></div>
<?php $current = 'admin/logs'; include __DIR__ . '/_nav.php'; ?>
<div class="card">
<?php if (!$lines): ?><p class="muted">No errors logged. 🎉</p>
<?php else: ?><p class="muted small">Log size <?= e($size >= 1048576 ? round($size / 1048576, 1) . ' MB' : max(1, (int) round($size / 1024)) . ' KB') ?> · showing the last <?= count($lines) ?> lines. The daily cron job rotates the log at 5 MB.</p>
<pre class="log-view" tabindex="0"><?php foreach ($lines as $l): ?><?= e($l) . "\n" ?><?php endforeach ?></pre><?php endif ?>
</div>
