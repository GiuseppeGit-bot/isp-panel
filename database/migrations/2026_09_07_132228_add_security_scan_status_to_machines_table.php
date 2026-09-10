<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ultimo esito di Microsoft Safety Scanner per questa macchina - non
     * solo quando trova una minaccia (quello genera un SystemAlert a
     * parte), ma sempre, così la scheda cliente può mostrare lo stato di
     * OGNI PC, non solo di quelli con un problema attivo.
     */
    public function up(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->timestamp('last_security_scan_at')->nullable()->after('last_full_check_at');
            $table->string('last_security_scan_result')->nullable()->after('last_security_scan_at');
        });
    }

    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropColumn(['last_security_scan_at', 'last_security_scan_result']);
        });
    }
};
