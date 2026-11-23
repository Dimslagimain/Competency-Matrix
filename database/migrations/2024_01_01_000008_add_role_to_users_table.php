<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Modify the default users table to add role and employee_id
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['admin', 'hc', 'manager', 'employee', 'executive'])->default('employee')->after('password');
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete()->after('role');
        });

        // Create user_unit_access pivot table
        Schema::create('user_unit_access', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->primary(['user_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_unit_access');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_id');
            $table->dropColumn('role');
        });
    }
};
