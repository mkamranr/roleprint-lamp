<div class="crumbs"><a href="<?= url('profile') ?>">Career Profile</a><?= icon('chevron-right', 14) ?><span><?= e($item['job_title']) ?> — <?= e($item['employer']) ?></span></div>
<div class="page-head"><div><h1>Achievement builder</h1><p class="lead">Answer what you can. We'll assemble a bullet from <strong>your</strong> words — nothing is invented.</p></div></div>
<div class="grid grid-main" data-achievement-builder>
    <div class="card">
        <div class="form-grid">
            <div class="col-12 field"><label class="label" for="ab_situation">1. What was the situation or problem? <span class="muted">(context, optional)</span></label><input class="input" id="ab_situation" data-ab="situation" placeholder="e.g. Month-end reporting took three days and often contained errors"></div>
            <div class="col-6 field"><label class="label" for="ab_verb">2. Action verb</label><input class="input" id="ab_verb" data-ab="verb" list="verbs" placeholder="e.g. Automated"></div>
            <div class="col-6 field"><label class="label" for="ab_action">What did you personally do?</label><input class="input" id="ab_action" data-ab="action" placeholder="e.g. the month-end reporting workflow"></div>
            <div class="col-12 field"><label class="label" for="ab_method">3. Tools, methods or teams involved</label><input class="input" id="ab_method" data-ab="method" placeholder="e.g. using SQL and Power BI with the finance team"></div>
            <div class="col-12 field"><label class="label" for="ab_result">4. What changed as a result?</label><input class="input" id="ab_result" data-ab="result" placeholder="e.g. cutting reporting time from three days to one"></div>
            <div class="col-12 field"><label class="label" for="ab_metric">5. Is there a measurable result you can verify? <span class="muted">(leave blank if not)</span></label><input class="input" id="ab_metric" data-ab="metric" placeholder="e.g. 3 days → 1 day; 40 stores; 2M users"></div>
            <div class="col-12"><label class="check"><input type="checkbox" data-ab="verified"> <span>I can explain or evidence this in an interview.</span></label></div>
        </div>
        <datalist id="verbs"><?php foreach ($verbs as $group): foreach ($group as $v): ?><option value="<?= e($v) ?>"><?php endforeach; endforeach ?></datalist>
        <div class="hint-box mt-3"><p class="hint-title"><?= icon('lightbulb', 15) ?> No metric?</p><ul><li>Describe <strong>scale</strong> (users, sites, budget, team size), <strong>complexity</strong>, <strong>quality</strong>, <strong>time saved</strong>, <strong>reliability</strong> or <strong>business impact</strong> in words.</li><li>Never estimate figures you couldn't explain.</li></ul></div>
    </div>
    <aside class="card">
        <h2 class="h-card mb-2">Preview</h2>
        <p class="text-2" data-ab-preview style="min-height:72px;font-size:1rem">Start answering to build your bullet…</p>
        <p class="small muted" data-ab-format>Format: Action + Scope + Method + Result</p>
        <form method="post" action="<?= url("profile/experience/{$item['id']}") ?>" data-ab-form>
            <?= csrf_field() ?>
            <?php foreach (\App\Services\ProfileSections::toForm('experience', $item) as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach ?>
            <input type="hidden" name="visibility" value="<?= e($item['visibility']) ?>">
            <input type="hidden" name="bullets" data-ab-bullets value="<?= e(implode("\n", array_column(\App\Core\Database::select('SELECT bullet_text FROM experience_bullets WHERE user_id = ? AND experience_id = ? ORDER BY sort_order', [$item['user_id'], $item['id']]), 'bullet_text'))) ?>">
            <button class="btn btn-primary btn-block" type="submit" data-ab-add disabled><?= icon('plus', 16) ?> Add to this role</button>
        </form>
        <a class="btn btn-ghost btn-block mt-1" href="<?= url("profile/experience/{$item['id']}/edit") ?>">Edit role instead</a>
    </aside>
</div>
