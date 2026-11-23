<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('skill_id')->constrained('skills')->cascadeOnDelete();
            $table->unsignedTinyInteger('current_level')->nullable();
            $table->unsignedTinyInteger('target_level')->nullable();
            $table->tinyInteger('is_exempt')->default(0);
            $table->text('note')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('updated_at')->nullable();

            $table->unique(['employee_id', 'skill_id']);
            $table->index('employee_id');
            $table->index('skill_id');
        });

        // MySQL 8.0.16+ supports CHECK constraints
        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE assessments ADD CONSTRAINT chk_current_level CHECK (current_level IS NULL OR (current_level BETWEEN 1 AND 4))');
            DB::statement('ALTER TABLE assessments ADD CONSTRAINT chk_target_level CHECK (target_level IS NULL OR (target_level BETWEEN 1 AND 4))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assessments');
    }
};
