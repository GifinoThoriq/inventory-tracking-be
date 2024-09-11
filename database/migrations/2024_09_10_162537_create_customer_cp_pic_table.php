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
        Schema::create('customer_cp_pic', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('pic_id');
            $table->string('contact_person_id');
            $table->boolean('is_pic_head')->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_cp_pic');
    }
};
