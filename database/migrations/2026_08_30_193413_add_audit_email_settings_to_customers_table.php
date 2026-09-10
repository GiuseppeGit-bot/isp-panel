<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Prima d'ora "Destinatari report" vuoto significava "nessuna email
        // inviata", nonostante il placeholder promettesse "vuoto = email
        // principale" - il fallback non era mai stato implementato. Questi
        // due campi lo rendono esplicito e configurabile: l'invio va
        // attivato di proposito, e solo allora si sceglie se usare l'email
        // principale del cliente o una alternativa (audit_recipients).
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('audit_email_enabled')->default(false)->after('audit_recipients');
            $table->string('audit_email_source')->default('primary')->after('audit_email_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['audit_email_enabled', 'audit_email_source']);
        });
    }
};
