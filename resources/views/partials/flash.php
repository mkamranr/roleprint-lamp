<?php foreach (['success' => 'check-circle', 'error' => 'alert-circle', 'info' => 'info', 'warning' => 'alert'] as $type => $ic): if ($msg = flash($type)): ?>
<div class="alert alert-<?= $type ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>"><?= icon($ic) ?><div><?= e($msg) ?></div><button type="button" class="close" data-dismiss aria-label="Dismiss"><?= icon('x', 16) ?></button></div>
<?php endif; endforeach; ?>
<?php if (errors() && !isset($suppressErrorSummary)): ?>
<div class="alert alert-error" role="alert"><?= icon('alert-circle') ?><div>Please correct the highlighted fields.</div></div>
<?php endif ?>
