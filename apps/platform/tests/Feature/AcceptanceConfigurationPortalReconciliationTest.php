<?php

use App\Domain\Sis\Actions\LinkSisPortalIdentity;
use App\Domain\Sis\Models\Guardian;
use App\Domain\Sis\Models\Household;
use App\Domain\Sis\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

it('reconciles configuration rows and tenant-isolates guardian and student portal identities', function (): void {
    $a = runtimeTenantContext('a1-settings-portal-a');
    $now = now();
    $suffix = strtolower(substr(hash('sha256', 'a1-settings-portal-a'), 0, 8));
    DB::table('tenant_configuration_sets')->insert([
        'id'=>(string)Str::uuid7(), 'tenant_id'=>$a['tenant_id'],
        'set_key_hash'=>hash('sha256','settings-'.$suffix), 'domain_code'=>'attendance',
        'scope_type'=>'tenant', 'schema_version'=>'1.0.0', 'status'=>'active',
        'created_at'=>$now, 'updated_at'=>$now,
    ]);
    $household=Household::query()->create(['household_number'=>'A1-HH-'.$suffix,'display_name'=>'Synthetic household','status'=>'active']);
    $guardian=Guardian::query()->create(['household_id'=>$household->getKey(),'given_name'=>'Synthetic guardian','status'=>'active']);
    $student=Student::query()->create(['institution_id'=>$a['institution_id'],'household_id'=>$household->getKey(),
        'student_number'=>'A1-'.$suffix,'given_name'=>'Synthetic learner','admitted_on'=>'2026-08-01','status'=>'active']);
    DB::table('student_guardians')->insert(['id'=>(string)Str::uuid7(),'tenant_id'=>$a['tenant_id'],
        'student_id'=>$student->getKey(),'guardian_id'=>$guardian->getKey(),'relationship'=>'guardian','is_primary'=>true,
        'has_financial_responsibility'=>false,'can_pick_up'=>false,'created_at'=>$now,'updated_at'=>$now]);
    $guardianUser=User::query()->create(['name'=>'Synthetic guardian','email'=>$suffix.'@example.test','password'=>'not-used-in-test','email_verified_at'=>$now]);
    $studentUser=User::query()->create(['name'=>'Synthetic student','email'=>'student-'.$suffix.'@example.test','password'=>'not-used-in-test','email_verified_at'=>$now]);
    DB::table('tenant_memberships')->insert([
        ['id'=>(string)Str::uuid7(),'tenant_id'=>$a['tenant_id'],'user_id'=>$guardianUser->getKey(),'role_key'=>'guardian','permissions'=>json_encode(['sis.portal.self']),'status'=>'active','accepted_at'=>$now,'created_at'=>$now,'updated_at'=>$now],
        ['id'=>(string)Str::uuid7(),'tenant_id'=>$a['tenant_id'],'user_id'=>$studentUser->getKey(),'role_key'=>'student','permissions'=>json_encode(['sis.portal.self']),'status'=>'active','accepted_at'=>$now,'created_at'=>$now,'updated_at'=>$now],
    ]);
    app(LinkSisPortalIdentity::class)->handle($a['actor'],['user_id'=>$guardianUser->getKey(),'role_type'=>'guardian','guardian_id'=>$guardian->getKey()],'a1-guardian-'.$suffix);
    app(LinkSisPortalIdentity::class)->handle($a['actor'],['user_id'=>$studentUser->getKey(),'role_type'=>'student','student_id'=>$student->getKey()],'a1-student-'.$suffix);
    expect(DB::table('tenant_configuration_sets')->count())->toBe(1)
        ->and(DB::table('sis_portal_identities')->where('status','active')->count())->toBe(2);
    $b=runtimeTenantContext('a1-settings-portal-b');
    expect(DB::table('tenant_configuration_sets')->count())->toBe(0)
        ->and(DB::table('sis_portal_identities')->count())->toBe(0)
        ->and(DB::table('students')->count())->toBe(0);
    activateTestTenantContext($a);
    expect(DB::table('sis_portal_identities')->where('status','active')->count())->toBe(2);
});
