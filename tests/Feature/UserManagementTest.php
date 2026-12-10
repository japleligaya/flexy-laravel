<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use App\Services\Payroll\AgentTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_link_and_change_accounts_with_audit_history(): void
    {
        $hr = User::factory()->create(['role' => 'hr']);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $employee = Employee::create([
            'employee_number' => 'ACC-01',
            'first_name' => 'Test',
            'last_name' => 'Employee',
            'position' => 'Clerk',
        ]);
        $data = [
            'name' => 'Test Account',
            'email' => 'employee@example.test',
            'role' => 'employee',
            'employee_id' => $employee->id,
            'password' => 'test-initial-password',
            'password_confirmation' => 'test-initial-password',
        ];

        $this->actingAs($hr)->get(route('users.index'))->assertForbidden();
        $this->post(route('users.store'), $data)->assertForbidden();
        $this->actingAs($admin)->get(route('users.create'))->assertOk()->assertSee('ACC-01');
        $this->post(route('users.store'), $data)->assertRedirectToRoute('users.index');
        $account = User::where('email', $data['email'])->firstOrFail();
        $this->assertTrue($account->is_active);
        $this->assertSame($employee->id, $account->employee_id);
        $this->assertTrue(Hash::check($data['password'], $account->password));
        $this->get(route('users.create'))->assertDontSee('ACC-01');
        $this->get(route('users.edit', $account))->assertOk()->assertSee('ACC-01');
        $this->post(route('users.store'), array_replace($data, ['email' => 'duplicate-link@example.test']))
            ->assertSessionHasErrors('employee_id');

        $tokens = app(AgentTokenService::class)->issue($account);
        $this->post(route('payroll-settings.role', $account), [
            'role' => 'hr', 'employee_id' => '', 'reason' => 'Moved to an HR account.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('hr', $account->fresh()->role);
        $this->assertNull($account->fresh()->employee_id);
        $this->getJson('/api/v1/integrations/agent/auth/me', ['Authorization' => 'Bearer '.$tokens['access_token']])
            ->assertUnauthorized();
        $this->assertDatabaseHas('audit_events', ['action' => 'account_created', 'subject_id' => $account->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'role_changed', 'subject_id' => $account->id]);
    }

    public function test_password_reset_and_deactivation_revoke_preexisting_access(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $user = User::factory()->create(['role' => 'hr']);
        $token = app(AgentTokenService::class)->issue($user);
        $auth = '/api/v1/integrations/agent/auth';
        $credentials = ['email' => $user->email, 'password' => 'test-reset-password'];
        $this->actingAs($admin)->patch(route('users.password', $user), [
            'password' => $credentials['password'], 'password_confirmation' => $credentials['password'],
            'reason' => 'Requested account recovery.',
        ])->assertSessionHasNoErrors();
        $this->postJson($auth.'/refresh', ['refresh_token' => $token['refresh_token']])->assertUnauthorized();
        $this->getJson($auth.'/me', ['Authorization' => 'Bearer '.$token['access_token']])->assertUnauthorized();
        $this->actingAs($user->fresh())->withSession(['payroll_auth_version' => 0])
            ->get(route('payslips.index'))->assertRedirectToRoute('login');
        $this->post(route('login.store'), $credentials)->assertRedirectToRoute('dashboard');
        $this->get(route('dashboard'))->assertOk();
        $replacement = $this->postJson($auth.'/login', $credentials)->assertOk()->json('tokens');

        $this->actingAs($admin)->withSession(['payroll_auth_version' => 0])
            ->patch(route('users.status', $user), ['is_active' => '0', 'reason' => 'Account owner has left.'])
            ->assertSessionHasNoErrors();
        $this->actingAs($user->fresh())->withSession(['payroll_auth_version' => 1])
            ->get(route('payslips.index'))->assertRedirectToRoute('login');
        $this->post(route('login.store'), $credentials)->assertSessionHasErrors('email');
        $this->postJson($auth.'/login', $credentials)->assertUnauthorized();

        $this->actingAs($admin)->patch(route('users.status', $user), [
            'is_active' => '1', 'reason' => 'Account owner has returned.',
        ])->assertSessionHasNoErrors();
        $this->getJson($auth.'/me', ['Authorization' => 'Bearer '.$replacement['access_token']])->assertUnauthorized();
        $this->postJson($auth.'/refresh', ['refresh_token' => $replacement['refresh_token']])->assertUnauthorized();
        $this->postJson($auth.'/login', $credentials)->assertOk();
    }

    public function test_the_last_active_super_admin_cannot_be_disabled_or_demoted(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        User::factory()->create(['role' => 'super_admin'])->forceFill(['is_active' => false])->save();
        $this->actingAs($admin)->patch(route('users.status', $admin), [
            'is_active' => '0', 'reason' => 'Testing the admin guard.',
        ])->assertSessionHasErrors('is_active');
        $this->patch(route('users.update', $admin), [
            'role' => 'hr', 'reason' => 'Testing the admin guard.',
        ])->assertSessionHasErrors('role');
        $this->assertTrue($admin->fresh()->is_active);
        $this->assertSame('super_admin', $admin->fresh()->role);
    }
}
