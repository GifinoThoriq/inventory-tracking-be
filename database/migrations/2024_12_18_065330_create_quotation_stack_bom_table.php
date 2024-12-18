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
        Schema::create('quotation_stack_bom', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('quotation_stack_id');
            $table->string('stack_revision_quotation')->nullable();
            $table->string('stack_bom_contract')->nullable();
            $table->string('bom_quotation_path')->nullable();
            $table->string('bom_contract_rev_path')->nullable();
            $table->string('revision_contract')->nullable();
            $table->string('total_price')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quotation_stack_bom');
    }
};
