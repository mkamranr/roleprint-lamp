<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? app_name()) ?> · <?= e(app_name()) ?></title>
<meta name="description" content="<?= e(app_name()) ?> — one career profile, every application tailored honestly.">
<meta name="csrf-token" content="<?= e(\App\Core\Csrf::token()) ?>">
<meta name="app-url" content="<?= e(rtrim(url(), '/')) ?>">
<link rel="icon" type="image/png" href="<?= asset('img/favicon.png') ?>">
<link rel="preload" href="<?= url('assets/fonts/Inter-400.ttf') ?>" as="font" type="font/ttf" crossorigin>
<link rel="stylesheet" href="<?= asset('css/app.css') ?>">
<script src="<?= asset('js/app.js') ?>" defer></script>
