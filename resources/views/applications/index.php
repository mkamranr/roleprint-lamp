<div class="page-head"><div><h1>Application Tracker</h1><p class="lead">Keep track of which resume version you sent where.</p></div>
<div class="actions"><a class="btn btn-primary" href="#new" data-open="new-app"><?= icon('plus', 16) ?> Add application</a></div></div>
<div class="card mb-3" id="new" data-panel="new-app" <?= array_sum(array_map('count', $byStatus)) ? 'hidden' : '' ?>>
    <div class="card-head"><h2>New application</h2></div>
    <form method="post" action="<?= url('applications') ?>"><?= csrf_field() ?>
        <?php $a = []; $full = false; include __DIR__ . '/_form.php'; ?>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Add</button></div>
    </form>
</div>
<h2 class="sr-only">Applications by status</h2>
<div class="kanban">
<?php foreach ($statuses as $key => $label): ?>
    <section class="kanban-col" aria-label="<?= e($label) ?>">
        <h3><?= e($label) ?> <span class="badge"><?= count($byStatus[$key]) ?></span></h3>
        <?php foreach ($byStatus[$key] as $app): ?>
            <a class="app-card" href="<?= url("applications/{$app['id']}") ?>">
                <strong><?= e($app['job_title']) ?></strong>
                <span><?= e($app['company']) ?><?= $app['country_code'] ? ' · ' . \App\Services\CountryPacks::flag($app['country_code']) : '' ?></span>
                <?php if ($app['resume_title']): ?><span><?= icon("file", 12) ?> <?= e($app["resume_title"]) ?></span><?php endif ?>
                <?php if ($app['coverage_score'] !== null): ?><span class="small muted">Coverage <?= (int) $app['coverage_score'] ?>%</span><?php endif ?>
            </a>
        <?php endforeach ?>
        <?php if (!$byStatus[$key]): ?><p class="small muted">None</p><?php endif ?>
    </section>
<?php endforeach ?>
</div>
