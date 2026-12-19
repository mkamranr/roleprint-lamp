<?php

declare(strict_types=1);

namespace App\Modules\Admin;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\HttpException;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Modules\Controller;
use App\Services\BackupService;

/** Admin → Backups: create, download, delete and restore without shell access. */
final class BackupController extends Controller
{
    public function index(Request $request): Response
    {
        $lastAuto = null;
        foreach (BackupService::list() as $b) {
            if ($b['kind'] === 'Automatic') {
                $lastAuto = $b['created'];
                break;
            }
        }
        return $this->view('admin/backups', [
            'title' => 'Backups',
            'nav' => 'admin',
            'backups' => BackupService::list(),
            'lastAuto' => $lastAuto,
            'encrypted' => (string) config('app.backup_password', '') !== '',
            'daily' => (bool) config('app.backup_daily'),
            'keep' => (int) config('app.backup_keep', 7),
            'maxUpload' => ini_get('upload_max_filesize'),
        ]);
    }

    public function create(Request $request): Response
    {
        RateLimiter::enforce('backup:' . $this->uid(), 5, 600);
        @set_time_limit(300);
        $name = BackupService::create('manual');
        Audit::log('backup.created', null, null, ['backup' => $name]);
        return $this->redirect('/admin/backups')->with('success', "Backup created: $name. Download a copy and keep it somewhere other than this server.");
    }

    public function download(Request $request, string $name): Response
    {
        $name .= '.zip';
        $path = BackupService::path($name) ?? throw new HttpException(404);
        Audit::log('backup.downloaded', null, null, ['backup' => $name]);
        return Response::file($path, $name, 'application/zip');
    }

    public function delete(Request $request, string $name): Response
    {
        $name .= '.zip';
        $path = BackupService::path($name) ?? throw new HttpException(404);
        unlink($path);
        Audit::log('backup.deleted', null, null, ['backup' => $name]);
        return $this->redirect('/admin/backups')->with('success', 'Backup deleted.');
    }

    /** Restores from a stored backup (name) or an uploaded zip. Requires typing RESTORE. */
    public function restore(Request $request): Response
    {
        if (trim((string) $request->input('confirm')) !== 'RESTORE') {
            throw new ValidationException(['confirm' => ['Type RESTORE in capitals to confirm.']]);
        }
        RateLimiter::enforce('restore:' . $this->uid(), 3, 3600);
        @set_time_limit(600);

        $uploaded = null;
        $name = (string) $request->input('backup', '');
        if ($name !== '') {
            $path = BackupService::path($name) ?? throw new HttpException(404);
        } else {
            $file = $request->file('backup_file');
            if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                throw new ValidationException(['backup_file' => ['Choose a backup zip to upload, or pick one from the list. Large backups may exceed the host\'s upload limit (' . ini_get('upload_max_filesize') . ').']]);
            }
            $uploaded = BackupService::dir() . '/upload-' . bin2hex(random_bytes(6)) . '.zip';
            move_uploaded_file($file['tmp_name'], $uploaded);
            $path = $uploaded;
        }
        try {
            $manifest = BackupService::inspect($path);
            $safety = BackupService::create('prerestore');
            $result = BackupService::restore($path);
        } catch (\RuntimeException $e) {
            throw new ValidationException([$name !== '' ? 'confirm' : 'backup_file' => [$e->getMessage()]]);
        } finally {
            if ($uploaded) {
                @unlink($uploaded);
            }
        }
        $rows = array_sum($result['tables']);
        // Users and ids may have changed, so everyone (including this admin) signs in again.
        Audit::log('backup.restored', null, null, ['backup' => $name ?: 'uploaded file', 'from' => $manifest['created_at'], 'rows' => $rows, 'files' => $result['files'], 'safety_backup' => $safety], null);
        Auth::logout();
        return $this->redirect('/login')->with('success', "Restore complete: $rows records and {$result['files']} files from the backup of " . substr((string) $manifest['created_at'], 0, 16) . " UTC. Please sign in again. A backup of the data before the restore was saved as $safety.");
    }
}
