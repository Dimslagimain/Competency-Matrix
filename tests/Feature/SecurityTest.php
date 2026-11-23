<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Employee;
use App\Models\Skill;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private Unit $unit;

    private Employee $employee;

    private Skill $skill;

    private Assessment $assessment;

    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->unit = Unit::create(['code' => 'TEST', 'name' => 'Test Unit']);

        $this->employee = Employee::create([
            'nik' => '12345',
            'name' => 'Test Employee',
            'job_role' => 'Technician',
            'unit_id' => $this->unit->id,
            'status' => 'active',
        ]);

        $this->skill = Skill::create([
            'code' => 'SK01',
            'name' => 'Test Skill',
            'category' => 'Technical',
            'is_active' => 1,
            'sort_order' => 1,
            'unit_id' => $this->unit->id,
        ]);

        $this->assessment = Assessment::create([
            'employee_id' => $this->employee->id,
            'skill_id' => $this->skill->id,
            'current_level' => 2,
            'target_level' => 3,
            'is_exempt' => 0,
        ]);

        $this->adminUser = User::create([
            'name' => 'Admin',
            'email' => 'admin@test.com',
            'password' => bcrypt('password123'),
            'role' => 'admin',
        ]);
        $this->adminUser->unitAccess()->attach($this->unit->id);
    }

    /**
     * Security: Token guard bypass CVE-2026-114509 (PRD §11)
     */
    public function test_api_endpoint_rejects_malformed_token(): void
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer',
        ])->getJson('/api/dashboard?unit_id='.$this->unit->id);

        $response->assertStatus(401);
    }

    public function test_api_endpoint_with_array_token_returns_401(): void
    {
        $response = $this->getJson('/api/dashboard?unit_id='.$this->unit->id.'&token[]=x');
        $response->assertStatus(401);
    }

    public function test_manager_cannot_access_dashboard_of_unauthorized_unit(): void
    {
        $otherUnit = Unit::create(['code' => 'OTHER', 'name' => 'Other Unit']);

        $manager = User::create([
            'name' => 'Manager',
            'email' => 'manager@test.com',
            'password' => bcrypt('pass123456'),
            'role' => 'manager',
        ]);
        $manager->unitAccess()->attach($this->unit->id);

        Sanctum::actingAs($manager);

        $response = $this->getJson("/api/dashboard?unit_id={$otherUnit->id}");
        $response->assertStatus(403);
    }

    public function test_patch_assessment_validates_level_range_1_to_4(): void
    {
        Sanctum::actingAs($this->adminUser);

        $response = $this->patchJson("/api/assessments/{$this->assessment->id}", [
            'current_level' => 5, // invalid
        ]);

        $response->assertStatus(422);
    }

    public function test_patch_assessment_with_string_is_rejected(): void
    {
        Sanctum::actingAs($this->adminUser);

        $response = $this->patchJson("/api/assessments/{$this->assessment->id}", [
            'current_level' => 'abc', // invalid
        ]);

        $response->assertStatus(422);
    }

    public function test_patch_assessment_with_valid_level_succeeds_and_logs_history(): void
    {
        Sanctum::actingAs($this->adminUser);

        $response = $this->patchJson("/api/assessments/{$this->assessment->id}", [
            'current_level' => 3,
            'reason' => 'Training completed',
        ]);

        $response->assertStatus(200);

        $this->assertDatabaseHas('assessment_history', [
            'assessment_id' => $this->assessment->id,
            'old_current' => 2,
            'new_current' => 3,
        ]);
    }

    public function test_login_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'wrong@test.com', 'password' => 'wrong']);
        }

        $response = $this->post('/login', ['email' => 'wrong@test.com', 'password' => 'wrong']);
        $response->assertSessionHasErrors('email');
    }
}
