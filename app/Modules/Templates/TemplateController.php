<?php

declare(strict_types=1);

namespace App\Modules\Templates;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Controller;
use App\Services\DemoSeeder;
use App\Services\ProfileRepository;
use App\Services\ResumeBuilder;
use App\Services\ResumeRenderer;
use App\Services\Templates;

final class TemplateController extends Controller
{
    public function index(Request $request): Response
    {
        $filter = (string) $request->query('category', 'all');
        $all = Templates::all();
        $list = $filter === 'all' ? $all : array_filter($all, fn ($t) => in_array($filter, $t['categories'], true));
        return $this->view('templates/index', [
            'title' => 'Templates',
            'nav' => 'templates',
            'templates' => $list,
            'filter' => $filter,
            'categories' => ['all' => 'All', 'ats-safe' => 'ATS-safe', 'modern' => 'Modern', 'executive' => 'Executive', 'graduate' => 'Graduate', 'technical' => 'Technical', 'creative' => 'Creative'],
        ]);
    }

    /** Renders the template with the user's own profile (or sample content if it is empty). */
    public function sample(Request $request, string $slug): Response
    {
        $tpl = Templates::find($slug) ?? throw new HttpException(404);
        $dna = ProfileRepository::load($this->uid());
        if (count($dna['experience']) === 0 && count($dna['education']) === 0) {
            $dna = self::sampleDna();
        }
        $content = ResumeBuilder::fromProfile($dna, ['template' => $tpl['slug']]);
        return Response::html(ResumeRenderer::html($content, 'preview'));
    }

    private static function sampleDna(): array
    {
        $p = ['id' => 0, 'full_name' => 'Sam Taylor', 'headline' => 'Operations Manager', 'summary' => 'Operations manager with eight years of experience improving fulfilment processes and leading teams of up to 25 people.', 'email' => 'sam.taylor@example.com', 'phone' => '+44 20 0000 0000', 'location' => 'Manchester, UK', 'website' => '', 'linkedin_url' => 'https://linkedin.com/in/example', 'github_url' => ''];
        $exp = fn ($id, $t, $e, $s, $end, $b) => ['id' => $id, 'job_title' => $t, 'employer' => $e, 'location' => 'Manchester, UK', 'start_date' => $s, 'end_date' => $end, 'is_current' => $end ? 0 : 1, 'description' => '', 'technologies' => [], 'visibility' => 'default', 'bullets' => array_map(fn ($x) => ['bullet_text' => $x], $b)];
        return [
            'profile' => $p,
            'experience' => [
                $exp(1, 'Operations Manager', 'Northwind Logistics', '2020-02', null, ['Led a 25-person fulfilment team across two shifts.', 'Redesigned picking routes, cutting average order handling time by 18%.', 'Introduced weekly safety reviews; recordable incidents fell year on year.']),
                $exp(2, 'Team Lead', 'Contoso Retail', '2016-06', '2020-01', ['Coordinated stock replenishment for 40 stores.', 'Trained new starters on warehouse management software.']),
            ],
            'education' => [['id' => 1, 'institution' => 'University of Manchester', 'qualification' => 'BSc', 'field_of_study' => 'Business Management', 'location' => 'Manchester, UK', 'start_date' => '2012-09', 'end_date' => '2015-06', 'details' => '', 'visibility' => 'default']],
            'skills' => array_map(fn ($n, $i) => ['id' => $i, 'name' => $n[0], 'category' => $n[1], 'visibility' => 'default'], [['Process Improvement', 'Operations'], ['Lean', 'Operations'], ['Inventory Management', 'Operations'], ['Team Leadership', 'Leadership'], ['Excel', 'Tools'], ['SAP', 'Tools']], range(1, 6)),
            'projects' => [], 'certifications' => [['id' => 1, 'name' => 'Lean Six Sigma Green Belt', 'issuer' => 'Example Institute', 'issued_date' => '2021-04', 'credential_url' => '', 'visibility' => 'default']],
            'languages' => [['id' => 1, 'name' => 'English', 'level' => 'Native', 'visibility' => 'default'], ['id' => 2, 'name' => 'Spanish', 'level' => 'Conversational', 'visibility' => 'default']],
            'awards' => [], 'volunteering' => [], 'publications' => [],
        ];
    }
}
