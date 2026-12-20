<?php
$groups = ['supported' => [], 'partial' => [], 'gap' => []];
foreach ($match['items'] as $it) { $groups[$it['status']][] = $it; }
$cov = (int) $match['coverage'];
$ringClass = $cov >= 70 ? 'good' : ($cov >= 45 ? 'mid' : '');
$meta = [
    'supported' => ['Matched', 'check-circle', 'In your Skills list, or shown in your roles, projects, certifications or education.'],
    'partial' => ['Partial Match', 'circle-dashed', 'Only mentioned in your summary, or only related experience found.'],
    'gap' => ['Evidence Gaps', 'alert-circle', 'Not found in your profile. Don\'t claim these unless they\'re true.'],
];
$matchingSkills = array_map(fn ($i) => $i['requirement'], array_filter($match['items'], fn ($i) => $i['status'] === 'supported' && $i['type'] === 'skill'));
?>
<div class="row between wrap"><div class="crumbs"><a href="<?= url('job-match') ?>">Job Match Studio</a><?= icon('chevron-right', 14) ?><span><?= e($jd['job_title']) ?></span></div>
<form method="post" action="<?= url("job-match/{$report['id']}/delete") ?>" data-confirm="Delete this match report? Tailored resumes and applications made from it are kept."><?= csrf_field() ?><button class="btn btn-danger-ghost btn-sm" type="submit"><?= icon('trash', 14) ?> Delete report</button></form></div>
<div class="grid" style="grid-template-columns:minmax(0,1fr) 220px;align-items:stretch">
    <div class="card">
        <div class="row wrap" style="gap:8px"><h1 style="font-size:1.5rem"><?= e($jd['job_title']) ?></h1><?php if ($jd['company']): ?><span class="muted">at <?= e($jd['company']) ?></span><?php endif ?><?php if ($country): ?><span class="badge badge-info"><?= \App\Services\CountryPacks::flag($country['code']) ?> <?= e($country['name']) ?></span><?php endif ?></div>
        <div class="row wrap mt-2 small text-2" style="gap:18px">
            <span><strong>Seniority:</strong> <?= e(ucfirst($analysis['seniority'])) ?></span>
            <span><strong>Experience:</strong> <?= $analysis['years_required'] ? (int) $analysis['years_required'] . '+ years' : 'not stated' ?></span>
            <span><strong>Degree:</strong> <?= e($analysis['degree'] ? ucfirst($analysis['degree']) : 'not stated') ?></span>
            <span><strong>Requirements identified:</strong> <?= count($match['items']) ?></span>
        </div>
        <?php if (!empty($jd['source_url']) && preg_match('#^https?://#i', $jd['source_url'])): ?><p class="small mt-2 mb-0"><a class="link" href="<?= e($jd['source_url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= icon('link', 14) ?> Open the job posting<span class="sr-only"> (opens in a new tab)</span></a> <span class="muted"><?= e(str_limit((string) parse_url($jd['source_url'], PHP_URL_HOST), 60)) ?></span></p><?php endif ?>
        <details class="mt-2"><summary class="small link">View job description</summary><pre class="plain-text mt-1" style="background:var(--surface-2);color:var(--text-2)"><?= e($jd['description_text']) ?></pre></details>
    </div>
    <div class="card" style="text-align:center">
        <div style="display:grid;place-items:center"><?= \App\Core\View::partial('ring', ['value' => $cov, 'class' => $ringClass, 'label' => 'Job description coverage']) ?></div>
        <strong class="mt-1" style="display:block">Coverage</strong>
        <details class="small muted"><summary>How is this calculated?</summary><p class="mt-1" style="text-align:left"><?= e($match['coverage_method']) ?></p></details>
    </div>
</div>

<h2 class="sr-only">Requirements by evidence</h2>
<div class="match-cols mt-2">
    <?php foreach ($groups as $status => $items): [$label, $ic, $desc] = $meta[$status]; ?>
        <section class="match-col <?= $status ?>" aria-labelledby="h-<?= $status ?>">
            <h3 id="h-<?= $status ?>"><?= icon($ic, 18) ?> <?= e($label) ?> <span class="badge" style="margin-left:auto"><?= count($items) ?></span></h3>
            <p class="small muted"><?= e($desc) ?></p>
            <?php if (!$items): ?><p class="small muted mb-0">None.</p><?php endif ?>
            <?php foreach ($items as $it): ?>
                <details class="req">
                    <summary><span style="color:inherit"><?= icon($status === 'supported' ? 'check' : ($status === 'partial' ? 'circle-dashed' : 'x'), 16) ?></span><span><?= e($it['requirement']) ?></span><?php if (!empty($it['listed'])): ?><span class="badge badge-info" title="Matched through your Skills list">Skills list</span><?php endif ?><?php if (($it['source'] ?? '') === 'ai'): ?><span class="badge badge-violet" title="Found by the AI and added by you">AI</span><?php endif ?><span class="importance"><?= e($it['importance']) ?></span></summary>
                    <div class="why"><?= e($it['explanation']) ?></div>
                    <?php foreach (array_slice($it['evidence'], 0, 3) as $ev): ?><div class="ev">↳ <?= e($ev['ref']) ?><?= $ev['excerpt'] ? ': “' . e(str_limit($ev['excerpt'], 90)) . '”' : '' ?></div><?php endforeach ?>
                    <?php if ($it['context']): ?><div class="ev">Job says: “<?= e($it['context']) ?>”</div><?php endif ?>
                    <?php if (($it['source'] ?? '') === 'ai'): ?><form method="post" action="<?= url("job-match/{$report['id']}/requirements/remove") ?>" class="mt-1"><?= csrf_field() ?><input type="hidden" name="name" value="<?= e($it['requirement']) ?>"><button class="btn btn-ghost btn-sm" type="submit"><?= icon('x', 13) ?> Remove from this match</button></form><?php endif ?>
                </details>
            <?php endforeach ?>
        </section>
    <?php endforeach ?>
