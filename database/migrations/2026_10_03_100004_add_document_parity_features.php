<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE documents MODIFY type ENUM('intervention_report','contract','invoice','quote','purchase_order','network_diagram','other') NOT NULL DEFAULT 'other'");
        }

        Schema::table('documents', function (Blueprint $table) {
            $table->foreignId('customer_site_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            $table->foreignId('source_document_id')->nullable()->after('document_template_id')->constrained('documents')->nullOnDelete();
        });

        Schema::table('document_placeholders', function (Blueprint $table) {
            $table->string('calc_formula')->nullable()->after('default_value');
        });

        Schema::create('contract_sections', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->longText('body');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('contract_section_document_template', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_template_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contract_section_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['document_template_id', 'contract_section_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contract_section_document_template');
        Schema::dropIfExists('contract_sections');

        Schema::table('document_placeholders', function (Blueprint $table) {
            $table->dropColumn('calc_formula');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_document_id');
            $table->dropConstrainedForeignId('customer_site_id');
        });
    }
};
