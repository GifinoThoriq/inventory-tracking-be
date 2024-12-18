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
        Schema::create('quotation_cp_attention', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('quotation_id');
            $table->string('cp_id');
            $table->boolean('is_attention')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quotation_cp_attention');
    }
};
