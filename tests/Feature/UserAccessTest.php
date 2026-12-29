<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class UserAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['billing.admins' => []]);
    }

    private function fixtures(): int
    {
        $command = $this->artisan('app:access-demo');
        foreach (['admin', 'owner', 'manager', 'agent', 'accountant', 'sales', 'inventory', 'support', 'reviewer'] as $role) {
            $command->expectsQuestion("Choose password for $role@example.test", Str::random(25));
        }
        $command->assertSuccessful()->run();

        return DB::table('workspaces')->value('id');
    }

    private function signIn(string $role): User
    {
        $this->flushSession();
        $user = User::where('email', $role.'@example.test')->firstOrFail();
        $this->actingAs($user);

        return $user;
    }

    public function test_console_admin_can_manage_standard_accounts_but_cannot_promote_or_suspend_admins(): void
    {
        $password = Str::random(24);
        $this->artisan('app:create-super-admin', ['email' => 'root@example.test'])->expectsQuestion('New administrator password', $password)->expectsQuestion('Confirm password', $password)->assertSuccessful();
        $this->artisan('app:create-super-admin', ['email' => 'root@example.test'])->assertFailed();
        $this->post('/login', ['email' => 'root@example.test', 'password' => $password])->assertRedirect('/admin');
        $admin = User::firstOrFail();
        $this->get('/admin/users')->assertOk()->assertSee('Administrator created');
        $this->post('/admin/users', ['action' => 'suspend', 'user' => $admin->id, 'password' => $password])->assertForbidden();
        $this->post('/admin/users', ['action' => 'create', 'name' => 'Example', 'email' => 'staff@example.test', 'platform_admin' => true, 'password' => $password])->assertSessionHasNoErrors();
        $person = User::where('email', 'staff@example.test')->firstOrFail();
        $this->assertFalse($person->can('super-admin'));
        $this->post('/admin/users', ['action' => 'suspend', 'password' => 'wrong', 'user' => $person->id])->assertSessionHasErrors('password');
        $this->flushSession();
        $this->actingAs($person)->get('/admin/users')->assertForbidden();
        $this->post('/admin/users', ['action' => 'suspend', 'password' => $password, 'user' => $admin->id])->assertForbidden();
    }

    public function test_revoking_console_grant_invalidates_access_and_preserves_the_account(): void
    {
        $this->fixtures();
        $admin = $this->signIn('admin');
        $this->get('/admin/users')->assertOk();
        $this->artisan('app:revoke-super-admin', ['email' => $admin->email])->expectsConfirmation('Remove this administrator grant and revoke all their sessions?', 'yes')->assertSuccessful();
        $this->assertFalse($admin->fresh()->can('super-admin'));
        $this->assertDatabaseMissing('account_sessions', ['user_id' => $admin->id, 'revoked_at' => null]);
    }

    public function test_suspension_revokes_sessions_and_reactivation_requires_a_fresh_login(): void
    {
        $admin = User::factory()->create();
        $person = User::factory()->create();
        config(['billing.admins' => [(string) $admin->id]]);
        $login = ['email' => $person->email, 'password' => 'password'];
        $this->post('/login', $login)->assertRedirect('/dashboard');
        $fingerprint = session('account_session.fingerprint');
        $this->flushSession();
        $this->actingAs($admin);
        $data = ['user' => $person->id, 'password' => 'password'];
        $this->post('/admin/users', ['action' => 'suspend'] + $data)->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('account_sessions')->where('fingerprint', $fingerprint)->value('revoked_at'));
        $this->get('/admin/users?flagged=1')->assertSee('suspend');
        $this->post('/logout');
        $this->post('/login', $login)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($admin)->post('/admin/users', ['action' => 'activate'] + $data)->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->post('/login', $login)->assertRedirect('/dashboard');
    }

    public function test_demo_users_see_only_their_granted_dashboard_sections(): void
    {
        $workspace = $this->fixtures();
        $this->artisan('app:access-demo')->assertFailed();
        $this->assertDatabaseCount('users', 9);
        $board = "/team/$workspace";
        foreach (['accountant' => ['Verified receipts', 'Stock levels'], 'sales' => ['Add a customer', 'Verified receipts'], 'inventory' => ['Stock levels', 'Invoice balances'], 'support' => ['Sample import question', 'Verified receipts'], 'reviewer' => ['Stock levels', 'Invoice balances']] as $role => [$yes,$no]) {
            $this->signIn($role);
            $this->get($board)->assertOk()->assertSee(ucfirst($role).' dashboard')->assertSee($yes)->assertDontSee($no);
            $this->post("$board/cases/".DB::table('workspace_invoices')->value('id'), ['action' => 'assign'])->assertForbidden();
            $this->post("$board/roles", ['name' => 'Root', 'permissions' => ['receipts']])->assertForbidden();
            $this->get('/admin')->assertForbidden();
        }
        $customer = ['name' => 'New customer', 'email' => 'new@example.test'];
        $this->post("$board/customers", $customer)->assertForbidden();
        $this->signIn('sales');
        $this->post("$board/customers", $customer + ['workspace_id' => 0])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('workspace_customers', $customer + ['workspace_id' => $workspace]);
        $this->signIn('owner');
        $this->get($board)->assertOk()->assertSee('Roles & permissions');
    }

    public function test_invited_specialist_lands_on_their_dashboard_and_cannot_open_owner_books(): void
    {
        $workspace = $this->fixtures();
        $this->signIn('owner');
        $user = User::factory()->create();
        $this->post("/team/$workspace/members", ['action' => 'invite', 'role' => 'inventory', 'email' => $user->email])->assertSessionHas('team_code');
        $invite = session('team_code');
        $this->flushSession();
        $this->actingAs($user)->post('/team/join', ['invite' => $invite])->assertRedirect("/team/$workspace");
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect("/team/$workspace");
        $this->get('/books')->assertRedirectToRoute('onboarding');
        $this->get('/inventory')->assertRedirectToRoute('onboarding');
    }

    public function test_custom_permissions_are_tenant_scoped_and_role_changes_release_cases(): void
    {
        $workspace = $this->fixtures();
        $board = "/team/$workspace";
        $this->signIn('owner');
        $this->post("$board/roles", ['name' => 'Reports', 'permissions' => ['super-admin']])->assertSessionHasErrors('permissions.0');
        $this->post("$board/roles", ['name' => 'Reports', 'permissions' => ['receipts']])->assertSessionHasNoErrors();
        $id = DB::table('workspace_roles')->where('name', 'Reports')->value('id');
        $member = DB::table('team_members')->where('role', 'agent')->first();
        $this->post("$board/members", ['action' => 'role', 'member' => $member->id, 'role' => 'r'.$id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('team_cases', ['agent_id' => null]);
        $this->post("$board/roles", ['action' => 'delete', 'id' => $id])->assertSessionHasErrors('role');
        $this->signIn('agent');
        $this->get($board)->assertSee('Verified receipts')->assertDontSee('Stock levels');
        $this->signIn('owner');
        $this->post("$board/roles", ['id' => $id, 'name' => 'Reports', 'permissions' => ['stock']])->assertSessionHasNoErrors();
        $this->signIn('agent');
        $this->get($board)->assertSee('Stock levels')->assertDontSee('Verified receipts');
        $other = User::factory()->create();
        $this->flushSession();
        $this->actingAs($other)->post('/onboarding', ['name' => 'Other', 'currency' => 'USD', 'timezone' => 'UTC', 'locale' => 'en']);
        $otherId = DB::table('workspaces')->where('owner_id', $other->id)->value('id');
        $this->get($board)->assertNotFound();
        $this->post("/team/$otherId/members", ['action' => 'invite', 'email' => 'tester@example.test', 'role' => 'r'.$id])->assertSessionHasErrors('role');
        $this->post("/team/$otherId/roles", ['action' => 'delete', 'id' => $id])->assertNotFound();
    }

    public function test_all_demo_roles_respect_platform_and_team_management_boundaries(): void
    {
        $workspace = $this->fixtures();
        $board = "/team/$workspace";
        $this->get($board)->assertRedirect('/login');
        $this->signIn('admin');
        $this->get('/admin/users')->assertOk();
        $this->get($board)->assertNotFound();
        foreach (['owner', 'manager', 'agent', 'sales', 'inventory', 'accountant', 'support', 'reviewer'] as $role) {
            $this->signIn($role);
            $this->get('/admin/users')->assertForbidden();
            $page = $this->get($board)->assertOk();
            if ($role === 'owner') {
                $page->assertSee('Manage members');

                continue;
            }
            $page->assertDontSee('Manage members');
            $this->post("$board/members", ['action' => 'invite', 'email' => 'extra@example.test', 'role' => 'manager'])->assertForbidden();
            $this->post("$board/roles", ['name' => 'Extra', 'permissions' => ['receipts']])->assertForbidden();
        }
        $this->assertDatabaseMissing('team_members', ['email' => 'extra@example.test']);
    }
}
