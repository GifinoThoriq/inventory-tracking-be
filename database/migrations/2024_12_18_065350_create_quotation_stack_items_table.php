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
        Schema::create('quotation_stack_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('quotation_stack_bom_id');
            $table->string('inventory_id');
            $table->string('dn_1')->nullable();
            $table->string('dn_2')->nullable();
            $table->string('qty');
            $table->string('total_price_per_product');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quotation_stack_items');
    }
};
