<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Employee;
use App\Models\Skill;
use App\Models\Unit;
use App\Models\User;
use App\Services\GoogleFormSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleFormSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_and_non_admin_cannot_trigger_sync(): void
    {
        $res = $this->postJson('/api/sync/google-form');
        $res->assertStatus(401);

        $manager = User::factory()->create(['role' => 'manager']);
        $res = $this->actingAs($manager)->postJson('/api/sync/google-form');
        $res->assertStatus(403);
    }

    public function test_sync_updates_registered_employee_and_skips_unregistered(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $unit = Unit::create(['code' => 'TNL-1', 'name' => 'Line Maintenance TNL-1']);

        // Create 1 registered employee
        $emp = Employee::create([
            'nik' => '533520',
            'name' => 'Mareda Nurdiansyah',
            'unit_id' => $unit->id,
            'job_role' => 'Technician',
        ]);

        // Create 2 skills
        $skill1 = Skill::create([
            'code' => 'CP-SEAT-01-INS',
            'name' => 'Seat Cover (Inspection)',
            'section' => 'Seat',
            'task_dimension' => 'Inspection',
            'is_active' => true,
        ]);

        $skill2 = Skill::create([
            'code' => 'KN-AMM-01',
            'name' => 'AMM Manual & Procedure',
            'section' => 'Knowledge',
            'task_dimension' => 'Knowledge',
            'is_active' => true,
        ]);

        // Mock Google Sheets CSV response
        $csvContent = implode("\n", [
            'Timestamp,Employee ID,Employee Name,Position,Unit,Manager,Date,Fleet Type,Seat - Inspection [Seat Cover],Knowledge Area - Employee Score [AMM]',
            '24/11/2026 10:48:56,533520,Mareda Nurdiansyah,Technician,TNL-1,Pondra,24/11/2026,B737,3 - Advanced,4 - Expert',
            '24/11/2026 10:49:26,999999,Unknown Guy,Technician,TNL-1,Pondra,24/11/2026,B737,2 - Independent,3 - Advanced',
        ]);

        Http::fake([
            'docs.google.com/*' => Http::response($csvContent, 200),
        ]);

        $res = $this->actingAs($admin)->postJson('/api/sync/google-form', [
            'url' => 'https://docs.google.com/spreadsheets/d/test-sheet-id/edit',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('total_rows', 2)
            ->assertJsonPath('matched_count', 1)
            ->assertJsonPath('skipped_count', 1)
            ->assertJsonPath('updated_assessments_count', 2);

        // Assert registered employee's assessments and fleet_type were saved
        $emp->refresh();
        $this->assertEquals('B737', $emp->fleet_type);

        $a1 = Assessment::where('employee_id', $emp->id)->where('skill_id', $skill1->id)->first();
        $this->assertNotNull($a1);
        $this->assertEquals(3, $a1->current_level);

        $a2 = Assessment::where('employee_id', $emp->id)->where('skill_id', $skill2->id)->first();
        $this->assertNotNull($a2);
        $this->assertEquals(4, $a2->current_level);

        // Assert Matrix Fleet Type filter works accurately
        $matrix737 = $this->actingAs($admin)->getJson("/api/matrix?unit_id={$unit->id}&fleet_type=737");
        $matrix737->assertStatus(200)->assertJsonCount(1, 'employees');

        $matrix737Max = $this->actingAs($admin)->getJson("/api/matrix?unit_id={$unit->id}&fleet_type=737+MAX");
        $matrix737Max->assertStatus(200)->assertJsonCount(0, 'employees');

        // Assert unregistered employee was NOT created in DB
        $this->assertDatabaseMissing('employees', [
            'nik' => '999999',
        ]);

        // Assert no assessments exist for unregistered employee
        $this->assertEquals(2, Assessment::count());
    }

    public function test_artisan_command_syncs_successfully(): void
    {
        $unit = Unit::create(['code' => 'TNL-1', 'name' => 'Line Maintenance TNL-1']);
        $emp = Employee::create([
            'nik' => '533520',
            'name' => 'Mareda Nurdiansyah',
            'unit_id' => $unit->id,
            'job_role' => 'Technician',
        ]);

        $skill = Skill::create([
            'code' => 'CP-SEAT-01-INS',
            'name' => 'Seat Cover (Inspection)',
            'section' => 'Seat',
            'task_dimension' => 'Inspection',
            'is_active' => true,
        ]);

        $csvContent = implode("\n", [
            'Timestamp,Employee ID,Employee Name,Position,Unit,Manager,Date,Fleet Type,Seat - Inspection [Seat Cover]',
            '24/11/2026 10:48:56,533520,Mareda,Technician,TNL-1,Pondra,24/11/2026,B737,4 - Expert',
            '24/11/2026 10:50:00,111222,Tester,Technician,TNL-1,Pondra,24/11/2026,B737,1 - Basic',
        ]);

        Http::fake([
            'docs.google.com/*' => Http::response($csvContent, 200),
        ]);

        $this->artisan('gform:sync https://docs.google.com/spreadsheets/d/test-id/edit')
            ->assertSuccessful();

        $assessment = Assessment::where('employee_id', $emp->id)->where('skill_id', $skill->id)->first();
        $this->assertNotNull($assessment);
        $this->assertEquals(4, $assessment->current_level);

        $this->assertDatabaseMissing('employees', ['nik' => '111222']);
    }

    public function test_published_csv_urls_are_preserved_correctly(): void
    {
        $service = new GoogleFormSyncService;

        $pubCsv = 'https://docs.google.com/spreadsheets/d/e/2PACX-1vQeN6MRwZCJOOZJcmXRrI09FNCZ1f4e9_nRjA2dgfw5f3ohOFNJTFsEZxF/pub?output=csv';
        $this->assertEquals($pubCsv, $service->normalizeToCsvUrl($pubCsv));

        $pubHtml = 'https://docs.google.com/spreadsheets/d/e/2PACX-1vTest/pubhtml';
        $this->assertEquals('https://docs.google.com/spreadsheets/d/e/2PACX-1vTest/pub?output=csv', $service->normalizeToCsvUrl($pubHtml));

        $shareUrl = 'https://docs.google.com/spreadsheets/d/1aJ9R9nrgItw0k5Wcmsdb4keibgXNqk8RnXf4X6qsC4U/edit?usp=sharing';
        $this->assertEquals('https://docs.google.com/spreadsheets/d/1aJ9R9nrgItw0k5Wcmsdb4keibgXNqk8RnXf4X6qsC4U/export?format=csv', $service->normalizeToCsvUrl($shareUrl));
    }
}
