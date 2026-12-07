<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('manager_name')->nullable()->after('unit_id');
            $table->string('whatsapp', 50)->nullable()->after('manager_name');
            $table->string('current_license')->nullable()->after('whatsapp');
            $table->string('target_license')->nullable()->after('current_license');
            $table->string('assessment_date', 50)->nullable()->after('target_license');
            $table->text('career_interest')->nullable()->after('assessment_date');
            $table->text('remarks')->nullable()->after('career_interest');
            $table->json('section_notes')->nullable()->after('remarks');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn([
                'manager_name',
                'whatsapp',
                'current_license',
                'target_license',
                'assessment_date',
                'career_interest',
                'remarks',
                'section_notes',
            ]);
        });
    }
};
