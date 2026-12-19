<?php
$hour = (int) gmdate('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
$first = explode(' ', trim(\App\Core\Auth::user()['name']))[0];
$statusBadge = ['planned' => 'badge', 'applied' => 'badge-success', 'interview' => 'badge-info', 'offer' => 'badge-violet', 'rejected' => 'badge-danger', 'archived' => 'badge'];
?>
<div class="card hero-card">
    <div><h1><?= e($greeting) ?>, <?= e($first) ?> <span aria-hidden="true">👋</span></h1><p class="muted mb-0 mt-1">Let's build your next opportunity together.</p></div>
</div>

<div class="grid" style="grid-template-columns: minmax(0,1fr) minmax(0,1.25fr)">
    <div class="card">
        <div class="card-head"><h2>Profile Completeness</h2></div>
        <div class="row" style="gap:22px">
            <?= \App\Core\View::partial('ring', ['value' => $completeness['score'], 'label' => 'Profile completeness']) ?>
            <div>
                <h3><?= $completeness['score'] >= 90 ? 'Looking strong!' : ($completeness['score'] >= 50 ? 'Great progress!' : "Let's get started") ?></h3>
                <p class="small muted mt-1"><?= $completeness['next'] ? 'Next: ' . e($completeness['next']) . '.' : 'Your Career DNA is complete.' ?></p>
                <a class="btn btn-soft btn-sm" href="<?= url('profile') ?>">Update Profile</a>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-head"><h2>Quick Actions</h2></div>
        <div class="quick">
            <a href="<?= url('resumes') ?>#new"><span class="tile-icon"><?= icon('file', 22) ?></span>Create Resume<span class="arrow"><?= icon('arrow-right', 16) ?></span></a>
            <a href="<?= url('import') ?>"><span class="tile-icon violet"><?= icon('cloud-upload', 22) ?></span>Import Resume<span class="arrow"><?= icon('arrow-right', 16) ?></span></a>
            <a href="<?= url('job-match') ?>"><span class="tile-icon green"><?= icon('briefcase', 22) ?></span>Match a Job<span class="arrow"><?= icon('arrow-right', 16) ?></span></a>
        </div>
    </div>
</div>

<div class="grid grid-2 mt-2">
    <div class="card">
        <div class="card-head"><h2>Recent Resume Versions</h2><a class="link" href="<?= url('resumes') ?>">View all <?= icon('arrow-right', 14) ?></a></div>
        <?php if (!$resumes): ?>
            <div class="empty"><div class="tile-icon"><?= icon('file', 22) ?></div><h3>No resumes yet</h3><p class="small">Create your first one from your Career Profile.</p><a class="btn btn-primary btn-sm" href="<?= url('resumes') ?>#new">Create resume</a></div>
        <?php else: ?>
            <ul class="list">
                <?php foreach ($resumes as $r): ?>
                    <li class="list-item"><span class="tile-icon"><?= icon('file', 18) ?></span>
                        <div class="grow"><a class="title" href="<?= url("resumes/{$r['id']}/edit") ?>"><?= e($r['title']) ?></a><span class="sub"><?= e(\App\Services\ResumeRepository::SOURCE_LABELS[$r['source_type']] ?? '') ?><?= $r['target_country_code'] ? ' · ' . \App\Services\CountryPacks::flag($r['target_country_code']) . ' ' . e($r['target_country_code']) : '' ?></span></div>
                        <span class="small muted nowrap"><?= e(time_ago($r['updated_at'])) ?></span></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </div>
    <div class="card">
        <div class="card-head"><h2>Active Applications</h2><a class="link" href="<?= url('applications') ?>">View all <?= icon('arrow-right', 14) ?></a></div>
        <?php if (!$applications): ?>
            <div class="empty"><div class="tile-icon green"><?= icon('briefcase', 22) ?></div><h3>No applications tracked</h3><p class="small">Match a job description to create a tailored resume and application pack.</p><a class="btn btn-soft btn-sm" href="<?= url('job-match') ?>">Match a job</a></div>
        <?php else: ?>
            <ul class="list">
                <?php foreach ($applications as $a): ?>
                    <li class="list-item"><span class="tile-icon"><?= icon('briefcase', 18) ?></span>
                        <div class="grow"><a class="title" href="<?= url("applications/{$a['id']}") ?>"><?= e($a['job_title']) ?></a><span class="sub"><?= e($a['company']) ?></span></div>
                        <span class="badge <?= $statusBadge[$a['status']] ?? '' ?>"><?= e(ucfirst($a['status'])) ?></span>
                        <span class="small muted nowrap"><?= e(time_ago($a['updated_at'])) ?></span></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </div>
</div>

<div class="card mt-2 dna-banner">
    <span class="tile-icon"><?= icon('fingerprint', 26) ?></span>
    <div class="grow" style="flex:1"><h3>Career DNA</h3><p class="small muted mb-0"><?= count($dna['experience']) ?> roles · <?= array_sum(array_map(fn ($e) => count($e['bullets']), $dna['experience'])) ?> achievements · <?= count($dna['skills']) ?> skills · <?= count($dna['projects']) ?> projects — your professional identity, ready to use across all applications.</p></div>
    <a class="btn btn-secondary btn-sm" href="<?= url('profile') ?>">View Profile <?= icon('arrow-right', 14) ?></a>
</div>
