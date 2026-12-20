<?php

declare(strict_types=1);

namespace App\Modules\Admin;

use App\Core\Audit;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Controller;
use App\Services\CountryPacks;

final class AdminController extends Controller
{
    public function index(Request $request): Response
    {
        $count = fn (string $sql) => (int) Database::value($sql);
        return $this->view('admin/index', [
            'title' => 'Admin',
            'nav' => 'admin',
            'stats' => [
                'Users' => $count('SELECT COUNT(*) FROM users'),
                'Active last 30 days' => (int) Database::value('SELECT COUNT(*) FROM users WHERE last_login_at > ?', [gmdate('Y-m-d H:i:s', time() - 86400 * 30)]),
                'Resumes' => $count('SELECT COUNT(*) FROM resumes'),
                'Job matches' => $count('SELECT COUNT(*) FROM job_match_reports'),
                'Applications' => $count('SELECT COUNT(*) FROM applications'),
                'Uploads stored' => $count('SELECT COUNT(*) FROM uploads'),
            ],
            'exports' => (int) Database::value("SELECT COUNT(*) FROM audit_logs WHERE action = 'resume.exported' AND created_at > ?", [gmdate('Y-m-d H:i:s', time() - 86400 * 30)]),
            'funnel' => self::funnel((int) ($request->query('days') ?: 30)),
            'days' => (int) ($request->query('days') ?: 30),
            'maintenance' => \App\Core\Flags::enabled('maintenance'),
        ]);
    }

    /**
     * Activation funnel for users who signed up in the window (spec §20). Built from existing
     * records (counts of users), so no extra tracking and never any resume content.
     */
    private static function funnel(int $days): array
    {
        $days = in_array($days, [7, 30, 90, 365], true) ? $days : 30;
        $since = gmdate('Y-m-d H:i:s', time() - 86400 * $days);
        $cohort = 'SELECT id FROM users WHERE created_at > ? AND deleted_at IS NULL';
        $n = fn (string $sql) => (int) Database::value($sql, [$since]);
        return [
            'Signed up' => $n("SELECT COUNT(*) FROM ($cohort) c"),
            'Finished onboarding' => $n("SELECT COUNT(*) FROM users WHERE created_at > ? AND deleted_at IS NULL AND onboarded_at IS NOT NULL"),
            'Created a resume' => $n("SELECT COUNT(DISTINCT user_id) FROM resumes WHERE user_id IN ($cohort)"),
            'Exported a resume' => $n("SELECT COUNT(DISTINCT user_id) FROM audit_logs WHERE action = 'resume.exported' AND user_id IN ($cohort)"),
            'Ran a job match' => $n("SELECT COUNT(DISTINCT user_id) FROM job_match_reports WHERE user_id IN ($cohort)"),
            'Tracked an application' => $n("SELECT COUNT(DISTINCT user_id) FROM applications WHERE user_id IN ($cohort)"),
        ];
    }

    public function maintenance(Request $request): Response
    {
        $on = (bool) $request->input('on');
        \App\Core\Flags::set('maintenance', $on);
        Audit::log('admin.maintenance', null, null, ['on' => $on]);
        return $this->redirect('/admin')->with('success', $on ? 'Maintenance mode is on. Only administrators can use the site.' : 'Maintenance mode is off. The site is open again.');
    }

    public function testMail(Request $request): Response
    {
        \App\Core\RateLimiter::enforce('mailtest:' . $this->uid(), 5, 600);
        $to = (string) \App\Core\Auth::user()['email'];
        $ok = \App\Core\Mailer::send($to, 'Test email from ' . app_name(), "This is a test email from " . app_name() . " (Admin → Diagnostics).\n\nIf you received it, outgoing email works.");
        $driver = (string) config('mail.driver');
        return $this->redirect('/admin/diagnostics')->with($ok ? 'success' : 'error', match (true) {
            !$ok => 'The test email could not be sent. Check the MAIL_* settings in .env; details are in the error log (Admin → Logs).',
            $driver === 'log' => "MAIL_DRIVER is 'log', so the email was written to storage/logs/mail.log instead of being sent. Set up SMTP in .env to send real email.",
            default => "Test email sent to $to. Check the inbox (and spam folder).",
        });
    }

