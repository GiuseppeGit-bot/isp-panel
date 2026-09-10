<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Storico dei report generati dal bot "Audit Centralizzato" (Zabbix +
        // OSINT). Tre timestamp distinti raccontano il ciclo di vita di ogni
        // invio: generato -> email inviata (o fallita) -> ricevuto dal gestionale.
        Schema::create('audit_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();

            $table->timestamp('generated_at'); // quando il bot Python ha costruito il report
            $table->timestamp('email_sent_at')->nullable(); // quando l'invio SMTP è riuscito
            $table->text('email_send_error')->nullable(); // motivo, se l'invio è fallito
            $table->timestamp('received_at'); // quando il gestionale ha registrato il report (impostato da Laravel, non dal bot)

            // Quali moduli sono stati eseguiti per questo giro (dipende dai
            // parametri del cliente al momento: es. solo ["zabbix"] se
            // l'OSINT non è attivo per lui).
            $table->json('modules_run')->nullable();

            $table->unsignedInteger('active_problems_count')->default(0);
            $table->unsignedInteger('ssl_warning_count')->default(0);
            $table->unsignedInteger('ssl_error_count')->default(0);
            $table->boolean('spf_missing')->default(false);
            $table->boolean('dmarc_missing')->default(false);
            $table->unsignedInteger('dnsbl_listed_count')->default(0);

            // File salvati sul disco privato 'local' (storage/app/private/audit_reports/...).
            $table->string('html_path')->nullable();
            $table->string('pdf_path')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_reports');
    }
};
