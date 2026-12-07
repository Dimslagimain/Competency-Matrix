<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Employee;
use App\Models\Skill;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_admin_pages(): void
    {
        $this->get('/admin/units')->assertRedirect('/login');
        $this->get('/admin/employees')->assertRedirect('/login');
        $this->get('/admin/skills')->assertRedirect('/login');
        $this->get('/admin/settings')->assertRedirect('/login');
    }

    public function test_admin_can_access_admin_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/units')->assertOk();
        $this->actingAs($admin)->get('/admin/employees')->assertOk();
        $this->actingAs($admin)->get('/admin/skills')->assertOk();
        $this->actingAs($admin)->get('/admin/settings')->assertOk();
    }

    public function test_employee_can_be_deactivated_and_reactivated(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $unit = Unit::create(['code' => 'TEST', 'name' => 'Test Unit']);
        $employee = Employee::create([
            'nik' => 'TEST01',
            'name' => 'Test Employee',
            'job_role' => 'Technician',
            'unit_id' => $unit->id,
            'status' => 'active',
        ]);

        // Deactivate employee
        $response = $this->actingAs($admin)->patchJson("/api/employees/{$employee->id}", [
            'status' => 'inactive',
        ]);
        $response->assertOk();
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'status' => 'inactive',
        ]);

        // Reactivate employee back to active
        $response = $this->actingAs($admin)->patchJson("/api/employees/{$employee->id}", [
            'status' => 'active',
        ]);
        $response->assertOk();
        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'status' => 'active',
        ]);
    }

    public function test_creating_employee_from_dashboard_initializes_default_target_level_2(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $unit = Unit::create(['code' => 'TNL-1', 'name' => 'Line Maintenance TNL-1']);

        $unitSkill = Skill::create([
            'code' => 'CP-SEAT-01-INS',
            'name' => 'Seat Cover (Inspection)',
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);

        $globalSkill = Skill::create([
            'code' => 'KN-AMM-01',
            'name' => 'AMM Manual',
            'unit_id' => null,
            'is_active' => true,
        ]);

        $res = $this->actingAs($admin)->postJson('/api/employees', [
            'nik' => '998877',
            'name' => 'Crew Baru Dashboard',
            'job_role' => 'Aircraft Cabin Technician',
            'unit_id' => $unit->id,
            'status' => 'active',
        ]);

        $res->assertStatus(201);
        $empId = $res->json('id');

        $this->assertDatabaseHas('assessments', [
            'employee_id' => $empId,
            'skill_id' => $unitSkill->id,
            'current_level' => null,
            'target_level' => 2,
            'is_exempt' => 0,
        ]);

        $this->assertDatabaseHas('assessments', [
            'employee_id' => $empId,
            'skill_id' => $globalSkill->id,
            'current_level' => null,
            'target_level' => 2,
            'is_exempt' => 0,
        ]);

        $this->assertEquals(2, Assessment::where('employee_id', $empId)->count());
    }
}
