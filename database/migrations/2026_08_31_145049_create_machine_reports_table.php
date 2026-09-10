<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('machine_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('machine_id')->constrained()->cascadeOnDelete();
            $table->string('report_type')->default('daily');
            $table->string('status')->default('received');
            $table->json('payload')->nullable();
            $table->json('summary')->nullable();
            $table->string('severity')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'generated_at']);
            $table->index(['machine_id', 'generated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('machine_reports');
    }
};
