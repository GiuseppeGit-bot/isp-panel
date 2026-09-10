<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "Manda ora i dati" oggi prende sempre "dal primo del mese ad ora" -
     * richiesto esplicitamente un intervallo scelto dal tecnico (es. "dal 1
     * al 15 settembre"). Null = comportamento invariato (dal primo del mese
     * corrente ad ora), per non rompere le richieste già pendenti.
     */
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->date('full_check_period_from')->nullable()->after('full_check_requested_at');
            $table->date('full_check_period_to')->nullable()->after('full_check_period_from');
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn(['full_check_period_from', 'full_check_period_to']);
        });
    }
};
