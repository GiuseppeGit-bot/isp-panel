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
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('agent_monitoring_enabled')->default(false)->after('audit_email_source');
            $table->timestamp('agent_license_expires_at')->nullable()->after('agent_monitoring_enabled');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn(['agent_monitoring_enabled', 'agent_license_expires_at']);
        });
    }
};
