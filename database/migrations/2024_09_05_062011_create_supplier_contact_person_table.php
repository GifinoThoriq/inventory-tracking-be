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
        Schema::create('supplier_contact_person', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('supplier_id');
            $table->string('cp_pid');
            $table->string('email');
            $table->string('nik');
            $table->string('phone')->nullable();
            $table->string('wa_phone')->nullable();
            $table->longText('address');
            $table->string('city');
            $table->string('province');
            $table->string('country');
            $table->string('postal_code');
            $table->boolean('is_pic_company')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('supplier_contact_person');
    }
};
