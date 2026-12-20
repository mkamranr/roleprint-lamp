<?php

declare(strict_types=1);

namespace App\Modules\Settings;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\ValidationException;
use App\Modules\Controller;
use App\Modules\Dashboard\DashboardController;
use App\Services\CountryPacks;
use App\Services\ProfileRepository;
use App\Services\ProfileSections;

final class SettingsController extends Controller
{
    public function show(Request $request): Response
    {
        $uid = $this->uid();
        return $this->view('settings/show', [
            'title' => 'Settings',
            'nav' => 'settings',
            'user' => Auth::user(),
            'settings' => Database::first('SELECT * FROM user_settings WHERE user_id = ?', [$uid]) ?? [],
            'countries' => CountryPacks::options(),
            'stages' => DashboardController::STAGES,
            'uploads' => (int) Database::value('SELECT COUNT(*) FROM uploads WHERE user_id = ?', [$uid]),
            'retention' => config('uploads.retention_days'),
            'ai' => \App\Services\AI\AIService::status($uid),
            'aiGlobal' => \App\Services\AI\AIService::globallyEnabled(),
            'aiOwn' => \App\Services\AI\ProviderSettings::view(\App\Services\AI\AIService::userSettings($uid)),
            'aiUsed' => \App\Services\AI\AIService::usedToday($uid),
        ]);
    }

