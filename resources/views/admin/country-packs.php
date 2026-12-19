<div class="page-head"><div><h1>Country packs</h1><p class="lead">Packs are JSON files in <code>resources/country-packs/</code>. Edit, review and set <code>status</code> to <code>reviewed</code> with a <code>reviewed_at</code> date before launch.</p></div></div>
<?php $current = 'admin/country-packs'; include __DIR__ . '/_nav.php'; ?>
<div class="card flush"><div class="table-wrap"><table class="table">
<thead><tr><th>Country</th><th>Version</th><th>Status</th><th>Reviewed</th><th>Rules</th><th>Label</th><th>Paper</th><th>Spelling</th></tr></thead>
<tbody><?php foreach ($packs as $code => $p): ?><tr>
<td><a href="<?= url('countries/' . $code) ?>"><?= \App\Services\CountryPacks::flag($code) ?> <?= e($p['name']) ?></a></td><td><?= e($p['pack_version']) ?></td>
<td><span class="badge <?= $p['status'] === 'reviewed' ? 'badge-success' : 'badge-warning' ?>"><?= e($p['status']) ?></span></td><td><?= e($p['reviewed_at'] ?? '—') ?></td>
<td><?= count($p['rules']) ?></td><td><?= e($p['document_label']) ?></td><td><?= e($p['page_size']) ?></td><td><?= e($p['spelling']) ?></td></tr><?php endforeach ?></tbody>
</table></div></div>
