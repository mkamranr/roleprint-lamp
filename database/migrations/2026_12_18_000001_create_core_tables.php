<?php

// Portable schema (MySQL/MariaDB + SQLite). See App\Core\Migrator for tokens.
// Every user-owned table carries user_id with ON DELETE CASCADE so account deletion is complete.

$owned = fn (string $table) => "FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE";

$profileSection = fn (string $table, string $columns) => "CREATE TABLE $table (
    id {PK},
    user_id {FK} NOT NULL,
    profile_id {FK} NOT NULL,
    $columns,
    visibility VARCHAR(16) NOT NULL DEFAULT 'default',
    sort_order INT NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (profile_id) REFERENCES career_profiles(id) ON DELETE CASCADE
){TABLE_OPTS}";

return [
    "CREATE TABLE users (
        id {PK},
        name VARCHAR(120) NOT NULL,
        email VARCHAR(190) NOT NULL,
        password_hash VARCHAR(255) NOT NULL,
        role VARCHAR(16) NOT NULL DEFAULT 'user',
        status VARCHAR(16) NOT NULL DEFAULT 'active',
        plan VARCHAR(16) NOT NULL DEFAULT 'free',
        session_version INT NOT NULL DEFAULT 1,
        email_verified_at DATETIME NULL,
        onboarded_at DATETIME NULL,
        last_login_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        deleted_at DATETIME NULL
    ){TABLE_OPTS}",
    "CREATE UNIQUE INDEX users_email_unique ON users (email)",

    "CREATE TABLE user_tokens (
        id {PK},
        user_id {FK} NOT NULL,
        type VARCHAR(24) NOT NULL,
        token_hash CHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        " . $owned('user_tokens') . "
    ){TABLE_OPTS}",
    "CREATE INDEX user_tokens_hash ON user_tokens (token_hash)",

    "CREATE TABLE user_settings (
        id {PK},
        user_id {FK} NOT NULL,
        default_country_code CHAR(2) NULL,
        career_stage VARCHAR(16) NULL,
        role_family VARCHAR(60) NULL,
        preferred_language VARCHAR(8) NOT NULL DEFAULT 'en-US',
        ai_enabled TINYINT NOT NULL DEFAULT 0,
        privacy_preferences_json TEXT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        " . $owned('user_settings') . "
    ){TABLE_OPTS}",
    "CREATE UNIQUE INDEX user_settings_user ON user_settings (user_id)",

    "CREATE TABLE career_profiles (
        id {PK},
        user_id {FK} NOT NULL,
        profile_name VARCHAR(120) NOT NULL DEFAULT 'Master profile',
        full_name VARCHAR(120) NULL,
        headline VARCHAR(160) NULL,
        summary TEXT NULL,
        location VARCHAR(120) NULL,
        phone VARCHAR(40) NULL,
        email VARCHAR(190) NULL,
        website VARCHAR(255) NULL,
        linkedin_url VARCHAR(255) NULL,
        github_url VARCHAR(255) NULL,
        work_authorization VARCHAR(160) NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        " . $owned('career_profiles') . "
    ){TABLE_OPTS}",
    "CREATE INDEX career_profiles_user ON career_profiles (user_id)",

    $profileSection('experiences', "
        job_title VARCHAR(160) NOT NULL,
        employer VARCHAR(160) NOT NULL,
        location VARCHAR(120) NULL,
        employment_type VARCHAR(24) NULL,
        start_date VARCHAR(10) NULL,
        end_date VARCHAR(10) NULL,
        is_current TINYINT NOT NULL DEFAULT 0,
        description TEXT NULL,
        technologies_json TEXT NULL"),
    "CREATE INDEX experiences_user ON experiences (user_id, profile_id)",

    "CREATE TABLE experience_bullets (
        id {PK},
        user_id {FK} NOT NULL,
        experience_id {FK} NOT NULL,
        bullet_text TEXT NOT NULL,
        evidence_note TEXT NULL,
        metric_value VARCHAR(120) NULL,
        sort_order INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        " . $owned('experience_bullets') . ",
        FOREIGN KEY (experience_id) REFERENCES experiences(id) ON DELETE CASCADE
    ){TABLE_OPTS}",
    "CREATE INDEX experience_bullets_exp ON experience_bullets (user_id, experience_id)",

    $profileSection('education', "
        institution VARCHAR(160) NOT NULL,
        qualification VARCHAR(160) NULL,
        field_of_study VARCHAR(160) NULL,
        location VARCHAR(120) NULL,
        start_date VARCHAR(10) NULL,
        end_date VARCHAR(10) NULL,
        details TEXT NULL"),
    "CREATE INDEX education_user ON education (user_id, profile_id)",

    $profileSection('projects', "
        name VARCHAR(160) NOT NULL,
        role VARCHAR(120) NULL,
        description TEXT NULL,
        technologies_json TEXT NULL,
        url VARCHAR(255) NULL,
        start_date VARCHAR(10) NULL,
        end_date VARCHAR(10) NULL"),
    "CREATE INDEX projects_user ON projects (user_id, profile_id)",

    $profileSection('skills', "
        name VARCHAR(80) NOT NULL,
        category VARCHAR(60) NULL,
        proficiency VARCHAR(16) NULL,
        last_used VARCHAR(10) NULL"),
    "CREATE INDEX skills_user ON skills (user_id, profile_id)",

    "CREATE TABLE skill_evidence (
        id {PK},
        user_id {FK} NOT NULL,
        skill_id {FK} NOT NULL,
        source_type VARCHAR(24) NOT NULL,
        source_id {FK} NOT NULL,
        " . $owned('skill_evidence') . ",
        FOREIGN KEY (skill_id) REFERENCES skills(id) ON DELETE CASCADE
    ){TABLE_OPTS}",
    "CREATE INDEX skill_evidence_skill ON skill_evidence (user_id, skill_id)",

    $profileSection('certifications', "
        name VARCHAR(160) NOT NULL,
        issuer VARCHAR(160) NULL,
        issued_date VARCHAR(10) NULL,
        expiry_date VARCHAR(10) NULL,
        credential_url VARCHAR(255) NULL"),
    "CREATE INDEX certifications_user ON certifications (user_id, profile_id)",

    $profileSection('languages', "
        name VARCHAR(60) NOT NULL,
        level VARCHAR(40) NULL"),
    "CREATE INDEX languages_user ON languages (user_id, profile_id)",

    $profileSection('awards', "
        title VARCHAR(160) NOT NULL,
        issuer VARCHAR(160) NULL,
        award_date VARCHAR(10) NULL,
        description TEXT NULL"),
    "CREATE INDEX awards_user ON awards (user_id, profile_id)",

    $profileSection('volunteering', "
        role VARCHAR(160) NOT NULL,
        organization VARCHAR(160) NOT NULL,
        start_date VARCHAR(10) NULL,
        end_date VARCHAR(10) NULL,
        description TEXT NULL"),
    "CREATE INDEX volunteering_user ON volunteering (user_id, profile_id)",

    $profileSection('publications', "
        title VARCHAR(255) NOT NULL,
        publisher VARCHAR(160) NULL,
        pub_date VARCHAR(10) NULL,
        url VARCHAR(255) NULL"),
    "CREATE INDEX publications_user ON publications (user_id, profile_id)",

    "CREATE TABLE templates (
        id {PK},
        slug VARCHAR(40) NOT NULL,
        name VARCHAR(80) NOT NULL,
        category VARCHAR(24) NOT NULL,
        ats_level VARCHAR(16) NOT NULL,
        template_version INT NOT NULL DEFAULT 1,
        config_json TEXT NULL,
        is_active TINYINT NOT NULL DEFAULT 1
    ){TABLE_OPTS}",
    "CREATE UNIQUE INDEX templates_slug ON templates (slug)",

    "CREATE TABLE resumes (
        id {PK},
        user_id {FK} NOT NULL,
        profile_id {FK} NOT NULL,
        title VARCHAR(160) NOT NULL,
        target_role VARCHAR(160) NULL,
        target_country_code CHAR(2) NULL,
        template_slug VARCHAR(40) NOT NULL DEFAULT 'meridian',
        status VARCHAR(16) NOT NULL DEFAULT 'active',
        content_json {LONGTEXT} NOT NULL,
        revision INT NOT NULL DEFAULT 1,
        source_type VARCHAR(24) NOT NULL DEFAULT 'profile',
        job_description_id {FK} NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        " . $owned('resumes') . ",
        FOREIGN KEY (profile_id) REFERENCES career_profiles(id) ON DELETE CASCADE
    ){TABLE_OPTS}",
    "CREATE INDEX resumes_user ON resumes (user_id, status)",

    "CREATE TABLE resume_versions (
        id {PK},
        user_id {FK} NOT NULL,
        resume_id {FK} NOT NULL,
        version_number INT NOT NULL,
        source_type VARCHAR(24) NOT NULL,
        source_id {FK} NULL,
        content_json {LONGTEXT} NOT NULL,
        template_slug VARCHAR(40) NOT NULL,
        template_version INT NOT NULL DEFAULT 1,
        change_summary VARCHAR(255) NULL,
        created_at DATETIME NOT NULL,
        " . $owned('resume_versions') . ",
        FOREIGN KEY (resume_id) REFERENCES resumes(id) ON DELETE CASCADE
    ){TABLE_OPTS}",
    "CREATE INDEX resume_versions_resume ON resume_versions (user_id, resume_id, version_number)",

    "CREATE TABLE job_descriptions (
        id {PK},
        user_id {FK} NOT NULL,
        company VARCHAR(160) NULL,
        job_title VARCHAR(160) NULL,
        country_code CHAR(2) NULL,
        description_text TEXT NOT NULL,
        source_url VARCHAR(255) NULL,
        created_at DATETIME NOT NULL,
        " . $owned('job_descriptions') . "
    ){TABLE_OPTS}",
    "CREATE INDEX job_descriptions_user ON job_descriptions (user_id)",

    "CREATE TABLE job_match_reports (
        id {PK},
        user_id {FK} NOT NULL,
        job_description_id {FK} NOT NULL,
        resume_id {FK} NULL,
        resume_version_id {FK} NULL,
        analysis_json {LONGTEXT} NOT NULL,
        coverage_score INT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        " . $owned('job_match_reports') . ",
        FOREIGN KEY (job_description_id) REFERENCES job_descriptions(id) ON DELETE CASCADE
    ){TABLE_OPTS}",
    "CREATE INDEX job_match_reports_user ON job_match_reports (user_id, job_description_id)",

    "CREATE TABLE applications (
        id {PK},
        user_id {FK} NOT NULL,
        job_description_id {FK} NULL,
        resume_id {FK} NULL,
        resume_version_id {FK} NULL,
        company VARCHAR(160) NOT NULL,
        job_title VARCHAR(160) NOT NULL,
        country_code CHAR(2) NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'planned',
        applied_at DATE NULL,
        cover_letter TEXT NULL,
        notes TEXT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        " . $owned('applications') . "
    ){TABLE_OPTS}",
    "CREATE INDEX applications_user ON applications (user_id, status)",

    "CREATE TABLE country_rules (
        id {PK},
        country_code CHAR(2) NOT NULL,
        rule_key VARCHAR(60) NOT NULL,
        rule_value_json TEXT NOT NULL,
        source_url VARCHAR(255) NULL,
        reviewed_at DATETIME NULL,
        is_active TINYINT NOT NULL DEFAULT 1
    ){TABLE_OPTS}",
    "CREATE INDEX country_rules_code ON country_rules (country_code, rule_key)",

    "CREATE TABLE uploads (
        id {PK},
        user_id {FK} NOT NULL,
        original_filename VARCHAR(255) NOT NULL,
        stored_filename VARCHAR(80) NOT NULL,
        mime_type VARCHAR(120) NOT NULL,
        size_bytes INT NOT NULL,
        sha256 CHAR(64) NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'uploaded',
        parsed_json {LONGTEXT} NULL,
        created_at DATETIME NOT NULL,
        expires_at DATETIME NULL,
        " . $owned('uploads') . "
    ){TABLE_OPTS}",
    "CREATE INDEX uploads_user ON uploads (user_id)",

    "CREATE TABLE ai_provider_settings (
        id {PK},
        scope VARCHAR(16) NOT NULL DEFAULT 'global',
        user_id {FK} NULL,
        provider VARCHAR(40) NOT NULL,
        base_url VARCHAR(255) NULL,
        model VARCHAR(120) NULL,
        encrypted_api_key TEXT NULL,
        settings_json TEXT NULL,
        is_enabled TINYINT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL
    ){TABLE_OPTS}",

    "CREATE TABLE ai_usage (
        id {PK},
        user_id {FK} NULL,
        provider VARCHAR(40) NOT NULL,
        model VARCHAR(120) NULL,
        action_type VARCHAR(40) NOT NULL,
        input_tokens INT NULL,
        output_tokens INT NULL,
        estimated_cost DECIMAL(10,4) NULL,
        status VARCHAR(16) NOT NULL,
        created_at DATETIME NOT NULL
    ){TABLE_OPTS}",

    "CREATE TABLE audit_logs (
        id {PK},
        user_id {FK} NULL,
        action VARCHAR(60) NOT NULL,
        entity_type VARCHAR(40) NULL,
        entity_id {FK} NULL,
        metadata_json TEXT NULL,
        ip_hash CHAR(64) NULL,
        created_at DATETIME NOT NULL
    ){TABLE_OPTS}",
    "CREATE INDEX audit_logs_user ON audit_logs (user_id, created_at)",

    "CREATE TABLE jobs (
        id {PK},
        user_id {FK} NULL,
        job_type VARCHAR(60) NOT NULL,
        payload_json TEXT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'pending',
        attempts INT NOT NULL DEFAULT 0,
        available_at DATETIME NOT NULL,
        started_at DATETIME NULL,
        finished_at DATETIME NULL,
        last_error TEXT NULL,
        created_at DATETIME NOT NULL
    ){TABLE_OPTS}",
    "CREATE INDEX jobs_status ON jobs (status, available_at)",

    "CREATE TABLE rate_limits (
        id {PK},
        key_hash CHAR(64) NOT NULL,
        attempts INT NOT NULL DEFAULT 0,
        reset_at INT NOT NULL
    ){TABLE_OPTS}",
    "CREATE UNIQUE INDEX rate_limits_key ON rate_limits (key_hash)",

    "CREATE TABLE feature_flags (
        id {PK},
        flag_key VARCHAR(60) NOT NULL,
        is_enabled TINYINT NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL
    ){TABLE_OPTS}",
    "CREATE UNIQUE INDEX feature_flags_key ON feature_flags (flag_key)",
];
