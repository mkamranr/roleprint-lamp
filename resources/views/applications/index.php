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
<?php if (array_sum(array_map('count', $byStatus))): ?><p class="small muted mb-1">Drag a card to another column to change its stage, or use “Move to” on the card.</p><?php endif ?>
<div class="alert alert-error" data-kanban-error role="alert" hidden><?= icon('alert-circle') ?><div>Couldn’t move that application. Please try again.</div></div>
<p class="sr-only" data-kanban-status aria-live="polite"></p>
<div class="kanban" data-kanban data-move-url="<?= url('applications') ?>">
<?php foreach ($statuses as $key => $label): ?>
    <section class="kanban-col" aria-label="<?= e($label) ?>" data-status="<?= e($key) ?>" data-label="<?= e($label) ?>">
        <h3><?= e($label) ?> <span class="badge" data-count><?= count($byStatus[$key]) ?></span></h3>
        <div class="kanban-list" data-drop>
        <?php foreach ($byStatus[$key] as $app): ?>
            <div class="app-card" draggable="true" data-id="<?= (int) $app['id'] ?>" data-applied-at="<?= e((string) $app['applied_at']) ?>" data-title="<?= e($app['job_title'] . ' — ' . $app['company']) ?>">
                <a class="app-card-link" href="<?= url("applications/{$app['id']}") ?>" draggable="false">
                    <strong><?= e($app['job_title']) ?></strong>
                    <span><?= e($app['company']) ?><?= $app['country_code'] ? ' · ' . \App\Services\CountryPacks::flag($app['country_code']) : '' ?></span>
                    <?php if ($app['resume_title']): ?><span><?= icon("file", 12) ?> <?= e($app["resume_title"]) ?></span><?php endif ?>
                    <?php if ($app['coverage_score'] !== null): ?><span class="small muted">Coverage <?= (int) $app['coverage_score'] ?>%</span><?php endif ?>
                </a>
                <form class="app-card-move" method="post" action="<?= url("applications/{$app['id']}/status") ?>" data-move-form><?= csrf_field() ?>
                    <label class="sr-only" for="mv-<?= (int) $app['id'] ?>">Move <?= e($app['job_title']) ?> to</label>
                    <select class="select" id="mv-<?= (int) $app['id'] ?>" name="status">
                        <?php foreach ($statuses as $k => $l): ?><option value="<?= e($k) ?>" <?= $k === $key ? 'selected' : '' ?>><?= $k === $key ? 'Move to…' : e($l) ?></option><?php endforeach ?>
                    </select>
                    <button class="btn btn-secondary btn-sm" type="submit" data-move-submit>Move</button>
                </form>
            </div>
        <?php endforeach ?>
        <p class="small muted" data-empty <?= $byStatus[$key] ? 'hidden' : '' ?>>None</p>
        </div>
    </section>
<?php endforeach ?>
</div>

<dialog class="ai-dialog" data-applied-dialog aria-labelledby="applied-dlg-title">
    <form method="dialog" class="ai-dlg-inner">
        <div class="ai-dlg-head"><h2 id="applied-dlg-title">When did you apply?</h2><button type="submit" value="cancel" class="icon-btn" aria-label="Cancel">✕</button></div>
        <div class="ai-dlg-body">
            <p class="small text-2 mb-1" data-applied-for></p>
            <label class="label" for="applied-date">Date applied</label>
            <input class="input" type="date" id="applied-date" data-applied-date style="max-width:220px">
            <div class="form-actions">
                <button class="btn btn-primary" type="submit" value="date">Save date</button>
                <button class="btn btn-secondary" type="submit" value="today">Use today</button>
                <button class="btn btn-ghost" type="submit" value="cancel">Cancel</button>
            </div>
        </div>
    </form>
</dialog>
