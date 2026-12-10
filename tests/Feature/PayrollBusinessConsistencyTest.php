<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Services\Payroll\AgentTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollBusinessConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_linked_employees_and_approved_attendance_are_protected_in_web_and_agent_api(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $employee = Employee::create([
            'employee_number' => 'RULE-01',
            'first_name' => 'Test',
            'last_name' => 'Employee',
            'position' => 'Clerk',
        ]);
        User::factory()->create(['role' => 'employee', 'employee_id' => $employee->id]);
        $headers = ['Authorization' => 'Bearer '.app(AgentTokenService::class)->issue($admin)['access_token']];

        $this->actingAs($admin)->delete(route('employees.destroy', $employee))->assertSessionHas('error');
        $this->postJson('/api/v1/integrations/agent/employees/delete/preview', ['id' => $employee->id], $headers)->assertConflict();
        $this->assertModelExists($employee);

        $attendance = AttendanceRecord::create([
            'employee_id' => $employee->id,
            'work_date' => '2026-12-01',
            'status' => 'present',
            'approved_at' => now(),
            'approved_by' => $admin->id,
        ]);
        $this->get(route('attendance.index'))->assertOk()->assertSee('Approved')->assertDontSee(route('attendance.destroy', $attendance));
        $this->delete(route('attendance.destroy', $attendance))->assertSessionHas('error');
        $this->postJson('/api/v1/integrations/agent/routine/attendance-delete/preview', ['id' => $attendance->id], $headers)->assertConflict();
        $this->assertModelExists($attendance);
    }
}
