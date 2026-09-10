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
        Schema::table('machine_reports', function (Blueprint $table) {
            $table->uuid('relay_uuid')->nullable()->unique()->after('id');
            $table->string('pdf_path')->nullable()->after('payload');
            $table->timestamp('relay_received_at')->nullable()->after('generated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('machine_reports', function (Blueprint $table) {
            $table->dropUnique(['relay_uuid']);
            $table->dropColumn(['relay_uuid', 'pdf_path', 'relay_received_at']);
        });
    }
};
