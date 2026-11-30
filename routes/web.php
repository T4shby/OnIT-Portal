<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\ClientController;
use App\Http\Controllers\Admin\ClientMfaMethodsController;
use App\Http\Controllers\Admin\ClientMicrosoft365DirectoryController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\IntegrationHealthController;
use App\Http\Controllers\Admin\PortalLinkController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Auth\MicrosoftAuthController;
use App\Http\Controllers\ClientAdminDashboardController;
use App\Http\Controllers\ClientBackupsController;
use App\Http\Controllers\ClientReportsController;
use App\Http\Controllers\HuntressSecurityController;
use App\Http\Controllers\Admin\ClientDropsuiteBackupController;
use App\Http\Controllers\Admin\DropsuiteOrganizationController;
use App\Http\Controllers\Admin\ClientHuntressSecurityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Microsoft365DirectoryController;
use App\Http\Controllers\Microsoft365MfaMethodsController;
use App\Http\Controllers\Integrations\Pax8LaunchController;
use App\Http\Controllers\Integrations\SuperOpsLaunchController;
use App\Http\Controllers\ContactSupportController;
use App\Http\Controllers\SupportController;
use App\Enums\UserRole;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [MicrosoftAuthController::class, 'showLogin'])->name('login');
    Route::get('/auth/microsoft', [MicrosoftAuthController::class, 'redirect'])->name('auth.microsoft');
    Route::get('/auth/microsoft/callback', [MicrosoftAuthController::class, 'callback'])
        ->middleware('throttle:auth-callback')
        ->name('auth.microsoft.callback');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [MicrosoftAuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/reports', [ClientReportsController::class, 'index'])
        ->middleware('can:view-organisation-wide')
        ->name('reports.index');

    Route::prefix('contact-support')->name('contact-support.')->middleware('can:contact-support')->group(function () {
        Route::get('/', [ContactSupportController::class, 'index'])->name('index');
        Route::get('/new-starter', [ContactSupportController::class, 'createNewStarter'])->name('new-starter');
        Route::post('/new-starter', [ContactSupportController::class, 'storeNewStarter'])
            ->middleware('throttle:12,1')
            ->name('new-starter.store');
    });

    Route::prefix('support')->name('support.')->group(function () {
        Route::get('/', [SupportController::class, 'index'])->name('index');
        Route::get('/create', [SupportController::class, 'create'])->name('create');
        Route::post('/', [SupportController::class, 'store'])
            ->middleware('throttle:support-ticket-store')
            ->name('store');
        Route::get('/{ticketId}/actions', [SupportController::class, 'actions'])
            ->middleware('throttle:30,1')
            ->name('actions');
        Route::get('/{ticketId}', [SupportController::class, 'show'])->name('show');
    });

    Route::get('/integrations/superops/launch', SuperOpsLaunchController::class)
        ->middleware('throttle:integrations-launch')
        ->name('integrations.superops.launch');

    Route::get('/integrations/pax8/launch', Pax8LaunchController::class)
        ->middleware('throttle:integrations-launch')
        ->name('integrations.pax8.launch');

    Route::get('/microsoft-365/directory', [Microsoft365DirectoryController::class, 'index'])
        ->middleware('can:view-m365-directory')
        ->name('microsoft-365.directory');

    Route::get('/microsoft-365/directory/export', [Microsoft365DirectoryController::class, 'export'])
        ->middleware('can:view-m365-directory')
        ->name('microsoft-365.directory.export');

    Route::get('/microsoft-365/directory/live', [Microsoft365DirectoryController::class, 'live'])
        ->middleware('can:view-m365-directory')
        ->name('microsoft-365.directory.live');

    Route::post('/microsoft-365/directory/refresh', [Microsoft365DirectoryController::class, 'refresh'])
        ->middleware(['can:view-m365-directory', 'throttle:6,1'])
        ->name('microsoft-365.directory.refresh');

    Route::get('/microsoft-365/mfa-methods', [Microsoft365MfaMethodsController::class, 'show'])
        ->middleware('can:view-mfa-methods')
        ->name('microsoft-365.mfa-methods');

    Route::post('/microsoft-365/mfa-methods/refresh', [Microsoft365MfaMethodsController::class, 'refresh'])
        ->middleware(['can:view-mfa-methods', 'throttle:6,1'])
        ->name('microsoft-365.mfa-methods.refresh');

    Route::get('/microsoft-365/mfa-methods/export', [Microsoft365MfaMethodsController::class, 'export'])
        ->middleware('can:view-mfa-methods')
        ->name('microsoft-365.mfa-methods.export');

    Route::get('/services/support-devices', [ClientAdminDashboardController::class, 'index'])
        ->middleware('can:view-client-admin-dashboard')
        ->name('client-admin.dashboard');

    Route::get('/services/support-devices/live', [ClientAdminDashboardController::class, 'live'])
        ->middleware('can:view-client-admin-dashboard')
        ->name('client-admin.live');

    Route::post('/services/support-devices/refresh', [ClientAdminDashboardController::class, 'refresh'])
        ->middleware(['can:view-client-admin-dashboard', 'throttle:6,1'])
        ->name('client-admin.refresh');

    Route::redirect('/client-admin', '/services/support-devices');
    Route::redirect('/client-admin/live', '/services/support-devices/live');

    Route::get('/client-admin/backups', [ClientBackupsController::class, 'index'])
        ->middleware('can:view-organisation-wide')
        ->name('client-admin.backups');

    Route::get('/security/huntress', [HuntressSecurityController::class, 'index'])
        ->middleware('can:view-huntress-security')
        ->name('security.huntress.index');

    Route::get('/security/huntress/cases/{incident}', [HuntressSecurityController::class, 'show'])
        ->middleware('can:view-huntress-security')
        ->name('security.huntress.show');

    Route::post('/security/huntress/refresh', [HuntressSecurityController::class, 'refresh'])
        ->middleware(['can:view-huntress-security', 'throttle:6,1'])
        ->name('security.huntress.refresh');

    Route::prefix('admin')
        ->name('admin.')
        ->middleware('role:'.implode(',', UserRole::adminRoles()))
        ->group(function () {
            Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
            Route::get('sold-product-coverage/export', [AdminDashboardController::class, 'exportProductCoverage'])
                ->name('dashboard.coverage-export');
            Route::get('integration-health', [IntegrationHealthController::class, 'index'])
                ->name('integration-health.index');
            Route::get('integration-health/live', [IntegrationHealthController::class, 'live'])
                ->name('integration-health.live');
            Route::put('integration-health/freshness', [IntegrationHealthController::class, 'updateFreshness'])
                ->name('integration-health.freshness.update');

            Route::get('clients/{client}/microsoft-365', [ClientMicrosoft365DirectoryController::class, 'show'])
                ->name('clients.microsoft-365');
            Route::get('clients/{client}/microsoft-365/live', [ClientMicrosoft365DirectoryController::class, 'liveForClient'])
                ->name('clients.microsoft-365.live');
            Route::get('clients/{client}/microsoft-365/export', [ClientMicrosoft365DirectoryController::class, 'exportForClient'])
                ->name('clients.microsoft-365.export');
            Route::get('clients/{client}/mfa-methods', [ClientMfaMethodsController::class, 'show'])
                ->name('clients.mfa-methods');
            Route::post('clients/{client}/mfa-methods/refresh', [ClientMfaMethodsController::class, 'refresh'])
                ->middleware('throttle:10,1')
                ->name('clients.mfa-methods.refresh');
            Route::get('clients/{client}/mfa-methods/export', [ClientMfaMethodsController::class, 'export'])
                ->name('clients.mfa-methods.export');
            Route::get('clients/{client}/security/huntress', [ClientHuntressSecurityController::class, 'showForClient'])
                ->name('clients.security.huntress');
            Route::get('clients/{client}/security/huntress/cases/{incident}', [ClientHuntressSecurityController::class, 'incidentForClient'])
                ->name('clients.security.huntress.show');
            Route::post('clients/{client}/security/huntress/refresh', [ClientHuntressSecurityController::class, 'refreshForClient'])
                ->middleware('throttle:6,1')
                ->name('clients.security.huntress.refresh');
            Route::get('clients/{client}/dropsuite', [ClientDropsuiteBackupController::class, 'show'])
                ->name('clients.dropsuite');
            Route::post('clients/{client}/dropsuite/refresh', [ClientDropsuiteBackupController::class, 'refresh'])
                ->middleware('throttle:6,1')
                ->name('clients.dropsuite.refresh');
            Route::get('graph-reconsent', [ClientController::class, 'graphReconsent'])
                ->name('clients.graph-reconsent');
            Route::get('dropsuite-organizations', [DropsuiteOrganizationController::class, 'index'])
                ->name('clients.dropsuite-organizations');
            Route::post('dropsuite-organizations', [DropsuiteOrganizationController::class, 'assign'])
                ->middleware('throttle:30,1')
                ->name('clients.dropsuite-organizations.assign');
            Route::resource('clients', ClientController::class)->except(['show']);
            Route::post('clients/{client}/domains', [ClientController::class, 'storeDomain'])
                ->middleware('throttle:30,1')
                ->name('clients.domains.store');
            Route::post('clients/{client}/domains/sync-entra', [ClientController::class, 'syncEntraDomains'])
                ->middleware('throttle:10,1')
                ->name('clients.domains.sync-entra');
            Route::post('clients/{client}/dkim-signing/refresh', [ClientController::class, 'refreshDkimSigning'])
                ->middleware('throttle:10,1')
                ->name('clients.dkim-signing.refresh');
            Route::post('clients/{client}/domains/{domain}/check', [ClientController::class, 'checkDomain'])
                ->middleware('throttle:30,1')
                ->name('clients.domains.check');
            Route::get('clients/{client}/domains/export', [ClientController::class, 'exportDomains'])
                ->name('clients.domains.export');
            Route::delete('clients/{client}/domains/{domain}', [ClientController::class, 'destroyDomain'])
                ->name('clients.domains.destroy');
            Route::post('clients/{client}/sync-entra', [ClientController::class, 'syncEntra'])
                ->middleware('throttle:entra-sync')
                ->name('clients.sync-entra');
            Route::put('clients/{client}/onboarding', [ClientController::class, 'updateOnboarding'])
                ->name('clients.onboarding.update');
            Route::post('clients/{client}/bootstrap-entra', [ClientController::class, 'bootstrapEntra'])
                ->name('clients.bootstrap-entra');
            Route::get('gdap', [\App\Http\Controllers\Admin\GdapController::class, 'index'])
                ->name('gdap.index');
            Route::post('gdap/refresh', [\App\Http\Controllers\Admin\GdapController::class, 'refreshAll'])
                ->middleware('throttle:6,1')
                ->name('gdap.refresh');
            Route::get('clients/{client}/gdap', [\App\Http\Controllers\Admin\GdapController::class, 'show'])
                ->name('clients.gdap.show');
            Route::post('clients/{client}/gdap', [ClientController::class, 'refreshGdap'])
                ->middleware('throttle:6,1')
                ->name('clients.gdap.refresh');
            Route::post('clients/{client}/gdap/create', [\App\Http\Controllers\Admin\GdapController::class, 'create'])
                ->middleware('throttle:6,1')
                ->name('clients.gdap.create');
            Route::post('clients/{client}/gdap/{relationship}/assign-groups', [\App\Http\Controllers\Admin\GdapController::class, 'assignGroups'])
                ->middleware('throttle:10,1')
                ->name('clients.gdap.assign-groups');
            Route::post('clients/{client}/gdap/{relationship}/email-approval', [\App\Http\Controllers\Admin\GdapController::class, 'emailApproval'])
                ->middleware('throttle:6,1')
                ->name('clients.gdap.email-approval');
            Route::post('clients/{client}/apply-scim', [ClientController::class, 'applyScim'])
                ->middleware('throttle:10,1')
                ->name('clients.apply-scim');
            Route::post('clients/{client}/retry-scim-export', [ClientController::class, 'retryScimExport'])
                ->middleware('throttle:10,1')
                ->name('clients.retry-scim-export');
            Route::post('clients/{client}/apply-client-sso', [ClientController::class, 'applyClientSso'])
                ->middleware('throttle:10,1')
                ->name('clients.apply-client-sso');
            Route::get('clients/{client}/users', [UserController::class, 'forClient'])
                ->name('clients.users.index');
            Route::get('users', [UserController::class, 'index'])->name('users.index');
            Route::resource('users', UserController::class)->except(['show', 'index']);
            Route::middleware('role:'.UserRole::SuperAdmin->value)->group(function () {
                Route::resource('team', TeamController::class)
                    ->except(['show'])
                    ->parameters(['team' => 'user']);
            });
            Route::resource('portal-links', PortalLinkController::class)->except(['show']);

            Route::get('settings', [SettingController::class, 'index'])->name('settings.index');
            Route::put('settings', [SettingController::class, 'update'])->name('settings.update');

            Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');
        });
});
