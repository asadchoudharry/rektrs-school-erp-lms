<?php

use App\Contracts\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/** @param array<string, mixed> $runtime */
function lmsWorkspaceAcademicSession(array $runtime): string
{
    $academicSessionId = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $academicSessionId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'code' => '2026-27',
        'name' => 'Academic Year 2026-27',
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    app(TenantContext::class)->initialize(
        tenantId: $runtime['tenant_id'],
        institutionId: $runtime['institution_id'],
        campusId: $runtime['campus_id'],
        academicSessionId: $academicSessionId,
    );

    return $academicSessionId;
}

it('returns only non-secret learning workspace options under the active school context', function (): void {
    $runtime = runtimeTenantContext('lms-workspace-context');
    $academicSessionId = lmsWorkspaceAcademicSession($runtime);
    $headers = [
        ...$runtime['headers'],
        'X-Academic-Session-ID' => $academicSessionId,
    ];
    $actorId = (string) $runtime['actor']->getKey();

    $providerId = (string) Str::uuid7();
    DB::table('live_provider_profiles')->insert([
        'id' => $providerId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'provider' => 'zoom',
        'status' => 'enabled',
        'secret_reference' => 'vault://learning/zoom/client-secret',
        'capabilities' => json_encode(['meetings', 'attendance'], JSON_THROW_ON_ERROR),
        'configuration_version' => 4,
        'verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('live_provider_profiles')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'provider' => 'google_meet',
        'status' => 'disabled',
        'secret_reference' => 'vault://learning/google/disabled-secret',
        'capabilities' => '[]',
        'configuration_version' => 1,
        'verified_at' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $templateId = (string) Str::uuid7();
    DB::table('learning_certificate_templates')->insert([
        'id' => $templateId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'template_key' => 'course-completion',
        'title' => 'Course Completion',
        'version' => 2,
        'layout_checksum' => hash('sha256', 'certificate-layout'),
        'completion_policy' => '{}',
        'status' => 'published',
        'created_by' => $actorId,
        'published_by' => $actorId,
        'published_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $toolId = (string) Str::uuid7();
    DB::table('lms_lti_tool_registrations')->insert([
        'id' => $toolId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'tool_key' => 'science-sim',
        'issuer' => 'https://issuer.example.test',
        'client_id' => 'browser-must-not-see-client-id',
        'deployment_id_hash' => hash('sha256', 'deployment'),
        'oidc_auth_url' => 'https://issuer.example.test/oidc',
        'jwks_url' => 'https://issuer.example.test/jwks',
        'token_url' => 'https://issuer.example.test/token',
        'secret_reference' => 'vault://learning/lti/private-key',
        'scopes' => json_encode(['openid', 'ags'], JSON_THROW_ON_ERROR),
        'status' => 'enabled',
        'verified_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $courseId = (string) Str::uuid7();
    DB::table('lms_courses')->insert([
        'id' => $courseId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'academic_session_id' => $academicSessionId,
        'subject_offering_id' => null,
        'code' => 'SCI-09',
        'title' => 'Science Grade 9',
        'summary' => null,
        'version' => 1,
        'status' => 'published',
        'content_checksum' => hash('sha256', 'science-course'),
        'completion_policy' => '{}',
        'standards' => '[]',
        'created_by' => $actorId,
        'published_by' => $actorId,
        'published_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $artifactId = (string) Str::uuid7();
    DB::table('learning_artifacts')->insert([
        'id' => $artifactId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'artifact_key' => 'scorm-artifact-2026-0001',
        'purpose' => 'scorm_package',
        'storage_disk' => 'tenant-private',
        'storage_path' => 'tenants/secret/scorm/package.zip',
        'content_checksum' => hash('sha256', 'scorm-content'),
        'mime_type' => 'application/zip',
        'size_bytes' => 2048,
        'retention_class' => 'course_content',
        'status' => 'quarantined',
        'created_by' => $actorId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $packageId = (string) Str::uuid7();
    DB::table('lms_interoperability_packages')->insert([
        'id' => $packageId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'lms_course_id' => $courseId,
        'learning_artifact_id' => $artifactId,
        'package_key' => 'scorm-package-2026-0001',
        'standard' => 'scorm',
        'standard_version' => '2004_4th',
        'manifest_checksum' => hash('sha256', 'manifest'),
        'launch_metadata' => '{}',
        'validation_evidence' => json_encode(['malware_scan_status' => 'clean'], JSON_THROW_ON_ERROR),
        'status' => 'review_ready',
        'requested_by' => $actorId,
        'approved_by' => null,
        'approved_at' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $discussionId = (string) Str::uuid7();
    DB::table('learning_discussions')->insert([
        'id' => $discussionId,
        'tenant_id' => $runtime['tenant_id'],
        'lms_course_id' => $courseId,
        'title' => 'Chapter discussion',
        'status' => 'open',
        'moderation_policy' => '{}',
        'created_by' => $actorId,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $postId = (string) Str::uuid7();
    DB::table('learning_discussion_posts')->insert([
        'id' => $postId,
        'tenant_id' => $runtime['tenant_id'],
        'learning_discussion_id' => $discussionId,
        'author_type' => 'student',
        'author_id' => (string) Str::uuid7(),
        'body' => 'Please review this course discussion post.',
        'body_checksum' => hash('sha256', 'Please review this course discussion post.'),
        'moderation_status' => 'visible',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $response = $this->withHeaders($headers)->getJson('/api/v1/lms/workspace-context');
    $response->assertOk()
        ->assertJsonPath('data.type', 'lms_workspace_contexts')
        ->assertJsonPath('data.attributes.academic_session.code', '2026-27')
        ->assertJsonPath('data.attributes.provider_profiles.0.id', $providerId)
        ->assertJsonPath('data.attributes.provider_profiles.0.provider', 'zoom')
        ->assertJsonPath('data.attributes.certificate_templates.0.id', $templateId)
        ->assertJsonPath('data.attributes.lti_tools.0.id', $toolId)
        ->assertJsonPath('data.attributes.interoperability_review.0.id', $packageId)
        ->assertJsonPath('data.attributes.moderation_queue.0.id', $postId);

    foreach ($response->json('data.attributes.capabilities') as $allowed) {
        expect($allowed)->toBeBool();
    }

    $encoded = json_encode($response->json(), JSON_THROW_ON_ERROR);
    expect($encoded)
        ->not->toContain('vault://')
        ->not->toContain('secret_reference')
        ->not->toContain('browser-must-not-see-client-id')
        ->not->toContain('issuer.example.test')
        ->not->toContain('oidc_auth_url')
        ->not->toContain('jwks_url')
        ->not->toContain('token_url')
        ->not->toContain('tenants/secret/scorm/package.zip')
        ->not->toContain(hash('sha256', 'manifest'))
        ->not->toContain('author_id')
        ->not->toContain('disabled-secret');
});
