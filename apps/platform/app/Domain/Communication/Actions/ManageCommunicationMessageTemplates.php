<?php

namespace App\Domain\Communication\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Communication\Models\CommunicationMessageTemplate;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class ManageCommunicationMessageTemplates
{
    public function __construct(private readonly TenantContext $context) {}

    /** @param array{template_key: string, channel: string, body: string} $input */
    public function create(User $actor, array $input): CommunicationMessageTemplate
    {
        Gate::forUser($actor)->authorize('communications.templates.manage');
        $body = trim($input['body']);

        return DB::transaction(function () use ($actor, $input, $body): CommunicationMessageTemplate {
            $existing = CommunicationMessageTemplate::query()
                ->where('institution_id', $this->context->institutionId())
                ->where('template_key', $input['template_key'])
                ->where('channel', $input['channel'])
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                throw ValidationException::withMessages([
                    'template_key' => 'Template key already exists for this channel.',
                ]);
            }

            $row = CommunicationMessageTemplate::query()->create([
                'institution_id' => $this->context->institutionId(),
                'template_key' => $input['template_key'],
                'channel' => $input['channel'],
                'body_encrypted' => $body,
                'content_checksum' => hash('sha256', $body),
                'status' => 'draft',
                'created_by' => $actor->getKey(),
                'version' => 1,
            ]);

            $this->audit($actor, $row, 'communications.template.created');

            return $row->refresh();
        }, attempts: 3);
    }

    /** @param array{body: string} $input */
    public function update(User $actor, CommunicationMessageTemplate $template, array $input): CommunicationMessageTemplate
    {
        Gate::forUser($actor)->authorize('communications.templates.manage');

        return DB::transaction(function () use ($actor, $template, $input): CommunicationMessageTemplate {
            $row = CommunicationMessageTemplate::query()
                ->where('institution_id', $this->context->institutionId())
                ->lockForUpdate()
                ->findOrFail($template->getKey());

            if ($row->status !== 'draft' || (string) $row->created_by !== (string) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'template' => 'Only the original author may edit their draft.',
                ]);
            }

            $body = trim($input['body']);
            $row->update([
                'body_encrypted' => $body,
                'content_checksum' => hash('sha256', $body),
                'version' => $row->version + 1,
            ]);

            $this->audit($actor, $row, 'communications.template.updated');

            return $row->refresh();
        }, attempts: 3);
    }

    public function publish(User $actor, CommunicationMessageTemplate $template): CommunicationMessageTemplate
    {
        Gate::forUser($actor)->authorize('communications.templates.publish');

        return DB::transaction(function () use ($actor, $template): CommunicationMessageTemplate {
            $row = CommunicationMessageTemplate::query()
                ->where('institution_id', $this->context->institutionId())
                ->lockForUpdate()
                ->findOrFail($template->getKey());

            if ($row->status !== 'draft' || (string) $row->created_by === (string) $actor->getKey()) {
                throw ValidationException::withMessages([
                    'template' => 'Publishing requires a draft and a different authorized checker.',
                ]);
            }

            $row->update([
                'status' => 'published',
                'published_by' => $actor->getKey(),
                'published_at' => now(),
            ]);

            $this->audit($actor, $row, 'communications.template.published');

            return $row->refresh();
        }, attempts: 3);
    }

    private function audit(User $actor, CommunicationMessageTemplate $row, string $event): void
    {
        AuditEvent::query()->create([
            'tenant_id' => $this->context->tenantId(),
            'actor_id' => $actor->getKey(),
            'action' => $event,
            'aggregate_type' => 'communication_message_template',
            'aggregate_id' => $row->getKey(),
            'after' => [
                'status' => $row->status,
                'channel' => $row->channel,
                'version' => $row->version,
                'content_checksum' => $row->content_checksum,
            ],
            'occurred_at' => now(),
        ]);
    }
}
