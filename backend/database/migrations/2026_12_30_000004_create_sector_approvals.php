<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->boolean('is_sector_manager')->default(false));
        Schema::table('appointment_charge_audit_logs', fn (Blueprint $table) => $table->string('previous_payment_method', 30)->nullable());
        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();
            $table->string('sector', 20);
            $table->string('kind', 40);
            $table->unsignedBigInteger('subject_id');
            $table->longText('details');
            $table->string('status', 15)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['sector', 'status', 'created_at']);
        });
        Schema::create('user_security_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('target_id')->constrained('users')->restrictOnDelete();
            $table->string('action', 30);
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_security_audit_logs');
        Schema::dropIfExists('approval_requests');
        Schema::table('appointment_charge_audit_logs', fn (Blueprint $table) => $table->dropColumn('previous_payment_method'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_sector_manager'));
    }
};
