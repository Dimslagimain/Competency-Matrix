<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('role_templates', function (Blueprint $table) {
            $table->id();
            $table->string('job_role', 100);
            $table->foreignId('skill_id')->constrained('skills')->cascadeOnDelete();
            $table->unsignedTinyInteger('default_target');
            $table->timestamps();

            $table->unique(['job_role', 'skill_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_templates');
    }
};
