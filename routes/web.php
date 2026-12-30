<?php

declare(strict_types=1);

use App\Core\Router;
use App\Modules\AI\AIController;
use App\Modules\Admin\AdminController;
use App\Modules\Admin\BackupController;
use App\Modules\Admin\UpdateController;
use App\Modules\Applications\ApplicationController;
use App\Modules\Auth\AuthController;
use App\Modules\Dashboard\DashboardController;
use App\Modules\Home\HomeController;
use App\Modules\Import\ImportController;
use App\Modules\JobMatch\JobMatchController;
use App\Modules\Profile\ProfileController;
use App\Modules\Resume\ResumeController;
use App\Modules\Settings\SettingsController;
use App\Modules\Templates\TemplateController;
use App\Modules\CountryRules\CountryController;

$r = new Router();

$r->get('/', [HomeController::class, 'index']);
$r->get('/privacy', [HomeController::class, 'privacy']);
$r->get('/terms', [HomeController::class, 'terms']);
$r->get('/help', [HomeController::class, 'help']);
$r->get('/health', [HomeController::class, 'health']);
$r->get('/cron/{key}', [HomeController::class, 'cron']);

$r->group(['guest'], function (Router $r) {
    $r->get('/login', [AuthController::class, 'showLogin']);
    $r->post('/login', [AuthController::class, 'login']);
    $r->get('/register', [AuthController::class, 'showRegister']);
    $r->post('/register', [AuthController::class, 'register']);
    $r->get('/forgot-password', [AuthController::class, 'showForgot']);
    $r->post('/forgot-password', [AuthController::class, 'sendReset']);
    $r->get('/reset-password/{token}', [AuthController::class, 'showReset']);
    $r->post('/reset-password', [AuthController::class, 'reset']);
    $r->post('/demo', [AuthController::class, 'demo']);
});
$r->get('/verify-email/{token}', [AuthController::class, 'verify']);
$r->post('/logout', [AuthController::class, 'logout'], ['auth']);

$r->group(['auth'], function (Router $r) {
    $r->get('/onboarding', [DashboardController::class, 'onboarding']);
    $r->post('/onboarding', [DashboardController::class, 'saveOnboarding']);
    $r->post('/verify-email/resend', [AuthController::class, 'resendVerification']);
});

