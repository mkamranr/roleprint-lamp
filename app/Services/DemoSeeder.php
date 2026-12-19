<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/** Synthetic sample data (never real resumes) for demo mode, local development and tests. */
final class DemoSeeder
{
    public static function createUser(string $email = 'demo@roleprint.test', string $password = 'demo-password-123', string $role = 'user', string $name = 'Alex Johnson'): int
    {
        $id = Database::insert('users', [
            'name' => $name,
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => $role,
            'status' => 'active',
            'session_version' => 1,
            'email_verified_at' => now(),
            'onboarded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Database::insert('user_settings', ['user_id' => $id, 'default_country_code' => 'AE', 'career_stage' => 'senior', 'role_family' => 'Engineering & IT', 'preferred_language' => 'en-GB', 'created_at' => now(), 'updated_at' => now()]);
        return $id;
    }

    public static function seedProfile(int $userId): void
    {
        $profile = ProfileRepository::profile($userId);
        $pid = (int) $profile['id'];
        $t = now();
        Database::update('career_profiles', [
            'full_name' => 'Alex Johnson',
            'headline' => 'Senior AI Engineer',
            'summary' => 'Senior AI Engineer with over 15 years of experience building machine learning systems for enterprise clients. Delivers production ML pipelines in Python, leads cross-functional teams and mentors engineers. Focused on reliable MLOps practices and measurable business outcomes.',
            'location' => 'Abu Dhabi, UAE',
            'phone' => '+971 50 123 4567',
            'email' => 'alex.johnson@example.com',
            'linkedin_url' => 'https://www.linkedin.com/in/alex-johnson-example',
            'github_url' => 'https://github.com/alexj-example',
            'updated_at' => $t,
        ], ['id' => $pid, 'user_id' => $userId]);

        $exp = function (array $row, array $bullets) use ($userId, $pid, $t) {
            $id = Database::insert('experiences', $row + ['user_id' => $userId, 'profile_id' => $pid, 'created_at' => $t, 'updated_at' => $t]);
            ProfileRepository::syncBullets($userId, $id, $bullets);
        };
        $exp(['job_title' => 'Senior AI Engineer', 'employer' => 'Alpha Data Technologies', 'location' => 'Abu Dhabi, UAE', 'employment_type' => 'full-time', 'start_date' => '2019-01', 'end_date' => null, 'is_current' => 1, 'description' => 'AI platform team serving enterprise and government clients.', 'technologies_json' => json_encode(['Python', 'PyTorch', 'Docker', 'Kubernetes', 'MLflow', 'Azure']), 'sort_order' => 1], [
            'Lead delivery of NLP and deep learning projects for enterprise clients, from discovery to production.',
            'Designed and implemented scalable ML pipelines with Docker and Kubernetes, reducing model release time from weeks to days.',
            'Introduced MLOps practices (model registry, automated evaluation, monitoring) adopted by four delivery teams.',
            'Mentored six junior engineers through code reviews and a fortnightly ML reading group.',
        ]);
        $exp(['job_title' => 'Machine Learning Engineer', 'employer' => 'Beta Analytics', 'location' => 'Dubai, UAE', 'employment_type' => 'full-time', 'start_date' => '2014-03', 'end_date' => '2018-12', 'is_current' => 0, 'description' => null, 'technologies_json' => json_encode(['Python', 'TensorFlow', 'SQL', 'Spark', 'AWS']), 'sort_order' => 2], [
            'Built recommendation models in Python and TensorFlow for a retail client with 2M monthly users.',
            'Developed data pipelines in SQL and Spark that standardised features across three products.',
            'Worked on APIs and improved performance.',
        ]);
        $exp(['job_title' => 'Data Analyst', 'employer' => 'Gamma Consulting', 'location' => 'London, UK', 'employment_type' => 'full-time', 'start_date' => '2010-09', 'end_date' => '2014-02', 'is_current' => 0, 'description' => null, 'technologies_json' => json_encode(['SQL', 'Excel', 'Tableau']), 'sort_order' => 3], [
            'Responsible for weekly performance reporting for finance and operations stakeholders.',
            'Automated recurring Excel reports with SQL and Tableau, saving the team about a day per week.',
        ]);

        $ins = fn (string $table, array $row) => Database::insert($table, $row + ['user_id' => $userId, 'profile_id' => $pid, 'created_at' => $t, 'updated_at' => $t]);
        $ins('education', ['institution' => 'University of Wolverhampton', 'qualification' => 'MSc', 'field_of_study' => 'Computer Science & AI', 'location' => 'Wolverhampton, UK', 'start_date' => '2019-09', 'end_date' => '2021-06', 'sort_order' => 1]);
        $ins('education', ['institution' => 'University of Leeds', 'qualification' => 'BSc', 'field_of_study' => 'Mathematics', 'location' => 'Leeds, UK', 'start_date' => '2007-09', 'end_date' => '2010-06', 'sort_order' => 2]);
        $i = 0;
        foreach ([['Python', 'Programming'], ['SQL', 'Programming'], ['Machine Learning', 'AI & Data'], ['Deep Learning', 'AI & Data'], ['NLP', 'AI & Data'], ['MLOps', 'AI & Data'], ['Docker', 'Cloud & DevOps'], ['Kubernetes', 'Cloud & DevOps'], ['Azure', 'Cloud & DevOps'], ['Team Leadership', 'Leadership']] as [$n, $cat]) {
            $ins('skills', ['name' => $n, 'category' => $cat, 'proficiency' => 'advanced', 'sort_order' => ++$i]);
        }
        $ins('projects', ['name' => 'SecureFix', 'role' => 'Creator', 'description' => "Open-source tool that flags insecure dependency versions in Python projects.\nUsed by several community projects; maintained with automated tests and CI.", 'technologies_json' => json_encode(['Python', 'GitHub Actions']), 'url' => 'https://github.com/alexj-example/securefix', 'start_date' => '2022-01', 'sort_order' => 1]);
        $ins('projects', ['name' => 'SpendSense', 'role' => 'Developer', 'description' => 'Personal finance categoriser using a fine-tuned text classification model.', 'technologies_json' => json_encode(['Python', 'PyTorch', 'FastAPI']), 'start_date' => '2023-03', 'end_date' => '2023-09', 'sort_order' => 2]);
        $ins('certifications', ['name' => 'Microsoft Certified: Azure AI Engineer Associate', 'issuer' => 'Microsoft', 'issued_date' => '2023-05', 'sort_order' => 1]);
        $ins('languages', ['name' => 'English', 'level' => 'Native', 'sort_order' => 1]);
        $ins('languages', ['name' => 'Arabic', 'level' => 'Professional', 'sort_order' => 2]);
        ProfileRepository::rebuildSkillEvidence($userId);
    }

    public static function sampleJob(): array
    {
        return [
            'company' => 'Tech Solutions B.V.',
            'job_title' => 'Senior AI Engineer',
            'country_code' => 'NL',
            'description_text' => "We are looking for a Senior AI Engineer to join our team in Amsterdam. You will design and implement machine learning systems, work with large datasets and collaborate with cross-functional teams.\n\nResponsibilities\n- Design, build and deploy machine learning models to production\n- Own MLOps tooling and model monitoring\n- Mentor engineers and lead technical decisions\n\nRequirements\n- 7+ years of experience in software or ML engineering\n- Strong Python and SQL\n- Experience with Deep Learning frameworks such as PyTorch or TensorFlow\n- Hands-on experience with Docker and Kubernetes\n- Experience with cloud platforms (AWS or GCP)\n- Master's degree in Computer Science or a related field\n\nNice to have\n- Dutch language skills\n- Experience with Terraform\n- Team leadership experience",
        ];
    }
}
