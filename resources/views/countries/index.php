<div class="page-head"><div><h1>Country Lens</h1><p class="lead">Resume conventions differ between markets. Each guide explains <em>why</em> — and you choose what to apply to a resume.</p></div></div>
<h2 class="sr-only">Countries</h2>
<div class="alert alert-info"><?= icon('info') ?><div>These guides are general conventions, not legal advice. Employer instructions always take precedence. Guides marked <strong>draft</strong> have not yet been reviewed against current local sources.</div></div>
<div class="grid grid-3">
<?php foreach ($packs as $code => $p): ?>
    <a class="card" href="<?= url('countries/' . $code) ?>" style="color:inherit;display:block">
        <div class="row between"><span style="font-size:1.8rem" aria-hidden="true"><?= \App\Services\CountryPacks::flag($code) ?></span><?php if ($p['status'] !== 'reviewed'): ?><span class="badge badge-warning">Draft</span><?php else: ?><span class="badge badge-success">Reviewed</span><?php endif ?></div>
        <h3 class="mt-2 mb-0"><?= e($p['name']) ?></h3>
        <p class="small muted mb-0">Calls it a <strong><?= e($p['document_label']) ?></strong> · <?= e($p['page_size']) ?> · <?= e($p['spelling']) ?> · Photo <?= e($p['photo']['policy']) ?></p>
    </a>
<?php endforeach ?>
</div>
