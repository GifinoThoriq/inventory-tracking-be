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
        Schema::table('quotation', function (Blueprint $table) {
            // Add new columns
            $table->boolean('is_published')->default(0)->after('total_price');
            $table->boolean('is_create_quotation_total')->default(0)->after('is_published');

            // Remove unnecessary column
            $table->dropColumn('quotation_type');
            $table->dropColumn('project_document_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation', function (Blueprint $table) {
            // Re-add dropped columns
            $table->enum('quotation_type', ['automatic', 'manual'])->default('automatic')->after('prepared_by');
            $table->string('project_document_path')->nullable()->after('issued_date');

            // Drop added columns
            $table->dropColumn('is_published');
            $table->dropColumn('is_create_quotation_total');
        });
    }
};
