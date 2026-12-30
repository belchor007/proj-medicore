<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('clinic_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('name', 150)->nullable();
            $table->string('legal_name', 200)->nullable();
            $table->string('cnpj', 14)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('postal_code', 8)->nullable();
            $table->string('address')->nullable();
            $table->string('address_number', 30)->nullable();
            $table->string('address_complement')->nullable();
            $table->string('district', 150)->nullable();
            $table->string('city', 150)->nullable();
            $table->string('state', 2)->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
        });
        DB::table('clinic_settings')->insert(['id' => 1, 'version' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Schema::create('clinic_settings_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('approval_request_id')->constrained('approval_requests')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_settings_audit_logs');
        Schema::dropIfExists('clinic_settings');
    }
};
