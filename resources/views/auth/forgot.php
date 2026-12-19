<h1>Reset your password</h1>
<p class="muted mb-3">Enter your account email and we'll send a single-use link that expires in 60 minutes.</p>
<form method="post" action="<?= url('forgot-password') ?>" novalidate>
    <?= csrf_field() ?>
    <?= field('email', 'Email', ['type' => 'email', 'required' => true, 'attrs' => 'autocomplete="email" autofocus']) ?>
    <button class="btn btn-primary btn-block btn-lg" type="submit">Send reset link</button>
</form>
<p class="mt-3 small"><a href="<?= url('login') ?>"><?= icon('arrow-left', 14) ?> Back to sign in</a></p>
