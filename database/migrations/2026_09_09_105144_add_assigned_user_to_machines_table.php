<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Chi usa davvero quel PC (es. "Mario Rossi"), non solo l'hostname
     * tecnico (es. "DESKTOP-3CO4HG5") - richiesto esplicitamente.
     * assigned_user_is_manual distingue un nome scritto a mano dal
     * tecnico (mai sovrascritto in automatico) da uno solo suggerito
     * dall'utente loggato rilevato dall'agente (LoggedOnUser).
     */
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->string('assigned_user')->nullable()->after('hostname');
            $table->boolean('assigned_user_is_manual')->default(false)->after('assigned_user');
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn(['assigned_user', 'assigned_user_is_manual']);
        });
    }
};
