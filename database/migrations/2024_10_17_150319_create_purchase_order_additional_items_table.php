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
        Schema::create('purchase_order_additional_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('po_id');
            $table->string('product_description');
            $table->string('qty');
            $table->string('unit_id');
            $table->string('price_list');
            $table->enum('discount_type', ['percent', 'price'])->default('percent');
            $table->string('discount');
            $table->string('discount_price');
            $table->string('total_cost_per_product');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_order_additional_items');
    }
};
