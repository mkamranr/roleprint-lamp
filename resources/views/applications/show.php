<div class="crumbs"><a href="<?= url('applications') ?>">Applications</a><?= icon('chevron-right', 14) ?><span><?= e($app['company']) ?></span></div>
<div class="page-head"><div><h1><?= e($app['job_title']) ?></h1><p class="lead"><?= e($app['company']) ?> · <span class="badge badge-info"><?= e($statuses[$app['status']] ?? $app['status']) ?></span><?php if ($jd && !empty($jd['source_url']) && preg_match('#^https?://#i', $jd['source_url'])): ?> · <a class="link" href="<?= e($jd['source_url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= icon('link', 14) ?> Job posting<span class="sr-only"> (opens in a new tab)</span></a><?php endif ?></p></div></div>
<div class="grid grid-main">
    <form class="card" method="post" action="<?= url("applications/{$app['id']}") ?>"><?= csrf_field() ?>
        <?php $a = $app; $full = true; include __DIR__ . '/_form.php'; ?>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Save</button></div>
    </form>
    <aside class="stack">
        <?php if (\App\Services\AI\AIService::status(\App\Core\Auth::id())['available']): ?>
        <div class="card tinted" data-ai-app="<?= e(json_encode(['applicationId' => (int) $app['id'], 'urls' => ['preview' => url('ai/preview'), 'run' => url('ai/run'), 'accepted' => url('ai/accepted')]])) ?>">
            <h3>✨ AI assistance</h3>
            <?php if (!$jd): ?><p class="small text-2 mb-0">Create this application from Job Match Studio (so it has a job description) to draft a cover letter or interview questions.</p><?php else: ?>
            <p class="small text-2">Uses your Career Profile and this job description. You'll see exactly what is sent first.</p>
            <div class="row wrap"><button type="button" class="btn btn-soft btn-sm" data-ai-action="cover_letter">Draft cover letter</button><button type="button" class="btn btn-ghost btn-sm" data-ai-action="interview">Interview questions</button></div>
            <label class="check mt-2"><input type="checkbox" data-ai-redact> <span class="small">Replace employer names with placeholders</span></label>
            <p class="small mb-0 mt-2" data-ai-unsaved hidden style="color:var(--warning)">Added to the form — click Save to keep it.</p>
            <?php endif ?>
        </div>
        <?php else: include __DIR__ . '/../partials/ai-unavailable.php'; endif ?>
        <?php if ($resume): ?><div class="card"><h3>Resume sent</h3><p class="mb-2"><a href="<?= url("resumes/{$resume['id']}/edit") ?>"><?= e($resume['title']) ?></a></p>
            <div class="row wrap"><a class="btn btn-soft btn-sm" href="<?= url("resumes/{$resume['id']}/export/pdf") ?>"><?= icon('download', 14) ?> PDF</a><a class="btn btn-ghost btn-sm" href="<?= url("resumes/{$resume['id']}/versions") ?>">History</a></div></div><?php endif ?>
        <?php if ($report): ?><div class="card"><h3>Job match</h3><p class="mb-2">Evidence coverage <strong><?= (int) $report['coverage_score'] ?>%</strong><?php if ($match): ?> · <?= count(array_filter($match['items'] ?? [], fn ($i) => $i['status'] === 'gap')) ?> gaps<?php endif ?></p><a class="btn btn-soft btn-sm" href="<?= url("job-match/{$report['id']}") ?>">Open report</a></div><?php endif ?>
        <?php if ($jd): ?><details class="card"><summary><strong>Job description</strong></summary><pre class="plain-text mt-2" style="background:var(--surface-2);color:var(--text-2);max-height:360px;overflow:auto"><?= e($jd['description_text']) ?></pre></details><?php endif ?>
        <form class="card" method="post" action="<?= url("applications/{$app['id']}/delete") ?>" data-confirm="Delete this application?"><?= csrf_field() ?><button class="btn btn-danger-ghost btn-sm" type="submit"><?= icon('trash', 14) ?> Delete application</button></form>
    </aside>
</div>
