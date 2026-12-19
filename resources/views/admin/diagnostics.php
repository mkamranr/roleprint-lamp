<div class="page-head"><div><h1>Diagnostics</h1><p class="lead">Version <?= e($version) ?> · checks for shared-hosting compatibility.</p></div>
<div class="actions"><a class="btn btn-secondary" href="<?= url('admin/diagnostics', ['test' => 'pdf']) ?>"><?= icon('file', 15) ?> Test PDF &amp; DOCX generation</a>
<form method="post" action="<?= url('admin/diagnostics/mail') ?>"><?= csrf_field() ?><button class="btn btn-secondary" type="submit"><?= icon('mail', 15) ?> Send test email</button></form></div></div>
<?php $current = 'admin/diagnostics'; include __DIR__ . '/_nav.php'; ?>
<?php if ($pending): ?><div class="alert alert-warning"><?= icon('alert') ?><div><b>Database update needed.</b> This version includes <?= count($pending) ?> database change<?= count($pending) === 1 ? '' : 's' ?> that ha<?= count($pending) === 1 ? 's' : 've' ?> not been applied yet. Back up the database first.
<form method="post" action="<?= url('admin/migrate') ?>" style="margin-top:8px" data-confirm="Apply the database update now? Make sure you have a backup."><?= csrf_field() ?><button class="btn btn-primary btn-sm" type="submit">Run database update</button></form></div></div><?php endif ?>
<?php if ($pdf): ?><div class="alert <?= $pdf['ok'] ? 'alert-success' : 'alert-error' ?>"><?= icon($pdf['ok'] ? 'check' : 'alert') ?><div><?= $pdf['ok'] ? 'Generated PDF (' . round($pdf['pdf_bytes'] / 1024) . ' KB) and DOCX (' . round($pdf['docx_bytes'] / 1024) . ' KB) in ' . (int) $pdf['ms'] . ' ms.' : 'Export test failed: ' . e($pdf['error'] ?? 'output too small') ?></div></div><?php endif ?>
<div class="card flush"><div class="table-wrap"><table class="table">
<thead><tr><th>Check</th><th>Value</th><th style="width:110px">Result</th></tr></thead>
<tbody><?php foreach ($checks as [$label, $value, $ok]): ?><tr><td><?= e($label) ?></td><td><code><?= e($value) ?></code></td><td><?= $ok === null ? '<span class="badge">Info</span>' : ($ok ? '<span class="badge badge-success">OK</span>' : '<span class="badge badge-danger">Problem</span>') ?></td></tr><?php endforeach ?></tbody>
</table></div></div>

<div class="card mt-3"><div class="card-head"><h2>Daily cron job</h2></div>
<p>Cleans up expired uploads and tokens and makes the daily backup. In cPanel → Cron Jobs, add one of these, once a day:</p>
<p class="small muted">Command (preferred):</p><pre class="log-view">php <?= e(base_path('cron/run.php')) ?></pre>
<?php if (strlen((string) config('app.cron_secret')) >= 24): ?><p class="small muted mt-2">Or, if your host only allows web cron jobs (the URL contains a secret: do not share it):</p><pre class="log-view">wget -q -O - <?= e(absolute_url('cron/' . config('app.cron_secret'))) ?></pre>
<?php else: ?><p class="small muted mt-2">To use a web cron job instead, set <code>CRON_SECRET</code> in <code>.env</code> to a random value of at least 24 characters.</p><?php endif ?>
</div>
