<?php
$conf = fn (?string $c) => match ($c) { 'high' => '<span class="badge badge-success">High confidence</span>', 'medium' => '<span class="badge badge-warning">Check</span>', default => '<span class="badge badge-danger">Please confirm</span>' };
$c = $p['contact'];
$v = fn ($k) => $c[$k]['value'] ?? '';
$monthField = fn ($name, $value, $label) => '<div class="field"><label class="label">' . e($label) . '</label><input class="input" type="month" name="' . e($name) . '" value="' . e($value) . '" placeholder="YYYY-MM"></div>';
?>
<div class="crumbs"><a href="<?= url('import') ?>">Import</a><?= icon('chevron-right', 14) ?><span><?= e($upload['original_filename']) ?></span></div>
<div class="page-head"><div><h1>Review imported details</h1><p class="lead">Nothing is saved until you confirm. Untick anything that's wrong and correct uncertain fields — especially dates, employers and titles.</p></div></div>
<?php if ($upload['status'] === 'imported'): ?><div class="alert alert-info"><?= icon('info') ?><div>You've already imported this file. Confirming again will add the entries a second time.</div></div><?php endif ?>
<div class="alert alert-info"><?= icon('info') ?><div>Found sections: <?= $p['sections_found'] ? e(implode(', ', array_map('ucfirst', $p['sections_found']))) : 'none recognised — entries may need more checking' ?>. Read <?= number_format((int) ($p['_meta']['chars'] ?? 0)) ?> characters<?= !empty($p['_meta']['pages']) ? ' from ' . (int) $p['_meta']['pages'] . ' page(s)' : '' ?>.</div></div>

<form method="post" action="<?= url("import/{$upload['id']}/confirm") ?>">
<?= csrf_field() ?>
<div class="card">
    <div class="card-head"><h2>Contact &amp; summary</h2><span class="small muted">Only ticked fields overwrite your profile</span></div>
    <div class="table-wrap"><table class="table">
        <thead><tr><th style="width:40px">Use</th><th style="width:150px">Field</th><th>Extracted value (editable)</th><th style="width:150px">Confidence</th></tr></thead>
        <tbody>
        <?php foreach (['full_name' => 'Name', 'headline' => 'Headline', 'email' => 'Email', 'phone' => 'Phone', 'location' => 'Location', 'linkedin_url' => 'LinkedIn', 'github_url' => 'GitHub'] as $k => $label):
            $current = $profile[$k] ?? ''; ?>
            <tr>
                <td><input type="checkbox" name="use[<?= $k ?>]" value="1" aria-label="Use <?= e($label) ?>" <?= $v($k) && ($c[$k]['confidence'] ?? '') !== 'low' && !$current ? 'checked' : '' ?> <?= $v($k) ? '' : 'disabled' ?>></td>
                <td><strong><?= e($label) ?></strong><?php if ($current): ?><div class="small muted">Current: <?= e(str_limit($current, 30)) ?></div><?php endif ?></td>
                <td><input class="input" name="contact[<?= $k ?>]" value="<?= e($v($k)) ?>" aria-label="<?= e($label) ?>"></td>
                <td><?= $v($k) ? $conf($c[$k]['confidence'] ?? 'low') : '<span class="muted small">Not found</span>' ?></td>
            </tr>
        <?php endforeach ?>
            <tr><td><input type="checkbox" name="use[summary]" value="1" aria-label="Use summary" <?= !empty($p['summary']) && $p['summary']['confidence'] === 'high' && !$profile['summary'] ? 'checked' : '' ?> <?= empty($p['summary']) ? 'disabled' : '' ?>></td>
                <td><strong>Summary</strong></td><td><textarea class="textarea" name="contact[summary]" rows="3" aria-label="Summary"><?= e($p['summary']['value'] ?? '') ?></textarea></td><td><?= !empty($p['summary']) ? $conf($p['summary']['confidence']) : '<span class="muted small">Not found</span>' ?></td></tr>
        </tbody>
    </table></div>
</div>

<?php foreach (['experience' => ['Experience', 'Job title', 'Employer'], 'education' => ['Education', 'Qualification', 'Institution'], 'projects' => ['Projects', 'Project', 'Role'], 'volunteering' => ['Volunteering (saved as experience)', 'Role', 'Organisation']] as $type => [$heading, $titleLabel, $orgLabel]):
    $entries = $p[$type] ?? []; if (!$entries) continue;
    $target = $type === 'volunteering' ? 'experience' : $type;
    $offset = $type === 'volunteering' ? 100 : 0; ?>
