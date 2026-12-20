<div class="page-head"><div><h1>AI settings</h1><p class="lead">Optional. The whole product works without AI; failures never block editing or exports.</p></div></div>
<?php $current = 'admin/ai'; include __DIR__ . '/_nav.php'; ?>
<?php if (!$envEnabled): ?><div class="alert alert-warning"><?= icon('alert') ?><div><code>AI_ENABLED=false</code> in <code>.env</code> overrides everything here.</div></div><?php endif ?>
<?php include __DIR__ . '/../partials/ai-test-result.php'; ?>
<div class="grid grid-main">
<form class="card" method="post" action="<?= url('admin/ai') ?>" data-ai-form><?= csrf_field() ?>
    <div class="card-head"><h2>Site-wide provider</h2></div>
    <label class="check mb-2"><input type="hidden" name="feature_enabled" value="0"><input type="checkbox" name="feature_enabled" value="1" <?= $globalEnabled ? 'checked' : '' ?>> <span><strong>AI features enabled</strong> (kill switch for all users, including those with their own keys)</span></label>
    <label class="check mb-3"><input type="hidden" name="is_enabled" value="0"><input type="checkbox" name="is_enabled" value="1" <?= $settings['is_enabled'] ? 'checked' : '' ?>> <span>Offer this provider to users who turn AI on (costs are billed to the site)</span></label>
    <?php $s = $settings; $trusted = true; $global = true; include __DIR__ . '/../partials/ai-provider-form.php'; ?>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Save</button><button class="btn btn-secondary" type="submit" formaction="<?= url('admin/ai/test') ?>">Save &amp; test connection</button></div>
    <p class="small muted mb-0">Keys are encrypted with APP_KEY. If APP_KEY changes, saved keys must be re-entered.</p>
</form>
<aside class="stack">
    <div class="card"><h3>Usage — last 30 days</h3>
        <p class="small text-2"><?= (int) $users ?> users have AI turned on.</p>
        <?php if (!$usage): ?><p class="small muted mb-0">No requests yet.</p><?php else: ?>
        <div class="table-wrap"><table class="table"><thead><tr><th>Action</th><th>Status</th><th>#</th><th>Tokens</th></tr></thead><tbody>
        <?php foreach ($usage as $u): ?><tr><td><?= e($u['action_type']) ?></td><td><?= e($u['status']) ?></td><td><?= (int) $u['n'] ?></td><td class="nowrap small" title="input / output"><?= number_format((int) $u['input_tokens']) ?>/<?= number_format((int) $u['output_tokens']) ?></td></tr><?php endforeach ?>
        </tbody></table></div><?php endif ?>
        <p class="small muted mt-2 mb-0">Only metadata is stored: no prompts, resume text or responses.</p>
    </div>
</aside>
</div>
