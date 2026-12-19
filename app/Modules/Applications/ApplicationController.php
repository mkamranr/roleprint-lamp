<?php

declare(strict_types=1);

namespace App\Modules\Applications;

use App\Core\Audit;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Modules\Controller;
use App\Services\CountryPacks;
use App\Services\ResumeRepository;

final class ApplicationController extends Controller
{
    public const STATUSES = ['planned' => 'Planned', 'applied' => 'Applied', 'interview' => 'Interview', 'offer' => 'Offer', 'rejected' => 'Rejected', 'archived' => 'Archived'];

    public function index(Request $request): Response
    {
        $uid = $this->uid();
        $apps = Database::select('SELECT a.*, r.title AS resume_title, m.coverage_score FROM applications a LEFT JOIN resumes r ON r.id = a.resume_id AND r.user_id = a.user_id LEFT JOIN job_match_reports m ON m.job_description_id = a.job_description_id AND m.user_id = a.user_id WHERE a.user_id = ? ORDER BY a.updated_at DESC', [$uid]);
        $byStatus = array_fill_keys(array_keys(self::STATUSES), []);
        foreach ($apps as $a) {
            $byStatus[$a['status']][] = $a;
        }
        return $this->view('applications/index', [
            'title' => 'Application Tracker',
            'nav' => 'applications',
            'byStatus' => $byStatus,
            'statuses' => self::STATUSES,
            'resumes' => ResumeRepository::list($uid),
            'countries' => CountryPacks::options(),
        ]);
    }

    public function store(Request $request): Response
    {
        $uid = $this->uid();
        $data = $this->validated($request);
        $id = Database::insert('applications', $data + ['user_id' => $uid, 'created_at' => now(), 'updated_at' => now()]);
        Audit::log('application.created', 'application', $id);
        return $this->redirect("/applications/$id")->with('success', 'Application added.');
    }

    public function show(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $app = $this->find((int) $id);
        $jd = $app['job_description_id'] ? Database::first('SELECT * FROM job_descriptions WHERE id = ? AND user_id = ?', [$app['job_description_id'], $uid]) : null;
        $report = $jd ? Database::first('SELECT id, coverage_score, analysis_json FROM job_match_reports WHERE job_description_id = ? AND user_id = ? ORDER BY id DESC LIMIT 1', [$jd['id'], $uid]) : null;
        $resume = $app['resume_id'] ? Database::first('SELECT id, title, template_slug, target_country_code, updated_at FROM resumes WHERE id = ? AND user_id = ?', [$app['resume_id'], $uid]) : null;
        return $this->view('applications/show', [
            'title' => $app['job_title'] . ' — ' . $app['company'],
            'nav' => 'applications',
            'app' => $app,
            'jd' => $jd,
            'report' => $report,
            'match' => $report ? json_decode($report['analysis_json'], true)['match'] : null,
            'resume' => $resume,
            'resumes' => ResumeRepository::list($uid),
            'statuses' => self::STATUSES,
            'countries' => CountryPacks::options(),
        ]);
    }

    public function update(Request $request, string $id): Response
    {
        $app = $this->find((int) $id);
        $data = $this->validated($request);
        Database::update('applications', $data + ['updated_at' => now()], ['id' => $app['id'], 'user_id' => $this->uid()]);
        return $this->redirect("/applications/{$app['id']}")->with('success', 'Application saved.');
    }

    public function destroy(Request $request, string $id): Response
    {
        $app = $this->find((int) $id);
        Database::delete('applications', ['id' => $app['id'], 'user_id' => $this->uid()]);
        return $this->redirect('/applications')->with('success', 'Application deleted.');
    }

    private function validated(Request $request): array
    {
        $data = Validator::validate($request->all(), [
            'company' => 'required|max:160',
            'job_title' => 'required|max:160',
            'country_code' => 'in:' . implode(',', array_keys(CountryPacks::all())),
            'status' => 'required|in:' . implode(',', array_keys(self::STATUSES)),
            'applied_at' => 'date',
            'resume_id' => 'int',
            'cover_letter' => 'max:10000',
            'notes' => 'max:10000',
        ], ['job_title' => 'Job title', 'applied_at' => 'Applied date']);
        if ($data['resume_id']) {
            ResumeRepository::find($this->uid(), (int) $data['resume_id']); // ownership check
        }
        if ($data['status'] === 'applied' && !$data['applied_at']) {
            $data['applied_at'] = date('Y-m-d');
        }
        return $data;
    }

    private function find(int $id): array
    {
        $row = Database::first('SELECT * FROM applications WHERE id = ? AND user_id = ?', [$id, $this->uid()]);
        return $row ?? throw new HttpException(404);
    }
}
