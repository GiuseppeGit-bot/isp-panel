<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            // Impostato quando un tecnico chiede "manda ora i dati" dal
            // gestionale: l'agente lo vede al prossimo controllo leggero
            // (ogni minuto) e lancia subito la scansione completa, invece
            // di aspettare il prossimo giro mensile.
            $table->timestamp('full_check_requested_at')->nullable()->after('configuration');
            // L'ultima volta che una scansione COMPLETA (non il controllo
            // leggero) e' arrivata da questa macchina - usato per decidere
            // se e' gia' passato un mese dall'ultima, senza bisogno di un
            // cron esterno che tenga il conto.
            $table->timestamp('last_full_check_at')->nullable()->after('full_check_requested_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn(['full_check_requested_at', 'last_full_check_at']);
        });
    }
};
