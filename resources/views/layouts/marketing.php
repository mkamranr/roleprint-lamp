<!DOCTYPE html>
<html lang="en">
<head><?php include __DIR__ . '/head.php'; ?></head>
<body style="background:#fff">
<header class="mk-nav">
    <a class="brand" href="<?= url('/') ?>" style="padding:0"><img class="brand-mark" src="<?= asset('img/mark.png') ?>" alt=""><span><?= e(app_name()) ?></span></a>
    <nav aria-label="Site"><a href="<?= url('/') ?>#features">Features</a><a href="<?= url('/') ?>#templates">Templates</a><a href="<?= url('/') ?>#privacy">Privacy &amp; AI</a><a href="<?= url('/') ?>#faq">FAQ</a></nav>
    <span class="spacer"></span>
    <?php if (\App\Core\Auth::check()): ?>
        <a class="btn btn-primary" href="<?= url('dashboard') ?>">Open dashboard</a>
    <?php else: ?>
        <a class="btn btn-ghost" href="<?= url('login') ?>">Sign in</a>
        <a class="btn btn-primary" href="<?= url('register') ?>">Get started free</a>
    <?php endif ?>
</header>
<main id="main">
    <div style="max-width:1200px;margin:0 auto;padding:0 32px"><?php include __DIR__ . '/../partials/flash.php'; ?></div>
    <?= $content ?>
</main>
<footer class="mk-footer">© <?= date('Y') ?> <?= e(app_name()) ?> · <a href="<?= url('privacy') ?>">Privacy</a> · <a href="<?= url('terms') ?>">Terms</a> · <a href="<?= url('help') ?>">Help</a> · <?= e(config('app.tagline')) ?></footer>
</body>
</html>
