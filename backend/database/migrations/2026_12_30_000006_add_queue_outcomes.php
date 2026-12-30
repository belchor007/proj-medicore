<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('queue_tickets', function (Blueprint $table) {
            $table->timestamp('queued_at')->nullable();
            $table->unsignedInteger('call_version')->default(0);
        });
        DB::table('queue_tickets')->whereNull('queued_at')->update(['queued_at' => DB::raw('created_at')]);
        Schema::create('queue_ticket_outcomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('queue_ticket_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained('users')->restrictOnDelete();
            $table->string('outcome', 20);
            $table->longText('observation');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_ticket_outcomes');
        Schema::table('queue_tickets', fn (Blueprint $table) => $table->dropColumn(['queued_at', 'call_version']));
    }
};