<div class="card">
    <div class="card-head"><h2><?= e($heading) ?> <span class="badge"><?= count($entries) ?></span></h2></div>
    <?php foreach ($entries as $i => $en): $n = "{$target}[" . ($i + $offset) . "]"; ?>
        <fieldset class="item-card" style="padding:14px">
            <div class="row between wrap mb-2"><label class="check"><input type="checkbox" name="<?= $n ?>[include]" value="1" checked> <strong><?= e($en['title'] ?: '(untitled)') ?></strong></label><?= $conf($en['confidence']) ?></div>
            <?php foreach ($en['notes'] as $note): ?><p class="small" style="color:var(--warning)"><?= icon('alert', 14) ?> <?= e($note) ?></p><?php endforeach ?>
            <?php if ($en['raw_header']): ?><p class="small muted">Source line: “<?= e($en['raw_header']) ?>”</p><?php endif ?>
            <div class="form-grid">
                <div class="col-4 field"><label class="label"><?= e($titleLabel) ?></label><input class="input" name="<?= $n ?>[title]" value="<?= e($en['title']) ?>"></div>
                <div class="col-4 field"><label class="label"><?= e($orgLabel) ?></label><input class="input" name="<?= $n ?>[org]" value="<?= e($en['org']) ?>"></div>
                <div class="col-4 field"><label class="label">Location</label><input class="input" name="<?= $n ?>[location]" value="<?= e($en['location']) ?>"></div>
                <div class="col-3"><?= $monthField("{$n}[start]", $en['start'], 'Start') ?></div>
                <div class="col-3"><?= $monthField("{$n}[end]", $en['end'], 'End') ?></div>
                <div class="col-6 field" style="align-self:end"><label class="check"><input type="checkbox" name="<?= $n ?>[current]" value="1" <?= $en['current'] ? 'checked' : '' ?>> <span>Current / ongoing</span></label></div>
                <div class="col-12 field"><label class="label"><?= $type === 'education' ? 'Details' : 'Achievements / description' ?> (one per line)</label><textarea class="textarea" name="<?= $n ?>[bullets]" rows="<?= max(2, min(8, count($en['bullets']) + 1)) ?>"><?= e(implode("\n", $en['bullets'])) ?></textarea></div>
                <?php if ($en['description']): ?><div class="col-12 field"><label class="label">Other lines</label><textarea class="textarea" name="<?= $n ?>[description]" rows="2"><?= e($en['description']) ?></textarea></div><?php endif ?>
            </div>
        </fieldset>
    <?php endforeach ?>
</div>
<?php endforeach ?>

<div class="card">
    <div class="card-head"><h2>Skills, certifications, languages &amp; awards</h2></div>
    <div class="form-grid">
        <div class="col-12"><?= field('skills', 'Skills (comma separated)', ['type' => 'textarea', 'rows' => 3, 'value' => implode(', ', $p['skills']), 'help' => 'Duplicates of skills already in your profile are skipped.']) ?></div>
        <div class="col-4"><?= field('certifications', 'Certifications (one per line)', ['type' => 'textarea', 'rows' => 4, 'value' => implode("\n", array_column($p['certifications'], 'name'))]) ?></div>
        <div class="col-4"><?= field('languages', 'Languages (one per line, “Language — Level”)', ['type' => 'textarea', 'rows' => 4, 'value' => implode("\n", array_map(fn ($l) => $l['name'] . ($l['level'] ? ' — ' . $l['level'] : ''), $p['languages']))]) ?></div>
        <div class="col-4"><?= field('awards', 'Awards (one per line)', ['type' => 'textarea', 'rows' => 4, 'value' => implode("\n", array_column($p['awards'], 'title'))]) ?></div>
    </div>
    <?php if ($p['unparsed']): ?><details><summary class="small">Lines we didn't import (<?= count($p['unparsed']) ?>)</summary><pre class="plain-text mt-1" style="background:var(--surface-2);color:var(--text-2)"><?= e(implode("\n", $p['unparsed'])) ?></pre></details><?php endif ?>
</div>

<div class="card row wrap between">
    <label class="check"><input type="checkbox" name="create_resume" value="1" checked> <span>Also create a new resume with a modern template</span></label>
    <div class="row"><a class="btn btn-ghost" href="<?= url('import') ?>">Cancel</a><button class="btn btn-primary btn-lg" type="submit"><?= icon('check', 17) ?> Save confirmed details to my profile</button></div>
</div>
</form>
