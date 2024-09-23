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
        Schema::create('employee', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('user_id');
            $table->string('employee_pid')->unique();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('nik')->nullable();
            $table->string('phone')->nullable();
            $table->longText('address');
            $table->boolean('status');
            $table->date('join_date');
            $table->integer('employee_contract_id');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('employee');
    }
};
