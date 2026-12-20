<?php
/** Shown where an AI panel would be, so users can see why it is missing and how to turn it on. */
$aiSt = \App\Services\AI\AIService::status((int) \App\Core\Auth::id());
if (!$aiSt['available'] && (\App\Services\AI\AIService::globallyEnabled() || \App\Core\Auth::isAdmin())): ?>
<div class="alert alert-info mb-2"><?= icon('info') ?><div class="small"><strong>✨ AI suggestions are not available.</strong> <?= e($aiSt['reason']) ?>
    <a href="<?= url('settings') ?>#ai">Open AI settings</a><?php if (\App\Core\Auth::isAdmin()): ?> · <a href="<?= url('admin/ai') ?>">Admin → AI</a><?php endif ?></div></div>
<?php endif ?>