</div>

<?php include __DIR__ . '/_questions.php'; ?>

<div class="grid grid-2 mt-2" style="align-items:start">
    <div class="card">
        <div class="card-head"><h2>Achievements to emphasise</h2></div>
        <?php if (!$match['achievements']): ?><p class="small muted mb-0">None of your current achievements mention the identified requirements. Consider adding evidence to relevant roles in your profile.</p><?php endif ?>
        <?php foreach ($match['achievements'] as $a): ?>
            <div class="check-row"><span class="lvl lvl-pass"><?= icon('check', 13) ?></span><div><?= e($a['text']) ?><div class="detail"><?= e($a['ref']) ?> · matches <?= e(implode(', ', $a['terms'])) ?></div></div></div>
        <?php endforeach ?>
        <?php if ($matchingSkills): ?><p class="label mt-3">Matching skills</p><div class="chips"><?php foreach ($matchingSkills as $s): ?><span class="chip"><?= e($s) ?></span><?php endforeach ?></div><?php endif ?>
    </div>

    <form class="card" id="tailor" method="post" action="<?= url("job-match/{$report['id']}/tailor") ?>">
        <?= csrf_field() ?>
        <div class="card-head"><h2>Create a tailored resume</h2></div>
        <p class="small muted">Choose which suggestions to apply. A new version is created — your master profile is never changed.</p>
    <?php if ($aiAvailable): ?>
    <div class="ai-panel mb-2" data-ai-panel="<?= e(json_encode(['title' => 'AI tailoring suggestions', 'applyLabel' => 'create the tailored resume', 'answerable' => true, 'request' => ['action' => 'job_match', 'report_id' => (int) $report['id']], 'urls' => ['preview' => url('ai/preview'), 'run' => url('ai/run'), 'requirements' => url("job-match/{$report['id']}/requirements")]])) ?>">
        <div class="row between wrap"><span class="small"><strong>✨ AI suggestions</strong> (optional). You see exactly what is sent first.</span><button type="button" class="btn btn-soft btn-sm" data-ai-panel-open>Suggest tailoring</button></div>
        <label class="check mt-1"><input type="checkbox" data-ai-redact> <span class="small">Replace employer names with placeholders</span></label>
        <div class="ai-chosen mt-1" data-ai-chosen hidden></div>
    </div>
    <?php else: include __DIR__ . '/../partials/ai-unavailable.php'; endif ?>
        <?php if ($resumeAnswers): ?>
            <div class="suggestion">
                <input type="checkbox" id="use-answers" name="use_answers" value="1" checked style="width:18px;height:18px;accent-color:var(--primary);margin-top:2px">
                <label for="use-answers" style="flex:1"><strong>Add my answers to this resume only</strong> <span class="text-2">— <?= e(implode(', ', array_map(fn ($a) => $a['requirement'], $resumeAnswers))) ?></span><div class="why">From “Do you have this experience?”. Added to this tailored version, not to your profile.</div></label>
            </div>
        <?php endif ?>
        <?php foreach ($match['suggestions'] as $i => $s): ?>
            <div class="suggestion">
                <?php if (empty($s['manual'])): ?><input type="checkbox" id="sg<?= $i ?>" name="accept[]" value="<?= e($s['key']) ?>" <?= $s['default'] ? 'checked' : '' ?> style="width:18px;height:18px;accent-color:var(--primary);margin-top:2px"><?php else: ?><span style="color:var(--warning)"><?= icon('lightbulb', 18) ?></span><?php endif ?>
                <label for="sg<?= $i ?>" style="flex:1"><strong><?= e($s['title']) ?></strong><?php if ($s['detail'] && empty($s['manual'])): ?> <span class="text-2">— <?= e($s['detail']) ?></span><?php endif ?><div class="why"><?= e($s['why']) ?><?php if (!empty($s['manual'])): ?> <a href="<?= url('profile') ?>#experience">Open profile</a><?php endif ?></div></label>
            </div>
        <?php endforeach ?>
        <?php $openQ = count(array_filter($questions, fn ($q) => $q['previous'] === null && empty($q['strengthen']))); if ($openQ): ?>
            <p class="small text-2 mt-1"><?= icon('lightbulb', 15) ?> <?= $openQ ?> requirement<?= $openQ > 1 ? 's' : '' ?> not in your profile yet. <a href="#experience-questions">Answer the questions</a> to add what you have, to your profile or to this resume only.</p>
        <?php endif ?>
        <div class="form-grid mt-2">
            <div class="col-6"><?= field('title', 'Resume name', ['value' => $jd['job_title'] . ($jd['company'] ? ' — ' . $jd['company'] : '')]) ?></div>
            <div class="col-6"><?= field('template', 'Template', ['type' => 'select', 'options' => array_map(fn ($t) => $t['name'] . ($t['ats_level'] === 'strong' ? ' (ATS-oriented)' : ''), $templates), 'value' => 'meridian']) ?></div>
        </div>
        <label class="check mb-2"><input type="checkbox" name="create_application" value="1" checked> <span>Also add this job to my Application Tracker</span></label>
        <button class="btn btn-primary btn-lg btn-block" type="submit">Create Tailored Resume <?= icon('arrow-right', 17) ?></button>
        <p class="small muted mt-2 mb-0"><?= icon('info', 14) ?> Suggestions are based only on your confirmed profile facts.</p>
    </form>
</div>
