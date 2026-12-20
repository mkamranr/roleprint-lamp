<div class="crumbs"><a href="<?= url('profile') ?>">Career Profile</a><?= icon('chevron-right', 14) ?><a href="<?= url('profile') ?>#<?= e($type) ?>"><?= e($def['label']) ?></a></div>
<div class="page-head"><div><h1><?= e($title) ?></h1><p class="lead">Stored once in your Career DNA and reusable in any resume.</p></div></div>
<div class="grid grid-main">
<form class="card" method="post" action="<?= url($item ? "profile/$type/{$item['id']}" : "profile/$type") ?>" novalidate>
    <?= csrf_field() ?>
    <div class="form-grid">
        <?php foreach ($def['fields'] as $name => $f): ?>
            <div class="col-<?= (int) ($f['col'] ?? 12) ?>"><?= field($name, $f['label'], [
                'type' => $f['type'] ?? 'text',
                'value' => $values[$name] ?? '',
                'options' => $f['options'] ?? [],
                'help' => $f['help'] ?? '',
                'required' => str_contains($f['rules'], 'required'),
                'rows' => 3,
                'attrs' => ($f['type'] ?? '') === 'month' ? 'placeholder="YYYY-MM" pattern="\d{4}-\d{2}"' : ($name === 'is_current' ? 'data-toggles-end' : ''),
            ]) ?></div>
        <?php endforeach ?>
        <?php if ($type === 'experience'): ?>
            <div class="col-12 field <?= errors('bullets') ? 'has-error' : '' ?>">
                <label class="label" for="bullets">Achievements</label>
                <textarea class="textarea" id="bullets" name="bullets" rows="7" data-bullet-hints placeholder="One achievement per line, e.g.&#10;Reduced monthly reporting time from 3 days to 1 by automating data collection in SQL"><?= e(old('bullets', implode("\n", $bullets))) ?></textarea>
                <div class="help">One per line. Start with an action verb, say what you did, how, and what changed. Only use numbers you can explain in an interview.<?php if ($item): ?> Need help? <a href="<?= url("profile/experience/{$item['id']}/builder") ?>">Open the achievement builder</a>.<?php endif ?></div>
                <div class="hint-box" data-bullet-feedback hidden><p class="hint-title"><?= icon('lightbulb', 15) ?> Writing hints</p><ul></ul></div>
            </div>
        <?php endif ?>
        <div class="col-6 field">
            <label class="label" for="visibility">Visibility</label>
            <select class="select" id="visibility" name="visibility">
                <?php foreach (['default' => 'Included in new resumes by default', 'hidden' => 'Hidden — kept in profile, not added automatically', 'private' => 'Private — never exported'] as $k => $v): ?>
                    <option value="<?= $k ?>" <?= ($item['visibility'] ?? 'default') === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                <?php endforeach ?>
            </select>
        </div>
    </div>
    <div class="form-actions">
        <button class="btn btn-primary" type="submit"><?= $item ? 'Save changes' : 'Add to profile' ?></button>
        <?php if (!$item): ?><button class="btn btn-secondary" type="submit" name="then" value="another">Save &amp; add another</button><?php endif ?>
        <a class="btn btn-ghost" href="<?= url('profile') ?>#<?= e($type) ?>">Cancel</a>
        <?php if ($item): ?><button class="btn btn-danger-ghost" type="submit" form="delete-item" style="margin-left:auto"><?= icon('trash', 15) ?> Delete <?= e($def['singular']) ?></button><?php endif ?>
    </div>
</form>
<?php if ($item): ?><form id="delete-item" method="post" action="<?= url("profile/$type/{$item['id']}/delete") ?>" data-confirm="Delete this <?= e($def['singular']) ?> from your profile? Saved resume versions keep their own copy." hidden><?= csrf_field() ?></form><?php endif ?>
<aside class="card tinted">
    <h2 class="h-card row" style="gap:8px"><?= icon('lightbulb', 18) ?> Tips</h2>
    <?php if ($type === 'experience'): ?>
        <ul class="small text-2" style="padding-left:18px">
            <li>Use your official job title; add context in the description if it's unusual.</li>
            <li>Achievements beat duties: <em>“Cut onboarding time by 30%”</em> over <em>“Responsible for onboarding”</em>.</li>
            <li>No metric? Describe scale, complexity, quality or reliability instead — never invent numbers.</li>
            <li>List tools here so Job Match can find evidence for your skills.</li>
        </ul>
    <?php elseif ($type === 'skills'): ?>
        <p class="small text-2">Skills are strongest when a role or project shows them. After saving, mention the skill in a relevant role's tools or achievements so it counts as evidenced.</p>
    <?php else: ?>
        <p class="small text-2">Keep entries factual and consistent. Dates use the YYYY-MM format and are displayed according to each resume's country settings.</p>
    <?php endif ?>
</aside>
</div>
