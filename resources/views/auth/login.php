<h1>Welcome back</h1>
<p class="muted mb-3">Sign in to continue building your next move.</p>
<form method="post" action="<?= url('login') ?>" novalidate>
    <?= csrf_field() ?>
    <?= field('email', 'Email', ['type' => 'email', 'required' => true, 'attrs' => 'autocomplete="email" autofocus']) ?>
    <?= field('password', 'Password', ['type' => 'password', 'required' => true, 'attrs' => 'autocomplete="current-password"']) ?>
    <div class="row between mb-2"><span></span><a href="<?= url('forgot-password') ?>" class="small">Forgot password?</a></div>
    <button class="btn btn-primary btn-block btn-lg" type="submit">Sign in</button>
</form>
<?php if (config('app.demo_mode')): ?>
<div class="divider">or</div>
<form method="post" action="<?= url('demo') ?>"><?= csrf_field() ?><button class="btn btn-secondary btn-block" type="submit"><?= icon('sparkles', 16) ?> Explore with sample data</button></form>
<?php endif ?>
<p class="mt-3 small muted">New here? <a href="<?= url('register') ?>">Create a free account</a></p>
