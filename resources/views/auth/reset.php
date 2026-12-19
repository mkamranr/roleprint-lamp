<h1>Choose a new password</h1>
<p class="muted mb-3">Changing your password signs you out on every other device.</p>
<form method="post" action="<?= url('reset-password') ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <?= field('password', 'New password', ['type' => 'password', 'required' => true, 'help' => 'At least 10 characters.', 'attrs' => 'autocomplete="new-password" autofocus']) ?>
    <?= field('password_confirmation', 'Confirm new password', ['type' => 'password', 'required' => true, 'attrs' => 'autocomplete="new-password"']) ?>
    <button class="btn btn-primary btn-block btn-lg" type="submit">Update password</button>
</form>
