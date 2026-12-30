<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('appointment_charges', function (Blueprint $table) {
            $table->string('payment_method', 30)->nullable();
        });
        Schema::table('appointment_charge_audit_logs', function (Blueprint $table) {
            $table->string('payment_method', 30)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('appointment_charge_audit_logs', fn (Blueprint $table) => $table->dropColumn('payment_method'));
        Schema::table('appointment_charges', fn (Blueprint $table) => $table->dropColumn('payment_method'));
    }
};
