<?php
$p = $dna['profile'];
$initials = implode('', array_map(fn ($x) => mb_strtoupper(mb_substr($x, 0, 1)), array_slice(preg_split('/\s+/', trim($p['full_name'] ?: '?')) ?: [], 0, 2)));
$visBadge = fn ($r) => ($r['visibility'] ?? 'default') === 'default' ? '' : '<span class="badge">' . e(ucfirst($r['visibility'])) . '</span>';
$moveForms = function (string $type, array $r) {
    $out = '';
    foreach (['up' => 'chevron-up', 'down' => 'chevron-down'] as $dir => $ic) {
        $out .= '<form class="inline-form" method="post" action="' . url("profile/$type/{$r['id']}/move") . '">' . csrf_field() . '<input type="hidden" name="direction" value="' . $dir . '"><button class="btn btn-ghost btn-sm btn-icon" type="submit" aria-label="Move ' . $dir . '">' . icon($ic, 16) . '</button></form>';
    }
    return $out;
};
?>
<div class="card mb-3">
    <div class="row between wrap">
        <div class="profile-head">
            <span class="avatar"><?= e($initials) ?></span>
            <div><h1><?= e($p['full_name'] ?: 'My Career Profile') ?></h1><p class="muted mb-0"><?= e($p['headline'] ?: 'Your career profile — the single source of truth') ?></p>
                <div class="row wrap small muted mt-1"><?php foreach ([['mail', $p['email']], ['phone', $p['phone']], ['map-pin', $p['location']], ['link', $p['linkedin_url'] ? \App\Services\ResumeRenderer::displayUrl($p['linkedin_url']) : '']] as [$ic, $v]): if ($v): ?><span class="row" style="gap:5px"><?= icon($ic, 14) ?><?= e($v) ?></span><?php endif; endforeach ?></div>
            </div>
        </div>
        <div class="row" style="gap:14px"><?= \App\Core\View::partial('ring', ['value' => $completeness['score'], 'size' => 76, 'stroke' => 8, 'class' => 'sm', 'label' => 'Profile completeness']) ?><div><strong>Profile</strong><br><span class="small muted">Complete</span></div></div>
    </div>
</div>

<?php if ($completeness['score'] >= 80): ?>
<div class="alert alert-success"><?= icon('check-circle') ?><div>Your profile is ready to use. Resume versions keep their own copy — update this profile any time.</div></div>
<?php elseif ($completeness['score'] < 25): ?>
<div class="alert alert-info"><?= icon('info') ?><div>Fastest start: <a href="<?= url('import') ?>"><strong>import an existing resume</strong></a> and confirm what we extract — or add entries below.</div></div>
<?php endif ?>

