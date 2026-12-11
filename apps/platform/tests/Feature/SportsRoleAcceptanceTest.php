<?php

use App\Contracts\Tenancy\TenantContext;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

it('accepts administrator, sports manager and read-only coach through scoped Sanctum test identities', function (): void {
    $school = runtimeTenantContext('sports-role-journey');
    $createMember = function (string $name, string $role, array $permissions) use ($school): User {
        $user = User::query()->create([
            'name' => $name, 'email' => Str::uuid().'@example.com', 'password' => $school['actor']->getAuthPassword(),
            'status' => 'active', 'email_verified_at' => now(),
        ]);
        DB::table('tenant_memberships')->insert([
            'id' => (string) Str::uuid7(), 'tenant_id' => $school['tenant_id'], 'user_id' => $user->getKey(),
            'role_key' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'status' => 'active', 'accepted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    };
    $admin = $school['actor'];
    $admin->forceFill(['email' => 'sports-admin@example.com', 'status' => 'active'])->save();
    $manager = $createMember('Synthetic Sports Manager', 'sports_register_manager', [
        'sports.registers.read', 'sports.registers.create', 'sports.registers.update', 'sports.registers.delete',
    ]);
    $coach = $createMember('Synthetic Sports Coach', 'sports_coach', ['sports.registers.read']);
    app(PostgresTenantScope::class)->clear();
    app(TenantContext::class)->clear();
    Auth::forgetGuards();

    $authenticate = function (User $user) use ($school): array {
        Auth::forgetGuards();
        Sanctum::actingAs($user, ['tenant:'.$school['tenant_id'], 'tenant:access']);

        return $school['headers'];
    };

    $adminHeaders = $authenticate($admin);
    $sport = $this->postJson('/api/v1/sports/sports', ['name' => 'Admin athletics'], [
        ...$adminHeaders, 'Idempotency-Key' => 'sports-role-admin-create',
    ])->assertCreated()->json('data.id');
    Auth::forgetGuards();

    $managerHeaders = $authenticate($manager);
    $team = $this->postJson('/api/v1/sports/teams', ['name' => 'Manager squad', 'sport_id' => $sport], [
        ...$managerHeaders, 'Idempotency-Key' => 'sports-role-manager-team',
    ])->assertCreated()->json('data.id');
    $this->getJson('/api/v1/sports/teams/'.$team, $managerHeaders)->assertOk();
    $this->deleteJson('/api/v1/sports/teams/'.$team, [], [
        ...$managerHeaders, 'Idempotency-Key' => 'sports-role-manager-delete',
    ])->assertOk();
    Auth::forgetGuards();

    $coachHeaders = $authenticate($coach);
    $this->getJson('/api/v1/sports/sports/'.$sport, $coachHeaders)->assertOk();
    $this->getJson('/api/v1/sports/selection/students', $coachHeaders)->assertForbidden();
    $this->getJson('/api/v1/sports/selection/employees', $coachHeaders)->assertForbidden();
    $this->postJson('/api/v1/sports/sports', ['name' => 'Coach forbidden'], [
        ...$coachHeaders, 'Idempotency-Key' => 'sports-role-coach-create',
    ])->assertForbidden();
    $this->patchJson('/api/v1/sports/sports/'.$sport, ['name' => 'Coach edit', 'version' => 1], [
        ...$coachHeaders, 'Idempotency-Key' => 'sports-role-coach-edit',
    ])->assertForbidden();
    $this->deleteJson('/api/v1/sports/sports/'.$sport, ['version' => 1], [
        ...$coachHeaders, 'Idempotency-Key' => 'sports-role-coach-delete',
    ])->assertForbidden();
    Auth::forgetGuards();

    $other = runtimeTenantContext('sports-role-other-school');
    $this->getJson('/api/v1/sports/sports/'.$sport, $other['headers'])->assertNotFound();

    app(PostgresTenantScope::class)->activate($school['tenant_id']);
    expect(DB::table('audit_events')->where('action', 'sports.sports.created')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'sports.teams.created')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'sports.teams.deleted')->count())->toBe(1);
});

it('requires authentication and keeps sports access separate from SIS and HR permissions', function (): void {
    $school = runtimeTenantContext('sports-security-boundary');
    Auth::forgetGuards();
    $this->getJson('/api/v1/sports/sports', $school['headers'])->assertUnauthorized();
    $this->getJson('/api/v1/sports/selection/students', $school['headers'])->assertUnauthorized();
    activateTestTenantContext($school);
    DB::table('tenant_memberships')->where('user_id', $school['actor']->getKey())->update([
        'permissions' => json_encode(['sis.students.read', 'operations.people.read'], JSON_THROW_ON_ERROR),
    ]);
    Sanctum::actingAs($school['actor'], ['tenant:'.$school['tenant_id'], 'tenant:access']);
    $this->getJson('/api/v1/sports/sports', $school['headers'])->assertForbidden();
    $this->getJson('/api/v1/sports/selection/employees', $school['headers'])->assertForbidden();
});
