<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Invio automatico": il report Audit di questo cliente non aspetta una
 * revisione/approvazione manuale ogni volta - viene approvato da solo non
 * appena arriva dal bot, ma SEMPRE filtrando solo le sezioni scelte qui
 * (audit_auto_send_categories - sottoinsieme di zabbix_host, ssl, dns, ip).
 * Default: invio automatico spento, tutte le sezioni incluse quando viene
 * acceso - così un cliente esistente non cambia comportamento finché
 * qualcuno non lo attiva esplicitamente dalla sua scheda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('audit_auto_send')->default(false)->after('audit_email_source');
            $table->json('audit_auto_send_categories')->nullable()->after('audit_auto_send');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['audit_auto_send', 'audit_auto_send_categories']);
        });
    }
};
