<?php $sevBadge = fn ($s) => $s === 'warning' ? 'badge-warning' : ($s === 'error' ? 'badge-danger' : 'badge-info'); ?>
<div class="crumbs"><a href="<?= url('countries') ?>">Country Lens</a><?= icon('chevron-right', 14) ?><span><?= e($pack['name']) ?></span></div>
<div class="page-head"><div><h1><span aria-hidden="true"><?= \App\Services\CountryPacks::flag($pack['code']) ?></span> <?= e($pack['name']) ?></h1><p class="lead"><?= e($pack['disclaimer']) ?></p></div>
<div class="actions"><a class="btn btn-primary" href="<?= url('resumes') ?>">Adapt a resume</a></div></div>
<?php if ($pack['status'] !== 'reviewed'): ?><div class="alert alert-warning"><?= icon('alert') ?><div><strong>Draft guide.</strong> <?= e($pack['source_note']) ?></div></div><?php endif ?>
<div class="grid grid-main">
<div class="stack">
    <div class="card"><div class="card-head"><h2>Conventions</h2></div>
        <dl>
            <div class="kv"><dt>Document name</dt><dd><?= e($pack['document_label']) ?></dd></div>
            <div class="kv"><dt>Typical length<?= $stage ? ' (for you)' : '' ?></dt><dd><?= e(\App\Services\CountryPacks::lengthFor($pack, $stage)) ?><?php if (!empty($pack['length_guidance']['note'])): ?><br><span class="small muted"><?= e($pack['length_guidance']['note']) ?></span><?php endif ?></dd></div>
            <div class="kv"><dt>Paper size</dt><dd><?= e($pack['page_size']) ?></dd></div>
            <div class="kv"><dt>Spelling</dt><dd><?= e($pack['spelling']) ?></dd></div>
            <div class="kv"><dt>Date style</dt><dd><?= e(date($pack['date_format'], mktime(0, 0, 0, 3, 1, 2024))) ?></dd></div>
            <div class="kv"><dt>Photo</dt><dd><span class="badge"><?= e(ucfirst($pack['photo']['policy'])) ?></span> <?= e($pack['photo']['explanation']) ?></dd></div>
            <div class="kv"><dt>Typical order</dt><dd><?= e(implode(' → ', array_map(fn ($t) => $pack['section_labels'][$t] ?? $t, $pack['section_order']))) ?></dd></div>
        </dl>
    </div>
    <div class="card"><div class="card-head"><h2>Guidance</h2></div>
        <?php foreach ($pack['rules'] as $r): ?><div class="check-row"><span class="badge <?= $sevBadge($r['severity']) ?>"><?= e($r['severity'] === 'warning' ? 'Important' : 'Tip') ?></span><div class="detail"><strong><?= e($r['title']) ?></strong><p class="small text-2 mb-0"><?= e($r['guidance']) ?></p></div></div><?php endforeach ?>
    </div>
</div>
<aside class="stack">
    <div class="card"><h3>Personal details</h3><p class="small text-2"><?= e($pack['personal_details']['explanation']) ?></p>
        <?php if ($pack['personal_details']['avoid']): ?><p class="small mb-1"><strong>Usually leave out:</strong></p><div class="chips"><?php foreach ($pack['personal_details']['avoid'] as $a): ?><span class="chip neutral"><?= e(ucfirst(str_replace('_', ' ', $a))) ?></span><?php endforeach ?></div><?php endif ?>
    </div>
    <?php if ($pack['optional_fields']): ?><div class="card"><h3>Optional details</h3>
        <?php foreach ($pack['optional_fields'] as $f): ?><p class="small mb-2"><strong><?= e($f['label']) ?></strong><br><span class="text-2"><?= e($f['guidance']) ?></span></p><?php endforeach ?>
    </div><?php endif ?>
    <?php if (!empty($pack['academic_cv']['note'])): ?><div class="card tinted"><h3>Academic CVs</h3><p class="small text-2 mb-0"><?= e($pack['academic_cv']['note']) ?></p></div><?php endif ?>
    <p class="small muted">Guide version <?= e($pack['pack_version']) ?><?= $pack['reviewed_at'] ? ' · reviewed ' . e($pack['reviewed_at']) : '' ?></p>
</aside>
</div>
