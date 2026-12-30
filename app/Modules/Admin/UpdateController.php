<?php

declare(strict_types=1);

namespace App\Modules\Admin;

use App\Core\Audit;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Modules\Controller;
use App\Services\Updater;

/** Admin → Updates: find a new release on GitHub and install it with one click. */
final class UpdateController extends Controller
{
    public function index(Request $request): Response
    {
        $cache = Updater::cache();
        if ($cache['checked_at'] < time() - 86400 && config('app.updates_enabled', true)) {
            Updater::checkQuietly();
            $cache = Updater::cache();
        }
        $release = Updater::available();
        $state = Updater::state();
        return $this->view('admin/updates', [
            'title' => 'Updates',
            'nav' => 'admin',
            'version' => Updater::current(),
            'release' => $release,
            'cache' => $cache,
            'problems' => $release ? Updater::preflight($release) : [],
            'pendingFinish' => ($state['status'] ?? '') === 'installed',
            'failed' => ($state['status'] ?? '') === 'failed' ? $state : null,
            'undo' => Updater::undoable(),
            'interrupted' => Updater::interrupted(),
            'enabled' => (bool) config('app.updates_enabled', true),
        ]);
    }

    public function check(Request $request): Response
    {
        RateLimiter::enforce('update-check:' . $this->uid(), 10, 600);
        try {
            $release = Updater::check();
        } catch (\Throwable $e) {
            Updater::checkQuietly(); // records the error for the page
            return $this->redirect('/admin/updates')->with('error', 'Could not check for updates: ' . $e->getMessage());
        }
        return $this->redirect('/admin/updates')->with($release ? 'info' : 'success', $release ? "Roleprint {$release['version']} is available." : 'You have the latest version (' . Updater::current() . ').');
    }

    public function install(Request $request): Response
    {
        RateLimiter::enforce('update-install:' . $this->uid(), 3, 600);
        // Use GitHub's current answer (or the cached one), never addresses sent by the browser.
        try {
            $release = Updater::check() ?? Updater::available();
        } catch (\Throwable) {
            $release = Updater::available();
        }
        if (!$release) {
            return $request->wantsJson()
                ? Response::json(['message' => 'There is no newer version to install.'], 422)
                : $this->redirect('/admin/updates')->with('info', 'There is no newer version to install.');
        }
        // With JavaScript the page drives the steps one request at a time and shows progress.
        if ($request->wantsJson()) {
            try {
                return Response::json(Updater::start($release) + ['next_url' => url('admin/updates/next'), 'finish_url' => url('admin/update/finish')]);
            } catch (\Throwable $e) {
                return Response::json(['message' => 'The update was not started. Reason: ' . $e->getMessage()], 422);
            }
        }
        // Load what the rest of this request needs before the code folders are swapped.
        class_exists(Response::class);
        class_exists(Session::class);
        class_exists(Audit::class);
        try {
            Updater::install($release);
        } catch (\Throwable $e) {
            error_log('Update install failed: ' . $e);
            return $this->redirect('/admin/updates')->with('error', 'The update was not installed and the site is unchanged. Reason: ' . $e->getMessage());
        }
        // The next request runs on the new code and finishes the job (database update, maintenance off).
        return $this->redirect('/admin/update/finish');
    }

    /** Runs one step of a started update (called repeatedly by the Updates page). */
    public function next(Request $request): Response
    {
        class_exists(Response::class); // loaded before the swap step replaces the code
        class_exists(Session::class);
        try {
            return Response::json(Updater::next());
        } catch (\Throwable $e) {
            error_log('Update step failed: ' . $e);
            return Response::json(['status' => 'failed', 'percent' => 0, 'error' => $e->getMessage()], 500);
        }
    }

    public function finish(Request $request): Response
    {
        if ((Updater::state()['status'] ?? '') !== 'installed') {
            return $this->redirect('/admin/updates');
        }
        try {
            $r = Updater::finish();
        } catch (\Throwable $e) {
            return $this->redirect('/admin/updates')->with('error', $e->getMessage());
        }
        $n = count($r['migrations']);
        $db = $n ? " The database was updated ($n change" . ($n === 1 ? '' : 's') . ').' : '';
        return $this->redirect('/admin/updates')->with('success', "Updated from {$r['from']} to {$r['to']}.$db The backup made just before is in Admin → Backups.");
    }

    public function undo(Request $request): Response
    {
        try {
            $r = Updater::undo();
        } catch (\Throwable $e) {
            return $this->redirect('/admin/updates')->with('error', $e->getMessage());
        }
        return $this->redirect('/admin/updates')->with('success', "Version {$r['to']} is back in place." . ($r['restored'] ? ' The data was restored from the backup made before the update.' : ''));
    }
}
