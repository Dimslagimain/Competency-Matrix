<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('setting_key', 100)->unique();
            $table->json('setting_value');
            $table->timestamps();
        });

        // Insert default settings
        DB::table('settings')->insert([
            ['setting_key' => 'MAX_LEVEL', 'setting_value' => json_encode(4), 'created_at' => now(), 'updated_at' => now()],
            ['setting_key' => 'CAPABLE_THRESHOLD', 'setting_value' => json_encode(3), 'created_at' => now(), 'updated_at' => now()],
            ['setting_key' => 'BROAD_THRESHOLD', 'setting_value' => json_encode(75), 'created_at' => now(), 'updated_at' => now()],
            ['setting_key' => 'max_skills', 'setting_value' => json_encode(40), 'created_at' => now(), 'updated_at' => now()],
            ['setting_key' => 'gauge_zones', 'setting_value' => json_encode([
                ['label' => 'Broad', 'color' => '#C00000', 'min' => 0, 'max' => 25],
                ['label' => 'Developing', 'color' => '#F5A623', 'min' => 25, 'max' => 50],
                ['label' => 'Capability Threshold', 'color' => '#5CB85C', 'min' => 50, 'max' => 75],
                ['label' => 'Expert', 'color' => '#7030A0', 'min' => 75, 'max' => 100],
            ]), 'created_at' => now(), 'updated_at' => now()],
            ['setting_key' => 'upskill_target_date', 'setting_value' => json_encode(now()->addYear()->format('Y-m-d')), 'created_at' => now(), 'updated_at' => now()],
            ['setting_key' => 'app_logo', 'setting_value' => json_encode(null), 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
