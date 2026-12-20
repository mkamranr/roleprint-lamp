<?php

declare(strict_types=1);

namespace App\Modules\Profile;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Core\ValidationException;
use App\Modules\Controller;
use App\Services\ProfileRepository;
use App\Services\ProfileSections;
use App\Services\TextUtil;

final class ProfileController extends Controller
{
    public function show(Request $request): Response
    {
        $uid = $this->uid();
        $dna = ProfileRepository::load($uid);
        $affected = (int) Database::value('SELECT COUNT(*) FROM resumes WHERE user_id = ? AND status = ?', [$uid, 'active']);
        return $this->view('profile/show', [
            'title' => 'My Career Profile',
            'nav' => 'profile',
            'dna' => $dna,
            'completeness' => ProfileRepository::completeness($dna),
            'sections' => ProfileSections::all(),
            'resumeCount' => $affected,
            'editBasics' => $request->query('edit') === 'basics',
        ]);
    }

    public function updateBasics(Request $request): Response
    {
        $uid = $this->uid();
        $data = Validator::validate($request->all(), [
            'full_name' => 'required|max:120',
            'headline' => 'max:160',
            'summary' => 'max:3000',
            'email' => 'email|max:190',
            'phone' => 'max:40',
            'location' => 'max:120',
            'website' => 'url|max:255',
            'linkedin_url' => 'url|max:255',
            'github_url' => 'url|max:255',
        ], ['full_name' => 'Full name', 'linkedin_url' => 'LinkedIn URL', 'github_url' => 'GitHub URL']);
        $profile = ProfileRepository::profile($uid);
        Database::update('career_profiles', $data + ['updated_at' => now()], ['id' => $profile['id'], 'user_id' => $uid]);
        Audit::log('profile.updated', 'career_profile', (int) $profile['id']);
        return $this->redirect('/profile')->with('success', 'Profile details saved. Existing resume versions are unchanged until you refresh them.');
    }

    public function createItem(Request $request, string $section): Response
    {
        $def = ProfileSections::get($section);
        return $this->view('profile/item-form', [
            'title' => 'Add ' . $def['singular'],
            'nav' => 'profile',
            'type' => $section,
            'def' => $def,
            'values' => [],
            'bullets' => [],
            'item' => null,
        ]);
    }

    public function editItem(Request $request, string $section, string $id): Response
    {
        $uid = $this->uid();
        $def = ProfileSections::get($section);
        $item = ProfileRepository::item($uid, $section, (int) $id);
        $bullets = $section === 'experience'
            ? array_column(Database::select('SELECT bullet_text FROM experience_bullets WHERE user_id = ? AND experience_id = ? ORDER BY sort_order', [$uid, $item['id']]), 'bullet_text')
            : [];
        return $this->view('profile/item-form', [
            'title' => 'Edit ' . $def['singular'],
            'nav' => 'profile',
            'type' => $section,
            'def' => $def,
            'values' => ProfileSections::toForm($section, $item),
            'bullets' => $bullets,
            'item' => $item,
        ]);
    }

