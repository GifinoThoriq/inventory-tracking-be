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
        Schema::create('customer_attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('attachable_id');
            $table->string('attachable_type');
            $table->string('attachment_path');
            $table->enum('type', ['identity_document', 'profile_picture']);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_attachments');
    }
};
