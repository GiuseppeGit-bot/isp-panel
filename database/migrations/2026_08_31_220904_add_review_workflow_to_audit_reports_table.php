<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Il bot Python non invia più l'email da solo appena genera il report:
 * carica un report "draft" con tutti i dati grezzi raccolti (findings),
 * chi ha il permesso 'audit.edit' li rivede nel gestionale (può togliere
 * un PC/problema/controllo dal prossimo invio, vedi audit_report_items),
 * approva, e solo allora il bot (interrogato di nuovo, vedi
 * AuditReportController::pendingSends()) genera l'email definitiva e la
 * invia davvero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_reports', function (Blueprint $table) {
            // draft (appena arrivato dal bot) -> approved (curato e pronto,
            // in attesa che il bot lo prenda) -> sent (email partita).
            $table->string('status')->default('draft')->after('customer_id');
            $table->timestamp('approved_at')->nullable()->after('status');

            // Tutti i dati grezzi raccolti dal bot per questo report (sedi/PC/
            // problemi Zabbix, controlli SSL/DNS/IP) - la stessa struttura che
            // il bot passava a build_html_report(), qui solo storicizzata.
            // Serve per: 1) esplodere le righe in audit_report_items al primo
            // arrivo, 2) ricostruire l'HTML/PDF filtrato quando il report
            // viene approvato e il bot lo rigenera per l'invio.
            $table->json('findings')->nullable()->after('modules_run');
        });
    }

    public function down(): void
    {
        Schema::table('audit_reports', function (Blueprint $table) {
            $table->dropColumn(['status', 'approved_at', 'findings']);
        });
    }
};
