<h1>Let's set up your workspace</h1>
<p class="muted mb-3">Four quick choices tailor guidance to you. You can change them any time in Settings.</p>
<form method="post" action="<?= url('onboarding') ?>">
    <?= csrf_field() ?>
    <fieldset class="field">
        <legend class="label">1. Where are you applying?</legend>
        <div class="option-cards">
            <?php foreach ($countries as $code => $nameC): ?>
                <label class="option-card"><input type="radio" name="country" value="<?= e($code) ?>" <?= ($settings['default_country_code'] ?? '') === $code ? 'checked' : '' ?>><span><?= \App\Services\CountryPacks::flag($code) ?> <?= e($nameC) ?></span></label>
            <?php endforeach ?>
        </div>
        <div class="help">Sets default section order, date style and personal-detail guidance. Employer instructions always take precedence.</div>
    </fieldset>
    <fieldset class="field mt-3">
        <legend class="label">2. Career stage</legend>
        <div class="option-cards">
            <?php foreach ($stages as $k => $v): ?><label class="option-card"><input type="radio" name="career_stage" value="<?= e($k) ?>" <?= ($settings['career_stage'] ?? '') === $k ? 'checked' : '' ?>><span><?= e($v) ?></span></label><?php endforeach ?>
        </div>
    </fieldset>
    <div class="form-grid mt-3">
        <div class="col-6 field"><label class="label" for="role_family">3. Role family</label><select class="select" id="role_family" name="role_family"><option value="">Choose…</option><?php foreach ($families as $f): ?><option <?= ($settings['role_family'] ?? '') === $f ? 'selected' : '' ?>><?= e($f) ?></option><?php endforeach ?></select></div>
        <div class="col-6 field"><label class="label" for="preferred_language">4. English variant</label><select class="select" id="preferred_language" name="preferred_language"><option value="en-US">US English</option><option value="en-GB" <?= ($settings['preferred_language'] ?? '') === 'en-GB' ? 'selected' : '' ?>>UK English</option></select></div>
        <div class="col-12 field"><label class="label" for="headline">Your professional headline <span class="muted">(optional)</span></label><input class="input" id="headline" name="headline" placeholder="e.g. Senior Data Analyst" maxlength="160"></div>
    </div>
    <fieldset class="field mt-2">
        <legend class="label">How would you like to start?</legend>
        <div class="option-cards">
            <label class="option-card"><input type="radio" name="next" value="/import" checked><span><?= icon('upload', 16) ?> Import my existing resume</span></label>
            <label class="option-card"><input type="radio" name="next" value="/profile"><span><?= icon('edit', 16) ?> Start from scratch</span></label>
            <label class="option-card"><input type="radio" name="next" value="/dashboard"><span><?= icon('home', 16) ?> Just look around</span></label>
        </div>
    </fieldset>
    <div class="form-actions mt-3">
        <button class="btn btn-primary btn-lg" type="submit">Continue <?= icon('arrow-right', 16) ?></button>
        <button class="btn btn-ghost" type="submit" name="skip" value="1">Skip for now</button>
    </div>
</form>
