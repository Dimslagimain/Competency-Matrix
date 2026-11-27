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

        // Assessments should be stored with fleet_type = '737' (normalized)
        $a1 = Assessment::where('employee_id', $emp->id)
            ->where('skill_id', $skill1->id)
            ->where('fleet_type', '737')
            ->first();
        $this->assertNotNull($a1);
        $this->assertEquals(3, $a1->current_level);

        $a2 = Assessment::where('employee_id', $emp->id)
            ->where('skill_id', $skill2->id)
            ->where('fleet_type', '737')
            ->first();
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

    public function test_sync_stores_separate_assessments_per_fleet_type(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $unit = Unit::create(['code' => 'TNL-1', 'name' => 'Line Maintenance TNL-1']);

        $emp = Employee::create([
            'nik' => '533457',
            'name' => 'Aditia Kusuma Wibawa',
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

        // Two submissions: one for A330, one for A330 NEO
        $csvContent = implode("\n", [
            'Timestamp,Employee ID,Employee Name,Position,Unit,Manager,Date,Fleet Type,Seat - Inspection [Seat Cover]',
            '24/11/2026 10:48:56,533457,Aditia Kusuma Wibawa,Technician,TNL-1,Novita,24/11/2026,A330,3 - Advanced',
            '24/11/2026 10:50:00,533457,Aditia Kusuma Wibawa,Technician,TNL-1,Novita,24/11/2026,A330 NEO,2 - Independent',
        ]);

        Http::fake([
            'docs.google.com/*' => Http::response($csvContent, 200),
        ]);

        $res = $this->actingAs($admin)->postJson('/api/sync/google-form', [
            'url' => 'https://docs.google.com/spreadsheets/d/test-sheet-id/edit',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('updated_assessments_count', 2);

        // Should have 2 separate assessment records for same employee+skill but different fleet types
        $a330 = Assessment::where('employee_id', $emp->id)
            ->where('skill_id', $skill->id)
            ->where('fleet_type', 'A330')
            ->first();
        $this->assertNotNull($a330);
        $this->assertEquals(3, $a330->current_level);

        $a330Neo = Assessment::where('employee_id', $emp->id)
            ->where('skill_id', $skill->id)
            ->where('fleet_type', 'A330 NEO')
            ->first();
        $this->assertNotNull($a330Neo);
        $this->assertEquals(2, $a330Neo->current_level);

        // Employee's fleet_type should contain both
        $emp->refresh();
        $this->assertStringContainsString('A330', $emp->fleet_type);
        $this->assertStringContainsString('A330 NEO', $emp->fleet_type);

        // Test Employee show API returns specific levels per fleet type
        $showA330 = $this->actingAs($admin)->getJson("/api/employees/{$emp->id}?fleet_type=A330");
        $showA330->assertStatus(200)
            ->assertJsonPath('competencies.0.current_level', 3);

        $showNeo = $this->actingAs($admin)->getJson("/api/employees/{$emp->id}?fleet_type=A330+NEO");
        $showNeo->assertStatus(200)
            ->assertJsonPath('competencies.0.current_level', 2);
    }

    public function test_sync_handles_level_zero(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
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
            '24/11/2026 10:48:56,533520,Mareda,Technician,TNL-1,Pondra,24/11/2026,B737,0 - None',
        ]);

        Http::fake([
            'docs.google.com/*' => Http::response($csvContent, 200),
        ]);

        $res = $this->actingAs($admin)->postJson('/api/sync/google-form', [
            'url' => 'https://docs.google.com/spreadsheets/d/test-id/edit',
        ]);

        $res->assertStatus(200)->assertJsonPath('updated_assessments_count', 1);

        $assessment = Assessment::where('employee_id', $emp->id)
            ->where('skill_id', $skill->id)
            ->where('fleet_type', '737')
            ->first();
        $this->assertNotNull($assessment);
        $this->assertEquals(0, $assessment->current_level);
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

        $assessment = Assessment::where('employee_id', $emp->id)
            ->where('skill_id', $skill->id)
            ->where('fleet_type', '737')
            ->first();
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

    public function test_guest_and_non_admin_cannot_approve_unregistered_employees(): void
    {
        $res = $this->postJson('/api/sync/google-form/approve', [
            'employees' => [
                ['nik' => '999111', 'name' => 'New Guy'],
            ],
        ]);
        $res->assertStatus(401);

        $manager = User::factory()->create(['role' => 'manager']);
        $res = $this->actingAs($manager)->postJson('/api/sync/google-form/approve', [
            'employees' => [
                ['nik' => '999111', 'name' => 'New Guy'],
            ],
        ]);
        $res->assertStatus(403);
    }

    public function test_admin_can_approve_and_import_unregistered_employee(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $unit = Unit::create(['code' => 'TNL-3', 'name' => 'Line Maintenance TNL-3']);

        $skill = Skill::create([
            'code' => 'CP-SEAT-01-INS',
            'name' => 'Seat Cover (Inspection)',
            'section' => 'Seat',
            'task_dimension' => 'Inspection',
            'is_active' => true,
        ]);

        $csvContent = implode("\n", [
            'Timestamp,Employee ID,Employee Name,Position,Unit,Manager,Date,Fleet Type,Seat - Inspection [Seat Cover]',
            '26/11/2026 12:00:00,12345,Zildan Ganteng,Senior Aircraft,TNL - 3,Novita,26/11/2026,B737,3 - Advanced',
        ]);

        Http::fake([
            'docs.google.com/*' => Http::response($csvContent, 200),
        ]);

        // Step 1: Initial sync detects 12345 as unregistered
        $resSync = $this->actingAs($admin)->postJson('/api/sync/google-form', [
            'url' => 'https://docs.google.com/spreadsheets/d/test-sheet/edit',
        ]);

        $resSync->assertStatus(200)
            ->assertJsonPath('matched_count', 0)
            ->assertJsonPath('skipped_count', 1);

        $this->assertDatabaseMissing('employees', ['nik' => '12345']);

        // Step 2: Admin approves employee 12345 with unit TNL-3
        $resApprove = $this->actingAs($admin)->postJson('/api/sync/google-form/approve', [
            'url' => 'https://docs.google.com/spreadsheets/d/test-sheet/edit',
            'employees' => [
                [
                    'nik' => '12345',
                    'name' => 'Zildan Ganteng',
                    'job_role' => 'Senior Aircraft',
                    'unit_id' => $unit->id,
                    'fleet_type' => 'B737',
                ],
            ],
        ]);

        $resApprove->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('approved_new_employees_count', 1)
            ->assertJsonPath('matched_count', 1)
            ->assertJsonPath('skipped_count', 0);

        // Employee should now exist in the database
        $newEmp = Employee::where('nik', '12345')->first();
        $this->assertNotNull($newEmp);
        $this->assertEquals('Zildan Ganteng', $newEmp->name);
        $this->assertEquals('Senior Aircraft', $newEmp->job_role);
        $this->assertEquals($unit->id, $newEmp->unit_id);
        $this->assertEquals('B737', $newEmp->fleet_type);

        // Their assessments should now be recorded
        $assessment = Assessment::where('employee_id', $newEmp->id)
            ->where('skill_id', $skill->id)
            ->where('fleet_type', '737')
            ->first();
        $this->assertNotNull($assessment);
        $this->assertEquals(3, $assessment->current_level);
    }

    public function test_sync_maps_perform_dimension_and_handles_restricted_subtasks(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $unit = Unit::create(['code' => 'TNL-1', 'name' => 'Line Maintenance TNL-1']);

        $emp = Employee::create([
            'nik' => '533457',
            'name' => 'Aditia Kusuma Wibawa',
            'unit_id' => $unit->id,
            'job_role' => 'Technician',
        ]);

        $skillInsp = Skill::create([
            'code' => 'CP-INTE-01-INS',
            'name' => 'Basic Interior Cleaning (Inspection)',
            'section' => 'Interior Cleaning',
            'task_dimension' => 'Inspection',
            'is_active' => true,
        ]);

        $skillPerf = Skill::create([
            'code' => 'CP-INTE-01-PRF',
            'name' => 'Basic Interior Cleaning (Perform)',
            'section' => 'Interior Cleaning',
            'task_dimension' => 'Perform',
            'is_active' => true,
        ]);

        // Emergency Equipment - only inspection & replacement exist in DB
        $skillEmerInsp = Skill::create([
            'code' => 'CP-EMER-01-INS',
            'name' => 'First Aid Kit (Inspection)',
            'section' => 'Emergency Equipment',
            'task_dimension' => 'Inspection',
            'is_active' => true,
        ]);

        $csvContent = implode("\n", [
            'Timestamp,Employee ID,Employee Name,Position,Unit,Manager,Date,Fleet Type,Interior Cleaning - Inspection [Basic Interior Cleaning],Interior Cleaning - Perform [Basic Interior Cleaning],Emergency Equipment - Inspection [First Aid Kit],Emergency Equipment - Repair [First Aid Kit]',
            '26/11/2026 13:00:00,533457,Aditia Kusuma Wibawa,Technician,TNL-1,Novita,26/11/2026,A330,3 - Advanced,4 - Expert,2 - Independent,3 - Advanced',
        ]);

        Http::fake([
            'docs.google.com/*' => Http::response($csvContent, 200),
        ]);

        $res = $this->actingAs($admin)->postJson('/api/sync/google-form', [
            'url' => 'https://docs.google.com/spreadsheets/d/test-sheet/edit',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('matched_count', 1)
            ->assertJsonPath('updated_assessments_count', 3) // 3 valid skills mapped
            ->assertJsonPath('unmapped_skills_count', 1); // Emergency Equipment Repair unmapped

        $aInsp = Assessment::where('employee_id', $emp->id)->where('skill_id', $skillInsp->id)->first();
        $this->assertEquals(3, $aInsp->current_level);

        $aPerf = Assessment::where('employee_id', $emp->id)->where('skill_id', $skillPerf->id)->first();
        $this->assertEquals(4, $aPerf->current_level);

        $aEmerInsp = Assessment::where('employee_id', $emp->id)->where('skill_id', $skillEmerInsp->id)->first();
        $this->assertEquals(2, $aEmerInsp->current_level);
    }

    public function test_sync_marks_unfilled_cells_as_exempt(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $unit = Unit::create(['code' => 'TNL-1', 'name' => 'Line Maintenance TNL-1']);

        $emp = Employee::create([
            'nik' => '533457',
            'name' => 'Aditia Kusuma Wibawa',
            'unit_id' => $unit->id,
            'job_role' => 'Technician',
        ]);

        $skillFilled = Skill::create([
            'code' => 'CP-SEAT-01-INS',
            'name' => 'Seat Cover (Inspection)',
            'section' => 'Seat',
            'task_dimension' => 'Inspection',
            'is_active' => true,
        ]);

        $skillEmpty = Skill::create([
            'code' => 'CP-SEAT-01-REP',
            'name' => 'Seat Cover (Replacement)',
            'section' => 'Seat',
            'task_dimension' => 'Replacement',
            'is_active' => true,
        ]);

        // Seat Cover (Replacement) is left empty in CSV
        $csvContent = implode("\n", [
            'Timestamp,Employee ID,Employee Name,Position,Unit,Manager,Date,Fleet Type,Seat - Inspection [Seat Cover],Seat - Replacement [Seat Cover]',
            '27/11/2026 08:50:00,533457,Aditia Kusuma Wibawa,Technician,TNL-1,Novita,27/11/2026,A330,3 - Advanced,',
        ]);

        Http::fake([
            'docs.google.com/*' => Http::response($csvContent, 200),
        ]);

        $res = $this->actingAs($admin)->postJson('/api/sync/google-form', [
            'url' => 'https://docs.google.com/spreadsheets/d/test-sheet/edit',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('updated_assessments_count', 2);

        $aFilled = Assessment::where('employee_id', $emp->id)
            ->where('skill_id', $skillFilled->id)
            ->where('fleet_type', 'A330')
            ->first();
        $this->assertNotNull($aFilled);
        $this->assertEquals(3, $aFilled->current_level);
        $this->assertFalse((bool) $aFilled->is_exempt);

        $aEmpty = Assessment::where('employee_id', $emp->id)
            ->where('skill_id', $skillEmpty->id)
            ->where('fleet_type', 'A330')
            ->first();
        $this->assertNotNull($aEmpty);
        $this->assertNull($aEmpty->current_level);
        $this->assertTrue((bool) $aEmpty->is_exempt);

        // Verify Employee API returns is_exempt = true both with fleet filter and without
        $showRes = $this->actingAs($admin)->getJson("/api/employees/{$emp->id}?fleet_type=A330");
        $showRes->assertStatus(200)
            ->assertJsonPath('competencies.1.is_exempt', true)
            ->assertJsonPath('competencies.1.current_level', null);

        $matrixRes = $this->actingAs($admin)->getJson("/api/matrix?unit_id={$unit->id}&fleet_type=A330");
        $matrixRes->assertStatus(200)
            ->assertJsonPath("assessments.{$emp->id}.{$skillEmpty->id}.is_exempt", true);
    }

    public function test_sync_assigns_default_target_level_2_and_preserves_existing_manager_target(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $unit = Unit::create(['code' => 'TNL-1', 'name' => 'Line Maintenance TNL-1']);

        $emp = Employee::create([
            'nik' => '65829927',
            'name' => 'Dimas Tester',
            'unit_id' => $unit->id,
            'job_role' => 'Aircraft Cabin Technician',
        ]);

        $skillNew = Skill::create([
            'code' => 'CP-SEAT-01-INS',
            'name' => 'Seat Cover (Inspection)',
            'section' => 'Seat',
            'task_dimension' => 'Inspection',
            'is_active' => true,
        ]);

        $skillExisting = Skill::create([
            'code' => 'CP-SEAT-01-REP',
            'name' => 'Seat Cover (Replacement)',
            'section' => 'Seat',
            'task_dimension' => 'Replacement',
            'is_active' => true,
        ]);

        // Pre-existing assessment with manager-set target_level = 4
        Assessment::create([
            'employee_id' => $emp->id,
            'skill_id' => $skillExisting->id,
            'fleet_type' => 'A330',
            'current_level' => 1,
            'target_level' => 4,
            'is_exempt' => false,
        ]);

        $csvContent = implode("\n", [
            'Timestamp,Employee ID,Employee Name,Position,Unit,Manager,Date,Fleet Type,Seat - Inspection [Seat Cover],Seat - Replacement [Seat Cover]',
            '27/11/2026 10:00:00,65829927,Dimas Tester,Aircraft Cabin Technician,TNL-1,Manager,27/11/2026,A330,3 - Capable,2 - Independent',
        ]);

        Http::fake([
            'docs.google.com/*' => Http::response($csvContent, 200),
        ]);

        $res = $this->actingAs($admin)->postJson('/api/sync/google-form', [
            'url' => 'https://docs.google.com/spreadsheets/d/test-sheet/edit',
        ]);

        $res->assertStatus(200)->assertJsonPath('success', true);

        // New assessment from spreadsheet gets default target_level = 2
        $aNew = Assessment::where('employee_id', $emp->id)
            ->where('skill_id', $skillNew->id)
            ->where('fleet_type', 'A330')
            ->first();
        $this->assertNotNull($aNew);
        $this->assertEquals(3, $aNew->current_level);
        $this->assertEquals(2, $aNew->target_level);

        // Existing assessment preserves manager-set target_level = 4
        $aExisting = Assessment::where('employee_id', $emp->id)
            ->where('skill_id', $skillExisting->id)
            ->where('fleet_type', 'A330')
            ->first();
        $this->assertNotNull($aExisting);
        $this->assertEquals(2, $aExisting->current_level);
        $this->assertEquals(4, $aExisting->target_level);
    }
}
