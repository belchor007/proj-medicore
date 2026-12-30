<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('medical_record_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 30);
            $table->longText('content');
            $table->timestamps();
            $table->index(['patient_id', 'doctor_id', 'created_at']);
        });
        Schema::create('medical_record_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('entry_id')->nullable()->constrained('medical_record_entries')->restrictOnDelete();
            $table->string('action', 20);
            $table->timestamp('created_at');
            $table->index(['patient_id', 'doctor_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medical_record_audit_logs');
        Schema::dropIfExists('medical_record_entries');
    }
};
