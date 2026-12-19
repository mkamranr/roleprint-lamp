<div class="crumbs"><a href="<?= url('resumes') ?>">My Resumes</a><?= icon('chevron-right', 14) ?><a href="<?= url("resumes/{$resume['id']}/edit") ?>"><?= e($resume['title']) ?></a><?= icon('chevron-right', 14) ?><a href="<?= url("resumes/{$resume['id']}/versions") ?>">Versions</a></div>
<div class="page-head"><div><h1>Compare versions</h1><p class="lead">Additions, removals, reordering and rewritten text between two versions.</p></div></div>
<form class="card row wrap mb-3" method="get" action="<?= url("resumes/{$resume['id']}/compare") ?>">
    <label class="label mb-0" for="ca">From</label>
    <select class="select" id="ca" name="a" style="max-width:280px"><?php foreach ($versions as $v): ?><option value="<?= (int) $v['id'] ?>" <?= $a && (int) $a['id'] === (int) $v['id'] ? 'selected' : '' ?>>Version <?= (int) $v['version_number'] ?> — <?= e(str_limit((string) $v['change_summary'], 40)) ?></option><?php endforeach ?></select>
    <label class="label mb-0" for="cb">To</label>
    <select class="select" id="cb" name="b" style="max-width:280px"><option value="draft">Current draft</option><?php foreach ($versions as $v): ?><option value="<?= (int) $v['id'] ?>" <?= $b && (int) $b['id'] === (int) $v['id'] ? 'selected' : '' ?>>Version <?= (int) $v['version_number'] ?></option><?php endforeach ?></select>
    <button class="btn btn-primary" type="submit">Compare</button>
</form>
<div class="card">
    <?php if (!$a): ?><p class="muted mb-0">No saved versions yet.</p>
    <?php elseif (!$changes): ?><div class="empty"><div class="tile-icon green"><?= icon('check', 22) ?></div><h3>No differences</h3><p class="small">These two versions have the same content.</p></div>
    <?php else: ?>
        <p class="small muted"><?= count($changes) ?> change<?= count($changes) > 1 ? 's' : '' ?> from version <?= (int) $a['version_number'] ?> to <?= $b ? 'version ' . (int) $b['version_number'] : 'the current draft' ?>.</p>
        <?php foreach ($changes as $c): ?>
            <div class="diff-item"><span class="diff-tag diff-<?= e($c['kind']) ?>"><?= e($c['kind']) ?></span><div><?= e($c['text']) ?>
                <?php if (!empty($c['before']) || !empty($c['after'])): ?><div class="grid grid-2 mt-1 small"><div class="text-2" style="background:var(--danger-soft);padding:8px;border-radius:8px"><?= e($c['before']) ?></div><div class="text-2" style="background:var(--success-soft);padding:8px;border-radius:8px"><?= e($c['after']) ?></div></div><?php endif ?>
            </div></div>
        <?php endforeach ?>
    <?php endif ?>
</div>
