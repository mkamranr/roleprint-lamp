<?php
$groups = ['supported' => [], 'partial' => [], 'gap' => []];
foreach ($match['items'] as $it) { $groups[$it['status']][] = $it; }
$cov = (int) $match['coverage'];
$ringClass = $cov >= 70 ? 'good' : ($cov >= 45 ? 'mid' : '');
$meta = [
    'supported' => ['Strong Evidence', 'check-circle', 'Evidenced in your roles, projects, certifications or education.'],
    'partial' => ['Partial Match', 'circle-dashed', 'Listed without evidence, or only related experience found.'],
    'gap' => ['Evidence Gaps', 'alert-circle', 'Not found in your profile. Don\'t claim these unless they\'re true.'],
];
$matchingSkills = array_map(fn ($i) => $i['requirement'], array_filter($match['items'], fn ($i) => $i['status'] === 'supported' && $i['type'] === 'skill'));
?>
<div class="crumbs"><a href="<?= url('job-match') ?>">Job Match Studio</a><?= icon('chevron-right', 14) ?><span><?= e($jd['job_title']) ?></span></div>
<div class="grid" style="grid-template-columns:minmax(0,1fr) 220px;align-items:stretch">
    <div class="card">
        <div class="row wrap" style="gap:8px"><h1 style="font-size:1.5rem"><?= e($jd['job_title']) ?></h1><?php if ($jd['company']): ?><span class="muted">at <?= e($jd['company']) ?></span><?php endif ?><?php if ($country): ?><span class="badge badge-info"><?= \App\Services\CountryPacks::flag($country['code']) ?> <?= e($country['name']) ?></span><?php endif ?></div>
        <div class="row wrap mt-2 small text-2" style="gap:18px">
            <span><strong>Seniority:</strong> <?= e(ucfirst($analysis['seniority'])) ?></span>
            <span><strong>Experience:</strong> <?= $analysis['years_required'] ? (int) $analysis['years_required'] . '+ years' : 'not stated' ?></span>
            <span><strong>Degree:</strong> <?= e($analysis['degree'] ? ucfirst($analysis['degree']) : 'not stated') ?></span>
            <span><strong>Requirements identified:</strong> <?= count($match['items']) ?></span>
        </div>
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
                    <summary><span style="color:inherit"><?= icon($status === 'supported' ? 'check' : ($status === 'partial' ? 'circle-dashed' : 'x'), 16) ?></span><span><?= e($it['requirement']) ?></span><span class="importance"><?= e($it['importance']) ?></span></summary>
                    <div class="why"><?= e($it['explanation']) ?></div>
                    <?php foreach (array_slice($it['evidence'], 0, 3) as $ev): ?><div class="ev">↳ <?= e($ev['ref']) ?><?= $ev['excerpt'] ? ': “' . e(str_limit($ev['excerpt'], 90)) . '”' : '' ?></div><?php endforeach ?>
                    <?php if ($it['context']): ?><div class="ev">Job says: “<?= e($it['context']) ?>”</div><?php endif ?>
                </details>
            <?php endforeach ?>
        </section>
    <?php endforeach ?>
</div>

<div class="grid grid-2 mt-2" style="align-items:start">
    <div class="card">
        <div class="card-head"><h2>Achievements to emphasise</h2></div>
        <?php if (!$match['achievements']): ?><p class="small muted mb-0">None of your current achievements mention the identified requirements. Consider adding evidence to relevant roles in your profile.</p><?php endif ?>
        <?php foreach ($match['achievements'] as $a): ?>
            <div class="check-row"><span class="lvl lvl-pass"><?= icon('check', 13) ?></span><div><?= e($a['text']) ?><div class="detail"><?= e($a['ref']) ?> · matches <?= e(implode(', ', $a['terms'])) ?></div></div></div>
        <?php endforeach ?>
        <?php if ($matchingSkills): ?><p class="label mt-3">Matching skills</p><div class="chips"><?php foreach ($matchingSkills as $s): ?><span class="chip"><?= e($s) ?></span><?php endforeach ?></div><?php endif ?>
    </div>

    <form class="card" method="post" action="<?= url("job-match/{$report['id']}/tailor") ?>">
        <?= csrf_field() ?>
        <div class="card-head"><h2>Create a tailored resume</h2></div>
        <p class="small muted">Choose which suggestions to apply. A new version is created — your master profile is never changed.</p>
    <?php if ($aiAvailable): ?>
    <div class="ai-panel mb-2" data-ai-panel="<?= e(json_encode(['title' => 'AI tailoring suggestions', 'applyLabel' => 'create the tailored resume', 'request' => ['action' => 'job_match', 'report_id' => (int) $report['id']], 'urls' => ['preview' => url('ai/preview'), 'run' => url('ai/run')]])) ?>">
        <div class="row between wrap"><span class="small"><strong>✨ AI suggestions</strong> (optional). You see exactly what is sent first.</span><button type="button" class="btn btn-soft btn-sm" data-ai-panel-open>Suggest tailoring</button></div>
        <label class="check mt-1"><input type="checkbox" data-ai-redact> <span class="small">Replace employer names with placeholders</span></label>
        <div class="ai-chosen mt-1" data-ai-chosen hidden></div>
    </div>
    <?php else: include __DIR__ . '/../partials/ai-unavailable.php'; endif ?>
        <?php foreach ($match['suggestions'] as $i => $s): ?>
            <div class="suggestion">
                <?php if (empty($s['manual'])): ?><input type="checkbox" id="sg<?= $i ?>" name="accept[]" value="<?= e($s['key']) ?>" <?= $s['default'] ? 'checked' : '' ?> style="width:18px;height:18px;accent-color:var(--primary);margin-top:2px"><?php else: ?><span style="color:var(--warning)"><?= icon('lightbulb', 18) ?></span><?php endif ?>
                <label for="sg<?= $i ?>" style="flex:1"><strong><?= e($s['title']) ?></strong><?php if ($s['detail'] && empty($s['manual'])): ?> <span class="text-2">— <?= e($s['detail']) ?></span><?php endif ?><div class="why"><?= e($s['why']) ?><?php if (!empty($s['manual'])): ?> <a href="<?= url('profile') ?>#experience">Open profile</a><?php endif ?></div></label>
            </div>
        <?php endforeach ?>
        <div class="form-grid mt-2">
            <div class="col-6"><?= field('title', 'Resume name', ['value' => $jd['job_title'] . ($jd['company'] ? ' — ' . $jd['company'] : '')]) ?></div>
            <div class="col-6"><?= field('template', 'Template', ['type' => 'select', 'options' => array_map(fn ($t) => $t['name'] . ($t['ats_level'] === 'strong' ? ' (ATS-oriented)' : ''), $templates), 'value' => 'meridian']) ?></div>
        </div>
        <label class="check mb-2"><input type="checkbox" name="create_application" value="1" checked> <span>Also add this job to my Application Tracker</span></label>
        <button class="btn btn-primary btn-lg btn-block" type="submit">Create Tailored Resume <?= icon('arrow-right', 17) ?></button>
        <p class="small muted mt-2 mb-0"><?= icon('info', 14) ?> Suggestions are based only on your confirmed profile facts.</p>
    </form>
</div>
