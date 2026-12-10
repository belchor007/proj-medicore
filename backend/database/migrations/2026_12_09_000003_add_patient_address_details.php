<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->string('postal_code', 8)->nullable();
            $table->string('address_number', 30)->nullable();
            $table->string('address_complement', 255)->nullable();
            $table->string('health_insurance_ans_id', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn(['postal_code', 'address_number', 'address_complement', 'health_insurance_ans_id']);
        });
    }
};
