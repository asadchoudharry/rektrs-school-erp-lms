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

            if ($locked->status === 'published') {
                if ((string) $locked->published_by === (string) $actor->getKey()) {
                    return $locked->refresh();
                }

                throw ValidationException::withMessages([
                    'course' => 'Published-course replay does not match the original publisher.',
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
                'metadata' => ['sections' => $sectionCount, 'learning_items' => $itemCount],
                'occurred_at' => now(),
            ]);

            return $locked->refresh();
        }, attempts: 3);
    }
}
