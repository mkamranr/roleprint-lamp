<div class="crumbs"><a href="<?= url('resumes') ?>">My Resumes</a><?= icon('chevron-right', 14) ?><a href="<?= url("resumes/{$resume['id']}/edit") ?>"><?= e($resume['title']) ?></a></div>
<div class="page-head"><div><h1>Version history</h1><p class="lead">Snapshots are immutable. Restoring an old version creates a new one — nothing is lost.</p></div>
<div class="actions"><a class="btn btn-secondary" href="<?= url("resumes/{$resume['id']}/compare") ?>"><?= icon('compare', 16) ?> Compare</a><a class="btn btn-primary" href="<?= url("resumes/{$resume['id']}/edit") ?>">Back to editor</a></div></div>
<div class="grid grid-main">
<div class="card">
    <ol class="timeline">
        <li><strong>Current draft</strong> <span class="badge badge-info">Live</span><div class="small muted">Last edited <?= e(time_ago($resume['updated_at'])) ?> · autosaved</div>
            <form class="row mt-1" method="post" action="<?= url("resumes/{$resume['id']}/snapshot") ?>"><?= csrf_field() ?><input class="input" name="summary" placeholder="Describe this version (optional)" style="max-width:320px;height:34px"><button class="btn btn-soft btn-sm" type="submit">Save as version</button></form></li>
        <?php foreach ($versions as $v): ?>
            <li>
                <div class="row wrap"><strong>Version <?= (int) $v['version_number'] ?></strong><span class="badge"><?= e(\App\Services\ResumeRepository::SOURCE_LABELS[$v['source_type']] ?? $v['source_type']) ?></span><span class="small muted"><?= e(gmdate('M j, Y H:i', strtotime($v['created_at'] . ' UTC'))) ?> UTC</span></div>
                <div class="small text-2 mt-1"><?= e($v['change_summary']) ?> · <?= e(ucfirst($v['template_slug'])) ?> template</div>
                <div class="row mt-1">
                    <a class="btn btn-ghost btn-sm" href="<?= url("versions/{$v['id']}") ?>" target="_blank" rel="noopener"><?= icon('eye', 14) ?> View</a>
                    <a class="btn btn-ghost btn-sm" href="<?= url("resumes/{$resume['id']}/compare", ['a' => $v['id'], 'b' => 'draft']) ?>"><?= icon('compare', 14) ?> Compare with draft</a>
                    <form method="post" action="<?= url("versions/{$v['id']}/revert") ?>" data-confirm="Restore version <?= (int) $v['version_number'] ?>? Your current draft is kept in history."><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit"><?= icon('undo', 14) ?> Restore</button></form>
                </div>
            </li>
        <?php endforeach ?>
    </ol>
</div>
<aside class="card tinted"><h2 class="h-card">Lineage</h2><p class="small text-2 mt-1">Each version records where it came from — your master profile, an import, a job description, a country adaptation, a duplicate or manual edits. Application packs link to the exact version you sent, so you can always reproduce it.</p></aside>
</div>
