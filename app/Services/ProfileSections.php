<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Single definition of every Career DNA section: database table, form fields, validation,
 * and how an item maps onto the generic resume "entry" shape used by editor and renderers.
 */
final class ProfileSections
{
    public const TYPES = ['experience', 'education', 'projects', 'skills', 'certifications', 'languages', 'awards', 'volunteering', 'publications'];

    public static function all(): array
    {
        return [
            'experience' => [
                'table' => 'experiences',
                'label' => 'Experience',
                'singular' => 'role',
                'icon' => 'briefcase',
                'fields' => [
                    'job_title' => ['label' => 'Job title', 'rules' => 'required|max:160', 'col' => 6],
                    'employer' => ['label' => 'Employer', 'rules' => 'required|max:160', 'col' => 6],
                    'location' => ['label' => 'Location', 'rules' => 'max:120', 'col' => 4],
                    'employment_type' => ['label' => 'Type', 'rules' => 'in:full-time,part-time,contract,freelance,internship,temporary', 'type' => 'select', 'options' => ['' => '—', 'full-time' => 'Full-time', 'part-time' => 'Part-time', 'contract' => 'Contract', 'freelance' => 'Freelance', 'internship' => 'Internship', 'temporary' => 'Temporary'], 'col' => 4],
                    'start_date' => ['label' => 'Start', 'rules' => 'month', 'type' => 'month', 'col' => 2],
                    'end_date' => ['label' => 'End', 'rules' => 'month', 'type' => 'month', 'col' => 2],
                    'is_current' => ['label' => 'I currently work here', 'rules' => 'bool', 'type' => 'checkbox', 'col' => 12],
                    'description' => ['label' => 'Role context (optional)', 'rules' => 'max:1000', 'type' => 'textarea', 'col' => 12, 'help' => 'Team, scope or mandate. Achievements go in the bullets below.'],
                    'technologies' => ['label' => 'Tools & technologies', 'rules' => 'max:500', 'col' => 12, 'help' => 'Comma separated — these count as evidence for matching skills.', 'json' => 'technologies_json'],
                ],
                'title' => fn ($r) => $r['job_title'],
                'subtitle' => fn ($r) => $r['employer'],
            ],
            'education' => [
                'table' => 'education',
                'label' => 'Education',
                'singular' => 'qualification',
                'icon' => 'graduation-cap',
                'fields' => [
                    'institution' => ['label' => 'Institution', 'rules' => 'required|max:160', 'col' => 6],
                    'qualification' => ['label' => 'Qualification', 'rules' => 'max:160', 'col' => 6, 'help' => 'e.g. MSc, Bachelor of Engineering, Diploma'],
                    'field_of_study' => ['label' => 'Field of study', 'rules' => 'max:160', 'col' => 6],
                    'location' => ['label' => 'Location', 'rules' => 'max:120', 'col' => 6],
                    'start_date' => ['label' => 'Start', 'rules' => 'month', 'type' => 'month', 'col' => 3],
                    'end_date' => ['label' => 'End (or expected)', 'rules' => 'month', 'type' => 'month', 'col' => 3],
                    'details' => ['label' => 'Details', 'rules' => 'max:1000', 'type' => 'textarea', 'col' => 12, 'help' => 'Honours, thesis, relevant modules. One per line.'],
                ],
                'title' => fn ($r) => trim(($r['qualification'] ?? '') . ($r['field_of_study'] ? ', ' . $r['field_of_study'] : ''), ', ') ?: $r['institution'],
                'subtitle' => fn ($r) => $r['institution'],
            ],
            'projects' => [
                'table' => 'projects',
                'label' => 'Projects',
                'singular' => 'project',
                'icon' => 'folder',
                'fields' => [
                    'name' => ['label' => 'Project name', 'rules' => 'required|max:160', 'col' => 6],
                    'role' => ['label' => 'Your role', 'rules' => 'max:120', 'col' => 6],
                    'url' => ['label' => 'Link', 'rules' => 'url|max:255', 'type' => 'url', 'col' => 6],
                    'start_date' => ['label' => 'Start', 'rules' => 'month', 'type' => 'month', 'col' => 3],
                    'end_date' => ['label' => 'End', 'rules' => 'month', 'type' => 'month', 'col' => 3],
                    'description' => ['label' => 'Description', 'rules' => 'max:1500', 'type' => 'textarea', 'col' => 12, 'help' => 'What it does and what you personally did. One point per line.'],
                    'technologies' => ['label' => 'Technologies', 'rules' => 'max:500', 'col' => 12, 'help' => 'Comma separated', 'json' => 'technologies_json'],
                ],
                'title' => fn ($r) => $r['name'],
                'subtitle' => fn ($r) => $r['role'] ?? '',
            ],
            'skills' => [
                'table' => 'skills',
                'label' => 'Skills',
                'singular' => 'skill',
                'icon' => 'sparkles',
                'fields' => [
                    'name' => ['label' => 'Skill', 'rules' => 'required|max:80', 'col' => 4],
                    'category' => ['label' => 'Category', 'rules' => 'max:60', 'col' => 4, 'help' => 'e.g. Programming, Cloud, Leadership'],
                    'proficiency' => ['label' => 'Proficiency', 'rules' => 'in:beginner,intermediate,advanced,expert', 'type' => 'select', 'options' => ['' => '—', 'beginner' => 'Beginner', 'intermediate' => 'Intermediate', 'advanced' => 'Advanced', 'expert' => 'Expert'], 'col' => 2],
                    'last_used' => ['label' => 'Last used', 'rules' => 'month', 'type' => 'month', 'col' => 2],
                    'aliases' => ['label' => 'Also known as (optional)', 'rules' => 'max:255', 'col' => 12, 'help' => 'Other names job ads use for this skill, comma separated — e.g. GenAI, Gen AI for Generative AI. Job Match looks for these too.'],
                ],
                'title' => fn ($r) => $r['name'],
                'subtitle' => fn ($r) => $r['category'] ?? '',
            ],
            'certifications' => [
                'table' => 'certifications',
                'label' => 'Certifications',
                'singular' => 'certification',
                'icon' => 'award',
                'fields' => [
                    'name' => ['label' => 'Certification', 'rules' => 'required|max:160', 'col' => 6],
                    'issuer' => ['label' => 'Issuer', 'rules' => 'max:160', 'col' => 6],
                    'issued_date' => ['label' => 'Issued', 'rules' => 'month', 'type' => 'month', 'col' => 3],
                    'expiry_date' => ['label' => 'Expires', 'rules' => 'month', 'type' => 'month', 'col' => 3],
                    'credential_url' => ['label' => 'Credential link', 'rules' => 'url|max:255', 'type' => 'url', 'col' => 6],
                ],
                'title' => fn ($r) => $r['name'],
                'subtitle' => fn ($r) => $r['issuer'] ?? '',
            ],
            'languages' => [
                'table' => 'languages',
                'label' => 'Languages',
                'singular' => 'language',
                'icon' => 'languages',
                'fields' => [
                    'name' => ['label' => 'Language', 'rules' => 'required|max:60', 'col' => 6],
                    'level' => ['label' => 'Level', 'rules' => 'max:40', 'col' => 6, 'help' => 'e.g. Native, Fluent, Professional, B2, Conversational'],
                ],
                'title' => fn ($r) => $r['name'],
                'subtitle' => fn ($r) => $r['level'] ?? '',
            ],
            'awards' => [
                'table' => 'awards',
                'label' => 'Awards',
                'singular' => 'award',
                'icon' => 'trophy',
                'fields' => [
                    'title' => ['label' => 'Award', 'rules' => 'required|max:160', 'col' => 6],
                    'issuer' => ['label' => 'Awarded by', 'rules' => 'max:160', 'col' => 4],
                    'award_date' => ['label' => 'Date', 'rules' => 'month', 'type' => 'month', 'col' => 2],
                    'description' => ['label' => 'Description', 'rules' => 'max:600', 'type' => 'textarea', 'col' => 12],
                ],
                'title' => fn ($r) => $r['title'],
                'subtitle' => fn ($r) => $r['issuer'] ?? '',
            ],
            'volunteering' => [
                'table' => 'volunteering',
                'label' => 'Volunteering',
                'singular' => 'volunteer role',
                'icon' => 'heart',
                'fields' => [
                    'role' => ['label' => 'Role', 'rules' => 'required|max:160', 'col' => 6],
                    'organization' => ['label' => 'Organisation', 'rules' => 'required|max:160', 'col' => 6],
                    'start_date' => ['label' => 'Start', 'rules' => 'month', 'type' => 'month', 'col' => 3],
                    'end_date' => ['label' => 'End', 'rules' => 'month', 'type' => 'month', 'col' => 3],
                    'description' => ['label' => 'Description', 'rules' => 'max:800', 'type' => 'textarea', 'col' => 12],
                ],
                'title' => fn ($r) => $r['role'],
                'subtitle' => fn ($r) => $r['organization'],
            ],
            'publications' => [
                'table' => 'publications',
                'label' => 'Publications',
                'singular' => 'publication',
                'icon' => 'book',
                'fields' => [
                    'title' => ['label' => 'Title', 'rules' => 'required|max:255', 'col' => 12],
                    'publisher' => ['label' => 'Publisher / venue', 'rules' => 'max:160', 'col' => 6],
                    'pub_date' => ['label' => 'Date', 'rules' => 'month', 'type' => 'month', 'col' => 2],
                    'url' => ['label' => 'Link', 'rules' => 'url|max:255', 'type' => 'url', 'col' => 4],
                ],
                'title' => fn ($r) => $r['title'],
                'subtitle' => fn ($r) => $r['publisher'] ?? '',
            ],
        ];
    }

