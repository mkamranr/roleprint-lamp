<?php
/** "Do you have this experience?" — expects $report, $questions, $places, $answered. */
$strengthen = array_values(array_filter($questions, fn ($q) => !empty($q['strengthen'])));
$questions = array_values(array_filter($questions, fn ($q) => empty($q['strengthen'])));
$open = array_values(array_filter($questions, fn ($q) => $q['previous'] === null));
$done = array_values(array_filter($questions, fn ($q) => $q['previous'] !== null));
$declined = array_column(array_filter($questions, fn ($q) => $q['previous'] === 'no'), 'requirement');
$resumeAnswers ??= [];
$aiAvailable ??= false;
$row = function (array $q) use ($places, $resumeAnswers, $aiAvailable): void {
    $saved = $resumeAnswers[mb_strtolower($q['requirement'])] ?? null; // answered for the tailored resume only
    $checked = !empty($q['strengthen']) ? '' : (($q['previous'] ?? '') === 'resume' ? 'yes' : ($q['previous'] ?? '')); ?>
    <fieldset class="gap-q">
        <legend><span class="importance <?= e($q['importance']) ?>"><?= e($q['importance']) ?></span> <?= e($q['question']) ?><?php if ($q['previous'] === 'resume'): ?> <span class="badge badge-info">This resume only</span><?php endif ?></legend>
        <?php if ($q['context']): ?><p class="small muted mb-1">Job says: “<?= e(str_limit($q['context'], 160)) ?>”</p><?php endif ?>
        <div class="gap-choices" role="radiogroup">
            <?php foreach (empty($q['strengthen']) ? ['yes' => 'Yes', 'no' => 'No', '' => 'Skip'] : ['yes' => 'Yes', '' => 'Skip'] as $v => $label): ?>
                <label class="gap-choice"><input type="radio" name="answers[<?= e($q['key']) ?>][answer]" value="<?= $v ?>" <?= $checked === $v ? 'checked' : '' ?>> <span><?= $label ?></span></label>
            <?php endforeach ?>
        </div>
        <div class="gap-more">
            <?php if (($q['kind'] ?? '') === 'language'): ?>
                <label class="label" for="d-<?= e($q['key']) ?>">Your level <span class="muted">(optional)</span></label>
                <input class="input" id="d-<?= e($q['key']) ?>" name="answers[<?= e($q['key']) ?>][detail]" value="<?= e($saved['detail'] ?? '') ?>" maxlength="40" placeholder="e.g. Fluent, Professional working, B2" style="max-width:320px">
                <p class="small muted mb-0">Added to the Languages section of your profile.</p>
            <?php else: ?>
            <div class="form-grid">
                <div class="col-4">
                    <label class="label" for="w-<?= e($q['key']) ?>">Where did you use it?</label>
                    <select class="select" id="w-<?= e($q['key']) ?>" name="answers[<?= e($q['key']) ?>][where]">
                        <?php foreach ($places as $k => $p): if ($k === 'skills' && !empty($q['strengthen'])) continue; ?><option value="<?= e($k) ?>" <?= ($saved['where'] ?? '') === $k ? 'selected' : '' ?>><?= e($p) ?></option><?php endforeach ?>
                    </select>
                </div>
                <div class="col-8">
                    <label class="label" for="d-<?= e($q['key']) ?>">What did you do? <span class="muted">(optional, your own words)</span></label>
                    <input class="input" id="d-<?= e($q['key']) ?>" name="answers[<?= e($q['key']) ?>][detail]" value="<?= e($saved['detail'] ?? '') ?>" maxlength="<?= \App\Services\GapAnswers::MAX_DETAIL ?>" placeholder="<?= ($q['kind'] ?? '') === 'soft' ? 'e.g. Led a team of 4 engineers through a platform migration' : 'e.g. Built an internal assistant with ' . e($q['requirement']) . ' used by 3 teams' ?>">
                    <?php if ($aiAvailable): ?>
                        <div class="row wrap mt-1" style="gap:8px;align-items:center">
                            <button type="button" class="btn btn-soft btn-sm" data-ai-gap="<?= e($q['key']) ?>" data-requirement="<?= e($q['requirement']) ?>">✨ Write it with AI</button>
                            <span class="small muted" data-ai-gap-note>Drafted from your profile, in the style of that role’s bullets. Edit it before saving.</span>
                        </div>
                    <?php endif ?>
                </div>
            </div>
            <p class="small muted mb-0">With a role or project chosen, <?= e($q['requirement']) ?> is added to its tools and what you write becomes an achievement there. Results you mention (numbers, scale) are yours to check.</p>
            <?php endif ?>
        </div>
    </fieldset>
<?php };
?>
<form class="card mt-2" id="experience-questions" method="post" action="<?= url("job-match/{$report['id']}/answers") ?>"<?php if ($aiAvailable): ?> data-ai-gap-cfg="<?= e(json_encode(['report_id' => (int) $report['id'], 'urls' => ['preview' => url('ai/preview'), 'run' => url('ai/run')]])) ?>"<?php endif ?>>
    <?= csrf_field() ?>
    <div class="card-head"><h2>Do you have this experience?</h2>
        <button class="btn btn-ghost btn-sm" type="submit" formaction="<?= url("job-match/{$report['id']}/refresh") ?>" title="Re-read the job description and check it against your current profile"><?= icon('refresh', 15) ?> Re-check match</button>
    </div>
    <p class="small text-2">The job asks for these, but your profile doesn’t show them yet. Answer honestly, then choose where your answers go:</p>
    <ul class="small text-2 mt-0">
        <li><strong>Save to my profile</strong> — the skill, where you used it and your line as an achievement are added to your master profile, for every future resume.</li>
        <li><strong>Use in tailored resume only</strong> — kept with this job match and added only to the tailored resume you create below. Your profile is not changed.</li>
    </ul>
    <p class="small muted">A <strong>no</strong> adds nothing; it is remembered for this job.</p>

    <?php if (!$open && !$done): ?>
        <p class="small muted">No open questions — every skill the job asks for is in your profile.</p>
    <?php endif ?>
    <?php foreach ($open as $q) { $row($q); } ?>
    <?php if ($done): ?>
        <details class="mt-2"><summary class="small link">Already answered (<?= count($done) ?>) — change an answer</summary>
            <?php foreach ($done as $q) { $row($q); } ?>
        </details>
    <?php endif ?>

    <?php if ($strengthen): ?>
        <details class="mt-2"><summary class="small link">Make your listed skills stronger (<?= count($strengthen) ?>, optional)</summary>
            <p class="small muted mt-1">These already count as matches because they are in your Skills list. Showing where you used them, in a role or project, makes them more convincing to a reader.</p>
            <?php foreach ($strengthen as $q) { $row($q); } ?>
        </details>
    <?php endif ?>

    <details class="gap-custom mt-2" data-gap-custom>
        <summary class="small link"><?= icon('plus', 14) ?> Add something else the job mentions</summary>
        <p class="small muted mt-1 mb-1" data-gap-custom-q hidden></p>
        <div class="form-grid mt-1">
            <div class="col-4"><label class="label" for="c-skill">Skill, tool or method</label><input class="input" id="c-skill" name="custom[skill]" maxlength="80" placeholder="e.g. Azure AI Foundry"></div>
            <div class="col-4"><label class="label" for="c-where">Where did you use it?</label>
                <select class="select" id="c-where" name="custom[where]"><?php foreach ($places as $k => $p): ?><option value="<?= e($k) ?>"><?= e($p) ?></option><?php endforeach ?></select></div>
            <div class="col-4"><label class="label" for="c-detail">What did you do? <span class="muted">(optional)</span></label><input class="input" id="c-detail" name="custom[detail]" maxlength="<?= \App\Services\GapAnswers::MAX_DETAIL ?>"></div>
        </div>
    </details>

    <?php if ($declined): ?><p class="small muted mt-2 mb-0">You said you haven’t worked with: <?= e(implode(', ', $declined)) ?>. AI suggestions won’t ask about these again.</p><?php endif ?>
    <div class="form-actions">
        <button class="btn btn-primary" type="submit" name="save_to" value="profile">Save to my profile</button>
        <button class="btn btn-secondary" type="submit" name="save_to" value="resume">Use in tailored resume only</button>
    </div>
</form>
