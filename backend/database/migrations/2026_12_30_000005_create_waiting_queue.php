<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('queue_daily_counters', function (Blueprint $table) {
            $table->date('queue_date')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
        Schema::create('queue_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->unique()->constrained()->restrictOnDelete();
            $table->date('queue_date');
            $table->unsignedInteger('number');
            $table->string('code', 20);
            $table->string('category', 20);
            $table->string('status', 20)->default('waiting');
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('called_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('called_at')->nullable();
            $table->timestamps();
            $table->unique(['queue_date', 'number']);
            $table->index(['queue_date', 'status', 'category', 'created_at']);
        });
        Schema::create('queue_ticket_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('queue_ticket_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 20);
            $table->timestamp('created_at');
            $table->index(['action', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_ticket_audit_logs');
        Schema::dropIfExists('queue_tickets');
        Schema::dropIfExists('queue_daily_counters');
    }
};
