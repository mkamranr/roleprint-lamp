<?php $lvlIcon = ['pass' => 'check', 'info' => 'info', 'warning' => 'alert', 'error' => 'x']; $c = $result['counts']; ?>
<div class="crumbs"><a href="<?= url('resumes') ?>">My Resumes</a><?= icon('chevron-right', 14) ?><a href="<?= url("resumes/{$resume['id']}/edit") ?>"><?= e($resume['title']) ?></a></div>
<div class="page-head">
    <div><h1>Quality Lab</h1><p class="lead">A practical pre-export review. These checks reduce common risks — they can't guarantee how every applicant tracking system will read your file.</p></div>
    <div class="actions"><a class="btn btn-secondary" href="<?= url("resumes/{$resume['id']}/edit") ?>">Back to editor</a><a class="btn btn-primary" href="<?= url("resumes/{$resume['id']}/export/pdf") ?>"><?= icon('download', 16) ?> Export PDF</a></div>
</div>
<div class="grid grid-4 mb-3">
    <div class="kpi"><strong style="color:var(--danger)"><?= (int) $c['error'] ?></strong><span>Must fix</span></div>
    <div class="kpi"><strong style="color:var(--warning)"><?= (int) $c['warning'] ?></strong><span>Warnings</span></div>
    <div class="kpi"><strong style="color:var(--primary)"><?= (int) $c['info'] ?></strong><span>Suggestions</span></div>
    <div class="kpi"><strong style="color:var(--success)"><?= (int) $c['pass'] ?></strong><span>Passed</span></div>
</div>
<?php if (!$hasReport): ?><div class="alert alert-info"><?= icon('info') ?><div>Keyword coverage checks appear when this resume was tailored in <a href="<?= url('job-match') ?>">Job Match Studio</a>.</div></div><?php endif ?>
<div class="grid grid-2" style="align-items:start">
    <div class="stack">
        <?php foreach ($result['grouped'] as $cat => $checks): ?>
            <div class="card">
                <h2 class="mb-2" style="font-size:1rem"><?= e($cat) ?></h2>
                <?php foreach ($checks as $ch): ?>
                    <div class="check-row"><span class="lvl lvl-<?= e($ch['level']) ?>" title="<?= e(ucfirst($ch['level'])) ?>"><?= icon($lvlIcon[$ch['level']], 13) ?></span><div><span class="sr-only"><?= e(ucfirst($ch['level'])) ?>: </span><?= e($ch['title']) ?><?php if ($ch['detail']): ?><div class="detail"><?= e($ch['detail']) ?></div><?php endif ?></div></div>
                <?php endforeach ?>
            </div>
        <?php endforeach ?>
    </div>
    <div class="stack">
        <div class="card" data-export-check data-url="<?= url("resumes/{$resume['id']}/validate-export") ?>">
            <div class="card-head"><h2>Exported file validation</h2></div>
            <p class="small muted">Generates the real file, re-reads its text and checks that contact details, headings and reading order survived.</p>
            <div class="row"><button class="btn btn-soft btn-sm" type="button" data-format="pdf">Check PDF</button><button class="btn btn-soft btn-sm" type="button" data-format="docx">Check DOCX</button></div>
            <div class="mt-2" data-results aria-live="polite"></div>
        </div>
        <div class="card">
            <div class="card-head"><h2>Plain-text extraction preview</h2><span class="badge"><?= e($template['name']) ?> · <?= e(\App\Services\Templates::atsLabel($template['ats_level'])) ?></span></div>
            <p class="small muted">The order in which a parser is likely to read your content. Use it to spot missing or jumbled sections — it is a diagnostic, not a simulation of any specific ATS.</p>
            <pre class="plain-text" data-plain-text><?= e($result['text']) ?></pre>
        </div>
    </div>
</div>
