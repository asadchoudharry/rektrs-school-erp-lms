<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LearningDiscussionModerationEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ModerateLearningDiscussionPost
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, string $postId, array $input): LearningDiscussionModerationEvent
    {
        Gate::forUser($actor)->authorize('lms.discussions.moderate');
        $context = app(TenantContext::class);

        return DB::transaction(function () use ($actor, $context, $input, $postId): LearningDiscussionModerationEvent {
            $post = DB::table('learning_discussion_posts')
                ->where('tenant_id', $context->tenantId())
                ->where('id', $postId)
                ->lockForUpdate()
                ->first();
            if ($post === null) {
                throw ValidationException::withMessages(['post' => 'Discussion post does not exist.']);
            }
            if ($post->author_type === 'user' && (string) $post->author_id === (string) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'actor' => 'A discussion author cannot moderate their own post.',
                ]);
            }
            $existing = LearningDiscussionModerationEvent::query()
                ->where('event_key', $input['event_key'])
                ->first();
            if ($existing !== null) {
                if (
                    (string) $existing->learning_discussion_post_id !== $postId
                    || ! hash_equals((string) $existing->evidence_checksum, (string) $input['evidence_checksum'])
                ) {
                    throw ValidationException::withMessages([
                        'event_key' => 'Moderation identity was replayed with different post or evidence.',
                    ]);
                }

                return $existing;
            }
            $decision = (string) $input['decision'];
            if (! in_array($decision, ['visible', 'hidden', 'rejected'], true)) {
                throw ValidationException::withMessages(['decision' => 'Unsupported moderation decision.']);
            }
            DB::table('learning_discussion_posts')
                ->where('tenant_id', $context->tenantId())
                ->where('id', $postId)
                ->update([
                    'moderation_status' => $decision,
                    'moderated_by' => $actor->getKey(),
                    'moderated_at' => now(),
                    'updated_at' => now(),
                ]);
            $event = LearningDiscussionModerationEvent::query()->create([
                'learning_discussion_post_id' => $postId,
                'event_key' => $input['event_key'],
                'decision' => $decision,
                'reason_code' => $input['reason_code'],
                'evidence_checksum' => $input['evidence_checksum'],
                'moderated_by' => $actor->getKey(),
                'moderated_at' => now(),
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'lms.discussion.moderated',
                'aggregate_type' => 'learning_discussion_post',
                'aggregate_id' => $postId,
                'after' => ['moderation_status' => $decision],
                'metadata' => [
                    'reason_code' => $input['reason_code'],
                    'evidence_checksum' => $input['evidence_checksum'],
                ],
                'occurred_at' => now(),
            ]);

            return $event;
        }, attempts: 3);
    }
}
