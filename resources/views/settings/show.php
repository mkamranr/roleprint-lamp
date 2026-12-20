<div class="page-head"><div><h1>Settings</h1><p class="lead">Your account, preferences and data.</p></div></div>
<div class="settings-layout">
<nav class="settings-nav" aria-label="Settings sections"><a href="#account">Account</a><a href="#password">Password</a><a href="#preferences">Preferences</a><a href="#ai">AI assistance</a><a href="#plan">Plan</a><a href="#data">Your data</a></nav>
<div class="stack settings-body">
<section class="card" id="account"><div class="card-head"><h2>Account</h2></div>
    <form method="post" action="<?= url('settings/account') ?>"><?= csrf_field() ?>
        <div class="form-grid">
            <div class="col-6"><?= field('name', 'Name', ['required' => true, 'value' => $user['name']]) ?></div>
            <div class="col-6"><?= field('email', 'Email', ['type' => 'email', 'required' => true, 'value' => $user['email'], 'help' => $user['email_verified_at'] ? 'Verified' : 'Not verified yet']) ?></div>
            <div class="col-6"><?= field('current_password', 'Current password (only to change email)', ['type' => 'password', 'attrs' => 'autocomplete="current-password"']) ?></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Save account</button></div>
    </form>
</section>
<section class="card" id="password"><div class="card-head"><h2>Password &amp; sessions</h2></div>
    <form method="post" action="<?= url('settings/password') ?>"><?= csrf_field() ?>
        <div class="form-grid">
            <div class="col-4"><?= field('current_password', 'Current password', ['type' => 'password', 'id' => 'pw_current', 'required' => true, 'attrs' => 'autocomplete="current-password"']) ?></div>
            <div class="col-4"><?= field('password', 'New password', ['type' => 'password', 'required' => true, 'help' => 'At least 10 characters.', 'attrs' => 'autocomplete="new-password" minlength="10"']) ?></div>
            <div class="col-4"><?= field('password_confirmation', 'Confirm new password', ['type' => 'password', 'required' => true, 'attrs' => 'autocomplete="new-password"']) ?></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Change password</button></div>
    </form>
    <form class="row between wrap mt-3" method="post" action="<?= url('settings/logout-everywhere') ?>" data-confirm="Sign out on every device, including this one?"><?= csrf_field() ?>
        <span class="small text-2">Lost a device or used a shared computer? Sign out everywhere.</span><button class="btn btn-secondary btn-sm" type="submit"><?= icon('logout', 14) ?> Sign out everywhere</button>
    </form>
</section>
<section class="card" id="preferences"><div class="card-head"><h2>Preferences</h2></div>
    <form method="post" action="<?= url('settings/preferences') ?>"><?= csrf_field() ?>
        <div class="form-grid">
            <div class="col-4"><?= field('default_country_code', 'Default country', ['type' => 'select', 'options' => ['' => '—'] + $countries, 'value' => $settings['default_country_code'] ?? '']) ?></div>
            <div class="col-4"><?= field('career_stage', 'Career stage', ['type' => 'select', 'options' => ['' => '—'] + array_map(fn ($s) => is_array($s) ? $s['label'] : $s, $stages), 'value' => $settings['career_stage'] ?? '']) ?></div>
            <div class="col-4"><?= field('preferred_language', 'Spelling', ['type' => 'select', 'options' => ['en-US' => 'US English', 'en-GB' => 'UK English'], 'value' => $settings['preferred_language'] ?? 'en-US']) ?></div>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit">Save preferences</button></div>
    </form>
