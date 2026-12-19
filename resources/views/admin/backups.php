<div class="page-head"><div><h1>Backups</h1><p class="lead">Copies of the database and uploaded files. Keep recent copies somewhere other than this server.</p></div>
<div class="actions"><form method="post" action="<?= url('admin/backups') ?>"><?= csrf_field() ?><button class="btn btn-primary" type="submit"><?= icon('download', 15) ?> Create backup now</button></form></div></div>
<?php $current = 'admin/backups'; include __DIR__ . '/_nav.php'; ?>

<div class="grid grid-3">
  <div class="card"><div class="card-head"><h2>Automatic backups</h2></div>
    <?php if ($daily): ?><p>A backup is made once a day by the cron job, and the newest <?= (int) $keep ?> are kept.</p>
    <p class="muted"><?= $lastAuto ? 'Last automatic backup: ' . e(gmdate('j M Y, H:i', $lastAuto)) . ' UTC.' : 'No automatic backup yet. Check that the daily cron job is set up (see Diagnostics).' ?></p>
    <?php else: ?><p>Off (<code>BACKUP_DAILY=false</code>). Make backups by hand with the button above.</p><?php endif ?>
  </div>
  <div class="card"><div class="card-head"><h2>Encryption</h2></div>
    <?php if ($encrypted): ?><p><span class="badge badge-success">On</span> Backup files are AES-256 encrypted with <code>BACKUP_PASSWORD</code>. Store that password safely: without it a backup cannot be restored.</p>
    <?php else: ?><p><span class="badge badge-warning">Off</span> Backups contain every user's personal data. Set <code>BACKUP_PASSWORD</code> in <code>.env</code> to encrypt them, especially before storing copies off the server.</p><?php endif ?>
  </div>
  <div class="card"><div class="card-head"><h2>What is included</h2></div>
    <p>All accounts, profiles, resumes and versions, job matches, applications, settings, AI settings (keys stay encrypted with <code>APP_KEY</code>) and uploaded files. A backup restores on MySQL or SQLite and into newer versions of Roleprint.</p>
  </div>
</div>

<div class="card flush mt-3"><div class="table-wrap"><table class="table">
<caption class="sr-only">Stored backups</caption>
<thead><tr><th>Backup</th><th>Type</th><th>Created (UTC)</th><th>Size</th><th><span class="sr-only">Actions</span></th></tr></thead>
<tbody>
<?php if (!$backups): ?><tr><td colspan="5" class="muted">No backups yet.</td></tr><?php endif ?>
<?php foreach ($backups as $b): ?><tr>
  <td><code><?= e($b['name']) ?></code></td>
  <td><span class="badge <?= $b['kind'] === 'Manual' ? 'badge-info' : '' ?>"><?= e($b['kind']) ?></span></td>
  <td><?= e(gmdate('j M Y, H:i', $b['created'])) ?></td>
  <td><?= e($b['size'] >= 1048576 ? round($b['size'] / 1048576, 1) . ' MB' : max(1, (int) round($b['size'] / 1024)) . ' KB') ?></td>
  <td class="row" style="justify-content:flex-end;gap:6px">
    <a class="btn btn-secondary btn-sm" href="<?= url('admin/backups/' . basename($b['name'], '.zip') . '/download') ?>">Download</a>
    <form method="post" action="<?= url('admin/backups/' . basename($b['name'], '.zip') . '/delete') ?>" data-confirm="Delete this backup permanently?"><?= csrf_field() ?><button class="btn btn-danger-ghost btn-sm" type="submit">Delete</button></form>
  </td>
</tr><?php endforeach ?>
</tbody></table></div></div>

<div class="card mt-3">
  <div class="card-head"><h2>Restore</h2></div>
  <div class="alert alert-warning"><?= icon('alert') ?><div><b>Restoring replaces all current data</b>: every account, resume and upload is replaced with the backup's contents. A backup of the current data is made automatically first. Everyone, including you, will need to sign in again.</div></div>
  <form method="post" action="<?= url('admin/backups/restore') ?>" enctype="multipart/form-data" class="stack" data-confirm="Replace ALL current data with this backup?"><?= csrf_field() ?>
    <div class="field"><label for="backup">Restore a stored backup</label>
      <select class="select" id="backup" name="backup" style="max-width:420px"><option value="">— Upload a file instead —</option><?php foreach ($backups as $b): ?><option value="<?= e($b['name']) ?>"<?= old('backup') === $b['name'] ? ' selected' : '' ?>><?= e($b['name']) ?></option><?php endforeach ?></select>
    </div>
    <div class="field"><label for="backup_file">…or upload a backup zip</label><input class="input" style="height:auto;padding:8px;max-width:420px" id="backup_file" name="backup_file" type="file" accept=".zip,application/zip">
      <p class="help">The host's upload limit is <?= e((string) $maxUpload) ?>. For larger backups, upload the zip to <code>storage/backups/</code> with File Manager; it then appears in the list above.</p><?= field_error('backup_file') ?></div>
    <div class="field"><label for="confirm">Type <b>RESTORE</b> to confirm</label><input class="input" style="max-width:220px" id="confirm" name="confirm" autocomplete="off" required><?= field_error('confirm') ?></div>
    <div><button class="btn btn-danger" type="submit">Restore backup</button></div>
  </form>
</div>
