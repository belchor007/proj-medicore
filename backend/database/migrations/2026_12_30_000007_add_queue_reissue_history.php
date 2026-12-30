<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('queue_ticket_audit_logs', function (Blueprint $table) {
            $table->string('previous_code', 20)->nullable();
            $table->date('previous_queue_date')->nullable();
        });
        Schema::table('queue_tickets', fn (Blueprint $table) => $table->unsignedBigInteger('queue_order')->nullable());
        DB::statement("UPDATE queue_tickets SET queue_order = (SELECT MAX(ql.id) FROM queue_ticket_audit_logs ql WHERE ql.queue_ticket_id = queue_tickets.id AND ql.action IN ('issued', 'requeued', 'reissued'))");
    }

    public function down(): void
    {
        Schema::table('queue_tickets', fn (Blueprint $table) => $table->dropColumn('queue_order'));
        Schema::table('queue_ticket_audit_logs', fn (Blueprint $table) => $table->dropColumn(['previous_code', 'previous_queue_date']));
    }
};
