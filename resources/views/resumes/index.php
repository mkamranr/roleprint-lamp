<div class="page-head">
    <div><h1>My Resumes</h1><p class="lead">Every version is generated from your Career Profile and keeps its own wording, order and history.</p></div>
    <div class="actions"><a class="btn btn-secondary" href="<?= url('job-match') ?>"><?= icon('target', 16) ?> Tailor to a job</a><a class="btn btn-primary" href="#new" data-open="new-resume"><?= icon('plus', 16) ?> New resume</a></div>
</div>
<div class="filters"><a href="<?= url('resumes') ?>" class="<?= $status === 'active' ? 'active' : '' ?>">Active</a><a href="<?= url('resumes', ['status' => 'archived']) ?>" class="<?= $status === 'archived' ? 'active' : '' ?>">Archived</a></div>

<div class="card mb-3" id="new" <?= $resumes && !$preselectTemplate ? 'hidden' : '' ?> data-panel="new-resume">
    <div class="card-head"><h2>Create a resume from your Career Profile</h2></div>
    <?php if ($profileEmpty): ?><div class="alert alert-warning"><?= icon('alert') ?><div>Your profile is nearly empty. <a href="<?= url('import') ?>">Import a resume</a> or <a href="<?= url('profile') ?>">add your experience</a> first for a useful result.</div></div><?php endif ?>
    <form method="post" action="<?= url('resumes') ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="col-4"><?= field('title', 'Resume name', ['required' => true, 'value' => 'General resume', 'help' => 'Only you see this name.']) ?></div>
            <div class="col-4"><?= field('target_role', 'Target role (optional)', ['placeholder' => 'Used as your headline']) ?></div>
            <div class="col-4"><?= field('country', 'Country / market', ['type' => 'select', 'options' => ['' => 'No specific market'] + array_map(fn ($n) => $n, $countries), 'value' => $defaultCountry]) ?></div>
        </div>
        <fieldset class="field"><legend class="label">Template</legend>
            <div class="option-cards">
                <?php foreach ($templates as $slug => $t): ?>
                    <label class="option-card"><input type="radio" name="template" value="<?= e($slug) ?>" <?= ($preselectTemplate ?: 'meridian') === $slug ? 'checked' : '' ?>><span><strong><?= e($t['name']) ?></strong><br><small class="muted"><?= $t['ats_level'] === 'strong' ? 'ATS-oriented' : ucfirst($t['ats_level']) . ' ATS profile' ?></small></span></label>
                <?php endforeach ?>
            </div>
        </fieldset>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Create resume</button><a class="link small" href="<?= url('templates') ?>">Compare templates</a></div>
    </form>
</div>

<?php if (!$resumes): ?>
    <div class="card empty"><div class="tile-icon"><?= icon('file', 24) ?></div><h2 class="h-card"><?= $status === 'archived' ? 'No archived resumes' : 'No resumes yet' ?></h2><p class="small">Create one above, import an old resume, or tailor one to a job description.</p></div>
<?php else: ?>
<h2 class="sr-only">Your resumes</h2>
<div class="resume-grid">
    <?php foreach ($resumes as $r): $tpl = $templates[$r['template_slug']] ?? null; ?>
    <article class="resume-card">
        <a class="resume-thumb" href="<?= url("resumes/{$r['id']}/edit") ?>" aria-label="Open <?= e($r['title']) ?>"><iframe src="<?= url("resumes/{$r['id']}/preview") ?>" loading="lazy" tabindex="-1" title="Preview of <?= e($r['title']) ?>"></iframe></a>
        <div class="body">
            <h3><a href="<?= url("resumes/{$r['id']}/edit") ?>" style="color:inherit"><?= e($r['title']) ?></a></h3>
            <p class="small muted mb-1"><?= e($r['target_role'] ?: 'No target role') ?><?= $r['target_country_code'] ? ' · ' . \App\Services\CountryPacks::flag($r['target_country_code']) . ' ' . e($r['target_country_code']) : '' ?></p>
            <div class="chips"><span class="badge"><?= e($tpl['name'] ?? $r['template_slug']) ?></span><span class="badge badge-info"><?= e(ucfirst($r['source_type'])) ?></span></div>
        </div>
        <div class="foot">
            <span class="small muted">Edited <?= e(time_ago($r['updated_at'])) ?></span><span class="spacer"></span>
            <a class="btn btn-ghost btn-sm btn-icon" href="<?= url("resumes/{$r['id']}/export/pdf") ?>" aria-label="Download PDF" title="Download PDF"><?= icon('download', 16) ?></a>
            <details class="menu"><summary class="btn btn-ghost btn-sm btn-icon" aria-label="More actions"><?= icon('more', 16) ?></summary>
                <div class="dropdown">
                    <a href="<?= url("resumes/{$r['id']}/edit") ?>"><?= icon('edit', 15) ?> Edit</a>
                    <a href="<?= url("resumes/{$r['id']}/quality") ?>"><?= icon('flask', 15) ?> Quality Lab</a>
                    <a href="<?= url("resumes/{$r['id']}/versions") ?>"><?= icon('history', 15) ?> Version history</a>
                    <form method="post" action="<?= url("resumes/{$r['id']}/duplicate") ?>"><?= csrf_field() ?><button type="submit"><?= icon('copy', 15) ?> Duplicate</button></form>
                    <form method="post" action="<?= url("resumes/{$r['id']}/archive") ?>"><?= csrf_field() ?><button type="submit"><?= icon('archive', 15) ?> <?= $r['status'] === 'archived' ? 'Restore' : 'Archive' ?></button></form>
                    <div class="sep"></div>
                    <form method="post" action="<?= url("resumes/{$r['id']}/delete") ?>" data-confirm="Permanently delete “<?= e($r['title']) ?>” and all of its versions?"><?= csrf_field() ?><button type="submit" style="color:var(--danger)"><?= icon('trash', 15) ?> Delete permanently</button></form>
                </div>
            </details>
        </div>
    </article>
    <?php endforeach ?>
</div>
<?php endif ?>
