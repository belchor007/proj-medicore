<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->string('procedure_name', 150)->nullable();
        });
        Schema::create('appointment_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->string('status', 15)->default('pending');
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        Schema::create('appointment_charge_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_charge_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('action', 20);
            $table->unsignedInteger('previous_amount_cents')->nullable();
            $table->unsignedInteger('amount_cents');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('appointment_charge_audit_logs');
        Schema::dropIfExists('appointment_charges');
        Schema::table('appointments', fn (Blueprint $table) => $table->dropColumn('procedure_name'));
    }
};
