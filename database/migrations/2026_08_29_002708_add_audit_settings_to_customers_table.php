<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Parametri "cosa il cliente paga per avere" del bot Audit
        // Centralizzato - entrambi facoltativi/disattivati di default: un
        // cliente base non ha né l'uno né l'altro finché non li attivi tu.
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('audit_zabbix_enabled')->default(false)->after('radius_username');
            $table->boolean('audit_osint_enabled')->default(false)->after('audit_zabbix_enabled');

            // Destinatari del report, separati da virgola. Se vuoto, il bot
            // usa l'email principale del cliente (vedi clients.yaml del bot).
            $table->string('audit_recipients')->nullable()->after('audit_osint_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['audit_zabbix_enabled', 'audit_osint_enabled', 'audit_recipients']);
        });
    }
};
