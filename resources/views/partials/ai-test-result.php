<?php $aiTest = \App\Core\Session::getFlash('ai_test'); if (is_array($aiTest)): ?>
<div class="alert <?= $aiTest['ok'] ? 'alert-success' : 'alert-error' ?>" role="status"><?= icon($aiTest['ok'] ? 'check' : 'alert') ?><div>
    <strong><?= e($aiTest['message']) ?></strong>
    <?php if ($aiTest['details']): ?><ul class="small mb-0 mt-1"><?php foreach ($aiTest['details'] as $d): ?><li><?= e($d) ?></li><?php endforeach ?></ul><?php endif ?>
</div></div>
<?php endif ?>