</section>
<section class="card" id="ai"><div class="card-head"><h2>AI assistance</h2><span class="badge <?= $ai['available'] ? 'badge-success' : '' ?>"><?= $ai['available'] ? 'Available' : 'Off' ?></span></div>
    <p class="text-2">Optional. When on, you'll see “Suggest wording” buttons in the editor and cover-letter helpers in the application tracker. Before anything is sent you'll see exactly what will be sent and to which provider. Your name and contact details are never sent, and nothing changes until you pick a suggestion. Suggestions that add numbers or skills not in your profile are discarded automatically.</p>
    <?php if (!$aiGlobal): ?><div class="alert alert-info"><?= icon('info') ?><div>AI assistance is turned off on this site by the administrator.</div></div><?php else: ?>
    <form method="post" action="<?= url('settings/ai') ?>" class="row between wrap"><?= csrf_field() ?>
        <label class="check"><input type="hidden" name="ai_enabled" value="0"><input type="checkbox" name="ai_enabled" value="1" <?= (int) ($settings['ai_enabled'] ?? 0) ? 'checked' : '' ?>> <span>Turn on AI assistance for my account</span></label>
        <button class="btn btn-secondary btn-sm" type="submit">Save</button>
    </form>
    <?php include __DIR__ . '/../partials/ai-test-result.php'; ?>
    <?php if (!$ai['available'] && (int) ($settings['ai_enabled'] ?? 0)): ?><p class="small" style="color:var(--warning)"><?= icon('alert', 14) ?> <?= e($ai['reason']) ?></p><?php endif ?>
    <p class="small muted mt-2 mb-0">Used today: <?= (int) $aiUsed ?> of <?= (int) \App\Services\AI\AIService::dailyLimit($ai['scope'] ?? ($aiOwn['exists'] ? 'user' : 'global')) ?> requests<?= $ai['scope'] === 'user' ? ' (your own key)' : '' ?>.</p>
    <?php if (config('ai.allow_user_keys')): ?>
    <details class="mt-3" <?= $aiOwn['exists'] || errors('api_key') || errors('base_url') || errors('model') ? 'open' : '' ?>><summary><strong>Use my own provider key</strong> <span class="small muted">(optional; overrides the site's provider)</span></summary>
        <p class="small text-2 mt-2">Requests then go directly from our server to your provider and are billed to your account there.</p>
        <form method="post" action="<?= url('settings/ai') ?>" data-ai-form><?= csrf_field() ?><input type="hidden" name="ai_enabled" value="1">
            <?php $s = $aiOwn; $trusted = false; $global = false; include __DIR__ . '/../partials/ai-provider-form.php'; ?>
            <div class="form-actions"><button class="btn btn-primary" type="submit">Save my provider</button><button class="btn btn-secondary" type="submit" formaction="<?= url('settings/ai/test') ?>">Save &amp; test connection</button></div>
        </form>
        <?php if ($aiOwn['exists']): ?><form method="post" action="<?= url('settings/ai/delete') ?>" data-confirm="Remove your saved AI key?"><?= csrf_field() ?><button class="btn btn-danger-ghost btn-sm" type="submit"><?= icon('trash', 14) ?> Remove my key</button></form><?php endif ?>
    </details>
    <?php endif ?>
    <?php endif ?>
</section>
<section class="card tinted" id="plan"><div class="card-head"><h2>Plan</h2><span class="badge badge-violet">Early access</span></div>
    <p class="text-2">Everything is free during early access, including unlimited resumes, job matches and exports. Exports never carry a watermark and you can always download your data.</p>
</section>
<section class="card" id="data"><div class="card-head"><h2>Your data</h2></div>
    <div class="row between wrap"><div><strong>Download everything</strong><p class="small text-2 mb-0">Profile, resumes with full version history, job descriptions and applications as JSON.</p></div><a class="btn btn-secondary" href="<?= url('settings/export') ?>"><?= icon('download', 15) ?> Export my data</a></div>
    <p class="small text-2 mt-3">Uploaded resume files: <?= (int) $uploads ?> stored privately, deleted automatically after <?= (int) $retention ?> days. <a href="<?= url('import') ?>">Manage uploads</a></p>
    <details class="mt-3"><summary style="color:var(--danger);font-weight:600">Delete my account</summary>
        <form class="mt-2" method="post" action="<?= url('settings/delete-account') ?>"><?= csrf_field() ?>
            <div class="alert alert-error"><?= icon('alert') ?><div>This permanently deletes your account, profile, resumes, versions, job matches, applications and uploaded files. It cannot be undone. Consider exporting your data first.</div></div>
            <div class="form-grid">
                <div class="col-6"><?= field('current_password', 'Password', ['type' => 'password', 'id' => 'del_pw', 'required' => true, 'attrs' => 'autocomplete="current-password"']) ?></div>
                <div class="col-6"><?= field('confirm', 'Type DELETE to confirm', ['required' => true, 'attrs' => 'autocomplete="off"']) ?></div>
            </div>
            <button class="btn btn-danger" type="submit">Permanently delete my account</button>
        </form>
    </details>
</section>
</div>
</div>
