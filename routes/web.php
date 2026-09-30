<?php

use App\Http\Controllers\Admin\DaneaDatabaseController;
use App\Http\Controllers\Admin\RolesController;
use App\Http\Controllers\Admin\SystemLogController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\AssetsController;
use App\Http\Controllers\Auth\MapController;
use App\Http\Controllers\ClientsController;
use App\Http\Controllers\ContractController;
use App\Http\Controllers\CustomerFolderController;
use App\Http\Controllers\CustomerSiteController;
use App\Http\Controllers\CustomerSiteDiagnosticsController;
use App\Http\Controllers\CustomerSiteServiceController;
use App\Http\Controllers\CustomerSiteUcmController;
use App\Http\Controllers\DaneaController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiagnosticsController;
use App\Http\Controllers\DocumentsController;
use App\Http\Controllers\DocumentTemplateController;
use App\Http\Controllers\DocumentUploadController;
use App\Http\Controllers\FreeRadiusSettingsController;
use App\Http\Controllers\InfrastructureLinkController;
use App\Http\Controllers\InfrastructureNodeController;
use App\Http\Controllers\InfrastructureNodePortController;
use App\Http\Controllers\InfrastructurePopController;
use App\Http\Controllers\InfrastructureRackController;
use App\Http\Controllers\InfrastructureUplinkController;
use App\Http\Controllers\InterventionReportsController;
use App\Http\Controllers\IpInventoryController;
use App\Http\Controllers\MonitoringReportsController;
use App\Http\Controllers\NetworkBrasController;
use App\Http\Controllers\NetworkKitController;
use App\Http\Controllers\NetworkStatusController;
use App\Http\Controllers\NocController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuoteController;
use App\Http\Controllers\ServiceControlController;
use App\Http\Controllers\Settings\ContractSectionsController;
use App\Http\Controllers\Settings\CustomerSitePositionsController;
use App\Http\Controllers\Settings\DocumentPlaceholdersController;
use App\Http\Controllers\Settings\WorkOrderOperationTemplateController;
use App\Http\Controllers\SystemAlertWorkOrderController;
use App\Http\Controllers\TicketsController;
use App\Http\Controllers\WorkOrderActivityController;
use App\Http\Controllers\WorkOrdersController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'));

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

        Route::get('/settings/work-order-operation-templates', [WorkOrderOperationTemplateController::class, 'index'])
            ->name('settings.work-order-operation-templates.index');
        Route::post('/settings/work-order-operation-templates', [WorkOrderOperationTemplateController::class, 'store'])
            ->name('settings.work-order-operation-templates.store');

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

    Route::get('/clients/{customer}/monitoring-reports', [MonitoringReportsController::class, 'index'])
        ->middleware('permission:monitoring_reports.view')
        ->name('monitoring-reports.index');

    Route::post('/clients/{customer}/monitoring-reports', [MonitoringReportsController::class, 'store'])
        ->middleware('permission:monitoring_reports.edit')
        ->name('monitoring-reports.store');

    Route::get('/clients/{customer}/monitoring-reports/{monitoringReport}/preview', [MonitoringReportsController::class, 'preview'])
        ->middleware('permission:monitoring_reports.view')
        ->name('monitoring-reports.preview');

    Route::get('/clients/{customer}/monitoring-reports/{monitoringReport}', [MonitoringReportsController::class, 'show'])
        ->middleware('permission:monitoring_reports.view')
        ->name('monitoring-reports.show');

    Route::post('/clients/{customer}/monitoring-reports/{monitoringReport}/approve', [MonitoringReportsController::class, 'approve'])
        ->middleware('permission:monitoring_reports.approve')
        ->name('monitoring-reports.approve');

    Route::post('/clients/{customer}/monitoring-reports/{monitoringReport}/send', [MonitoringReportsController::class, 'send'])
        ->middleware('permission:monitoring_reports.send')
        ->name('monitoring-reports.send');

    Route::get('/clients/{customer}', [ClientsController::class, 'show'])
        ->middleware('permission:clients.view')
        ->name('clients.show');

    Route::middleware('permission:clients.edit')->scopeBindings()->group(function () {
        Route::post('/clients/{customer}/sites', [CustomerSiteController::class, 'store'])->name('clients.sites.store');
        Route::put('/clients/{customer}/sites/{site}', [CustomerSiteController::class, 'update'])->name('clients.sites.update');
        Route::delete('/clients/{customer}/sites/{site}', [CustomerSiteController::class, 'destroy'])->name('clients.sites.destroy');
    });

    Route::prefix('/clients/{customer}/sites/{site}/services')->name('customer-services.')->scopeBindings()->group(function () {
        Route::get('/', [CustomerSiteServiceController::class, 'index'])->middleware('permission:services.view')->name('index');
        Route::post('/', [CustomerSiteServiceController::class, 'store'])->middleware('permission:services.manage')->name('store');
        Route::patch('/{assignment}', [CustomerSiteServiceController::class, 'update'])->middleware('permission:services.manage')->name('update');
        Route::post('/{assignment}/transition', [CustomerSiteServiceController::class, 'transition'])->middleware('permission:services.manage')->name('transition');
        Route::get('/{assignment}/credentials', [CustomerSiteServiceController::class, 'credentials'])->middleware('permission:services.credentials_view')->name('credentials');
        Route::post('/{assignment}/credentials/rotate', [CustomerSiteServiceController::class, 'rotateCredentials'])->middleware('permission:services.credentials_manage')->name('credentials.rotate');
        Route::post('/plans', [CustomerSiteServiceController::class, 'storePlan'])->middleware('permission:services.manage')->name('plans.store');
    });

    Route::prefix('/clients/{customer}/sites/{site}/services/{assignment}/contracts')->name('contracts.')->scopeBindings()->group(function () {
        Route::get('/', [ContractController::class, 'index'])->middleware('permission:documents.view')->name('index');
        Route::post('/', [ContractController::class, 'store'])->middleware('permission:documents.create')->name('store');
    });

    Route::prefix('/clients/{customer}/quotes')->name('quotes.')->group(function () {
        Route::get('/', [QuoteController::class, 'index'])->middleware('permission:documents.view')->name('index');
        Route::post('/', [QuoteController::class, 'store'])->middleware('permission:documents.create')->name('store');
    });

    Route::get('/documents', [DocumentsController::class, 'index'])->middleware('permission:documents.view')->name('documents.index');
    Route::get('/documents/upload', [DocumentUploadController::class, 'create'])->middleware('permission:documents.create')->name('documents.upload.create');
    Route::post('/documents/upload', [DocumentUploadController::class, 'store'])->middleware('permission:documents.create')->name('documents.upload.store');
    Route::get('/documents/unassigned', [DocumentUploadController::class, 'unassigned'])->middleware('permission:documents.create')->name('documents.unassigned');
    Route::post('/documents/{document}/associate', [DocumentUploadController::class, 'associate'])->middleware('permission:documents.create')->name('documents.associate');

    Route::prefix('/documents/{document}')->name('documents.')->scopeBindings()->group(function () {
        Route::post('/regenerate', [ContractController::class, 'regenerate'])->middleware('permission:documents.create')->name('regenerate');
        Route::get('/versions/{version}/download', [ContractController::class, 'download'])->middleware('permission:documents.view')->name('versions.download');
        Route::post('/versions/{version}/void', [ContractController::class, 'void'])->middleware('permission:documents.void')->name('versions.void');
        Route::post('/versions/{version}/email', [ContractController::class, 'email'])->middleware('permission:documents.create')->name('versions.email');
    });

    Route::prefix('/document-templates')->name('document-templates.')->middleware('permission:documents.templates_manage')->group(function () {
        Route::get('/', [DocumentTemplateController::class, 'index'])->name('index');
        Route::post('/', [DocumentTemplateController::class, 'store'])->name('store');
        Route::put('/{template}', [DocumentTemplateController::class, 'update'])->name('update');
    });

    Route::prefix('/settings/contract-sections')->name('settings.contract-sections.')->middleware('permission:documents.templates_manage')->group(function () {
        Route::get('/', [ContractSectionsController::class, 'index'])->name('index');
        Route::post('/', [ContractSectionsController::class, 'store'])->name('store');
        Route::put('/{section}', [ContractSectionsController::class, 'update'])->name('update');
        Route::delete('/{section}', [ContractSectionsController::class, 'destroy'])->name('destroy');
    });

    Route::prefix('/settings/document-placeholders')->name('settings.document-placeholders.')->middleware('permission:documents.templates_manage')->group(function () {
        Route::get('/', [DocumentPlaceholdersController::class, 'index'])->name('index');
        Route::post('/', [DocumentPlaceholdersController::class, 'store'])->name('store');
        Route::put('/{placeholder}', [DocumentPlaceholdersController::class, 'update'])->name('update');
        Route::delete('/{placeholder}', [DocumentPlaceholdersController::class, 'destroy'])->name('destroy');
    });

    Route::post('/work-orders', [WorkOrdersController::class, 'store'])
        ->middleware('permission:work_orders.assign')
        ->name('work-orders.store');

    Route::delete('/work-orders/{workOrder}', [WorkOrdersController::class, 'destroy'])
        ->whereNumber('workOrder')
        ->middleware('permission:work_orders.delete')
        ->name('work-orders.destroy');

    Route::patch('/work-orders/{workOrder}', [WorkOrdersController::class, 'update'])
        ->middleware('permission:work_orders.assign')
        ->name('work-orders.update');

    Route::get('/work-orders', [WorkOrdersController::class, 'index'])
        ->middleware('permission:work_orders.view')
        ->name('work-orders.index');

    Route::get('/work-orders/calendar', [WorkOrdersController::class, 'calendar'])
        ->middleware('permission:work_orders.view')
        ->name('work-orders.calendar');

    Route::get('/work-orders/{workOrder}', [WorkOrderActivityController::class, 'show'])
        ->whereNumber('workOrder')
        ->middleware('permission:work_orders.view')
        ->name('work-orders.show');

    Route::prefix('/work-orders/{workOrder}')->whereNumber('workOrder')->name('work-orders.')->middleware('permission:work_orders.log')->scopeBindings()->group(function () {
        Route::post('/timer/start', [WorkOrderActivityController::class, 'startTimer'])->name('timer.start');
        Route::post('/timer/stop', [WorkOrderActivityController::class, 'stopTimer'])->name('timer.stop');
        Route::post('/time-entries', [WorkOrderActivityController::class, 'storeTimeEntry'])->name('time-entries.store');
        Route::post('/notes', [WorkOrderActivityController::class, 'storeNote'])->name('notes.store');
        Route::post('/ticket', [WorkOrderActivityController::class, 'linkTicket'])->name('ticket.link');
        Route::delete('/ticket', [WorkOrderActivityController::class, 'unlinkTicket'])->name('ticket.unlink');
    });

    Route::get('/work-orders/{workOrder}/attachments/{attachment}', [WorkOrderActivityController::class, 'downloadAttachment'])
        ->whereNumber('workOrder')
        ->scopeBindings()
        ->middleware('permission:work_orders.view')
        ->name('work-orders.attachments.download');

    Route::get('/noc', [NocController::class, 'index'])
        ->middleware('permission:noc.view')
        ->name('noc.index');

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

    // Come sopra: il permesso (move_status o complete) dipende dallo stato scelto.
    Route::patch('/work-orders/{workOrder}/zammad-state', [WorkOrdersController::class, 'updateZammadState'])
        ->name('work-orders.update-zammad-state');

    Route::get('/work-orders/{workOrder}/report/create', [InterventionReportsController::class, 'create'])
        ->middleware('permission:intervention_reports.create')
        ->name('intervention-reports.create');

    Route::post('/work-orders/{workOrder}/report', [InterventionReportsController::class, 'store'])
        ->middleware('permission:intervention_reports.create')
        ->name('intervention-reports.store');

    Route::prefix('/clients/{customer}/control')->name('clients.control.')->middleware('permission:services.control')->group(function () {
        Route::get('/', [ServiceControlController::class, 'index'])->name('index');
        Route::get('/services', [ServiceControlController::class, 'services'])->name('services');
        Route::get('/services/{assignment}/pppoe-status', [ServiceControlController::class, 'pppoeStatus'])->name('pppoe-status');
        Route::get('/services/{assignment}/sessions', [ServiceControlController::class, 'sessions'])->name('sessions');
        Route::get('/services/{assignment}/sessions/export', [ServiceControlController::class, 'exportSessions'])->name('sessions.export');
        Route::post('/services/{assignment}/ping', [ServiceControlController::class, 'ping'])->name('ping');
        Route::get('/services/{assignment}/traffic', [ServiceControlController::class, 'traffic'])->name('traffic');
        Route::post('/services/{assignment}/check', [ServiceControlController::class, 'check'])->name('check');
        Route::get('/services/{assignment}/zabbix', [ServiceControlController::class, 'zabbix'])->name('zabbix');
    });

    Route::get('/clients/{customer}/diagnostics', [DiagnosticsController::class, 'show'])
        ->middleware('permission:diagnostics.view')
        ->name('diagnostics.show');

    Route::post('/system-alerts/{systemAlert}/work-order', [SystemAlertWorkOrderController::class, 'store'])
        ->middleware('permission:work_orders.assign')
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

    Route::prefix('/settings/infrastructure')->name('infrastructure.')->scopeBindings()->group(function () {
        // Lettura: elenchi
        Route::middleware('permission:network.view')->group(function () {
            Route::get('/pops', [InfrastructurePopController::class, 'index'])->name('pops.index');
            Route::get('/racks', [InfrastructureRackController::class, 'index'])->name('racks.index');
            Route::get('/nodes', [InfrastructureNodeController::class, 'index'])->name('nodes.index');
            Route::get('/nodes/{node}/ports', [InfrastructureNodePortController::class, 'index'])->name('nodes.ports.index');
            Route::get('/uplinks', [InfrastructureUplinkController::class, 'index'])->name('uplinks.index');
            Route::get('/links', [InfrastructureLinkController::class, 'index'])->name('links.index');
            Route::get('/bras', [NetworkBrasController::class, 'index'])->name('bras.index');
        });

        // Gestione: creazione, modifica, eliminazione
        Route::middleware('permission:network.manage')->group(function () {
            Route::get('/pops/create', [InfrastructurePopController::class, 'create'])->name('pops.create');
            Route::post('/pops', [InfrastructurePopController::class, 'store'])->name('pops.store');
            Route::get('/pops/{pop}/edit', [InfrastructurePopController::class, 'edit'])->name('pops.edit');
            Route::put('/pops/{pop}', [InfrastructurePopController::class, 'update'])->name('pops.update');
            Route::delete('/pops/{pop}', [InfrastructurePopController::class, 'destroy'])->name('pops.destroy');

            Route::get('/racks/create', [InfrastructureRackController::class, 'create'])->name('racks.create');
            Route::post('/racks', [InfrastructureRackController::class, 'store'])->name('racks.store');
            Route::get('/racks/{rack}/edit', [InfrastructureRackController::class, 'edit'])->name('racks.edit');
            Route::put('/racks/{rack}', [InfrastructureRackController::class, 'update'])->name('racks.update');
            Route::delete('/racks/{rack}', [InfrastructureRackController::class, 'destroy'])->name('racks.destroy');

            Route::get('/nodes/create', [InfrastructureNodeController::class, 'create'])->name('nodes.create');
            Route::post('/nodes', [InfrastructureNodeController::class, 'store'])->name('nodes.store');
            Route::get('/nodes/{node}/edit', [InfrastructureNodeController::class, 'edit'])->name('nodes.edit');
            Route::put('/nodes/{node}', [InfrastructureNodeController::class, 'update'])->name('nodes.update');
            Route::delete('/nodes/{node}', [InfrastructureNodeController::class, 'destroy'])->name('nodes.destroy');

            Route::get('/nodes/{node}/ports/create', [InfrastructureNodePortController::class, 'create'])->name('nodes.ports.create');
            Route::post('/nodes/{node}/ports', [InfrastructureNodePortController::class, 'store'])->name('nodes.ports.store');
            Route::get('/nodes/{node}/ports/{port}/edit', [InfrastructureNodePortController::class, 'edit'])->name('nodes.ports.edit');
            Route::put('/nodes/{node}/ports/{port}', [InfrastructureNodePortController::class, 'update'])->name('nodes.ports.update');
            Route::delete('/nodes/{node}/ports/{port}', [InfrastructureNodePortController::class, 'destroy'])->name('nodes.ports.destroy');

            Route::get('/uplinks/create', [InfrastructureUplinkController::class, 'create'])->name('uplinks.create');
            Route::post('/uplinks', [InfrastructureUplinkController::class, 'store'])->name('uplinks.store');
            Route::get('/uplinks/{uplink}/edit', [InfrastructureUplinkController::class, 'edit'])->name('uplinks.edit');
            Route::put('/uplinks/{uplink}', [InfrastructureUplinkController::class, 'update'])->name('uplinks.update');
            Route::delete('/uplinks/{uplink}', [InfrastructureUplinkController::class, 'destroy'])->name('uplinks.destroy');

            Route::get('/links/create', [InfrastructureLinkController::class, 'create'])->name('links.create');
            Route::post('/links', [InfrastructureLinkController::class, 'store'])->name('links.store');
            Route::get('/links/{link}/edit', [InfrastructureLinkController::class, 'edit'])->name('links.edit');
            Route::put('/links/{link}', [InfrastructureLinkController::class, 'update'])->name('links.update');
            Route::delete('/links/{link}', [InfrastructureLinkController::class, 'destroy'])->name('links.destroy');

            Route::get('/bras/create', [NetworkBrasController::class, 'create'])->name('bras.create');
            Route::post('/bras', [NetworkBrasController::class, 'store'])->name('bras.store');
            Route::get('/bras/{bras}/edit', [NetworkBrasController::class, 'edit'])->name('bras.edit');
            Route::put('/bras/{bras}', [NetworkBrasController::class, 'update'])->name('bras.update');
            Route::post('/bras/{bras}/toggle', [NetworkBrasController::class, 'toggle'])->name('bras.toggle');
            Route::post('/bras/{bras}/test-connection', [NetworkBrasController::class, 'testConnection'])->name('bras.test-connection');
            Route::delete('/bras/{bras}', [NetworkBrasController::class, 'destroy'])->name('bras.destroy');
            Route::post('/bras/{bras}/management-ips', [NetworkKitController::class, 'storeManagementIp'])->name('management-ips.store');
            Route::delete('/bras/{bras}/management-ips/{managementIp}', [NetworkKitController::class, 'destroyManagementIp'])->name('management-ips.destroy');

            Route::post('/kits', [NetworkKitController::class, 'store'])->name('kits.store');
            Route::put('/kits/{kit}', [NetworkKitController::class, 'update'])->name('kits.update');
            Route::delete('/kits/{kit}', [NetworkKitController::class, 'destroy'])->name('kits.destroy');
        });
    });

    Route::prefix('/settings/ip-inventory')->name('ip-inventory.')->group(function () {
        Route::get('/', [IpInventoryController::class, 'index'])->middleware('permission:ip_inventory.view')->name('index');

        Route::middleware('permission:ip_inventory.edit')->group(function () {
            Route::get('/blocks/create', [IpInventoryController::class, 'createBlock'])->name('blocks.create');
            Route::post('/blocks', [IpInventoryController::class, 'storeBlock'])->name('blocks.store');
            Route::get('/blocks/{block}/edit', [IpInventoryController::class, 'editBlock'])->name('blocks.edit');
            Route::put('/blocks/{block}', [IpInventoryController::class, 'updateBlock'])->name('blocks.update');
            Route::delete('/blocks/{block}', [IpInventoryController::class, 'destroyBlock'])->name('blocks.destroy');

            Route::get('/subnets/create', [IpInventoryController::class, 'createSubnet'])->name('subnets.create');
            Route::post('/subnets', [IpInventoryController::class, 'storeSubnet'])->name('subnets.store');
            Route::get('/subnets/{subnet}/edit', [IpInventoryController::class, 'editSubnet'])->name('subnets.edit');
            Route::put('/subnets/{subnet}', [IpInventoryController::class, 'updateSubnet'])->name('subnets.update');
            Route::delete('/subnets/{subnet}', [IpInventoryController::class, 'destroySubnet'])->name('subnets.destroy');
        });

        Route::middleware('permission:ipam.assign')->group(function () {
            Route::get('/assign', [IpInventoryController::class, 'assignForm'])->name('assign.form');
            Route::post('/assign', [IpInventoryController::class, 'assign'])->name('assign');
            Route::post('/assignments/{ipAssignment}/release', [IpInventoryController::class, 'releaseAssignment'])->name('assignments.release');
        });
    });
    Route::patch('/settings/ip-inventory/subnets/{subnet}/pool', [NetworkKitController::class, 'updateSubnetPool'])->middleware('permission:network.manage')->name('ip-inventory.subnets.pool');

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
