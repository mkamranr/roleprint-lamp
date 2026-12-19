<?php

declare(strict_types=1);

namespace App\Modules\Dashboard;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Modules\Controller;
use App\Services\CountryPacks;
use App\Services\ProfileRepository;
use App\Services\ResumeRepository;

final class DashboardController extends Controller
{
    public const STAGES = ['student' => 'Student', 'graduate' => 'Graduate / early career', 'mid' => 'Mid-career', 'senior' => 'Senior / specialist', 'executive' => 'Executive', 'changer' => 'Career changer'];
    public const FAMILIES = ['Engineering & IT', 'Data & AI', 'Product & Design', 'Finance & Accounting', 'Sales & Marketing', 'Operations & Supply Chain', 'Healthcare', 'Education', 'Legal & Compliance', 'HR & People', 'Engineering (non-software)', 'Government & Public Sector', 'Other'];

    public function index(Request $request): Response
    {
        $uid = $this->uid();
        $dna = ProfileRepository::load($uid);
        $apps = Database::select('SELECT * FROM applications WHERE user_id = ? AND status NOT IN (?, ?) ORDER BY updated_at DESC LIMIT 4', [$uid, 'archived', 'rejected']);
        $stats = [
            'resumes' => (int) Database::value('SELECT COUNT(*) FROM resumes WHERE user_id = ? AND status = ?', [$uid, 'active']),
            'applications' => (int) Database::value('SELECT COUNT(*) FROM applications WHERE user_id = ?', [$uid]),
            'matches' => (int) Database::value('SELECT COUNT(*) FROM job_match_reports WHERE user_id = ?', [$uid]),
        ];
        return $this->view('dashboard/index', [
            'title' => 'Dashboard',
            'nav' => 'dashboard',
            'dna' => $dna,
            'completeness' => ProfileRepository::completeness($dna),
            'resumes' => array_slice(ResumeRepository::list($uid), 0, 4),
            'applications' => $apps,
            'stats' => $stats,
        ]);
    }

    public function onboarding(Request $request): Response
    {
        $settings = Database::first('SELECT * FROM user_settings WHERE user_id = ?', [$this->uid()]) ?? [];
        return $this->view('dashboard/onboarding', [
            'title' => 'Set up your workspace',
            'settings' => $settings,
            'countries' => CountryPacks::options(),
            'stages' => self::STAGES,
            'families' => self::FAMILIES,
        ], 'layouts/auth');
    }

    public function saveOnboarding(Request $request): Response
    {
        $uid = $this->uid();
        if ($request->str('skip') !== '1') {
            $data = Validator::validate($request->all(), [
                'country' => 'in:' . implode(',', array_keys(CountryPacks::all())),
                'career_stage' => 'in:' . implode(',', array_keys(self::STAGES)),
                'role_family' => 'max:60',
                'preferred_language' => 'in:en-US,en-GB',
                'headline' => 'max:160',
            ]);
            Database::update('user_settings', [
                'default_country_code' => $data['country'],
                'career_stage' => $data['career_stage'],
                'role_family' => $data['role_family'],
                'preferred_language' => $data['preferred_language'] ?? 'en-US',
                'updated_at' => now(),
            ], ['user_id' => $uid]);
            $profile = ProfileRepository::profile($uid);
            if ($data['headline']) {
                Database::update('career_profiles', ['headline' => $data['headline'], 'updated_at' => now()], ['id' => $profile['id'], 'user_id' => $uid]);
            }
        }
        Database::update('users', ['onboarded_at' => now(), 'updated_at' => now()], ['id' => $uid]);
        Auth::refresh();
        $next = $request->str('next');
        return $this->redirect(in_array($next, ['/import', '/profile'], true) ? $next : '/dashboard');
    }
}
