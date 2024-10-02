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
            $table->string('supplier_id');
            $table->string('additional_cost');
            $table->string('tax');
            $table->string('total_price');
            $table->enum('status', ['Open', 'Approved', 'Rejected', 'Revised', 'Canceled', 'Finished'])->default('open');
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