    public function updateAccount(Request $request): Response
    {
        $uid = $this->uid();
        $data = Validator::validate($request->all(), ['name' => 'required|max:120', 'email' => 'required|email|max:190']);
        $email = mb_strtolower($data['email']);
        $user = Auth::user();
        if ($email !== $user['email']) {
            if (Database::value('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $uid])) {
                throw new ValidationException(['email' => ['That email address is already in use.']]);
            }
            if (!password_verify($request->str('current_password'), $user['password_hash'])) {
                throw new ValidationException(['current_password' => ['Enter your current password to change your email address.']]);
            }
        }
        Database::update('users', ['name' => $data['name'], 'email' => $email, 'email_verified_at' => $email === $user['email'] ? $user['email_verified_at'] : null, 'updated_at' => now()], ['id' => $uid]);
        if ($email !== $user['email']) {
            \App\Modules\Auth\AuthController::sendVerification(Database::first('SELECT * FROM users WHERE id = ?', [$uid]));
        }
        Audit::log('account.updated', 'user', $uid);
        return $this->redirect('/settings')->with('success', 'Account details saved.');
    }

    public function updatePassword(Request $request): Response
    {
        $uid = $this->uid();
        $user = Auth::user();
        if (!password_verify($request->str('current_password'), $user['password_hash'])) {
            throw new ValidationException(['current_password' => ['Your current password is incorrect.']]);
        }
        $data = Validator::validate($request->all(), ['password' => 'required|min:10|max:200|confirmed'], ['password' => 'New password']);
        Database::execute('UPDATE users SET password_hash = ?, session_version = session_version + 1, updated_at = ? WHERE id = ?', [password_hash($data['password'], PASSWORD_DEFAULT), now(), $uid]);
        // Keep this session signed in; others are signed out by the bumped session_version.
        Auth::login(Database::first('SELECT * FROM users WHERE id = ?', [$uid]));
        Audit::log('account.password_changed', 'user', $uid);
        return $this->redirect('/settings')->with('success', 'Password changed. Other devices have been signed out.');
    }

    public function updatePreferences(Request $request): Response
    {
        $uid = $this->uid();
        $data = Validator::validate($request->all(), [
            'default_country_code' => 'in:' . implode(',', array_keys(CountryPacks::all())),
            'career_stage' => 'in:' . implode(',', array_keys(DashboardController::STAGES)),
            'preferred_language' => 'required|in:en-US,en-GB',
        ]);
        Database::update('user_settings', $data + ['updated_at' => now()], ['user_id' => $uid]);
        return $this->redirect('/settings')->with('success', 'Preferences saved.');
    }

    /** AI-01: per-user switch, plus an optional own provider key. */
    public function updateAi(Request $request): Response
    {
        $uid = $this->uid();
        Database::update('user_settings', ['ai_enabled' => $request->bool('ai_enabled') ? 1 : 0, 'updated_at' => now()], ['user_id' => $uid]);
        if ($request->str('provider') !== '' && config('ai.allow_user_keys')) {
            \App\Services\AI\ProviderSettings::save('user', $uid, $request->all() + ['is_enabled' => 1], false);
            Audit::log('ai.settings_updated', 'user', $uid, ['scope' => 'user']);
        }
        return $this->redirect('/settings#ai')->with('success', 'AI settings saved.');
    }

    /** Saves the user's own provider, then sends one tiny request with it. */
    public function testAi(Request $request): Response
    {
        $uid = $this->uid();
        if (!config('ai.allow_user_keys') || !\App\Services\AI\AIService::globallyEnabled()) {
            return $this->redirect('/settings#ai');
        }
        $this->updateAi($request);
        $row = \App\Services\AI\AIService::userSettings($uid);
        if ($row && !\App\Core\RateLimiter::hit('ai-test:' . $uid, 5, 60)) {
            $result = ['ok' => false, 'message' => 'Too many tests in a short time. Please wait a minute.', 'details' => []];
        } else {
            $result = $row ? \App\Services\AI\AIService::test($row) : ['ok' => false, 'message' => 'Choose a provider and enter an API key first.', 'details' => []];
        }
        \App\Core\Session::flash('ai_test', $result);
        return $this->redirect('/settings#ai');
    }

    public function deleteAiKey(Request $request): Response
    {
        $uid = $this->uid();
        Database::execute("DELETE FROM ai_provider_settings WHERE scope = 'user' AND user_id = ?", [$uid]);
        Audit::log('ai.settings_updated', 'user', $uid, ['scope' => 'user', 'removed' => true]);
        return $this->redirect('/settings#ai')->with('success', 'Your AI provider key was removed.');
    }

    /** ACC-03: sign out all sessions. */
    public function logoutEverywhere(Request $request): Response
    {
        $uid = $this->uid();
        Database::execute('UPDATE users SET session_version = session_version + 1 WHERE id = ?', [$uid]);
        Audit::log('account.logout_all', 'user', $uid);
        Auth::logout();
        return $this->redirect('/login')->with('success', 'You have been signed out on all devices.');
    }

    /** ACC-06: full data export (free, always). */
    public function exportData(Request $request): Response
    {
        $uid = $this->uid();
        $user = Auth::user();
        $dna = ProfileRepository::load($uid);
        $export = [
            'exported_at' => now(),
            'account' => ['name' => $user['name'], 'email' => $user['email'], 'created_at' => $user['created_at']],
            'settings' => Database::first('SELECT default_country_code, career_stage, role_family, preferred_language FROM user_settings WHERE user_id = ?', [$uid]),
            'career_profile' => $dna,
            'resumes' => array_map(function ($r) use ($uid) {
                $r['content'] = json_decode($r['content_json'], true);
                unset($r['content_json']);
                $r['versions'] = array_map(function ($v) {
                    $v['content'] = json_decode($v['content_json'], true);
                    unset($v['content_json']);
                    return $v;
                }, Database::select('SELECT * FROM resume_versions WHERE user_id = ? AND resume_id = ?', [$uid, $r['id']]));
                return $r;
            }, Database::select('SELECT * FROM resumes WHERE user_id = ?', [$uid])),
            'job_descriptions' => Database::select('SELECT * FROM job_descriptions WHERE user_id = ?', [$uid]),
            'applications' => Database::select('SELECT * FROM applications WHERE user_id = ?', [$uid]),
            'uploads' => Database::select('SELECT original_filename, mime_type, size_bytes, status, created_at, expires_at FROM uploads WHERE user_id = ?', [$uid]),
            'ai_usage' => Database::select('SELECT provider, model, action_type, input_tokens, output_tokens, status, created_at FROM ai_usage WHERE user_id = ?', [$uid]),
        ];
        Audit::log('account.exported', 'user', $uid);
        return Response::download(json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'roleprint-data-export-' . date('Y-m-d') . '.json', 'application/json');
    }

    /** ACC-06: permanent deletion. All owned rows cascade; private files are removed. */
    public function deleteAccount(Request $request): Response
    {
        $uid = $this->uid();
        $user = Auth::user();
        if (!password_verify($request->str('current_password'), $user['password_hash']) || mb_strtolower($request->str('confirm')) !== 'delete') {
            throw new ValidationException(['confirm' => ['Type DELETE and enter your password to confirm.']]);
        }
        foreach (Database::select('SELECT stored_filename FROM uploads WHERE user_id = ?', [$uid]) as $u) {
            @unlink(storage_path('private/uploads/' . basename($u['stored_filename'])));
        }
        Database::transaction(function () use ($uid) {
            Database::execute('DELETE FROM ai_usage WHERE user_id = ?', [$uid]);
            Database::execute('DELETE FROM ai_provider_settings WHERE user_id = ?', [$uid]);
            Database::execute('DELETE FROM jobs WHERE user_id = ?', [$uid]);
            Database::execute('UPDATE audit_logs SET user_id = NULL, metadata_json = NULL WHERE user_id = ?', [$uid]);
            Database::execute('DELETE FROM users WHERE id = ?', [$uid]);
        });
        Audit::log('account.deleted', null, null, [], null);
        Auth::logout();
        Session::flash('success', 'Your account and all associated data have been permanently deleted.');
        return $this->redirect('/');
    }
}