    public static function get(string $type): array
    {
        $all = self::all();
        if (!isset($all[$type])) {
            throw new \App\Core\HttpException(404);
        }
        return $all[$type];
    }

    public static function rules(string $type): array
    {
        return array_map(fn ($f) => $f['rules'], self::get($type)['fields']);
    }

    public static function labels(string $type): array
    {
        return array_map(fn ($f) => $f['label'], self::get($type)['fields']);
    }

    /** Convert validated form input into database columns (handles JSON list fields). */
    public static function toColumns(string $type, array $clean): array
    {
        $columns = [];
        foreach (self::get($type)['fields'] as $name => $field) {
            $value = $clean[$name] ?? null;
            if (isset($field['json'])) {
                $list = array_values(array_filter(array_map('trim', explode(',', (string) $value))));
                $columns[$field['json']] = $list ? json_encode($list, JSON_UNESCAPED_UNICODE) : null;
            } else {
                $columns[$name] = $value;
            }
        }
        if ($type === 'experience' && !empty($columns['is_current'])) {
            $columns['end_date'] = null;
        }
        return $columns;
    }

    /** Values to pre-fill an edit form from a database row. */
    public static function toForm(string $type, array $row): array
    {
        $values = [];
        foreach (self::get($type)['fields'] as $name => $field) {
            if (isset($field['json'])) {
                $values[$name] = implode(', ', json_decode((string) ($row[$field['json']] ?? '[]'), true) ?: []);
            } else {
                $values[$name] = $row[$name] ?? '';
            }
        }
        return $values;
    }
}
