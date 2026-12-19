<h1>Create your account</h1>
<p class="muted mb-3">Build one career profile, then tailor it to every role.</p>
<form method="post" action="<?= url('register') ?>" novalidate>
    <?= csrf_field() ?>
    <?= field('name', 'Full name', ['required' => true, 'attrs' => 'autocomplete="name" autofocus']) ?>
    <?= field('email', 'Email', ['type' => 'email', 'required' => true, 'attrs' => 'autocomplete="email"']) ?>
    <?= field('password', 'Password', ['type' => 'password', 'required' => true, 'help' => 'At least 10 characters. A short phrase works well.', 'attrs' => 'autocomplete="new-password" minlength="10"']) ?>
    <?= field('password_confirmation', 'Confirm password', ['type' => 'password', 'required' => true, 'attrs' => 'autocomplete="new-password"']) ?>
    <div class="field <?= errors('terms') ? 'has-error' : '' ?>">
        <label class="check"><input type="checkbox" name="terms" value="1" <?= old('terms') ? 'checked' : '' ?>> <span class="small">I agree to the <a href="<?= url('terms') ?>" target="_blank" rel="noopener">terms of use</a> and have read the <a href="<?= url('privacy') ?>" target="_blank" rel="noopener">privacy policy</a>. My career data is stored only to provide the service and is never used to train AI models.</span></label>
        <?php if (errors('terms')): ?><div class="error"><?= e(errors('terms')) ?></div><?php endif ?>
    </div>
    <button class="btn btn-primary btn-block btn-lg" type="submit">Create account</button>
</form>
<p class="mt-3 small muted">Already have an account? <a href="<?= url('login') ?>">Sign in</a></p>
