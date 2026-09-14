<?php

use App\Http\Controllers\Admin\DaneaDatabaseController;
use App\Http\Controllers\Admin\ReportMessagesController;
use App\Http\Controllers\Admin\RolesController;
use App\Http\Controllers\Admin\SystemLogController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\AssetsController;
use App\Http\Controllers\Auth\MapController;
use App\Http\Controllers\ClientsController;
use App\Http\Controllers\CustomerFolderController;
use App\Http\Controllers\CustomerMachineController;
use App\Http\Controllers\CustomerSiteDiagnosticsController;
use App\Http\Controllers\CustomerSiteUcmController;
use App\Http\Controllers\DaneaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Dev\BusinessInsightPreviewController;
use App\Http\Controllers\DiagnosticsController;
use App\Http\Controllers\FreeRadiusSettingsController;
use App\Http\Controllers\InterventionReportsController;
use App\Http\Controllers\MachineReportsController;
use App\Http\Controllers\MonitoringReportsController;
use App\Http\Controllers\MonitoringReportWorkflowController;
use App\Http\Controllers\NetworkStatusController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Settings\CustomerSitePositionsController;
use App\Http\Controllers\SystemAlertWorkOrderController;
use App\Http\Controllers\TicketsController;
use App\Http\Controllers\WorkOrdersController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

// Preview locale del Business Insight V2 con dati fittizi (richiesto
// esplicitamente, 14/09/2026) - FUORI dal gruppo 'auth' apposta: serve a
// chi sviluppa il layout in locale, senza bisogno di loggarsi con un
// utente vero. La protezione vera è dentro il controller stesso
// (ambiente 'local' o config('services.business_insight_preview')
// esplicito) - vedi BusinessInsightPreviewController.
Route::get('/dev/business-insight-preview', BusinessInsightPreviewController::class)
    ->name('dev.business-insight-preview');

