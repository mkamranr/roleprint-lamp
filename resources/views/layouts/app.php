<?php
$user = \App\Core\Auth::user();
$nav ??= '';
$initials = implode('', array_map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)), array_slice(preg_split('/\s+/', trim($user['name'] ?? '?')) ?: ['?'], 0, 2)));
$items = [
    ['dashboard', '/dashboard', 'home', 'Dashboard'],
    ['profile', '/profile', 'user', 'My Career Profile'],
    ['resumes', '/resumes', 'file', 'My Resumes'],
    ['jobmatch', '/job-match', 'target', 'Job Match Studio'],
    ['applications', '/applications', 'briefcase', 'Application Tracker'],
    ['templates', '/templates', 'layout', 'Templates'],
    ['countries', '/countries', 'globe', 'Country Lens'],
    ['settings', '/settings', 'settings', 'Settings'],
];
?><!DOCTYPE html>
<html lang="en">
<head><?php include __DIR__ . '/head.php'; ?></head>
<body class="<?= e($bodyClass ?? '') ?>">
<a class="skip-link" href="#main">Skip to content</a>
<div class="shell">
    <aside class="sidebar" id="sidebar" aria-label="Main navigation">
        <a class="brand" href="<?= url('dashboard') ?>"><img class="brand-mark" src="<?= asset('img/mark.png') ?>" alt=""><span><?= e(app_name()) ?></span></a>
        <nav class="nav">
            <?php foreach ($items as [$key, $href, $ic, $label]): ?>
                <a href="<?= url($href) ?>" class="<?= $nav === $key ? 'active' : '' ?>" <?= $nav === $key ? 'aria-current="page"' : '' ?>><?= icon($ic, 19) ?><span><?= e($label) ?></span></a>
            <?php endforeach ?>
            <?php if (\App\Core\Auth::isAdmin()): ?>
                <div class="nav-label">Administration</div>
                <a href="<?= url('admin') ?>" class="<?= $nav === 'admin' ? 'active' : '' ?>"><?= icon('shield', 19) ?><span>Admin Console</span></a>
            <?php endif ?>
        </nav>
        <div class="promo mt-3">
            <span class="sparkle"><?= icon('sparkles', 22) ?></span>
            <h4>Unlock more with <?= e(app_name()) ?> Plus</h4>
            <p>Paid plans are coming later. Everything is free during early access — including exports and data deletion, always.</p>
            <a href="<?= url('settings') ?>#plan" class="btn btn-primary btn-sm">View plans</a>
        </div>
    </aside>
    <div class="main">
        <header class="topbar">
            <button class="icon-btn menu-toggle" type="button" data-toggle-sidebar aria-controls="sidebar" aria-label="Open navigation"><?= icon('menu') ?></button>
            <a class="icon-btn" href="<?= url('applications') ?>" aria-label="Applications"><?= icon('bell', 19) ?></a>
            <details class="user-menu">
                <summary><span class="avatar" aria-hidden="true"><?= e($initials) ?></span><span class="name"><?= e($user['name'] ?? '') ?></span><span class="sr-only">, account menu</span><?= icon('chevron-down', 16) ?></summary>
                <div class="dropdown">
                    <div class="meta"><strong class="text-2"><?= e($user['name'] ?? '') ?></strong><br><?= e($user['email'] ?? '') ?></div>
                    <a href="<?= url('profile') ?>"><?= icon('user', 16) ?> Career Profile</a>
                    <a href="<?= url('settings') ?>"><?= icon('settings', 16) ?> Settings</a>
                    <a href="<?= url('help') ?>"><?= icon('help-circle', 16) ?> Help</a>
                    <form method="post" action="<?= url('logout') ?>"><?= csrf_field() ?><button type="submit"><?= icon('log-out', 16) ?> Sign out</button></form>
                </div>
            </details>
        </header>
        <main class="content" id="main" tabindex="-1">
            <?php if ($user && !$user['email_verified_at'] && empty($bodyClass)): ?>
                <div class="alert alert-info"><?= icon('mail') ?><div>Please verify your email address (<?= e($user['email']) ?>). <form class="inline-form" method="post" action="<?= url('verify-email/resend') ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm" type="submit">Resend link</button></form></div></div>
            <?php endif ?>
            <?php if (empty($bodyClass) && \App\Core\Auth::isAdmin() && ($title ?? '') !== 'Updates' &&($upd = \App\Services\Updater::available())): ?>
                <div class="alert alert-info" data-update-banner><?= icon('download') ?><div>Roleprint <?= e($upd['version']) ?> is available. <a href="<?= url('admin/updates') ?>">See what’s new and update</a></div></div>
            <?php endif ?>
            <?php if (empty($bodyClass)) { include __DIR__ . '/../partials/flash.php'; } ?>
            <?= $content ?>
        </main>
    </div>
</div>
</body>
</html>
