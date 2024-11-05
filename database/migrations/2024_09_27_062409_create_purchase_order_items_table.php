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
        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('po_id');
            $table->string('inventory_item_id');
            $table->string('qty');
            $table->enum('discount_type', ['percent', 'price'])->default('percent');
            $table->string('discount');
            $table->boolean('include_inventory_tax')->default(0);
            $table->string('total_cost_per_product');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
    }
};