Route::middleware(['auth', 'verified'])->group(function () {

    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard');

    Route::get('/notifications/{notification}/open', [NotificationsController::class, 'open'])
        ->name('notifications.open');

    Route::post('/notifications/read-all', [NotificationsController::class, 'readAll'])
        ->name('notifications.read-all');

    /*
    |--------------------------------------------------------------------------
    | Solo root - mai sbloccabili tramite un'azione personalizzata, per non
    | rischiare che qualcuno si conceda da solo più potere di quanto un root
    | voglia davvero dare (gestione utenti = gestione dei permessi stessi).
    |--------------------------------------------------------------------------
    */
    Route::middleware('root')->group(function () {

        Route::get('/admin/users', [UsersController::class, 'index'])
            ->name('admin.users.index');

        Route::post('/admin/users', [UsersController::class, 'store'])
            ->name('admin.users.store');

        Route::post('/admin/users/{user}/resend-invite', [UsersController::class, 'resendInvite'])
            ->name('admin.users.resend-invite');

        Route::patch('/admin/users/{user}/role', [UsersController::class, 'updateRole'])
            ->name('admin.users.update-role');

        Route::delete('/admin/users/{user}', [UsersController::class, 'destroy'])
            ->name('admin.users.destroy');

        Route::get('/admin/roles', [RolesController::class, 'index'])
            ->name('admin.roles.index');

        Route::post('/admin/roles/reorder', [RolesController::class, 'reorder'])
            ->name('admin.roles.reorder');

        Route::get('/admin/roles/create', [RolesController::class, 'create'])
            ->name('admin.roles.create');

        Route::post('/admin/roles', [RolesController::class, 'store'])
            ->name('admin.roles.store');

        Route::get('/admin/roles/{role}/edit', [RolesController::class, 'edit'])
            ->name('admin.roles.edit');

        Route::put('/admin/roles/{role}', [RolesController::class, 'update'])
            ->name('admin.roles.update');

        Route::delete('/admin/roles/{role}', [RolesController::class, 'destroy'])
            ->name('admin.roles.destroy');

        Route::get('/admin/report-messages', [ReportMessagesController::class, 'index'])
            ->name('admin.report-messages.index');

        // Prima della rotta jolly {key} sotto (pattern '.*'): altrimenti
        // "reset-all" verrebbe interpretato come una chiave qualunque
        // invece di far scattare questa azione dedicata.
        Route::delete('/admin/report-messages/reset-all', [ReportMessagesController::class, 'resetAll'])
            ->name('admin.report-messages.reset-all');

        Route::put('/admin/report-messages/{key}', [ReportMessagesController::class, 'update'])
            ->where('key', '.*')
            ->name('admin.report-messages.update');

        Route::delete('/admin/report-messages/{key}', [ReportMessagesController::class, 'reset'])
            ->where('key', '.*')
            ->name('admin.report-messages.reset');

        Route::get('/system/logs', [SystemLogController::class, 'index'])
            ->name('system.logs.index');

        Route::get('/system/danea-database', [DaneaDatabaseController::class, 'index'])
            ->name('system.danea-database.index');

        Route::post('/system/danea-database/sync', [DaneaDatabaseController::class, 'requestSync'])
            ->name('system.danea-database.sync');
    });

    /*
    |--------------------------------------------------------------------------
    | Ogni pagina gated dal permesso "modulo.azione" corrispondente (vedi
    | App\Support\PermissionCatalog). Il root bypassa tutto (Gate::before in
    | AppServiceProvider), un utente semplice vede solo ciò che le sue
    | "azioni" assegnate gli concedono.
    |--------------------------------------------------------------------------
    */

    Route::get('/clients/create', [ClientsController::class, 'create'])
        ->middleware('permission:clients.create')
        ->name('clients.create');

    Route::post('/clients', [ClientsController::class, 'store'])
        ->middleware('permission:clients.create')
        ->name('clients.store');

    Route::get('/clients/{customer}/edit', [ClientsController::class, 'edit'])
        ->middleware('permission:clients.edit')
        ->name('clients.edit');

    Route::put('/clients/{customer}', [ClientsController::class, 'update'])
        ->middleware('permission:clients.edit')
        ->name('clients.update');

    Route::post('/clients/{customer}/machines', [CustomerMachineController::class, 'store'])
        ->middleware('permission:clients.edit')
        ->name('clients.machines.store');

    Route::patch('/clients/{customer}/machines/{machine}/token', [CustomerMachineController::class, 'regenerateToken'])
        ->middleware('permission:clients.edit')
        ->name('clients.machines.token');

    Route::delete('/clients/{customer}/machines/{machine}', [CustomerMachineController::class, 'revoke'])
        ->middleware('permission:clients.edit')
        ->name('clients.machines.revoke');

    Route::post('/clients/{customer}/machines/{machine}/request-full-check', [CustomerMachineController::class, 'requestFullCheck'])
        ->middleware('permission:clients.edit')
        ->name('clients.machines.request-full-check');

    Route::post('/clients/{customer}/machines/request-full-check-all', [CustomerMachineController::class, 'requestFullCheckAll'])
        ->middleware('permission:clients.edit')
        ->name('clients.machines.request-full-check-all');

    Route::patch('/clients/{customer}/machines/{machine}/assigned-user', [CustomerMachineController::class, 'updateAssignedUser'])
        ->middleware('permission:clients.edit')
        ->name('clients.machines.assigned-user');

    Route::post('/clients/{customer}/agent-enrollment-token/regenerate', [CustomerMachineController::class, 'regenerateEnrollmentToken'])
        ->middleware('permission:clients.edit')
        ->name('clients.agent-enrollment-token.regenerate');

    Route::get('/clients/{customer}/machines/{machine}/reports/{report}', [MachineReportsController::class, 'show'])
        ->middleware('permission:clients.view')
        ->name('clients.machines.reports.show');

    Route::get('/clients/{customer}/machines/{machine}/reports/{report}/html', [MachineReportsController::class, 'downloadHtml'])
        ->middleware('permission:clients.view')
        ->name('clients.machines.reports.html');

    Route::patch('/clients/{customer}/sites/{site}/diagnostics', [CustomerSiteDiagnosticsController::class, 'update'])
        ->middleware('permission:clients.edit')
        ->name('clients.sites.diagnostics.update');

    Route::patch('/clients/{customer}/sites/{site}/ucm', [CustomerSiteUcmController::class, 'update'])
        ->middleware('permission:clients.edit')
        ->name('clients.sites.ucm.update');

    Route::get('/clients/{customer}/sites/{site}/ucm-extensions', [CustomerSiteUcmController::class, 'extensions'])
        ->middleware('permission:clients.edit')
        ->name('clients.sites.ucm-extensions');

    Route::post('/clients/{customer}/sites/{site}/ucm-extensions', [CustomerSiteUcmController::class, 'updateExtensions'])
        ->middleware('permission:clients.edit')
        ->name('clients.sites.ucm-extensions.update');

    Route::get('/clients', [ClientsController::class, 'index'])
        ->middleware('permission:clients.view')
        ->name('clients.index');

    Route::prefix('/clients/{customer}/folders')->name('customer-folders.')->group(function () {
        Route::get('/', [CustomerFolderController::class, 'index'])->name('index');
        Route::post('/folder', [CustomerFolderController::class, 'storeFolder'])->name('folder.store');
        Route::post('/file', [CustomerFolderController::class, 'storeFile'])->name('file.store');
        Route::get('/trash', [CustomerFolderController::class, 'trash'])->name('trash');
        Route::get('/items/{item}/download', [CustomerFolderController::class, 'download'])->whereNumber('item')->name('download');
        Route::patch('/items/{item}', [CustomerFolderController::class, 'rename'])->whereNumber('item')->name('rename');
        Route::delete('/items/{item}', [CustomerFolderController::class, 'destroy'])->whereNumber('item')->name('destroy');
        Route::post('/items/{item}/restore', [CustomerFolderController::class, 'restore'])->withTrashed()->whereNumber('item')->name('restore');
        Route::delete('/items/{item}/force', [CustomerFolderController::class, 'forceDestroy'])->withTrashed()->whereNumber('item')->name('force-destroy');
        Route::get('/items/{item}/permissions', [CustomerFolderController::class, 'permissions'])->whereNumber('item')->name('permissions');
        Route::put('/items/{item}/permissions', [CustomerFolderController::class, 'updatePermissions'])->whereNumber('item')->name('permissions.update');
        Route::get('/{folder}', [CustomerFolderController::class, 'show'])->whereNumber('folder')->name('show');
    });

    Route::get('/clients/{customer}', [ClientsController::class, 'show'])
        ->middleware('permission:clients.view')
        ->name('clients.show');

    Route::post('/work-orders', [WorkOrdersController::class, 'store'])
        ->middleware('permission:work_orders.assign')
        ->name('work-orders.store');

    Route::patch('/work-orders/{workOrder}', [WorkOrdersController::class, 'update'])
        ->middleware('permission:work_orders.assign')
        ->name('work-orders.update');

    Route::get('/work-orders', [WorkOrdersController::class, 'index'])
        ->middleware('permission:work_orders.view')
        ->name('work-orders.index');

    Route::get('/work-orders/calendar', [WorkOrdersController::class, 'calendar'])
        ->middleware('permission:work_orders.view')
        ->name('work-orders.calendar');

    Route::get('/tickets', [TicketsController::class, 'index'])
        ->middleware('permission:tickets.view')
        ->name('tickets.index');

    Route::post('/tickets', [TicketsController::class, 'store'])
        ->middleware('permission:tickets.create')
        ->name('tickets.store');

    Route::get('/tickets/{ticketId}', [TicketsController::class, 'show'])
        ->whereNumber('ticketId')
        ->middleware('permission:tickets.view')
        ->name('tickets.show');

    Route::put('/tickets/{ticketId}', [TicketsController::class, 'update'])
        ->whereNumber('ticketId')
        ->middleware('permission:tickets.update')
        ->name('tickets.update');

    Route::post('/tickets/{ticketId}/articles', [TicketsController::class, 'storeArticle'])
        ->whereNumber('ticketId')
        ->middleware('permission:tickets.reply')
        ->name('tickets.articles.store');

    // Nessun middleware 'permission:...' qui: quale permesso serve dipende
    // dallo stato di destinazione (e di partenza) della richiesta, non è
    // statico come sulle altre rotte - vedi il controllo dentro
    // WorkOrdersController::updateStatus().
    Route::patch('/work-orders/{workOrder}/status', [WorkOrdersController::class, 'updateStatus'])
        ->name('work-orders.update-status');

    Route::get('/work-orders/{workOrder}/report/create', [InterventionReportsController::class, 'create'])
        ->middleware('permission:intervention_reports.create')
        ->name('intervention-reports.create');

    Route::post('/work-orders/{workOrder}/report', [InterventionReportsController::class, 'store'])
        ->middleware('permission:intervention_reports.create')
        ->name('intervention-reports.store');

    Route::get('/clients/{customer}/diagnostics', [DiagnosticsController::class, 'show'])
        ->middleware('permission:diagnostics.view')
        ->name('diagnostics.show');

    Route::get('/monitoring-reports/{monitoringReport}', [MonitoringReportsController::class, 'show'])
        ->middleware('permission:monitoring_reports.view')
        ->name('monitoring-reports.show');

    Route::get('/monitoring-reports/{monitoringReport}/print', [MonitoringReportsController::class, 'print'])
        ->middleware('permission:monitoring_reports.view')
        ->name('monitoring-reports.print');

    Route::delete('/monitoring-reports/{monitoringReport}', [MonitoringReportsController::class, 'destroy'])
        ->middleware('permission:monitoring_reports.delete')
        ->name('monitoring-reports.destroy');

    Route::post('/monitoring-reports/{monitoringReport}/regenerate', [MonitoringReportsController::class, 'regenerate'])
        ->middleware('permission:monitoring_reports.delete')
        ->name('monitoring-reports.regenerate');

    // Stessa azione dietro due permessi: creare l'archivio (zip + cancella i
    // dati grezzi) richiede lo stesso permesso della cancellazione, dato che
    // implica proprio quello (solo sui dati sorgente, mai sul report finale).
    Route::post('/monitoring-reports/{monitoringReport}/archive-raw-data', [MonitoringReportsController::class, 'archiveRawData'])
        ->middleware('permission:monitoring_reports.delete')
        ->name('monitoring-reports.archive-raw-data');

    Route::get('/monitoring-reports/{monitoringReport}/raw-data-archive', [MonitoringReportsController::class, 'downloadRawDataArchive'])
        ->middleware('permission:monitoring_reports.delete')
        ->name('monitoring-reports.raw-data-archive');

    Route::post('/monitoring-reports/{monitoringReport}/workflow/{transition}', [MonitoringReportWorkflowController::class, 'update'])
        ->name('monitoring-reports.workflow');

    // Stessa idea di 'workflow' sopra: nessun middleware permission: qui,
    // il permesso lo decide UpdateReportCustomerSettingsRequest::authorize()
    // - servono ENTRAMBI clients.edit E monitoring_reports.view (il cliente
    // resta l'owner del dato, ma si modifica solo da chi può anche vedere
    // il report), un singolo middleware non potrebbe esprimere l'AND.
    Route::patch('/monitoring-reports/{monitoringReport}/customer-settings', [MonitoringReportsController::class, 'updateCustomerSettings'])
        ->name('monitoring-reports.customer-settings');

    Route::post('/system-alerts/{systemAlert}/work-order', [SystemAlertWorkOrderController::class, 'store'])
        ->name('system-alerts.work-order');

    Route::get('/assets', [AssetsController::class, 'index'])
        ->middleware('permission:assets.view')
        ->name('assets.index');

    Route::get('/danea', [DaneaController::class, 'index'])
        ->middleware('permission:danea.view')
        ->name('danea.index');

    Route::get('/network-status', [NetworkStatusController::class, 'index'])
        ->middleware('permission:network_status.view')
        ->name('network-status.index');

    Route::get('/map', [MapController::class, 'map'])
        ->middleware('permission:map.view')
        ->name('map');

    // FreeRADIUS
    Route::get('/settings/integrations/freeradius', [FreeRadiusSettingsController::class, 'index'])
        ->middleware('permission:freeradius_settings.view')
        ->name('settings.freeradius');

    Route::post('/settings/integrations/freeradius/save', [FreeRadiusSettingsController::class, 'save'])
        ->middleware('permission:freeradius_settings.edit')
        ->name('settings.freeradius.save');

    Route::post('/settings/integrations/freeradius/test', [FreeRadiusSettingsController::class, 'test'])
        ->middleware('permission:freeradius_settings.edit')
        ->name('settings.freeradius.test');

    Route::delete('/settings/integrations/freeradius/{server}', [FreeRadiusSettingsController::class, 'destroy'])
        ->middleware('permission:freeradius_settings.delete')
        ->name('settings.freeradius.destroy');

    // Posizioni sedi
    Route::get('/settings/customer-site-positions', [CustomerSitePositionsController::class, 'index'])
        ->middleware('permission:site_positions.view')
        ->name('settings.customer-site-positions.index');

    Route::patch('/settings/customer-site-positions/{site}', [CustomerSitePositionsController::class, 'update'])
        ->middleware('permission:site_positions.edit')
        ->name('settings.customer-site-positions.update');

    Route::post('/settings/customer-site-positions/{site}/geocode', [CustomerSitePositionsController::class, 'geocode'])
        ->middleware('permission:site_positions.edit')
        ->name('settings.customer-site-positions.geocode');

    /*
    |--------------------------------------------------------------------------
    | Sempre accessibili a chiunque sia autenticato (nessun dato di modulo)
    |--------------------------------------------------------------------------
    */

    Route::get('/profile', [ProfileController::class, 'edit'])
        ->name('profile.edit');

    Route::patch('/profile', [ProfileController::class, 'update'])
        ->name('profile.update');

    Route::delete('/profile', [ProfileController::class, 'destroy'])
        ->name('profile.destroy');

});

require __DIR__.'/auth.php';
