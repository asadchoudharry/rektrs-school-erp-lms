<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\Plan;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

function academicSisContext(): array
{
    return runtimeTenantContext('example');
}

/** @param array<string, mixed> $context */
function activateTestTenantContext(array $context): void
{
    $databaseScope = app(PostgresTenantScope::class);
    $tenantContext = app(TenantContext::class);
    $databaseScope->clear();
    $tenantContext->clear();
    $databaseScope->activate((string) $context['tenant_id']);
    $tenantContext->initialize(
        tenantId: (string) $context['tenant_id'],
        institutionId: isset($context['institution_id']) ? (string) $context['institution_id'] : null,
        campusId: isset($context['campus_id']) ? (string) $context['campus_id'] : null,
    );
}

function runtimeTenantContext(string $label): array
{
    $databaseScope = app(PostgresTenantScope::class);
    $tenantContext = app(TenantContext::class);
    $databaseScope->clear();
    $tenantContext->clear();

    $suffix = strtolower(substr(hash('sha256', $label), 0, 10));
    $actor = User::query()->create([
        'name' => ucfirst($label).' Institution Admin',
        'email' => "{$suffix}@example.test",
        'password' => 'not-used-in-test',
        'platform_role' => null,
        'email_verified_at' => now(),
    ]);

    $plan = Plan::query()->create([
        'code' => "growth-{$suffix}",
        'name' => ucfirst($label).' Growth',
        'billing_intervals' => [],
        'features' => ['sis.students', 'academics.sessions'],
        'limits' => [],
        'is_active' => true,
    ]);

    $tenantId = (string) Str::uuid7();
    $institutionId = (string) Str::uuid7();
    $campusId = (string) Str::uuid7();
    $programId = (string) Str::uuid7();
    $classId = (string) Str::uuid7();
    $sectionId = (string) Str::uuid7();

    DB::table('tenants')->insert([
        'id' => $tenantId,
        'plan_id' => $plan->getKey(),
        'slug' => "{$suffix}-school",
        'legal_name' => ucfirst($label).' School',
        'status' => 'active',
        'data_region' => 'pk-south',
        'currency' => 'PKR',
        'locale' => 'en-PK',
        'timezone' => 'Asia/Karachi',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $databaseScope->activate($tenantId);
    $tenantContext->initialize(
        tenantId: $tenantId,
        institutionId: $institutionId,
        campusId: $campusId,
    );

    DB::table('institutions')->insert([
        'id' => $institutionId,
        'tenant_id' => $tenantId,
        'name' => ucfirst($label).' School',
        'status' => 'active',
        'timezone' => 'Asia/Karachi',
        'locale' => 'en-PK',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $tenantId,
        'user_id' => $actor->getKey(),
        'role_key' => 'institution_admin',
        'permissions' => json_encode(['*'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('campuses')->insert([
        'id' => $campusId,
        'tenant_id' => $tenantId,
        'institution_id' => $institutionId,
        'name' => ucfirst($label).' Campus',
        'code' => strtoupper(substr($suffix, 0, 8)),
        'status' => 'active',
        'timezone' => 'Asia/Karachi',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('academic_programs')->insert([
        'id' => $programId,
        'tenant_id' => $tenantId,
        'institution_id' => $institutionId,
        'code' => strtoupper(substr($suffix, 0, 8)),
        'name' => ucfirst($label).' Program',
        'kind' => 'school',
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('academic_classes')->insert([
        'id' => $classId,
        'tenant_id' => $tenantId,
        'academic_program_id' => $programId,
        'code' => strtoupper(substr($suffix, 0, 8)),
        'name' => ucfirst($label).' Grade',
        'sequence' => 6,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('academic_sections')->insert([
        'id' => $sectionId,
        'tenant_id' => $tenantId,
        'campus_id' => $campusId,
        'academic_class_id' => $classId,
        'code' => strtoupper(substr($suffix, 0, 8)),
        'name' => ucfirst($label).' Section',
        'capacity' => 35,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    Sanctum::actingAs($actor, ["tenant:{$tenantId}", 'tenant:access']);

    return [
        'headers' => [
            'X-Tenant-ID' => $tenantId,
            'X-Institution-ID' => $institutionId,
            'X-Campus-ID' => $campusId,
        ],
        'tenant_id' => $tenantId,
        'institution_id' => $institutionId,
        'campus_id' => $campusId,
        'section_id' => $sectionId,
        'actor' => $actor,
    ];
}