    public function storeItem(Request $request, string $section): Response
    {
        $uid = $this->uid();
        $def = ProfileSections::get($section);
        $columns = $this->validated($request, $section);
        $profile = ProfileRepository::profile($uid);
        $id = Database::transaction(function () use ($uid, $def, $columns, $profile, $section, $request) {
            $id = Database::insert($def['table'], $columns + [
                'user_id' => $uid,
                'profile_id' => $profile['id'],
                'visibility' => $this->visibility($request),
                'sort_order' => $section === 'experience' ? 0 : ProfileRepository::nextSort($def['table'], $uid, (int) $profile['id']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($section === 'experience') {
                ProfileRepository::syncBullets($uid, $id, TextUtil::lines($request->str('bullets')));
                $this->sortExperienceChronologically($uid, (int) $profile['id']);
            }
            return $id;
        });
        ProfileRepository::rebuildSkillEvidence($uid);
        Audit::log('profile.item_created', $section, $id);
        $msg = ucfirst($def['singular']) . ' added to your Career Profile.';
        return $request->str('then') === 'another'
            ? $this->redirect("/profile/$section/new")->with('success', $msg)
            : $this->redirect('/profile#' . $section)->with('success', $msg);
    }

    public function updateItem(Request $request, string $section, string $id): Response
    {
        $uid = $this->uid();
        $def = ProfileSections::get($section);
        $item = ProfileRepository::item($uid, $section, (int) $id);
        $columns = $this->validated($request, $section);
        Database::transaction(function () use ($uid, $def, $columns, $item, $section, $request) {
            Database::update($def['table'], $columns + ['visibility' => $this->visibility($request), 'updated_at' => now()], ['id' => $item['id'], 'user_id' => $uid]);
            if ($section === 'experience') {
                ProfileRepository::syncBullets($uid, (int) $item['id'], TextUtil::lines($request->str('bullets')));
            }
        });
        ProfileRepository::rebuildSkillEvidence($uid);
        Audit::log('profile.item_updated', $section, (int) $item['id']);
        $resumes = (int) Database::value('SELECT COUNT(*) FROM resumes WHERE user_id = ? AND status = ?', [$uid, 'active']);
        $note = $resumes ? " Your $resumes resume version" . ($resumes > 1 ? 's are' : ' is') . ' unchanged — use “Refresh from profile” in the editor to pull this in.' : '';
        return $this->redirect('/profile#' . $section)->with('success', 'Saved.' . $note);
    }

    public function deleteItem(Request $request, string $section, string $id): Response
    {
        $uid = $this->uid();
        $def = ProfileSections::get($section);
        $item = ProfileRepository::item($uid, $section, (int) $id);
        Database::delete($def['table'], ['id' => $item['id'], 'user_id' => $uid]);
        ProfileRepository::rebuildSkillEvidence($uid);
        Audit::log('profile.item_deleted', $section, (int) $item['id']);
        return $this->redirect('/profile#' . $section)->with('success', ucfirst($def['singular']) . ' removed from your profile. Saved resume versions keep their own copy.');
    }

    /** Removes several items of one section at once (used for skills and languages). */
    public function deleteSelected(Request $request, string $section): Response
    {
        $uid = $this->uid();
        $def = ProfileSections::get($section);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->input('ids', [])), fn ($i) => $i > 0)));
        if (!$ids) {
            return $this->redirect('/profile#' . $section)->with('info', 'Nothing was selected.');
        }
        $ids = array_slice($ids, 0, 500);
        $removed = Database::transaction(function () use ($uid, $def, $ids) {
            $n = 0;
            foreach ($ids as $id) {
                $n += Database::delete($def['table'], ['id' => $id, 'user_id' => $uid]) ? 1 : 0; // only the user's own rows
            }
            return $n;
        });
        ProfileRepository::rebuildSkillEvidence($uid);
        Audit::log('profile.items_deleted', $section, null, ['count' => $removed]);
        $label = $removed === 1 ? $def['singular'] : mb_strtolower($def['label']);
        return $this->redirect('/profile#' . $section)->with('success', "Removed $removed $label from your profile. Saved resume versions keep their own copy.");
    }

    public function moveItem(Request $request, string $section, string $id): Response
    {
        ProfileRepository::move($this->uid(), $section, (int) $id, $request->str('direction') === 'up' ? 'up' : 'down');
        return $this->redirect('/profile#' . $section);
    }

    public function achievementBuilder(Request $request, string $id): Response
    {
        $item = ProfileRepository::item($this->uid(), 'experience', (int) $id);
        $writing = json_decode((string) file_get_contents(base_path('resources/data/writing.json')), true) ?: [];
        return $this->view('profile/achievement-builder', [
            'title' => 'Achievement builder',
            'nav' => 'profile',
            'item' => $item,
            'verbs' => $writing['action_verbs'] ?? [],
        ]);
    }

    /** PROF-08: portable JSON of the whole Career DNA. */
    public function exportJson(Request $request): Response
    {
        $dna = ProfileRepository::load($this->uid());
        $strip = fn (array $rows) => array_map(fn ($r) => array_diff_key($r, array_flip(['id', 'user_id', 'profile_id', 'created_at', 'updated_at', 'experience_id', 'evidence'])), $rows);
        $out = ['format' => 'roleprint-career-dna', 'version' => 1, 'exported_at' => now(), 'profile' => array_diff_key($dna['profile'], array_flip(['id', 'user_id', 'created_at', 'updated_at']))];
        foreach (ProfileSections::TYPES as $type) {
            $rows = $dna[$type];
            if ($type === 'experience') {
                foreach ($rows as &$r) {
                    $r['bullets'] = array_column($r['bullets'], 'bullet_text');
                }
                unset($r);
            }
            $out[$type] = $strip($rows);
        }
        Audit::log('profile.exported');
        return Response::download(json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'career-profile.json', 'application/json');
    }

    public function importJson(Request $request): Response
    {
        $uid = $this->uid();
        $file = $request->file('file');
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || $file['size'] > 2 * 1024 * 1024) {
            throw new ValidationException(['file' => ['Please choose a career profile JSON file under 2 MB.']]);
        }
        $data = json_decode((string) file_get_contents($file['tmp_name']), true);
        if (!is_array($data) || ($data['format'] ?? '') !== 'roleprint-career-dna') {
            throw new ValidationException(['file' => ['This is not a Roleprint career profile export.']]);
        }
        $profile = ProfileRepository::profile($uid);
        $added = 0;
        Database::transaction(function () use ($data, $uid, $profile, &$added) {
            foreach (ProfileSections::TYPES as $type) {
                $def = ProfileSections::get($type);
                foreach ((array) ($data[$type] ?? []) as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $form = [];
                    foreach ($def['fields'] as $name => $field) {
                        $form[$name] = isset($field['json']) ? implode(', ', (array) json_decode((string) ($row[$field['json']] ?? '[]'), true)) : ($row[$name] ?? null);
                    }
                    try {
                        $clean = Validator::validate($form, ProfileSections::rules($type));
                    } catch (ValidationException) {
                        continue;
                    }
                    $id = Database::insert($def['table'], ProfileSections::toColumns($type, $clean) + [
                        'user_id' => $uid, 'profile_id' => $profile['id'], 'visibility' => 'default',
                        'sort_order' => (int) ($row['sort_order'] ?? 0), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    if ($type === 'experience') {
                        ProfileRepository::syncBullets($uid, $id, array_values(array_filter(array_map(fn ($b) => mb_substr(trim((string) $b), 0, 600), (array) ($row['bullets'] ?? [])))));
                    }
                    $added++;
                }
            }
        });
        ProfileRepository::rebuildSkillEvidence($uid);
        Audit::log('profile.imported_json', null, null, ['items' => $added]);
        return $this->redirect('/profile')->with('success', "Imported $added entries from the JSON file.");
    }

    private function validated(Request $request, string $section): array
    {
        $clean = Validator::validate($request->all(), ProfileSections::rules($section), ProfileSections::labels($section));
        foreach ([['start_date', 'end_date'], ['issued_date', 'expiry_date']] as [$s, $e]) {
            if (!empty($clean[$s]) && !empty($clean[$e]) && $clean[$e] < $clean[$s]) {
                throw new ValidationException([$e => ['The end date must be after the start date.']]);
            }
        }
        if ($section === 'experience' && mb_strlen($request->str('bullets')) > 8000) {
            throw new ValidationException(['bullets' => ['Achievements are too long.']]);
        }
        return ProfileSections::toColumns($section, $clean);
    }

    private function visibility(Request $request): string
    {
        return in_array($request->str('visibility'), ['default', 'hidden', 'private'], true) ? $request->str('visibility') : 'default';
    }

    /** New roles slot into reverse-chronological order; manual moves are still respected afterwards. */
    private function sortExperienceChronologically(int $uid, int $profileId): void
    {
        $rows = Database::select('SELECT id, start_date, is_current, end_date FROM experiences WHERE user_id = ? AND profile_id = ?', [$uid, $profileId]);
        usort($rows, fn ($a, $b) => [(int) $b['is_current'], $b['end_date'] ?? '9999', $b['start_date'] ?? ''] <=> [(int) $a['is_current'], $a['end_date'] ?? '9999', $a['start_date'] ?? '']);
        foreach ($rows as $i => $r) {
            Database::execute('UPDATE experiences SET sort_order = ? WHERE id = ? AND user_id = ?', [$i + 1, $r['id'], $uid]);
        }
    }
}
