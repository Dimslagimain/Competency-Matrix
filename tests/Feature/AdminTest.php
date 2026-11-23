<?php

namespace Tests\Feature;

use App\Models\Employee;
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
}
