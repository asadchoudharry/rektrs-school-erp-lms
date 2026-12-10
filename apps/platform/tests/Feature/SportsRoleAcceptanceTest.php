<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('accepts administrator, sports manager and read-only coach through real tenant tokens', function (): void {
    $school = runtimeTenantContext('sports-role-journey');
    $password = 'TEST-ONLY-SPORTS-'.Str::random(28);
    $createMember = function (string $name, string $role, array $permissions) use ($school, $password): User {
        $user = User::query()->create([
            'name' => $name, 'email' => Str::uuid().'@example.test', 'password' => $password,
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
    $admin->forceFill(['email' => 'sports-admin@example.test', 'password' => $password, 'status' => 'active'])->save();
    $manager = $createMember('Synthetic Sports Manager', 'sports_register_manager', [
        'sports.registers.read', 'sports.registers.create', 'sports.registers.update', 'sports.registers.delete',
    ]);
    $coach = $createMember('Synthetic Sports Coach', 'sports_coach', ['sports.registers.read']);
    app(\App\Support\Tenancy\PostgresTenantScope::class)->clear();
    app(\App\Contracts\Tenancy\TenantContext::class)->clear();
    Auth::forgetGuards();

    $login = function (User $user) use ($password, $school): array {
        $token = test()->postJson('/api/v1/auth/tokens', [
            'email' => $user->email, 'password' => $password,
            'tenant_id' => $school['tenant_id'], 'device_name' => 'sports-role-acceptance',
        ])->assertCreated()->json('data.attributes.token');
        Auth::forgetGuards();
        return [...$school['headers'], 'Authorization' => 'Bearer '.$token];
    };

    $adminHeaders = $login($admin);
    $sport = $this->postJson('/api/v1/sports/sports', ['name' => 'Admin athletics'], [
        ...$adminHeaders, 'Idempotency-Key' => 'sports-role-admin-create',
    ])->assertCreated()->json('data.id');
    Auth::forgetGuards();

    $managerHeaders = $login($manager);
    $team = $this->postJson('/api/v1/sports/teams', ['name' => 'Manager squad', 'sport_id' => $sport], [
        ...$managerHeaders, 'Idempotency-Key' => 'sports-role-manager-team',
    ])->assertCreated()->json('data.id');
    Auth::forgetGuards();
    $this->getJson('/api/v1/sports/teams/'.$team, $managerHeaders)->assertOk();
    Auth::forgetGuards();
    $this->deleteJson('/api/v1/sports/teams/'.$team, [], [
        ...$managerHeaders, 'Idempotency-Key' => 'sports-role-manager-delete',
    ])->assertOk();
    Auth::forgetGuards();

    $coachHeaders = $login($coach);
    $this->getJson('/api/v1/sports/sports/'.$sport, $coachHeaders)->assertOk();
    Auth::forgetGuards();
    $this->getJson('/api/v1/sports/selection/students', $coachHeaders)->assertForbidden();
    Auth::forgetGuards();
    $this->getJson('/api/v1/sports/selection/employees', $coachHeaders)->assertForbidden();
    Auth::forgetGuards();
    $this->postJson('/api/v1/sports/sports', ['name' => 'Coach forbidden'], [
        ...$coachHeaders, 'Idempotency-Key' => 'sports-role-coach-create',
    ])->assertForbidden();
    Auth::forgetGuards();
    $this->patchJson('/api/v1/sports/sports/'.$sport, ['name' => 'Coach edit', 'version' => 1], [
        ...$coachHeaders, 'Idempotency-Key' => 'sports-role-coach-edit',
    ])->assertForbidden();
    Auth::forgetGuards();
    $this->deleteJson('/api/v1/sports/sports/'.$sport, ['version' => 1], [
        ...$coachHeaders, 'Idempotency-Key' => 'sports-role-coach-delete',
    ])->assertForbidden();
    Auth::forgetGuards();

    $other = runtimeTenantContext('sports-role-other-school');
    $otherPassword = 'TEST-ONLY-OTHER-'.Str::random(28);
    $other['actor']->forceFill(['email' => 'other-sports-admin@example.test', 'password' => $otherPassword, 'status' => 'active'])->save();
    app(\App\Support\Tenancy\PostgresTenantScope::class)->clear();
    app(\App\Contracts\Tenancy\TenantContext::class)->clear();
    Auth::forgetGuards();
    $foreignToken = $this->postJson('/api/v1/auth/tokens', [
        'email' => $other['actor']->email, 'password' => $otherPassword,
        'tenant_id' => $other['tenant_id'], 'device_name' => 'sports-foreign-role',
    ])->assertCreated()->json('data.attributes.token');
    Auth::forgetGuards();
    $this->getJson('/api/v1/sports/sports/'.$sport, [
        ...$other['headers'], 'Authorization' => 'Bearer '.$foreignToken,
    ])->assertNotFound();
    Auth::forgetGuards();

    app(\App\Support\Tenancy\PostgresTenantScope::class)->activate($school['tenant_id']);
    expect(DB::table('audit_events')->where('action', 'sports.sports.created')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'sports.teams.created')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'sports.teams.deleted')->count())->toBe(1);
});

it('requires authentication and keeps sports access separate from SIS and HR permissions', function (): void {
    $school = runtimeTenantContext('sports-security-boundary');
    $this->getJson('/api/v1/sports/sports', $school['headers'])->assertUnauthorized();
    $this->getJson('/api/v1/sports/selection/students', $school['headers'])->assertUnauthorized();
    DB::table('tenant_memberships')->where('user_id', $school['actor']->getKey())->update([
        'permissions' => json_encode(['sis.students.read', 'operations.people.read'], JSON_THROW_ON_ERROR),
    ]);
    $this->getJson('/api/v1/sports/sports', $school['headers'])->assertForbidden();
    $this->getJson('/api/v1/sports/selection/employees', $school['headers'])->assertForbidden();
});
