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

        return DB::transaction(function () use ($actor, $context, $course): LmsCourse {
            $locked = LmsCourse::query()->lockForUpdate()->findOrFail($course->getKey());
            $sectionCount = DB::table('lms_course_sections')
                ->where('tenant_id', $context->tenantId())
                ->where('lms_course_id', $locked->getKey())
                ->count();
            $itemCount = DB::table('lms_learning_items')
                ->where('tenant_id', $context->tenantId())
                ->whereIn('lms_course_section_id', function ($query) use ($context, $locked): void {
                    $query->select('id')
                        ->from('lms_course_sections')
                        ->where('tenant_id', $context->tenantId())
                        ->where('lms_course_id', $locked->getKey());
                })
                ->count();
            $publicationFingerprint = $this->publicationFingerprint(
                tenantId: $context->tenantId(),
                course: $locked,
                publisherId: (string) $actor->getKey(),
                sectionCount: $sectionCount,
                itemCount: $itemCount,
            );

            if ($locked->status === 'published') {
                $receipt = AuditEvent::query()
                    ->where('tenant_id', $context->tenantId())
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

                if (is_string($recordedFingerprint)
                    && hash_equals($recordedFingerprint, $publicationFingerprint)
                    && (string) $locked->published_by === (string) $actor->getKey()) {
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
                'tenant_id' => $context->tenantId(),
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

    private function publicationFingerprint(
        string $tenantId,
        LmsCourse $course,
        string $publisherId,
        int $sectionCount,
        int $itemCount,
    ): string {
        return hash('sha256', json_encode([
            'tenant_id' => $tenantId,
            'course_id' => (string) $course->getKey(),
            'version' => (int) $course->version,
            'content_checksum' => $course->content_checksum,
            'publisher_id' => $publisherId,
            'sections' => $sectionCount,
            'learning_items' => $itemCount,
        ], JSON_THROW_ON_ERROR));
    }
}
