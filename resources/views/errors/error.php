<img src="<?= asset('img/mark.png') ?>" alt="" width="56" height="56">
<h1 class="mt-2"><?= $status === 404 ? 'Page not found' : ($status === 403 ? 'Access denied' : ($status === 419 ? 'Session expired' : ($status === 429 ? 'Slow down' : 'Something went wrong'))) ?></h1>
<p class="muted mt-1"><?= e($message) ?></p>
<a class="btn btn-primary mt-2" href="<?= url(\App\Core\Auth::check() ? 'dashboard' : '/') ?>">Go back home</a>
