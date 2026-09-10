<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Storico giorno-per-giorno delle scansioni Safety Scanner - prima
     * veniva tenuto solo l'ULTIMO esito per macchina
     * (Machine::last_security_scan_at/last_security_scan_result), senza
     * storico: impossibile mostrare un calendario "giorno per giorno,
     * tutti i PC insieme" come richiesto esplicitamente (la scansione gira
     * una volta al giorno, non serve una riga per PC ogni volta - solo
     * quando c'è qualcosa da segnalare).
     */
    public function up(): void
    {
        Schema::create('machine_security_scan_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('machine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->date('scan_date');
            $table->dateTime('scanned_at');
            $table->string('result')->default('unknown');
            $table->timestamps();

            $table->unique(['machine_id', 'scan_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_security_scan_days');
    }
};
