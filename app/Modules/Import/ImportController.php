<?php

declare(strict_types=1);

namespace App\Modules\Import;

use App\Core\Audit;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Modules\Controller;
use App\Services\DocumentText;
use App\Services\ProfileRepository;
use App\Services\ResumeBuilder;
use App\Services\ResumeParser;
use App\Services\ResumeRepository;

/** Legacy resume import (spec §11). Original file stored privately; parsed data needs user confirmation. */
final class ImportController extends Controller
{
    private const KINDS = [
        'docx' => ['mimes' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'], 'magic' => "PK\x03\x04"],
        'pdf' => ['mimes' => ['application/pdf', 'application/x-pdf'], 'magic' => '%PDF-'],
        'txt' => ['mimes' => ['text/plain', 'text/x-c', 'text/x-c++', 'application/octet-stream'], 'magic' => null],
    ];

    public function form(Request $request): Response
    {
        return $this->view('import/form', [
            'title' => 'Import a resume',
            'nav' => 'profile',
            'uploads' => Database::select('SELECT id, original_filename, size_bytes, status, created_at, expires_at FROM uploads WHERE user_id = ? ORDER BY id DESC LIMIT 10', [$this->uid()]),
            'maxMb' => round(config('uploads.max_bytes') / 1048576, 1),
            'retention' => config('uploads.retention_days'),
        ]);
    }

    public function upload(Request $request): Response
    {
        $uid = $this->uid();
        RateLimiter::enforce('import:' . $uid, (int) config('uploads.imports_per_minute', 3), 60);
        $file = $request->file('resume');
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            throw new ValidationException(['resume' => ['Please choose a file to upload.']]);
        }
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > config('uploads.max_bytes')) {
            throw new ValidationException(['resume' => ['This file is larger than the ' . round(config('uploads.max_bytes') / 1048576, 1) . ' MB limit.']]);
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) && !defined('ROLEPRINT_TESTING')) {
            throw new ValidationException(['resume' => ['The upload did not complete. Please try again.']]);
        }
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!isset(self::KINDS[$ext])) {
            throw new ValidationException(['resume' => ['Please upload a DOCX, PDF or TXT file. Older .doc files must be saved as .docx first.']]);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: 'application/octet-stream';
        $head = (string) file_get_contents($file['tmp_name'], false, null, 0, 8);
        $kind = self::KINDS[$ext];
        if (!in_array($mime, $kind['mimes'], true) || ($kind['magic'] && !str_starts_with($head, $kind['magic']))) {
            throw new ValidationException(['resume' => ['The file content does not match its .' . $ext . ' extension.']]);
        }
        if ($ext === 'txt' && str_contains((string) file_get_contents($file['tmp_name'], false, null, 0, 4096), "\0") && !preg_match('/^\xFF\xFE|^\xFE\xFF/', $head)) {
            throw new ValidationException(['resume' => ['This does not look like a plain-text file.']]);
        }

        // Random storage name; the original filename is never used as a path.
        $stored = bin2hex(random_bytes(20)) . '.' . $ext;
        $dir = storage_path('private/uploads');
        $path = $dir . '/' . $stored;
        if (!@move_uploaded_file($file['tmp_name'], $path) && !(defined('ROLEPRINT_TESTING') && copy($file['tmp_name'], $path))) {
            throw new \RuntimeException('Could not store the upload.');
        }
        $uploadId = Database::insert('uploads', [
            'user_id' => $uid,
            'original_filename' => mb_substr(basename((string) $file['name']), 0, 255),
            'stored_filename' => $stored,
            'mime_type' => $mime,
            'size_bytes' => (int) $file['size'],
            'sha256' => hash_file('sha256', $path),
            'status' => 'uploaded',
            'created_at' => now(),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + 86400 * (int) config('uploads.retention_days', 30)),
        ]);

        try {
            $extracted = DocumentText::extract($path, $ext);
            $parsed = ResumeParser::parse($extracted['text']);
            $parsed['_meta'] = ['chars' => mb_strlen($extracted['text']), 'pages' => $extracted['pages'], 'kind' => $ext];
            Database::update('uploads', ['status' => 'parsed', 'parsed_json' => json_encode($parsed, JSON_UNESCAPED_UNICODE)], ['id' => $uploadId, 'user_id' => $uid]);
        } catch (\RuntimeException $e) {
            Database::update('uploads', ['status' => 'failed'], ['id' => $uploadId, 'user_id' => $uid]);
            Audit::log('import.failed', 'upload', $uploadId, ['kind' => $ext]);
            throw new ValidationException(['resume' => [$e->getMessage()]]);
        }
        Audit::log('import.parsed', 'upload', $uploadId, ['kind' => $ext]);
        return $this->redirect("/import/$uploadId/review");
    }

    public function review(Request $request, string $id): Response
    {
        $upload = $this->find((int) $id);
        $parsed = json_decode((string) $upload['parsed_json'], true);
        if (!$parsed) {
            return $this->redirect('/import')->with('error', 'This upload could not be parsed.');
        }
        return $this->view('import/review', [
            'title' => 'Review imported details',
            'nav' => 'profile',
            'upload' => $upload,
            'p' => $parsed,
            'profile' => ProfileRepository::profile($this->uid()),
        ]);
    }

    /** Save only what the user confirmed. */
    public function confirm(Request $request, string $id): Response
    {
        $uid = $this->uid();
        $upload = $this->find((int) $id);
        $profile = ProfileRepository::profile($uid);
        $in = $request->all();
        $month = fn ($v) => is_string($v) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v) ? $v : null;
        $str = fn ($v, $max = 255) => mb_substr(trim((string) $v), 0, $max);
        $count = 0;

        Database::transaction(function () use ($uid, $profile, $in, $month, $str, &$count) {
            $basics = [];
            foreach (['full_name' => 120, 'headline' => 160, 'email' => 190, 'phone' => 40, 'location' => 120, 'linkedin_url' => 255, 'github_url' => 255, 'summary' => 3000] as $f => $max) {
                if (!empty($in['use'][$f]) && trim((string) ($in['contact'][$f] ?? '')) !== '') {
                    $basics[$f] = $str($in['contact'][$f], $max);
                }
            }
            if (isset($basics['email']) && !filter_var($basics['email'], FILTER_VALIDATE_EMAIL)) {
                unset($basics['email']);
            }
            foreach (['linkedin_url', 'github_url'] as $u) {
                if (isset($basics[$u]) && !ResumeBuilder::safeUrl($basics[$u])) {
                    unset($basics[$u]);
                }
            }
            if ($basics) {
                Database::update('career_profiles', $basics + ['updated_at' => now()], ['id' => $profile['id'], 'user_id' => $uid]);
            }
            $base = ['user_id' => $uid, 'profile_id' => $profile['id'], 'visibility' => 'default', 'created_at' => now(), 'updated_at' => now()];
            $order = 0;
            foreach ((array) ($in['experience'] ?? []) as $e) {
                if (empty($e['include']) || trim((string) ($e['title'] ?? '')) === '') {
                    continue;
                }
                $expId = Database::insert('experiences', $base + [
                    'job_title' => $str($e['title'], 160), 'employer' => $str($e['org'] ?? '', 160) ?: 'Employer (please edit)',
                    'location' => $str($e['location'] ?? '', 120), 'start_date' => $month($e['start'] ?? null), 'end_date' => !empty($e['current']) ? null : $month($e['end'] ?? null),
                    'is_current' => !empty($e['current']) ? 1 : 0, 'description' => $str($e['description'] ?? '', 1000) ?: null, 'sort_order' => ++$order,
                ]);
                ProfileRepository::syncBullets($uid, $expId, array_slice(\App\Services\TextUtil::lines((string) ($e['bullets'] ?? '')), 0, 30));
                $count++;
            }
            foreach ((array) ($in['education'] ?? []) as $e) {
                if (empty($e['include']) || trim((string) ($e['org'] ?? '') . ($e['title'] ?? '')) === '') {
                    continue;
                }
                Database::insert('education', $base + [
                    'institution' => $str($e['org'] ?: $e['title'], 160), 'qualification' => $str($e['title'] ?? '', 160),
                    'location' => $str($e['location'] ?? '', 120), 'start_date' => $month($e['start'] ?? null), 'end_date' => $month($e['end'] ?? null),
                    'details' => $str($e['bullets'] ?? '', 1000) ?: null, 'sort_order' => ++$order,
                ]);
                $count++;
            }
            foreach ((array) ($in['projects'] ?? []) as $e) {
                if (empty($e['include']) || trim((string) ($e['title'] ?? '')) === '') {
                    continue;
                }
                Database::insert('projects', $base + ['name' => $str($e['title'], 160), 'role' => $str($e['org'] ?? '', 120), 'description' => $str($e['bullets'] ?? '', 1500), 'start_date' => $month($e['start'] ?? null), 'end_date' => $month($e['end'] ?? null), 'sort_order' => ++$order]);
                $count++;
            }
            $existingSkills = array_map('mb_strtolower', array_column(Database::select('SELECT name FROM skills WHERE user_id = ?', [$uid]), 'name'));
            foreach (array_filter(array_map('trim', explode(',', (string) ($in['skills'] ?? '')))) as $i => $skill) {
                if (!in_array(mb_strtolower($skill), $existingSkills, true)) {
                    Database::insert('skills', $base + ['name' => $str($skill, 80), 'sort_order' => 100 + $i]);
                    $existingSkills[] = mb_strtolower($skill);
                    $count++;
                }
            }
            foreach (['certifications' => ['name', 160], 'awards' => ['title', 160]] as $table => [$col, $max]) {
                foreach (array_filter(array_map('trim', preg_split('/\R/', (string) ($in[$table] ?? '')) ?: [])) as $i => $line) {
                    Database::insert($table, $base + [$col => $str($line, $max), 'sort_order' => 100 + $i]);
                    $count++;
                }
            }
            foreach (array_filter(array_map('trim', preg_split('/\R/', (string) ($in['languages'] ?? '')) ?: [])) as $i => $line) {
                [$name, $level] = array_pad(array_map('trim', preg_split('/\s*[—–:(-]\s*/u', rtrim($line, ')'), 2) ?: []), 2, '');
                Database::insert('languages', $base + ['name' => $str($name, 60), 'level' => $str($level, 40), 'sort_order' => 100 + $i]);
                $count++;
            }
        });
        Database::update('uploads', ['status' => 'imported'], ['id' => $upload['id'], 'user_id' => $uid]);
        ProfileRepository::rebuildSkillEvidence($uid);
        Audit::log('import.confirmed', 'upload', (int) $upload['id'], ['entries' => $count]);

        if ($request->bool('create_resume')) {
            $content = ResumeBuilder::fromProfile(ProfileRepository::load($uid), ['template' => 'meridian']);
            $rid = ResumeRepository::create($uid, 'Imported resume — ' . date('M Y'), $content, 'import', (int) $upload['id']);
            return $this->redirect("/resumes/$rid/edit")->with('success', "Imported $count entries into your Career Profile and created a new resume.");
        }
        return $this->redirect('/profile')->with('success', "Imported $count entries into your Career Profile. Please review them.");
    }

    public function destroy(Request $request, string $id): Response
    {
        $upload = $this->find((int) $id);
        @unlink(storage_path('private/uploads/' . basename($upload['stored_filename'])));
        Database::delete('uploads', ['id' => $upload['id'], 'user_id' => $this->uid()]);
        Audit::log('import.deleted', 'upload', (int) $upload['id']);
        return $this->redirect('/import')->with('success', 'The original file and its parsed data were deleted.');
    }

    private function find(int $id): array
    {
        $row = Database::first('SELECT * FROM uploads WHERE id = ? AND user_id = ?', [$id, $this->uid()]);
        return $row ?? throw new HttpException(404);
    }
}
