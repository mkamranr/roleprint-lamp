<?php

declare(strict_types=1);

namespace App\Modules\CountryRules;

use App\Core\Audit;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Controller;
use App\Services\CountryLens;
use App\Services\CountryPacks;
use App\Services\ResumeBuilder;
use App\Services\ResumeRepository;

final class CountryController extends Controller
{
    public function index(Request $request): Response
    {
        return $this->view('countries/index', ['title' => 'Country Lens', 'nav' => 'countries', 'packs' => CountryPacks::all()]);
    }

    public function show(Request $request, string $code): Response
    {
        $pack = CountryPacks::find($code) ?? throw new HttpException(404);
        $stage = Database::value('SELECT career_stage FROM user_settings WHERE user_id = ?', [$this->uid()]);
        return $this->view('countries/show', ['title' => $pack['name'] . ' — Country Lens', 'nav' => 'countries', 'pack' => $pack, 'stage' => $stage]);
    }

    public function lens(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        $code = $request->query('country') ?: $resume['target_country_code'];
        $pack = CountryPacks::find($code);
        return $this->view('countries/lens', [
            'title' => 'Country Lens — ' . $resume['title'],
            'nav' => 'resumes',
            'resume' => $resume,
            'pack' => $pack,
            'packs' => CountryPacks::options(),
            'review' => $pack ? CountryLens::review($resume['content'], $pack) : null,
            'stage' => Database::value('SELECT career_stage FROM user_settings WHERE user_id = ?', [$uid]),
            'aiAvailable' => \App\Services\AI\AIService::status($uid)['available'],
        ]);
    }

    public function apply(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $resume = ResumeRepository::find($uid, (int) $id);
        $pack = CountryPacks::find($request->str('country')) ?? throw new HttpException(422, 'Choose a country.');
        $accepted = array_values(array_intersect((array) $request->input('accept', []), ['order', 'labels', 'date_format', 'page_size', 'spelling']));
        ResumeRepository::snapshot($uid, (int) $resume['id'], 'manual', null, 'Before ' . $pack['name'] . ' adaptation');
        // AI-05 rewrites the user approved are applied first, so spelling conversion also covers them.
        [$content, $aiApplied] = ResumeBuilder::applyRewrites(ResumeBuilder::sanitize($resume['content']), (array) $request->input('ai_rewrites', []));
        $content = CountryLens::apply($content, $pack, $accepted);
        if ($aiApplied) {
            $accepted[] = "$aiApplied AI wording suggestion" . ($aiApplied > 1 ? 's' : '');
            Audit::log('ai.accepted', 'resume', (int) $resume['id'], ['action' => 'country', 'count' => $aiApplied]);
        }
        ResumeRepository::replaceDraft($uid, (int) $resume['id'], $content);
        ResumeRepository::snapshot($uid, (int) $resume['id'], 'country', null, 'Adapted for ' . $pack['name'] . ($accepted ? ': ' . implode(', ', $accepted) : ' (country set, no changes applied)'));
        Audit::log('resume.country_adapted', 'resume', (int) $resume['id'], ['country' => $pack['code'], 'accepted' => $accepted]);
        return $this->redirect("/resumes/$id/edit")->with('success', 'Adapted for ' . $pack['name'] . '. Review the preview — the previous state is in version history.');
    }
}
