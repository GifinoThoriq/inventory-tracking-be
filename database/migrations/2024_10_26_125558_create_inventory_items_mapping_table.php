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
        Schema::create('inventory_items_mapping', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('inventory_id');
            $table->string('supplier_id');
            $table->string('discount_1');
            $table->enum('discount_type_1', ['percent', 'price'])->default('percent');
            $table->string('product_cost_1');
            $table->string('discount_2');
            $table->enum('discount_type_2', ['percent', 'price'])->default('percent');
            $table->string('product_cost_2');
            $table->string('price_factor');
            $table->string('qty');
            $table->string('gross_margin');
            $table->string('selling_price');
            $table->boolean('is_default')->default(1);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_items_mapping');
    }
};
