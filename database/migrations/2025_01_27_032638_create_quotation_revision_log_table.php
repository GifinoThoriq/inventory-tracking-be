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
        Schema::create('quotation_revision_log', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('quotation_id');
            $table->string('quotation_revision');
            $table->string('employee_id');
            $table->longText('message');
            $table->date('date');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('quotation_revision_log');
    }
};