    public function logs(Request $request): Response
    {
        $file = storage_path('logs/php-error.log');
        $lines = [];
        $size = 0;
        if (is_file($file)) {
            $size = (int) filesize($file);
            $fh = fopen($file, 'rb');
            // Read at most the last 256 KB.
            fseek($fh, max(0, $size - 262144));
            $chunk = (string) stream_get_contents($fh);
            fclose($fh);
            $lines = array_slice(preg_split('/\R/', rtrim($chunk)), -400);
            if ($size > 262144) {
                array_shift($lines); // probably a partial line
            }
        }
        return $this->view('admin/logs', ['title' => 'Error log', 'nav' => 'admin', 'lines' => array_reverse($lines), 'size' => $size]);
    }

    public function clearLogs(Request $request): Response
    {
        $file = storage_path('logs/php-error.log');
        if (is_file($file)) {
            file_put_contents($file, '');
        }
        Audit::log('admin.logs_cleared');
        return $this->redirect('/admin/logs')->with('success', 'Error log cleared.');
    }

    /** Spec §13: host diagnostics without shell access. */
    public function diagnostics(Request $request): Response
    {
        $checks = [];
        $checks[] = ['PHP version', PHP_VERSION, version_compare(PHP_VERSION, '8.2.0', '>=')];
        foreach (['pdo', 'pdo_mysql', 'mbstring', 'fileinfo', 'openssl', 'zip', 'xml', 'dom', 'gd', 'curl'] as $ext) {
            $checks[] = ["Extension: $ext", extension_loaded($ext) ? 'loaded' : 'missing', extension_loaded($ext) || in_array($ext, ['pdo_mysql', 'curl', 'gd'], true) && Database::driver() !== 'mysql'];
        }
        try {
            $checks[] = ['Database', Database::driver() . ' — connected', (bool) Database::value('SELECT 1')];
        } catch (\Throwable $e) {
            $checks[] = ['Database', 'Connection failed', false];
        }
        foreach (['storage/private/uploads', 'storage/cache', 'storage/logs', 'storage/sessions'] as $dir) {
            $checks[] = ["Writable: $dir", is_writable(base_path($dir)) ? 'writable' : 'not writable', is_writable(base_path($dir))];
        }
        foreach (['memory_limit', 'max_execution_time', 'upload_max_filesize', 'post_max_size'] as $ini) {
            $checks[] = ["php.ini $ini", (string) ini_get($ini), null];
        }
        $checks[] = ['APP_KEY set', config('app.key') ? 'yes' : 'no', (bool) config('app.key')];
        $checks[] = ['Debug mode', config('app.debug') ? 'ON' : 'off', !config('app.debug') || config('app.env') !== 'production'];
        $checks[] = ['Mail driver', (string) config('mail.driver'), null];
        $lastCron = Database::value("SELECT MAX(created_at) FROM audit_logs WHERE action = 'cron.run'");
        $checks[] = ['Last cron run', $lastCron ?: 'never (optional)', null];
        $checks[] = ['Pending background jobs', (string) Database::value("SELECT COUNT(*) FROM jobs WHERE status = 'pending'"), null];

        $pdf = null;
        if ($request->query('test') === 'pdf') {
            $t = microtime(true);
            try {
                $content = \App\Services\ResumeBuilder::sanitize(['contact' => ['name' => 'Diagnostics Test', 'email' => 'test@example.com'], 'sections' => [['type' => 'summary', 'text' => 'PDF and DOCX generation test.']]]);
                $bytes = \App\Services\Exporter::pdf($content);
                $docx = \App\Services\Exporter::docx($content);
                $pdf = ['ok' => strlen($bytes) > 1000 && strlen($docx) > 1000, 'ms' => (int) ((microtime(true) - $t) * 1000), 'pdf_bytes' => strlen($bytes), 'docx_bytes' => strlen($docx)];
            } catch (\Throwable $e) {
                $pdf = ['ok' => false, 'error' => $e->getMessage()];
            }
        }
        return $this->view('admin/diagnostics', ['title' => 'Diagnostics', 'nav' => 'admin', 'checks' => $checks, 'pdf' => $pdf, 'pending' => \App\Core\Migrator::pending(), 'version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: 'dev']);
    }

    /** Applies pending database migrations after an update, for hosts without SSH. */
    public function migrate(Request $request): Response
    {
        $ran = \App\Core\Migrator::run();
        Audit::log('admin.migrated', null, null, ['migrations' => $ran]);
        return $this->redirect('/admin/diagnostics')->with('success', $ran ? 'Database updated (' . count($ran) . ' change' . (count($ran) === 1 ? '' : 's') . ').' : 'The database is already up to date.');
    }

    public function users(Request $request): Response
    {
        $page = max(1, (int) $request->query('page', 1));
        $q = trim((string) $request->query('q', ''));
        $where = $q !== '' ? 'WHERE email LIKE ? OR name LIKE ?' : '';
        $params = $q !== '' ? ["%$q%", "%$q%"] : [];
        $users = Database::select("SELECT u.id, u.name, u.email, u.role, u.status, u.created_at, u.last_login_at, (SELECT COUNT(*) FROM resumes r WHERE r.user_id = u.id) AS resumes FROM users u $where ORDER BY u.id DESC LIMIT 50 OFFSET " . (($page - 1) * 50), $params);
        return $this->view('admin/users', ['title' => 'Users', 'nav' => 'admin', 'users' => $users, 'page' => $page, 'q' => $q]);
    }

    public function userStatus(Request $request, string $id): Response
    {
        if ((int) $id === $this->uid()) {
            throw new HttpException(422, 'You cannot change your own status.');
        }
        $status = $request->str('status') === 'suspended' ? 'suspended' : 'active';
        Database::execute('UPDATE users SET status = ?, session_version = session_version + 1, updated_at = ? WHERE id = ?', [$status, now(), (int) $id]);
        Audit::log('admin.user_status', 'user', (int) $id, ['status' => $status]);
        return $this->redirect('/admin/users')->with('success', 'User status updated.');
    }

    public function audit(Request $request): Response
    {
        $rows = Database::select('SELECT a.id, a.action, a.entity_type, a.entity_id, a.created_at, a.user_id, u.email FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 200');
        return $this->view('admin/audit', ['title' => 'Audit log', 'nav' => 'admin', 'rows' => $rows]);
    }

    public function countryPacks(Request $request): Response
    {
        return $this->view('admin/country-packs', ['title' => 'Country packs', 'nav' => 'admin', 'packs' => CountryPacks::all()]);
    }

    /** Spec §12: global AI provider, enable/disable, limits and usage. */
    public function ai(Request $request): Response
    {
        $since = gmdate('Y-m-d H:i:s', time() - 86400 * 30);
        return $this->view('admin/ai', [
            'title' => 'AI settings',
            'nav' => 'admin',
            'globalEnabled' => \App\Services\AI\AIService::globallyEnabled(),
            'envEnabled' => (bool) config('ai.enabled'),
            'settings' => \App\Services\AI\ProviderSettings::view(\App\Services\AI\AIService::globalSettings()),
            'usage' => Database::select('SELECT action_type, status, COUNT(*) AS n, SUM(input_tokens) AS input_tokens, SUM(output_tokens) AS output_tokens FROM ai_usage WHERE created_at > ? GROUP BY action_type, status ORDER BY action_type, status', [$since]),
            'users' => (int) Database::value('SELECT COUNT(*) FROM user_settings WHERE ai_enabled = 1'),
        ]);
    }

    public function saveAi(Request $request): Response
    {
        $on = $request->bool('feature_enabled') ? 1 : 0;
        if (Database::value("SELECT id FROM feature_flags WHERE flag_key = 'ai'")) {
            Database::execute("UPDATE feature_flags SET is_enabled = ?, updated_at = ? WHERE flag_key = 'ai'", [$on, now()]);
        } else {
            Database::insert('feature_flags', ['flag_key' => 'ai', 'is_enabled' => $on, 'updated_at' => now()]);
        }
        if ($request->str('provider') !== '') {
            \App\Services\AI\ProviderSettings::save('global', null, $request->all(), true);
        }
        Audit::log('admin.ai_settings', null, null, ['feature_enabled' => $on]);
        return $this->redirect('/admin/ai')->with('success', 'AI settings saved.');
    }

    /** Saves the form, then sends one tiny request with the site-wide provider. */
    public function testAi(Request $request): Response
    {
        $this->saveAi($request);
        $row = \App\Services\AI\AIService::globalSettings();
        $result = $row ? \App\Services\AI\AIService::test($row) : ['ok' => false, 'message' => 'Choose a provider and enter an API key first.', 'details' => []];
        if ($row && !$row['is_enabled']) {
            $result['details'][] = 'Note: “Offer this provider to users” is not ticked, so users cannot use it yet.';
        }
        Audit::log('admin.ai_test', null, null, ['ok' => $result['ok']]);
        \App\Core\Session::flash('ai_test', $result);
        return $this->redirect('/admin/ai');
    }
}