<div class="grid grid-main">
<div class="stack">
    <div class="card" id="basics">
        <div class="card-head"><h2>Personal details &amp; summary</h2><?php if (!$editBasics): ?><a class="btn btn-secondary btn-sm" href="<?= url('profile', ['edit' => 'basics']) ?>#basics"><?= icon('edit', 14) ?> Edit</a><?php endif ?></div>
        <?php if ($editBasics || errors()): ?>
            <form method="post" action="<?= url('profile/basics') ?>" novalidate>
                <?= csrf_field() ?>
                <div class="form-grid">
                    <div class="col-6"><?= field('full_name', 'Full name', ['value' => $p['full_name'], 'required' => true]) ?></div>
                    <div class="col-6"><?= field('headline', 'Professional headline', ['value' => $p['headline'], 'placeholder' => 'e.g. Senior AI Engineer']) ?></div>
                    <div class="col-12"><?= field('summary', 'Professional summary', ['type' => 'textarea', 'rows' => 5, 'value' => $p['summary'], 'help' => '2–4 sentences: your focus, years of experience, strengths and the value you bring. Only claims you can back up.', 'attrs' => 'data-counter="600"']) ?></div>
                    <div class="col-6"><?= field('email', 'Email', ['type' => 'email', 'value' => $p['email']]) ?></div>
                    <div class="col-6"><?= field('phone', 'Phone', ['value' => $p['phone']]) ?></div>
                    <div class="col-6"><?= field('location', 'Location', ['value' => $p['location'], 'help' => 'City and country is usually enough — a full address is rarely needed.']) ?></div>
                    <div class="col-6"><?= field('website', 'Website / portfolio', ['type' => 'url', 'value' => $p['website'], 'placeholder' => 'https://']) ?></div>
                    <div class="col-6"><?= field('linkedin_url', 'LinkedIn', ['type' => 'url', 'value' => $p['linkedin_url'], 'placeholder' => 'https://www.linkedin.com/in/…']) ?></div>
                    <div class="col-6"><?= field('github_url', 'GitHub', ['type' => 'url', 'value' => $p['github_url'], 'placeholder' => 'https://github.com/…']) ?></div>
                </div>
                <p class="small muted"><?= icon('shield', 14) ?> We don't ask for date of birth, photo, nationality or marital status. Add market-specific details per resume only when an employer asks.</p>
                <div class="form-actions"><button class="btn btn-primary" type="submit">Save details</button><a class="btn btn-ghost" href="<?= url('profile') ?>">Cancel</a></div>
            </form>
        <?php else: ?>
            <h3 class="mb-2" style="font-size:.95rem">Professional Summary</h3>
            <p class="text-2 mb-0"><?= $p['summary'] ? nl2br(e($p['summary'])) : '<span class="muted">No summary yet. A short summary helps readers understand your focus quickly.</span>' ?></p>
        <?php endif ?>
    </div>

    <?php foreach ($sections as $type => $def): $rows = $dna[$type]; ?>
    <div class="card section-card" id="<?= e($type) ?>">
        <div class="card-head"><h2 class="row" style="gap:8px"><?= icon($def['icon'], 18) ?> <?= e($def['label']) ?> <span class="badge"><?= count($rows) ?></span></h2><a class="link" href="<?= url("profile/$type/new") ?>"><?= icon('plus', 14) ?> Add <?= e($def['singular']) ?></a></div>
        <?php if (!$rows): ?>
            <p class="muted small mb-0">Nothing here yet.</p>
        <?php elseif (in_array($type, ['skills', 'languages'], true)): ?>
            <div class="chips">
                <?php foreach ($rows as $r): $name = (string) $def['title']($r); ?>
                    <span class="chip chip-edit <?= ($r['visibility'] ?? 'default') !== 'default' ? 'neutral' : '' ?>">
                        <a href="<?= url("profile/$type/{$r['id']}/edit") ?>" title="Edit <?= e($name) ?>"><?= e($name) ?><?php if ($def['subtitle']($r)): ?><span class="muted"> · <?= e($def['subtitle']($r)) ?></span><?php endif ?></a>
                        <?php if ($type === 'skills' && !empty($r['evidence'])): ?><span title="Shown in <?= count($r['evidence']) ?> role, project or certification entries" style="color:var(--success)"><?= icon('check-circle', 13) ?></span><?php endif ?>
                        <form method="post" action="<?= url("profile/$type/{$r['id']}/delete") ?>"><?= csrf_field() ?><button type="submit" class="chip-x" aria-label="Remove <?= e($name) ?>" title="Remove"><?= icon('x', 12) ?></button></form>
                    </span>
                <?php endforeach ?>
            </div>
            <?php if (count($rows) > 1): ?>
                <details class="mt-2"><summary class="small link">Remove several <?= e(mb_strtolower($def['label'])) ?></summary>
                    <form method="post" action="<?= url("profile/$type/delete-selected") ?>" data-confirm="Remove the selected <?= e(mb_strtolower($def['label'])) ?> from your profile? Saved resume versions keep their own copy.">
                        <?= csrf_field() ?>
                        <div class="pick-grid mt-1">
                            <?php foreach ($rows as $r): ?><label class="check small"><input type="checkbox" name="ids[]" value="<?= (int) $r['id'] ?>"> <span><?= e($def['title']($r)) ?></span></label><?php endforeach ?>
                        </div>
                        <button class="btn btn-danger btn-sm mt-1" type="submit"><?= icon('trash', 14) ?> Remove selected</button>
                    </form>
                </details>
            <?php endif ?>
            <?php if ($type === 'skills'): ?><p class="small muted mt-2 mb-0"><span style="color:var(--success)"><?= icon('check-circle', 13) ?></span> = also shown in a role, project or certification. Every listed skill counts as a match in Job Match. Click a skill to edit it, or <?= icon('x', 11) ?> to remove it.</p><?php endif ?>
        <?php else: foreach ($rows as $r):
            $dates = $type === 'experience' ? fmt_date_range($r['start_date'], $r['end_date'], (bool) $r['is_current']) : fmt_date_range($r['start_date'] ?? $r['issued_date'] ?? $r['award_date'] ?? $r['pub_date'] ?? null, $r['end_date'] ?? null);
            ?>
            <div class="entry">
                <span class="logo" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $def['subtitle']($r) ?: $def['title']($r), 0, 1))) ?></span>
                <div class="body">
                    <div class="row wrap" style="gap:8px"><h3><?= e($def['title']($r)) ?></h3><?php if ($type === 'experience' && $r['is_current']): ?><span class="badge badge-success">Current</span><?php endif ?><?= $visBadge($r) ?></div>
                    <div class="org"><?= e(implode(' · ', array_filter([$def['subtitle']($r), $r['location'] ?? '']))) ?></div>
                    <?php if ($dates): ?><div class="dates"><?= e($dates) ?></div><?php endif ?>
                    <?php if ($type === 'experience'): ?>
                        <?php if ($r['bullets']): ?><ul><?php foreach ($r['bullets'] as $b): ?><li><?= e($b['bullet_text']) ?></li><?php endforeach ?></ul>
                        <?php else: ?><p class="small muted mt-1 mb-0">No achievements yet — <a href="<?= url("profile/experience/{$r['id']}/builder") ?>">use the achievement builder</a>.</p><?php endif ?>
                        <?php if ($r['technologies']): ?><div class="chips mt-1"><?php foreach ($r['technologies'] as $t): ?><span class="chip neutral"><?= e($t) ?></span><?php endforeach ?></div><?php endif ?>
                    <?php elseif (!empty($r['description']) || !empty($r['details'])): ?>
                        <p class="small text-2 mt-1 mb-0"><?= nl2br(e(str_limit((string) ($r['description'] ?? $r['details']), 260))) ?></p>
                    <?php endif ?>
                </div>
                <div class="tools">
                    <?= $moveForms($type, $r) ?>
                    <details class="menu"><summary class="btn btn-ghost btn-sm btn-icon" aria-label="More actions"><?= icon('more', 16) ?></summary>
                        <div class="dropdown">
                            <a href="<?= url("profile/$type/{$r['id']}/edit") ?>"><?= icon('edit', 15) ?> Edit</a>
                            <?php if ($type === 'experience'): ?><a href="<?= url("profile/experience/{$r['id']}/builder") ?>"><?= icon('wand', 15) ?> Achievement builder</a><?php endif ?>
                            <div class="sep"></div>
                            <form method="post" action="<?= url("profile/$type/{$r['id']}/delete") ?>" data-confirm="Remove this <?= e($def['singular']) ?> from your profile? Saved resume versions keep their own copy."><?= csrf_field() ?><button type="submit" style="color:var(--danger)"><?= icon('trash', 15) ?> Delete</button></form>
                        </div>
                    </details>
                </div>
            </div>
        <?php endforeach; endif ?>
    </div>
    <?php endforeach ?>
