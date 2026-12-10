<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollPeriod;
use App\Models\User;
use App\Services\Payroll\AgentTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollAssistantCapabilitiesTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/integrations/agent/assistant';

    public function test_attendance_reports_cover_grace_boundary_absences_and_department_scope(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $department = Department::create(['name' => 'Operations']);
        $employee = $this->employee('EMP-1', $department);
        $other = $this->employee('EMP-2');
        foreach ([['01', 'present', '09:10'], ['02', 'present', '09:11'], ['03', 'present', null], ['04', 'absent', null]] as [$day, $status, $time]) {
            AttendanceRecord::create([
                'employee_id' => $employee->id, 'status' => $status, 'work_date' => '2026-12-'.$day,
                'time_in' => $time ? '2026-12-'.$day.' '.$time.':00' : null,
            ]);
        }
        AttendanceRecord::create(['employee_id' => $other->id, 'status' => 'absent', 'work_date' => '2026-12-01']);
        $filter = http_build_query(['starts_on' => '2026-12-01', 'ends_on' => '2026-12-05', 'department_id' => $department->id]);
        $token = $this->token($admin);

        $this->getJson(self::API.'/attendance-summary?'.$filter, $token)->assertNotFound();
        config(['payroll.assistant_api' => true]);
        $this->getJson(self::API.'/attendance-summary?'.$filter, $token)->assertOk()->assertJsonPath('rule', null);
        $this->actingAs($admin)->post(route('attendance.reporting-rule'), ['starts_at' => '09:00', 'grace_minutes' => 10])
            ->assertSessionHasNoErrors();
        $this->get(route('attendance.summary').'?'.$filter)->assertOk()->assertSee('Attendance summary');
        $this->getJson(self::API.'/attendance-summary?'.$filter.'&status=late', $token)->assertOk()
            ->assertJsonPath('summary', ['present' => 3, 'absent' => 1, 'leave' => 0, 'late' => 1, 'untimed' => 1])
            ->assertJsonCount(1, 'records')->assertJsonPath('records.0.work_date', '2026-12-02');
        $this->getJson(self::API.'/employee-summary?department_id='.$department->id, $token)->assertOk()
            ->assertJsonPath('summary.total', 1)->assertJsonPath('summary.active', 1);
        $this->getJson(self::API.'/attendance-summary?starts_on=2026-01-01&ends_on=2026-12-31', $token)->assertUnprocessable();
        $this->getJson(self::API.'/employee-summary', $this->token(User::factory()->create(['role' => 'approver'])))->assertForbidden();
        config(['app.env' => 'production']);
        $this->app->instance('env', 'production');
        $this->getJson(self::API.'/employee-summary', $token)->assertNotFound();
    }

    public function test_leave_ownership_transitions_and_entitlements_use_one_ledger(): void
    {
        config(['payroll.assistant_api' => true]);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $approver = User::factory()->create(['role' => 'approver']);
        $hr = User::factory()->create(['role' => 'hr']);
        $employee = $this->employee('OWNER');
        $owner = User::factory()->create(['role' => 'employee', 'employee_id' => $employee->id]);
        $other = User::factory()->create(['role' => 'employee', 'employee_id' => $this->employee('OTHER')->id]);
        $this->actingAs($admin)->get(route('leave.setup'))->assertOk();
        $this->post(route('leave.types.store'), ['name' => 'Annual', 'day_count' => 'weekdays', 'is_active' => '1'])
            ->assertSessionHasNoErrors();
        $type = LeaveType::firstOrFail();
        $this->post(route('leave.allocate'), ['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year' => 2026, 'days' => 2])
            ->assertSessionHasNoErrors();
        $request = ['leave_type_id' => $type->id, 'starts_on' => '2026-12-04', 'ends_on' => '2026-12-07', 'reason' => 'Private synthetic reason'];
        $this->actingAs($owner)->post(route('leave.submit'), $request)->assertSessionHasNoErrors();
        $first = LeaveRequest::firstOrFail();
        $this->assertSame(2, $first->days);
        $this->post(route('leave.submit'), $request)->assertSessionHasErrors('starts_on');
        $this->post(route('leave.submit'), array_replace($request, ['starts_on' => '2026-12-31', 'ends_on' => '2027-01-04']))->assertSessionHasErrors('ends_on');
        $this->post(route('leave.submit'), array_replace($request, ['starts_on' => '2026-12-10', 'ends_on' => '2026-12-10']))->assertSessionHasNoErrors();
        $second = LeaveRequest::latest('id')->firstOrFail();

        $transition = ['status' => 'approved', 'reason' => 'Reviewed by test approver'];
        $this->actingAs($hr)->patch(route('leave.transition', $first), $transition)->assertForbidden();
        $this->actingAs($other)->patch(route('leave.transition', $first), ['status' => 'cancelled', 'reason' => 'Other employee'])->assertForbidden();
        $this->actingAs($approver)->patch(route('leave.transition', $first), $transition)->assertSessionHasNoErrors();
        $this->patch(route('leave.transition', $second), $transition)->assertSessionHasErrors('leave_type_id');
        $this->patch(route('leave.transition', $second), ['status' => 'rejected', 'reason' => 'Available balance used'])->assertSessionHasNoErrors();
        $this->getJson(self::API.'/leave/balances?year=2026', $this->token($owner))->assertOk()->assertJsonPath('records.0.remaining_days', 0);
        $this->getJson(self::API.'/leave/requests?year=2026', $this->token($owner))->assertOk()
            ->assertJsonCount(2, 'records')->assertJsonMissing(['reason' => $request['reason']]);
        $this->getJson(self::API.'/leave/requests?year=2026', $this->token($other))->assertOk()->assertJsonCount(0, 'records');
        $this->getJson(self::API.'/leave/summary?year=2026&employee_id='.$employee->id, $this->token($other))->assertForbidden();
        $this->actingAs($owner)->get(route('leave.index', ['year' => 2026]))->assertOk()->assertSee('My leave');
        $this->patch(route('leave.transition', $first), ['status' => 'cancelled', 'reason' => 'Owner requested cancellation'])->assertSessionHasErrors('status');
        $this->actingAs($approver)->patch(route('leave.transition', $first), ['status' => 'cancelled', 'reason' => 'Approved cancellation'])->assertSessionHasNoErrors();
        $this->getJson(self::API.'/leave/balances?year=2026', $this->token($owner))->assertOk()->assertJsonPath('records.0.remaining_days', 2);
        $this->getJson(self::API.'/leave/summary?year=2026', $this->token($hr))->assertOk()->assertJsonPath('summary.cancelled.days', 2)
            ->assertJsonPath('summary.rejected.requests', 1);
        $this->assertDatabaseHas('audit_events', ['subject_type' => 'LeaveRequest', 'action' => 'leave_cancelled', 'subject_id' => $first->id]);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    public function test_payroll_audit_flags_recorded_discrepancies_and_never_changes_entries(): void
    {
        config(['payroll.assistant_api' => true]);
        $officer = User::factory()->create(['role' => 'payroll_officer']);
        $employee = $this->employee('PAYROLL');
        $this->employee('NO-ENTRY');
        $period = PayrollPeriod::create(['label' => 'Synthetic cutoff', 'starts_on' => '2026-12-01', 'ends_on' => '2026-12-15', 'status' => 'draft']);
        $other = PayrollPeriod::create(['label' => 'Other cutoff', 'starts_on' => '2026-12-16', 'ends_on' => '2026-12-31', 'status' => 'draft']);
        $entry = $period->entries()->create([
            'employee_id' => $employee->id, 'source' => 'manual', 'base_pay_cents' => 3000,
            'overtime_pay_cents' => 0, 'allowances_cents' => 0, 'deductions_cents' => 100,
            'calculation' => [
                'totals' => ['base_pay_cents' => 3100, 'overtime_pay_cents' => 0, 'allowances_cents' => 0, 'deductions_cents' => 100, 'gross_cents' => 3100, 'net_cents' => 3000],
                'lines' => [['type' => 'base', 'label' => 'Test base', 'amount_cents' => 3100, 'basis' => 'Internal detail']],
                'exceptions' => ['test: simulated discrepancy'],
            ],
        ]);
        $original = $entry->fresh()->getRawOriginal();
        $token = $this->token($officer);
        $target = self::API.'/payroll/'.$period->id;
        $this->getJson($target.'?issue=flagged', $token)->assertOk()->assertJsonPath('totals.net_cents', 2900)
            ->assertJsonPath('issues.total_mismatch', 1)->assertJsonPath('issues.calculation_exceptions', 1)
            ->assertJsonPath('flagged_count', 1)->assertJsonPath('missing_entry_count', 1);
        $this->getJson($target.'/entries/'.$entry->id, $token)->assertOk()->assertJsonPath('record.lines.0.amount_cents', 3100)
            ->assertJsonPath('record.exception_count', 1)->assertJsonMissing(['basis' => 'Internal detail']);
        $this->getJson(self::API.'/payroll/'.$other->id.'/entries/'.$entry->id, $token)->assertNotFound();
        $this->getJson($target.'/audit-events?employee_id='.$employee->id, $token)->assertOk()
            ->assertJsonPath('records.0.subject_type', 'PayrollEntry')->assertJsonMissingPath('records.0.before');

        $removedEmployee = $this->employee('REMOVED-ENTRY');
        $removed = $period->entries()->create([
            'employee_id' => $removedEmployee->id, 'source' => 'manual', 'base_pay_cents' => 1000,
        ]);
        $this->actingAs($officer)->delete(route('payroll-entries.destroy', [$period, $removed]), ['reason' => 'Synthetic draft correction'])->assertRedirect();
        $this->assertModelMissing($removed);
        $this->getJson($target.'/audit-events?employee_id='.$removedEmployee->id, $token)
            ->assertOk()->assertJsonPath('records.0.action', 'deleted')->assertJsonPath('records.2.action', 'created');
        $this->getJson($target.'/audit-events?employee_id='.$employee->id.'&action=deleted', $token)
            ->assertOk()->assertJsonCount(0, 'records');
        $this->getJson(self::API.'/payroll/'.$other->id.'/audit-events?action=deleted', $token)
            ->assertOk()->assertJsonCount(0, 'records');
        $this->actingAs($officer)->get(route('payroll-audit.index', $period))->assertOk()->assertSee('Payroll audit report');
        $this->get(route('payroll-audit.entry', [$period, $entry]))->assertOk()->assertSee('Test base');
        $this->assertSame($original, $entry->fresh()->getRawOriginal());
    }

    private function employee(string $number, ?Department $department = null): Employee
    {
        return Employee::create([
            'employee_number' => $number, 'first_name' => $number, 'last_name' => 'QA', 'position' => 'Synthetic',
            'department_id' => $department?->id, 'is_active' => true,
        ]);
    }

    private function token(User $user): array
    {
        return ['Authorization' => 'Bearer '.app(AgentTokenService::class)->issue($user)['access_token']];
    }
}
