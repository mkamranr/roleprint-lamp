<?php $mb = fn (int $b) => $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : max(1, (int) round($b / 1024)) . ' KB'; ?>
<div class="page-head"><div><h1>Updates</h1><p class="lead">You are running Roleprint <?= e($version) ?>.<?php if ($cache['checked_at']): ?> Last checked <?= e(gmdate('j M Y, H:i', (int) $cache['checked_at'])) ?> UTC.<?php endif ?></p></div>
<?php if ($enabled): ?><div class="actions"><form method="post" action="<?= url('admin/updates/check') ?>"><?= csrf_field() ?><button class="btn btn-secondary" type="submit"><?= icon('refresh', 15) ?> Check now</button></form></div><?php endif ?></div>
<?php $current = 'admin/updates'; include __DIR__ . '/_nav.php'; ?>

<?php if (!$enabled): ?>
  <div class="alert alert-info"><?= icon('info') ?><div>Updates from the Admin Console are turned off (<code>UPDATES_ENABLED=false</code> in <code>.env</code>). Update by hand as described in DEPLOYMENT.md.</div></div>
<?php endif ?>

<?php if ($pendingFinish): ?>
  <div class="alert alert-warning"><?= icon('alert') ?><div><b>An update is half-way done.</b> The new files are in place but the database update has not run yet.
    <p class="mt-1 mb-0"><a class="btn btn-primary btn-sm" href="<?= url('admin/update/finish') ?>">Finish the update</a></p></div></div>
<?php endif ?>

<?php if ($failed): ?>
  <?php if (($failed['changed'] ?? true) === false): ?>
  <div class="alert alert-error"><?= icon('alert-circle') ?><div><b>The last attempt to update to <?= e($failed['to']) ?> did not complete.</b> The site was not changed. Reason: <?= e($failed['error'] ?? 'unknown') ?>. You can try again.</div></div>
  <?php else: ?>
  <div class="alert alert-error"><?= icon('alert-circle') ?><div><b>The update to <?= e($failed['to']) ?> failed</b> and version <?= e($failed['from']) ?> was put back<?= !empty($failed['restored']) ? ', with the data from the backup made just before' : '' ?>. Reason: <?= e($failed['error'] ?? 'unknown') ?>. Details are in the <a href="<?= url('admin/logs') ?>">error log</a>. If the site is still in maintenance mode, turn it off in <a href="<?= url('admin') ?>">Overview</a>.</div></div>
  <?php endif ?>
<?php endif ?>

<?php if ($interrupted): ?>
  <div class="alert alert-info"><?= icon('info') ?><div>An earlier update attempt stopped before any files were changed. Click <b>Update now</b> to start again.</div></div>
<?php endif ?>

<?php if ($cache['error'] && !$release): ?>
  <div class="alert alert-warning"><?= icon('alert') ?><div>The last check could not reach GitHub: <?= e($cache['error']) ?>. Your host must allow outbound HTTPS to github.com.</div></div>
<?php endif ?>

<?php if ($release): ?>
  <div class="card" data-update-available>
    <div class="card-head"><h2>Roleprint <?= e($release['version']) ?> is available</h2>
      <?php if (!empty($release['url'])): ?><a class="btn btn-ghost btn-sm" href="<?= e($release['url']) ?>" target="_blank" rel="noopener">View on GitHub</a><?php endif ?></div>
    <p class="small muted"><?= !empty($release['published_at']) ? 'Released ' . e(gmdate('j M Y', (int) strtotime($release['published_at']))) . ' · ' : '' ?><?= !empty($release['size']) ? e($mb((int) $release['size'])) . ' download' : '' ?></p>
    <?php if (trim((string) ($release['notes'] ?? '')) !== ''): ?>
      <details open><summary class="small link">What’s new</summary><div class="log-view mt-1" style="white-space:pre-wrap;max-height:320px;overflow:auto"><?= e($release['notes']) ?></div></details>
    <?php endif ?>

    <h3 class="mt-3">What happens when you click Update now</h3>
    <ol class="small text-2">
      <li>A backup of the database and uploaded files is made (Admin → Backups, “Before update”).</li>
      <li>The release is downloaded from GitHub and checked against its published checksum.</li>
      <li>The site goes into maintenance mode for a few seconds while the program files are replaced. You stay signed in.</li>
      <li>The program files are replaced. Your <code>.env</code> settings, uploads, backups and the database are not touched.</li>
      <li>The database update runs, and maintenance mode is turned off.</li>
    </ol>
    <p class="small muted">If anything fails, the previous version is put back automatically, and the data from the backup too if the database had already changed. For 7 days afterwards you can also undo the update on this page.</p>

    <?php if ($problems): ?>
      <div class="alert alert-warning"><?= icon('alert') ?><div><b>This server can’t update itself yet:</b><ul class="mb-0"><?php foreach ($problems as $p): ?><li><?= e($p) ?></li><?php endforeach ?></ul></div></div>
    <?php else: ?>
      <form method="post" action="<?= url('admin/updates/install') ?>" data-update-form data-confirm="Update to Roleprint <?= e($release['version']) ?> now? A backup is made first and the site is in maintenance mode for a few seconds while files are replaced."><?= csrf_field() ?>
        <button class="btn btn-primary" type="submit"><?= icon('download', 15) ?> Update now</button></form>
      <div class="update-progress" data-update-progress hidden>
        <div class="row" style="justify-content:space-between;align-items:baseline"><strong data-update-label>Starting…</strong><span class="small muted" data-update-percent>0%</span></div>
        <progress max="100" value="0" data-update-bar aria-label="Update progress">0%</progress>
        <p class="small muted mb-0">Please keep this page open. The site keeps working until the files are replaced, which takes a few seconds; then the page reloads by itself.</p>
        <div class="alert alert-error mt-2" data-update-error role="alert" hidden><?= icon('alert-circle') ?><div></div></div>
      </div>
    <?php endif ?>
  </div>
<?php elseif ($enabled && !$cache['error']): ?>
  <div class="card"><p class="mb-0">You have the latest version. New releases are checked once a day by the cron job, and when you open this page.</p></div>
<?php endif ?>

<?php if ($undo): ?>
  <div class="card mt-3"><div class="card-head"><h2>Undo the last update</h2></div>
    <p class="small text-2">Puts version <?= e($undo['from']) ?> back in place of <?= e($undo['to']) ?>.<?php if (!empty($undo['migrations'])): ?> <b>That update changed the database</b>, so the data is restored from the backup made just before it: anything users changed since <?= e(gmdate('j M Y, H:i', (int) $undo['finished_at'])) ?> UTC is lost.<?php endif ?></p>
    <form method="post" action="<?= url('admin/updates/undo') ?>" data-confirm="Go back to version <?= e($undo['from']) ?>?<?= !empty($undo['migrations']) ? ' Changes made since the update will be lost.' : '' ?>"><?= csrf_field() ?><button class="btn btn-secondary btn-sm" type="submit">Undo update</button></form>
  </div>
<?php endif ?>
