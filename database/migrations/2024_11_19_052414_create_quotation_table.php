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
        Schema::create('quotation', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('quotation_no');
            $table->string('project_id');
            $table->string('customer_id');
            $table->string('prepared_by');
            $table->enum('quotation_type', ['automatic', 'manual'])->default('automatic');
            $table->string('revision');
            $table->date('issued_date');
            $table->string('project_document_path')->nullable();
            $table->string('total_price');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quotation');
    }
};
