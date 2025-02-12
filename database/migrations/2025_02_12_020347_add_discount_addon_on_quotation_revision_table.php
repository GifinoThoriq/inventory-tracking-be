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
        Schema::table('quotation_revision', function (Blueprint $table) {
            $table->string('discount_preliminaries')->nullable()->default('0');
            $table->string('discount_supervision')->nullable()->default('0');
            $table->string('discount_test_commisioning')->nullable()->default('0');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation_revision', function (Blueprint $table) {
            $table->dropColumn('discount_preliminaries');
            $table->dropColumn('discount_supervision');
            $table->dropColumn('discount_test_commisioning');
        });
    }
};
