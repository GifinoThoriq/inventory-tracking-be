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
            // Drop columns
            $table->dropColumn('revision');
            $table->dropColumn('total_price');
            $table->dropColumn('is_published');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('quotation', function (Blueprint $table) {
            // Re-add columns
            $table->string('revision')->nullable();
            $table->decimal('total_price', 15, 2)->nullable();
            $table->boolean('is_published')->default(0);
        });
    }
};
