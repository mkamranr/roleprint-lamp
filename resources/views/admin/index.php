<div class="page-head"><div><h1>Admin</h1><p class="lead">Operational overview. Resume content is never shown here.</p></div></div>
<?php $current = 'admin'; include __DIR__ . '/_nav.php'; ?>
<div class="kpis">
<?php foreach ($stats as $label => $n): ?><div class="kpi"><strong><?= number_format($n) ?></strong><span><?= e($label) ?></span></div><?php endforeach ?>
<div class="kpi"><strong><?= number_format($exports) ?></strong><span>Exports (30 days)</span></div>
</div>

<div class="grid grid-2 mt-3">
  <div class="card">
    <div class="card-head row" style="justify-content:space-between;flex-wrap:wrap;gap:8px">
      <h2>Activation</h2>
      <nav class="filters" aria-label="Time window"><?php foreach ([7, 30, 90, 365] as $d): ?><a href="<?= url('admin', ['days' => $d]) ?>" class="<?= $days === $d ? 'active' : '' ?>"<?= $days === $d ? ' aria-current="page"' : '' ?>><?= $d ?> days</a><?php endforeach ?></nav>
    </div>
    <p class="muted small">Of the people who signed up in the last <?= (int) $days ?> days, how many reached each step. Counted from existing records; nothing extra is tracked.</p>
    <?php $top = max(1, reset($funnel)); ?>
    <table class="table funnel"><caption class="sr-only">Activation funnel</caption>
    <tbody><?php foreach ($funnel as $label => $n): $pct = (int) round($n / $top * 100); ?><tr>
      <th scope="row"><?= e($label) ?></th>
      <td style="width:45%"><div class="bar" aria-hidden="true"><span style="width:<?= $pct ?>%"></span></div></td>
      <td class="num"><?= number_format($n) ?></td><td class="num muted"><?= $pct ?>%</td>
    </tr><?php endforeach ?></tbody></table>
  </div>
  <div class="card">
    <div class="card-head"><h2>Site status</h2></div>
    <?php if ($maintenance): ?>
      <div class="alert alert-warning"><?= icon('alert') ?><div><b>Maintenance mode is on.</b> Visitors see a "back shortly" page. Administrators can use the site normally.</div></div>
      <form method="post" action="<?= url('admin/maintenance') ?>"><?= csrf_field() ?><input type="hidden" name="on" value="0"><button class="btn btn-primary" type="submit">Turn maintenance mode off</button></form>
    <?php else: ?>
      <p><span class="badge badge-success">Open</span> The site is available to everyone.</p>
      <p class="muted small">Turn on maintenance mode while updating or restoring a backup. Signed-in users see a "back shortly" page; nothing is lost.</p>
      <form method="post" action="<?= url('admin/maintenance') ?>" data-confirm="Turn on maintenance mode? Only administrators will be able to use the site."><?= csrf_field() ?><input type="hidden" name="on" value="1"><button class="btn btn-secondary" type="submit">Turn maintenance mode on</button></form>
    <?php endif ?>
  </div>
</div>
