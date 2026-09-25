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
        Schema::table('provisioning_status_histories', function (Blueprint $table) {
            $table->foreignId('changed_by_id')->nullable()->after('note')
                ->constrained('users')->nullOnDelete();
            $table->index(['site_assignment_id', 'changed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('provisioning_status_histories', function (Blueprint $table) {
            $table->dropIndex(['site_assignment_id', 'changed_at']);
            $table->dropConstrainedForeignId('changed_by_id');
        });
    }
};
