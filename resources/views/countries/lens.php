<div class="crumbs"><a href="<?= url('resumes') ?>">My Resumes</a><?= icon('chevron-right', 14) ?><a href="<?= url("resumes/{$resume['id']}/edit") ?>"><?= e($resume['title']) ?></a><?= icon('chevron-right', 14) ?><span>Country Lens</span></div>
<div class="page-head"><div><h1>Adapt for a country</h1><p class="lead">We'll show each proposed change and why. Only the changes you tick are applied, and a snapshot is saved first.</p></div></div>
<form class="card row wrap" method="get" action="<?= url("resumes/{$resume['id']}/country") ?>">
    <label class="label mb-0" for="country">Target market</label>
    <select class="select" id="country" name="country" style="max-width:280px"><option value="">Choose…</option><?php foreach ($packs as $c => $n): ?><option value="<?= e($c) ?>" <?= $pack && $pack['code'] === $c ? 'selected' : '' ?>><?= \App\Services\CountryPacks::flag($c) ?> <?= e($n) ?></option><?php endforeach ?></select>
    <button class="btn btn-secondary" type="submit">Review</button>
</form>
<?php if ($pack): ?>
<?php if ($pack['status'] !== 'reviewed'): ?><div class="alert alert-warning"><?= icon('alert') ?><div>The <?= e($pack['name']) ?> guide is a draft and has not yet been reviewed against current local sources. <a href="<?= url('countries/' . $pack['code']) ?>">Read the full guide</a>.</div></div><?php endif ?>
<div class="grid grid-main">
<form class="card" method="post" action="<?= url("resumes/{$resume['id']}/country") ?>">
    <?= csrf_field() ?><input type="hidden" name="country" value="<?= e($pack['code']) ?>">
    <div class="card-head"><h2>Proposed changes for <?= e($pack['name']) ?></h2></div>
<?php if ($aiAvailable): ?>
    <div class="ai-panel mb-2" data-ai-panel="<?= e(json_encode(['title' => 'AI suggestions for ' . $pack['name'], 'applyLabel' => 'apply the changes', 'request' => ['action' => 'country', 'resume_id' => (int) $resume['id']], 'urls' => ['preview' => url('ai/preview'), 'run' => url('ai/run')], 'countryField' => 'country'])) ?>">
        <div class="row between wrap"><span class="small"><strong>✨ AI suggestions</strong> (optional). You see exactly what is sent first.</span><button type="button" class="btn btn-soft btn-sm" data-ai-panel-open>Suggest wording for this market</button></div>
        <label class="check mt-1"><input type="checkbox" data-ai-redact> <span class="small">Replace employer names with placeholders</span></label>
        <div class="ai-chosen mt-1" data-ai-chosen hidden></div>
    </div>
    <?php else: include __DIR__ . '/../partials/ai-unavailable.php'; endif ?>
    <?php if (!$review['changes']): ?><p class="text-2">This resume already follows the main <?= e($pack['name']) ?> conventions we check. Applying will set the target market.</p><?php endif ?>
    <?php foreach ($review['changes'] as $ch): ?>
        <label class="suggestion check" style="display:flex;align-items:flex-start;gap:12px">
            <input type="checkbox" name="accept[]" value="<?= e($ch['key']) ?>" checked>
            <span><strong><?= e($ch['title']) ?></strong><?= isset($ch['count']) ? ' <span class="badge">' . (int) $ch['count'] . ' words</span>' : '' ?><br><span class="small"><?= e($ch['detail']) ?></span><br><span class="why small muted"><?= e($ch['why']) ?></span></span>
        </label>
    <?php endforeach ?>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('check', 16) ?> Apply selected</button><a class="btn btn-ghost" href="<?= url("resumes/{$resume['id']}/edit") ?>">Cancel</a></div>
</form>
<aside class="stack">
    <div class="card"><h3>Things to check yourself</h3>
        <?php if (!$review['warnings']): ?><p class="small muted">No personal-detail concerns found.</p><?php endif ?>
        <?php foreach ($review['warnings'] as $w): ?><div class="check-row"><span class="lvl lvl-<?= e($w['level']) ?>"><?= icon($w['level'] === 'warning' ? 'alert' : 'info', 15) ?></span><div class="detail small"><?= e($w['text']) ?></div></div><?php endforeach ?>
        <p class="small mt-2 mb-0"><strong>Typical length:</strong> <?= e(\App\Services\CountryPacks::lengthFor($pack, $stage)) ?></p>
    </div>
    <?php if ($review['optional_fields']): ?><div class="card"><h3>Optional details</h3><?php foreach ($review['optional_fields'] as $f): ?><p class="small mb-2"><strong><?= e($f['label']) ?>:</strong> <?= e($f['guidance']) ?></p><?php endforeach ?><p class="small muted mb-0">Add these in your Career Profile or the editor if relevant.</p></div><?php endif ?>
</aside>
</div>
<?php endif ?>
