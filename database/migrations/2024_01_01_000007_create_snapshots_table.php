<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->date('snapshot_date');
            $table->decimal('current_score', 5, 2)->default(0);
            $table->decimal('target_score', 5, 2)->default(0);
            $table->unsignedInteger('employee_count')->default(0);
            $table->unsignedInteger('skill_count')->default(0);
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->unique(['unit_id', 'snapshot_date']);
            $table->index('snapshot_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('snapshots');
    }
};
