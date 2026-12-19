<!DOCTYPE html>
<html lang="en">
<head><?php include __DIR__ . '/head.php'; ?></head>
<body>
<div class="auth-wrap <?= e($authClass ?? '') ?>">
    <section class="auth-side" aria-hidden="true">
        <a class="brand" href="<?= url('/') ?>" style="color:#fff" tabindex="-1"><img class="brand-mark" src="<?= asset('img/mark.png') ?>" alt=""> <?= e(app_name()) ?></a>
        <div>
            <h2>One career profile. Every application, tailored honestly.</h2>
            <ul class="points">
                <li><?= icon('fingerprint') ?> Keep your full career history once — reuse it everywhere.</li>
                <li><?= icon('target') ?> See which job requirements your experience truly supports.</li>
                <li><?= icon('globe') ?> Adapt for the UK, UAE, Germany and more with transparent rules.</li>
                <li><?= icon('shield') ?> Private by default. AI is optional and never invents experience.</li>
            </ul>
        </div>
        <p class="small"><?= e(config('app.tagline')) ?></p>
    </section>
    <main class="auth-main" id="main">
        <div class="auth-card">
            <a href="<?= url('/') ?>"><img class="logo-full" src="<?= asset('img/logo-full.webp') ?>" alt="<?= e(app_name()) ?> — <?= e(config('app.tagline')) ?>"></a>
            <?php include __DIR__ . '/../partials/flash.php'; ?>
            <?= $content ?>
        </div>
        <p class="small muted auth-links"><a href="<?= url('privacy') ?>">Privacy</a> · <a href="<?= url('terms') ?>">Terms</a> · <a href="<?= url('help') ?>">Help</a></p>
    </main>
</div>
</body>
</html>
