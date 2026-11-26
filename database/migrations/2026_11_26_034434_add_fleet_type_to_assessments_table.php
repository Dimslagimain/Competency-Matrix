<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('assessments', function (Blueprint $table) {
            $table->string('fleet_type', 50)->nullable()->after('skill_id');
            $table->dropUnique(['employee_id', 'skill_id']);
            $table->unique(['employee_id', 'skill_id', 'fleet_type']);
            $table->index('fleet_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('assessments', function (Blueprint $table) {
            $table->dropIndex(['fleet_type']);
            $table->dropUnique(['employee_id', 'skill_id', 'fleet_type']);
            $table->unique(['employee_id', 'skill_id']);
            $table->dropColumn('fleet_type');
        });
    }
};