$r->group(['auth', 'onboarded'], function (Router $r) {
    $r->get('/dashboard', [DashboardController::class, 'index']);

    // Career DNA
    $r->get('/profile', [ProfileController::class, 'show']);
    $r->post('/profile/basics', [ProfileController::class, 'updateBasics']);
    $r->get('/profile/export', [ProfileController::class, 'exportJson']);
    $r->post('/profile/import-json', [ProfileController::class, 'importJson']);
    $r->get('/profile/{section}/new', [ProfileController::class, 'createItem']);
    $r->post('/profile/{section}', [ProfileController::class, 'storeItem']);
    $r->get('/profile/{section}/{id}/edit', [ProfileController::class, 'editItem']);
    $r->post('/profile/{section}/delete-selected', [ProfileController::class, 'deleteSelected']); // before {id}: first match wins
    $r->post('/profile/{section}/{id}', [ProfileController::class, 'updateItem']);
    $r->post('/profile/{section}/{id}/delete', [ProfileController::class, 'deleteItem']);
    $r->post('/profile/{section}/{id}/move', [ProfileController::class, 'moveItem']);
    $r->get('/profile/experience/{id}/builder', [ProfileController::class, 'achievementBuilder']);

    // Resumes
    $r->get('/resumes', [ResumeController::class, 'index']);
    $r->post('/resumes', [ResumeController::class, 'store']);
    $r->get('/resumes/{id}/edit', [ResumeController::class, 'edit']);
    $r->get('/resumes/{id}/state', [ResumeController::class, 'state']);
    $r->post('/resumes/{id}/autosave', [ResumeController::class, 'autosave']);
    $r->post('/resumes/{id}/render', [ResumeController::class, 'render']);
    $r->get('/resumes/{id}/preview', [ResumeController::class, 'preview']);
    $r->post('/resumes/{id}/snapshot', [ResumeController::class, 'snapshot']);
    $r->post('/resumes/{id}/refresh', [ResumeController::class, 'refreshFromProfile']);
    $r->get('/resumes/{id}/versions', [ResumeController::class, 'versions']);
    $r->get('/resumes/{id}/compare', [ResumeController::class, 'compare']);
    $r->get('/versions/{id}', [ResumeController::class, 'showVersion']);
    $r->post('/versions/{id}/revert', [ResumeController::class, 'revert']);
    $r->post('/resumes/{id}/duplicate', [ResumeController::class, 'duplicate']);
    $r->post('/resumes/{id}/rename', [ResumeController::class, 'rename']);
    $r->post('/resumes/{id}/archive', [ResumeController::class, 'archive']);
    $r->post('/resumes/{id}/delete', [ResumeController::class, 'destroy']);
    $r->get('/resumes/{id}/export/{format}', [ResumeController::class, 'export']);
    $r->get('/resumes/{id}/quality', [ResumeController::class, 'quality']);
    $r->post('/resumes/{id}/validate-export', [ResumeController::class, 'validateExport']);
    $r->get('/resumes/{id}/country', [CountryController::class, 'lens']);
    $r->post('/resumes/{id}/country', [CountryController::class, 'apply']);

    // Templates & country guidance
    $r->get('/templates', [TemplateController::class, 'index']);
    $r->get('/templates/{slug}/sample', [TemplateController::class, 'sample']);
    $r->get('/countries', [CountryController::class, 'index']);
    $r->get('/countries/{code}', [CountryController::class, 'show']);

    // Import
    $r->get('/import', [ImportController::class, 'form']);
    $r->post('/import', [ImportController::class, 'upload']);
    $r->get('/import/{id}/review', [ImportController::class, 'review']);
    $r->post('/import/{id}/confirm', [ImportController::class, 'confirm']);
    $r->post('/import/{id}/delete', [ImportController::class, 'destroy']);

    // Job Match Studio
    $r->get('/job-match', [JobMatchController::class, 'index']);
    $r->post('/job-match', [JobMatchController::class, 'analyze']);
    $r->get('/job-match/{id}', [JobMatchController::class, 'show']);
    $r->post('/job-match/{id}/tailor', [JobMatchController::class, 'tailor']);
    $r->post('/job-match/{id}/answers', [JobMatchController::class, 'answers']);
    $r->post('/job-match/{id}/refresh', [JobMatchController::class, 'refresh']);
    $r->post('/job-match/{id}/delete', [JobMatchController::class, 'destroy']);
    $r->post('/job-match/{id}/requirements', [JobMatchController::class, 'addRequirements']);
    $r->post('/job-match/{id}/requirements/remove', [JobMatchController::class, 'removeRequirement']);

    // Applications
    $r->get('/applications', [ApplicationController::class, 'index']);
    $r->post('/applications', [ApplicationController::class, 'store']);
    $r->get('/applications/{id}', [ApplicationController::class, 'show']);
    $r->post('/applications/{id}', [ApplicationController::class, 'update']);
    $r->post('/applications/{id}/delete', [ApplicationController::class, 'destroy']);
    $r->post('/applications/{id}/status', [ApplicationController::class, 'move']);

    // Settings
    $r->get('/settings', [SettingsController::class, 'show']);
    $r->post('/settings/account', [SettingsController::class, 'updateAccount']);
    $r->post('/settings/password', [SettingsController::class, 'updatePassword']);
    $r->post('/settings/preferences', [SettingsController::class, 'updatePreferences']);
    $r->post('/settings/logout-everywhere', [SettingsController::class, 'logoutEverywhere']);
    $r->get('/settings/export', [SettingsController::class, 'exportData']);
    $r->post('/settings/delete-account', [SettingsController::class, 'deleteAccount']);
    $r->post('/settings/ai', [SettingsController::class, 'updateAi']);
    $r->post('/settings/ai/delete', [SettingsController::class, 'deleteAiKey']);
    $r->post('/settings/ai/test', [SettingsController::class, 'testAi']);
    $r->get('/ai/status', [AIController::class, 'status']);
    $r->post('/ai/preview', [AIController::class, 'preview']);
    $r->post('/ai/run', [AIController::class, 'run']);
    $r->post('/ai/accepted', [AIController::class, 'accepted']);
});

$r->group(['auth', 'admin'], function (Router $r) {
    $r->get('/admin', [AdminController::class, 'index']);
    $r->get('/admin/diagnostics', [AdminController::class, 'diagnostics']);
    $r->post('/admin/migrate', [AdminController::class, 'migrate']);
    $r->get('/admin/updates', [UpdateController::class, 'index']);
    $r->post('/admin/updates/check', [UpdateController::class, 'check']);
    $r->post('/admin/updates/install', [UpdateController::class, 'install']);
    $r->post('/admin/updates/next', [UpdateController::class, 'next']);
    $r->post('/admin/updates/undo', [UpdateController::class, 'undo']);
    $r->get('/admin/update/finish', [UpdateController::class, 'finish']);
    $r->post('/admin/maintenance', [AdminController::class, 'maintenance']);
    $r->post('/admin/diagnostics/mail', [AdminController::class, 'testMail']);
    $r->get('/admin/logs', [AdminController::class, 'logs']);
    $r->post('/admin/logs/clear', [AdminController::class, 'clearLogs']);
    $r->get('/admin/backups', [BackupController::class, 'index']);
    $r->post('/admin/backups', [BackupController::class, 'create']);
    $r->post('/admin/backups/restore', [BackupController::class, 'restore']);
    $r->get('/admin/backups/{name}/download', [BackupController::class, 'download']);
    $r->post('/admin/backups/{name}/delete', [BackupController::class, 'delete']);
    $r->get('/admin/users', [AdminController::class, 'users']);
    $r->post('/admin/users/{id}/status', [AdminController::class, 'userStatus']);
    $r->get('/admin/audit', [AdminController::class, 'audit']);
    $r->get('/admin/country-packs', [AdminController::class, 'countryPacks']);
    $r->get('/admin/ai', [AdminController::class, 'ai']);
    $r->post('/admin/ai', [AdminController::class, 'saveAi']);
    $r->post('/admin/ai/test', [AdminController::class, 'testAi']);
});

return $r;
