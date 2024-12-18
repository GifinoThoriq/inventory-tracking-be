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
        Schema::table('quotation_stack', function (Blueprint $table) {
            // Add new columns
            $table->string('stack_slug')->after('quotation_id');
            $table->boolean('is_active')->default(1)->after('name');

            // Remove unnecessary column
            $table->dropColumn('stack_file_path');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation_stack', function (Blueprint $table) {
            // Re-add the dropped column
            $table->string('stack_file_path')->after('name');

            // Drop the newly added columns
            $table->dropColumn('stack_slug');
            $table->dropColumn('is_active');
        });
    }
};
