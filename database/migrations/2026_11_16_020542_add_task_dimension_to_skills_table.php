<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('skills', function (Blueprint $table) {
            $table->string('section', 100)->nullable()->after('category');
            $table->string('task_dimension', 50)->nullable()->after('section');
            $table->index('section');
            $table->index('task_dimension');
        });

        // Allow level 0-4 on MySQL if MySQL is used
        if (DB::getDriverName() === 'mysql') {
            try {
                DB::statement('ALTER TABLE assessments DROP CHECK chk_current_level');
                DB::statement('ALTER TABLE assessments DROP CHECK chk_target_level');
            } catch (Throwable $e) {
                // Ignore if not present
            }
            DB::statement('ALTER TABLE assessments ADD CONSTRAINT chk_current_level CHECK (current_level IS NULL OR (current_level BETWEEN 0 AND 4))');
            DB::statement('ALTER TABLE assessments ADD CONSTRAINT chk_target_level CHECK (target_level IS NULL OR (target_level BETWEEN 0 AND 4))');
        }
    }

    public function down(): void
    {
        Schema::table('skills', function (Blueprint $table) {
            $table->dropIndex(['section']);
            $table->dropIndex(['task_dimension']);
            $table->dropColumn(['section', 'task_dimension']);
        });
    }
};
