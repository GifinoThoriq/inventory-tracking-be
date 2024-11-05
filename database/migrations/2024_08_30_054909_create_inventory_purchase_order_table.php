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
        Schema::create('inventory_purchase_order', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('po_number');
            $table->string('description')->nullable();
            $table->date('date');
            $table->string('tax');
            $table->string('total_price');
            $table->string('total_inventory_price');
            $table->string('total_additional_price');
            $table->string('telephone_billing');
            $table->string('telephone_shipping');
            $table->string('billing_id')->nullable();
            $table->string('shipping_id')->nullable();
            $table->enum('payment_term', ['down_payment', 'termin', 'cash_on_delivery'])->default('cash_on_delivery');
            $table->string('manufacture');
            $table->string('payment_due_date')->nullable();
            $table->string('remarks');
            $table->string('shipping_term');
            $table->enum('type', ['project', 'stock'])->default('stock');
            $table->string('project_id')->nullable();
            $table->enum('status', ['Open', 'Approved', 'Rejected', 'Revised', 'Hold', 'Finished'])->default('Open');
            $table->enum('discount_type', ['percent', 'price'])->default('percent');
            $table->string('discount');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('inventory_purchase_order');
    }
};
