<?php

namespace App\Http\Controllers\Api\V1\Learning;

use App\Contracts\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class LmsWorkspaceContextController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId();
        $campusId = $context->campusId();
        $academicSessionId = $context->academicSessionId();

        if (! is_string($institutionId) || ! is_string($campusId) || ! is_string($academicSessionId)) {
            abort(422, 'Institution, campus and academic session context are required.');
        }

        $academicSession = DB::table('academic_sessions')
            ->where('id', $academicSessionId)
            ->where('institution_id', $institutionId)
            ->where('campus_id', $campusId)
            ->select(['id', 'code', 'name', 'starts_on', 'ends_on', 'status', 'is_current'])
            ->first();
        if ($academicSession === null) {
            abort(404, 'The selected academic session is not available.');
        }

        $capabilities = $this->capabilities($request);

        return response()->json(['data' => [
            'type' => 'lms_workspace_contexts',
            'id' => $academicSessionId,
            'attributes' => [
                'academic_session' => (array) $academicSession,
                'provider_profiles' => $capabilities['schedule_live_class']
                    ? $this->providerProfiles($institutionId, $campusId)
                    : [],
                'certificate_templates' => $capabilities['issue_certificate']
                    ? $this->certificateTemplates($institutionId)
                    : [],
                'lti_tools' => $capabilities['launch_lti']
                    ? $this->ltiTools($institutionId)
                    : [],
                'interoperability_review' => $capabilities['approve_package']
                    ? $this->interoperabilityReview($institutionId, $academicSessionId)
                    : [],
                'moderation_queue' => $capabilities['moderate_discussion']
                    ? $this->moderationQueue($institutionId, $academicSessionId)
                    : [],
                'capabilities' => $capabilities,
            ],
        ]]);
    }

    /** @return list<array<string, mixed>> */
    private function providerProfiles(string $institutionId, string $campusId): array
    {
        return DB::table('live_provider_profiles as profiles')
            ->where('profiles.institution_id', $institutionId)
            ->where('profiles.status', 'enabled')
            ->where(function (Builder $query) use ($campusId): void {
                $query->where('profiles.campus_id', $campusId)->orWhereNull('profiles.campus_id');
            })
            ->select([
                'profiles.id', 'profiles.provider', 'profiles.status', 'profiles.capabilities',
                'profiles.configuration_version', 'profiles.verified_at',
            ])
            ->orderBy('profiles.provider')
            ->get()
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'provider' => (string) $row->provider,
                'status' => (string) $row->status,
                'capabilities' => $this->jsonArray($row->capabilities),
                'configuration_version' => (int) $row->configuration_version,
                'verified_at' => $row->verified_at,
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function certificateTemplates(string $institutionId): array
    {
        return DB::table('learning_certificate_templates')
            ->where('institution_id', $institutionId)
            ->where('status', 'published')
            ->select(['id', 'template_key', 'title', 'version', 'status', 'published_at'])
            ->orderBy('title')
            ->orderByDesc('version')
            ->get()
            ->map(fn (object $row): array => (array) $row)
            ->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function ltiTools(string $institutionId): array
    {
        return DB::table('lms_lti_tool_registrations as tools')
            ->where('tools.institution_id', $institutionId)
            ->where('tools.status', 'enabled')
            ->whereNotNull('tools.verified_at')
            ->select(['tools.id', 'tools.tool_key', 'tools.status', 'tools.scopes', 'tools.verified_at'])
            ->orderBy('tools.tool_key')
            ->get()
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'tool_key' => (string) $row->tool_key,
                'status' => (string) $row->status,
                'scopes' => $this->jsonArray($row->scopes),
                'verified_at' => $row->verified_at,
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function interoperabilityReview(string $institutionId, string $academicSessionId): array
    {
        return DB::table('lms_interoperability_packages as packages')
            ->join('lms_courses as courses', 'courses.id', '=', 'packages.lms_course_id')
            ->where('packages.institution_id', $institutionId)
            ->where('packages.status', 'review_ready')
            ->where('courses.academic_session_id', $academicSessionId)
            ->select([
                'packages.id', 'packages.lms_course_id', 'packages.package_key', 'packages.standard',
                'packages.standard_version', 'packages.status', 'packages.created_at',
                'courses.code as course_code', 'courses.title as course_title',
            ])
            ->orderBy('packages.created_at')
            ->limit(100)
            ->get()
            ->map(fn (object $row): array => (array) $row)
            ->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function moderationQueue(string $institutionId, string $academicSessionId): array
    {
        return DB::table('learning_discussion_posts as posts')
            ->join('learning_discussions as discussions', 'discussions.id', '=', 'posts.learning_discussion_id')
            ->join('lms_courses as courses', 'courses.id', '=', 'discussions.lms_course_id')
            ->where('courses.institution_id', $institutionId)
            ->where('courses.academic_session_id', $academicSessionId)
            ->whereNotIn('posts.moderation_status', ['hidden', 'rejected'])
            ->select([
                'posts.id', 'posts.author_type', 'posts.body', 'posts.moderation_status', 'posts.created_at',
                'discussions.title as discussion_title', 'courses.code as course_code', 'courses.title as course_title',
            ])
            ->orderByDesc('posts.created_at')
            ->limit(100)
            ->get()
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'discussion_title' => (string) $row->discussion_title,
                'course_code' => (string) $row->course_code,
                'course_title' => (string) $row->course_title,
                'author_type' => (string) $row->author_type,
                'body_excerpt' => mb_substr((string) $row->body, 0, 240),
                'moderation_status' => (string) $row->moderation_status,
                'created_at' => $row->created_at,
            ])->values()->all();
    }

    /** @return array<string, bool> */
    private function capabilities(Request $request): array
    {
        return collect([
            'schedule_live_class' => 'live_classes.sessions.manage',
            'import_package' => 'lms.interoperability.import',
            'approve_package' => 'lms.interoperability.approve',
            'ingest_xapi' => 'lms.xapi.ingest',
            'launch_lti' => 'lms.lti.launch',
            'moderate_discussion' => 'lms.discussions.moderate',
            'issue_certificate' => 'lms.certificates.issue',
            'queue_realtime' => 'lms.realtime.publish',
        ])->mapWithKeys(
            fn (string $ability, string $key): array => [$key => Gate::forUser($request->user())->allows($ability)],
        )->all();
    }

    /** @return array<mixed> */
    private function jsonArray(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value)) {
            return json_decode($value, true) ?: [];
        }

        return [];
    }
}
