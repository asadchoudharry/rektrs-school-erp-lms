<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LmsCourse;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class PublishLmsCourse
{
    public function handle(User $actor, LmsCourse $course): LmsCourse
    {
        Gate::forUser($actor)->authorize('lms.courses.publish');
        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();

        return DB::transaction(function () use ($actor, $course, $tenantId): LmsCourse {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["lms-course-publication:{$tenantId}:{$course->getKey()}"],
            );

            $locked = LmsCourse::query()->lockForUpdate()->findOrFail($course->getKey());
            $graph = $this->courseGraphEvidence($tenantId, (string) $locked->getKey());
            $sectionCount = count($graph);
            $itemCount = array_sum(array_map(
                static fn (array $section): int => count($section['items']),
                $graph,
            ));
            $publicationFingerprint = $this->publicationFingerprint(
                tenantId: $tenantId,
                course: $locked,
                publisherId: (string) $actor->getKey(),
                graph: $graph,
            );

            if ($locked->status === 'published') {
                $receipt = AuditEvent::query()
                    ->where('tenant_id', $tenantId)
                    ->where('action', 'lms.course.published')
                    ->where('aggregate_type', 'lms_course')
                    ->where('aggregate_id', $locked->getKey())
                    ->where('actor_id', $actor->getKey())
                    ->orderByDesc('occurred_at')
                    ->first();
                $metadata = $receipt?->getAttribute('metadata');
                $recordedFingerprint = is_array($metadata)
                    ? ($metadata['publication_fingerprint'] ?? null)
                    : null;

                if (
                    is_string($recordedFingerprint)
                    && hash_equals($recordedFingerprint, $publicationFingerprint)
                    && (string) $locked->published_by === (string) $actor->getKey()
                ) {
                    return $locked->refresh();
                }

                throw ValidationException::withMessages([
                    'course' => 'Course publication replay does not match the original content evidence or publisher.',
                ]);
            }

            if ($locked->status !== 'draft') {
                throw ValidationException::withMessages(['course' => 'Only a draft course can be published.']);
            }
            if ((string) $locked->created_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'actor' => 'Maker-checker control requires a different course publisher.',
                ]);
            }
            if ($sectionCount === 0 || $itemCount === 0 || $locked->content_checksum === null) {
                throw ValidationException::withMessages([
                    'course' => 'A publishable course requires sections, learning items and a content checksum.',
                ]);
            }

            $locked->update([
                'status' => 'published',
                'published_by' => $actor->getKey(),
                'published_at' => now(),
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $tenantId,
                'actor_id' => $actor->getKey(),
                'action' => 'lms.course.published',
                'aggregate_type' => 'lms_course',
                'aggregate_id' => $locked->getKey(),
                'after' => [
                    'status' => 'published',
                    'version' => $locked->version,
                    'content_checksum' => $locked->content_checksum,
                ],
                'metadata' => [
                    'sections' => $sectionCount,
                    'learning_items' => $itemCount,
                    'publication_fingerprint' => $publicationFingerprint,
                ],
                'occurred_at' => now(),
            ]);

            return $locked->refresh();
        }, attempts: 3);
    }

    /** @return list<array<string, mixed>> */
    private function courseGraphEvidence(string $tenantId, string $courseId): array
    {
        $sections = DB::table('lms_course_sections')
            ->where('tenant_id', $tenantId)
            ->where('lms_course_id', $courseId)
            ->orderBy('position')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $evidence = [];
        foreach ($sections as $section) {
            $items = DB::table('lms_learning_items')
                ->where('tenant_id', $tenantId)
                ->where('lms_course_section_id', $section->id)
                ->orderBy('position')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->map(fn (object $item): array => [
                    'id' => (string) $item->id,
                    'kind' => (string) $item->kind,
                    'title' => (string) $item->title,
                    'position' => (int) $item->position,
                    'content_reference' => $item->content_reference === null ? null : (string) $item->content_reference,
                    'content_checksum' => $item->content_checksum === null ? null : (string) $item->content_checksum,
                    'retention_class' => (string) $item->retention_class,
                    'required' => (bool) $item->required,
                    'release_at' => $item->release_at === null ? null : (string) $item->release_at,
                    'metadata' => $this->jsonValue($item->metadata),
                ])
                ->all();

            $evidence[] = [
                'id' => (string) $section->id,
                'title' => (string) $section->title,
                'position' => (int) $section->position,
                'release_at' => $section->release_at === null ? null : (string) $section->release_at,
                'items' => $items,
            ];
        }

        return $evidence;
    }

    /** @param list<array<string, mixed>> $graph */
    private function publicationFingerprint(
        string $tenantId,
        LmsCourse $course,
        string $publisherId,
        array $graph,
    ): string {
        return hash('sha256', json_encode($this->canonicalize([
            'tenant_id' => $tenantId,
            'course_id' => (string) $course->getKey(),
            'institution_id' => (string) $course->institution_id,
            'campus_id' => $course->campus_id === null ? null : (string) $course->campus_id,
            'academic_session_id' => (string) $course->academic_session_id,
            'subject_offering_id' => $course->subject_offering_id === null ? null : (string) $course->subject_offering_id,
            'code' => (string) $course->code,
            'title' => (string) $course->title,
            'summary' => $course->summary === null ? null : (string) $course->summary,
            'version' => (int) $course->version,
            'content_checksum' => (string) $course->content_checksum,
            'completion_policy' => $course->completion_policy,
            'standards' => $course->standards,
            'publisher_id' => $publisherId,
            'graph' => $graph,
        ]), JSON_THROW_ON_ERROR));
    }

    private function jsonValue(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        try {
            return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $value;
        }
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
