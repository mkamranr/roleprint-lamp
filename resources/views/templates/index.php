<div class="page-head"><div><h1>Templates</h1><p class="lead">Every template is generated from the same content. Switch at any time without retyping.</p></div></div>
<div class="filters"><?php foreach ($categories as $k => $label): ?><a href="<?= url('templates', $k === 'all' ? [] : ['category' => $k]) ?>" class="<?= $filter === $k ? 'active' : '' ?>"><?= e($label) ?></a><?php endforeach ?></div>
<h2 class="sr-only">All templates</h2>
<div class="resume-grid">
<?php foreach ($templates as $slug => $t): ?>
    <article class="tpl-card card flush">
        <div class="tpl-preview"><iframe src="<?= url("templates/$slug/sample") ?>" loading="lazy" tabindex="-1" title="<?= e($t['name']) ?> sample"></iframe></div>
        <div class="body">
            <div class="row between"><h3 class="mb-0"><?= e($t['name']) ?></h3><span class="badge <?= $t['ats_level'] === 'strong' ? 'badge-success' : ($t['ats_level'] === 'moderate' ? 'badge-warning' : 'badge-danger') ?>"><?= e(\App\Services\Templates::atsLabel($t['ats_level'])) ?></span></div>
            <p class="small text-2 mt-1"><?= e($t['description']) ?></p>
            <p class="small muted"><?= e($t['style']) ?> · Best for <?= e(strtolower($t['use'])) ?></p>
            <?php if (!empty($t['ats_alternative'])): ?><p class="small" style="color:var(--warning)"><?= icon('alert', 14) ?> Two-column layouts can be read out of order by some application systems. Exports offer an ATS-friendly alternative.</p><?php endif ?>
            <a class="btn btn-soft btn-sm" href="<?= url('resumes', ['template' => $slug]) ?>#new">Use this template</a>
        </div>
    </article>
<?php endforeach ?>
</div>
<p class="small muted mt-3">“ATS-oriented” means a simple, single-column structure with standard headings that common applicant tracking systems read reliably. No template can guarantee how a specific employer's system behaves.</p>
