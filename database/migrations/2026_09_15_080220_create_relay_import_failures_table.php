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
        Schema::create('relay_import_failures', function (Blueprint $table) {
            // Debug mirato "Recupero dati arretrati" (15/09/2026, richiesto
            // esplicitamente): PullRelayReports::pull() prima ritentava
            // all'infinito QUALUNQUE report non importabile, senza
            // distinguere un problema transitorio (lock MySQL, rete) da
            // uno permanente (macchina cancellata, payload corrotto,
            // cliente non corrispondente) - un report permanentemente
            // rotto restava per sempre in testa alla coda del relay
            // (ORDER BY created_at ASC in relay_proxy.py), rischiando di
            // bloccare l'arrivo di TUTTI i report più recenti dietro di
            // lui (compreso agosto/settembre). Questa tabella conta i
            // tentativi per uuid, così solo dopo una soglia il report
            // viene "messo in quarantena" (archiviato su disco + confermato
            // al relay per liberare la coda) invece di bloccarla per
            // sempre - vedi PullRelayReports::handleImportFailure().
            $table->id();
            $table->string('relay_uuid')->unique();
            $table->string('machine_id')->nullable();
            $table->unsignedInteger('attempts')->default(1);
            $table->text('last_error');
            // Valorizzato solo quando il report viene messo in
            // quarantena (soglia raggiunta) - percorso su
            // Storage::disk('local') dell'inviluppo grezzo, così il dato
            // non va mai perso anche se scartato dal flusso automatico.
            $table->string('quarantined_payload_path')->nullable();
            $table->timestamp('quarantined_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('relay_import_failures');
    }
};
