<?php

namespace App\Domain\Operations\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Operations\Models\ServiceDeskTicket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RegisterServiceDeskTicket
{
    /** @param array<string, mixed> $input
     * @return array{ticket:ServiceDeskTicket,replayed:bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('operations.service_desk.tickets.create');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);

        return DB::transaction(function () use ($actor, $context, $input, $institutionId): array {
            $existing = ServiceDeskTicket::query()->where('ticket_key', $input['ticket_key'])->lockForUpdate()->first();
            if ($existing) {
                return ['ticket' => $existing, 'replayed' => true];
            }
            $ticket = ServiceDeskTicket::query()->create([
                'institution_id' => $institutionId,
                'campus_id' => $context->campusId(),
                'ticket_key' => $input['ticket_key'],
                'requester_reference_hash' => $input['requester_reference_hash'],
                'category' => $input['category'],
                'priority' => $input['priority'],
                'summary_checksum' => $input['summary_checksum'],
                'status' => 'open',
                'assigned_to' => $input['assigned_to'] ?? null,
                'due_at' => $input['due_at'] ?? null,
                'retention_expires_at' => $input['retention_expires_at'],
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'operations.service_desk.ticket_created',
                'aggregate_type' => 'service_desk_ticket',
                'aggregate_id' => $ticket->getKey(),
                'after' => ['category' => $ticket->category, 'priority' => $ticket->priority, 'status' => 'open'],
                'metadata' => ['summary_checksum' => $ticket->summary_checksum],
                'occurred_at' => now(),
            ]);

            return ['ticket' => $ticket, 'replayed' => false];
        }, attempts: 3);
    }
}
