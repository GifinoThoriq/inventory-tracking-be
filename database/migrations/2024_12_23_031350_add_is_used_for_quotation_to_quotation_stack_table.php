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
            $table->boolean('is_used_for_quotation')->nullable()->default(0)->after('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation_stack', function (Blueprint $table) {
            $table->dropColumn('is_used_for_quotation');
        });
    }
};
