<div class="page-head"><div class="row" style="gap:14px"><span class="tile-icon" style="width:48px;height:48px;border-radius:50%"><?= icon('target', 26) ?></span><div><h1>Job Match Studio</h1><p class="lead">See how well your profile matches a job and get tailored, evidence-based suggestions.</p></div></div></div>
<div class="grid grid-main">
    <form class="card" method="post" action="<?= url('job-match') ?>" novalidate>
        <?= csrf_field() ?>
        <div class="form-grid">
            <div class="col-6"><?= field('job_title', 'Target role', ['required' => true, 'value' => $sample['job_title'] ?? '', 'placeholder' => 'e.g. Senior AI Engineer']) ?></div>
            <div class="col-6"><?= field('company', 'Company', ['value' => $sample['company'] ?? '']) ?></div>
            <div class="col-6"><?= field('country', 'Country', ['type' => 'select', 'options' => ['' => 'Not specified'] + array_map(fn ($n) => $n, $countries), 'value' => $sample['country_code'] ?? $defaultCountry]) ?></div>
            <div class="col-6"><?= field('source_url', 'Job posting link (optional)', ['type' => 'url', 'placeholder' => 'https://', 'help' => 'Shown as a link on the match report and the application. We never fetch it.']) ?></div>
            <div class="col-12"><?= field('description', 'Job description', ['type' => 'textarea', 'rows' => 14, 'required' => true, 'value' => $sample['description_text'] ?? '', 'placeholder' => 'Paste the full job description, including requirements and nice-to-haves…']) ?></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary btn-lg" type="submit"><?= icon('search', 17) ?> Analyze match</button><?php if (!$sample): ?><a class="btn btn-ghost" href="<?= url('job-match', ['sample' => 1]) ?>">Use a sample job description</a><?php endif ?></div>
    </form>
    <aside class="stack">
        <div class="card tinted">
            <h2 class="h-card row" style="gap:8px"><?= icon('info', 18) ?> How matching works</h2>
            <ul class="small text-2 mt-1" style="padding-left:18px">
                <li>We extract skills, years of experience, degree level and responsibilities from the text.</li>
                <li><strong>Matched</strong> = in your Skills list, or shown in a role, project, certification or education entry.</li>
                <li><strong>Partial</strong> = only mentioned in your summary, or a related skill is evidenced.</li>
                <li><strong>Gap</strong> = not found. We'll never suggest adding it.</li>
                <li>The job description is treated as untrusted text — it's analysed, never followed as instructions.</li>
            </ul>
        </div>
        <div class="card">
            <div class="card-head"><h2>Recent analyses</h2></div>
            <?php if (!$recent): ?><p class="small muted mb-0">No analyses yet.</p><?php else: ?>
            <ul class="list"><?php foreach ($recent as $r): ?>
                <li class="list-item"><div class="grow"><a class="title" href="<?= url("job-match/{$r['id']}") ?>"><?= e($r['job_title']) ?></a><span class="sub"><?= e($r['company'] ?: '—') ?> · <?= e(time_ago($r['created_at'])) ?></span></div><span class="badge <?= $r['coverage_score'] >= 70 ? 'badge-success' : ($r['coverage_score'] >= 45 ? 'badge-warning' : 'badge-danger') ?>"><?= (int) $r['coverage_score'] ?>%</span><form method="post" action="<?= url("job-match/{$r['id']}/delete") ?>" data-confirm="Delete the match report for <?= e($r['job_title']) ?>? Tailored resumes and applications made from it are kept."><?= csrf_field() ?><button class="btn btn-ghost btn-sm btn-icon" type="submit" aria-label="Delete the match report for <?= e($r['job_title']) ?>" title="Delete"><?= icon('trash', 14) ?></button></form></li>
            <?php endforeach ?></ul><?php endif ?>
        </div>
    </aside>
</div>
