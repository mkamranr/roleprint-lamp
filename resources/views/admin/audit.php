<div class="page-head"><div><h1>Audit log</h1><p class="lead">Last 200 events. Metadata never contains resume content.</p></div></div>
<?php $current = 'admin/audit'; include __DIR__ . '/_nav.php'; ?>
<div class="card flush"><div class="table-wrap"><table class="table">
<thead><tr><th>When (UTC)</th><th>User</th><th>Action</th><th>Entity</th></tr></thead>
<tbody><?php foreach ($rows as $r): ?><tr><td class="nowrap"><?= e($r['created_at']) ?></td><td><?= e($r['email'] ?? ($r['user_id'] ? '#' . $r['user_id'] : '—')) ?></td><td><code><?= e($r['action']) ?></code></td><td><?= $r['entity_type'] ? e($r['entity_type'] . ' #' . $r['entity_id']) : '—' ?></td></tr><?php endforeach ?></tbody>
</table></div></div>