</div>

<aside class="stack anchor-nav">
    <div class="card">
        <h3 class="mb-2">Completeness — <?= (int) $completeness['score'] ?>%</h3>
        <ul class="checklist">
            <?php foreach ($completeness['checks'] as $c): ?>
                <li><span class="<?= $c['done'] ? 'done' : 'todo' ?>"><?= icon($c['done'] ? 'check-circle' : 'circle', 16) ?></span><span class="<?= $c['done'] ? 'text-2' : '' ?>"><?= e($c['label']) ?> <span class="muted">(<?= $c['weight'] ?>)</span></span></li>
            <?php endforeach ?>
        </ul>
    </div>
    <div class="card">
        <h3 class="mb-2">Jump to</h3>
        <a href="#basics">Details &amp; summary</a>
        <?php foreach ($sections as $type => $def): ?><a href="#<?= e($type) ?>"><span><?= e($def['label']) ?></span><span class="muted"><?= count($dna[$type]) ?></span></a><?php endforeach ?>
    </div>
    <div class="card">
        <h3 class="mb-2">Import &amp; export</h3>
        <a class="btn btn-soft btn-block btn-sm mb-2" href="<?= url('import') ?>"><?= icon('upload', 15) ?> Import a resume file</a>
        <a class="btn btn-secondary btn-block btn-sm mb-2" href="<?= url('profile/export') ?>"><?= icon('download', 15) ?> Export profile (JSON)</a>
        <form method="post" action="<?= url('profile/import-json') ?>" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <label class="label small" for="jsonfile">Restore from a JSON export</label>
            <input id="jsonfile" class="input" type="file" name="file" accept="application/json,.json" style="padding:6px;height:auto">
            <?php if (errors('file')): ?><div class="error small"><?= e(errors('file')) ?></div><?php endif ?>
            <button class="btn btn-ghost btn-sm mt-1" type="submit">Import JSON (adds entries)</button>
        </form>
        <?php if ($resumeCount): ?><p class="small muted mt-2 mb-0"><?= icon('info', 14) ?> Changes here don't alter your <?= $resumeCount ?> saved resume<?= $resumeCount > 1 ? 's' : '' ?>. Use “Refresh from profile” in the editor to pull them in.</p><?php endif ?>
    </div>
</aside>
</div>
