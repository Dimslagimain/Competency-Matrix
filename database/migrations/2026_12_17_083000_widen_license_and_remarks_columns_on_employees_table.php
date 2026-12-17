<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->text('current_license')->nullable()->change();
            $table->text('target_license')->nullable()->change();
            $table->longText('career_interest')->nullable()->change();
            $table->longText('remarks')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->string('current_license')->nullable()->change();
            $table->string('target_license')->nullable()->change();
            $table->text('career_interest')->nullable()->change();
            $table->text('remarks')->nullable()->change();
        });
    }
};
