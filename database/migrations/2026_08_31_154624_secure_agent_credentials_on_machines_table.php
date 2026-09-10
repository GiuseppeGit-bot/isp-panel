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
            $table->dropUnique(['machine_id']);
            $table->string('api_token_hash', 64)->nullable()->unique()->after('machine_id');
            $table->boolean('enabled')->default(true)->after('status');
            $table->timestamp('registered_at')->nullable()->after('last_report_at');
            $table->timestamp('revoked_at')->nullable()->after('registered_at');
            $table->string('last_ip', 45)->nullable()->after('revoked_at');
            $table->json('configuration')->nullable()->after('metadata');
            $table->unique(['customer_id', 'machine_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('machines', function (Blueprint $table) {
            $table->dropUnique(['customer_id', 'machine_id']);
            $table->dropUnique(['api_token_hash']);
            $table->dropColumn([
                'api_token_hash',
                'enabled',
                'registered_at',
                'revoked_at',
                'last_ip',
                'configuration',
            ]);
            $table->unique('machine_id');
        });
    }
};
