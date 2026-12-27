<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_brandings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id', 64)->default('')->unique(); // '' = no tenant (single-tenant apps)
            $table->string('name', 200);
            $table->string('address', 500)->nullable();
            $table->string('npwp', 30)->nullable();
            $table->string('phone', 50)->nullable();
            $table->string('email', 200)->nullable();
            $table->string('logo_attachment_id', 64)->nullable();
            $table->string('primary_color', 7)->nullable();
            $table->string('footer', 500)->nullable();
            $table->json('bank_accounts')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_brandings');
    }
};
