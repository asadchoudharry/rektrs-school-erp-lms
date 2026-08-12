<?php

namespace App\Domain\Learning\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Learning\Models\LmsXapiStatement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class IngestLmsXapiStatement
{
    /** @param array<string, mixed> $input
     *  @return array{statement: LmsXapiStatement, replayed: bool}
     */
    public function handle(User $actor, array $input): array
    {
        Gate::forUser($actor)->authorize('lms.xapi.ingest');
        $context = app(TenantContext::class);
        $institutionId = $context->institutionId()
            ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $score = $input['score_basis_points'] ?? null;
        if ($score !== null && ((int) $score < 0 || (int) $score > 10000)) {
            throw ValidationException::withMessages([
                'score_basis_points' => 'xAPI scores must be integer basis points from 0 through 10000.',
            ]);
        }

        return DB::transaction(function () use ($actor, $context, $input, $institutionId, $score): array {
            $existing = LmsXapiStatement::query()
                ->where('statement_key', $input['statement_key'])
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->statement_checksum, (string) $input['statement_checksum'])) {
                    throw ValidationException::withMessages([
                        'statement_key' => 'xAPI statement identity was replayed with different evidence.',
                    ]);
                }

                return ['statement' => $existing, 'replayed' => true];
            }

            $statement = LmsXapiStatement::query()->create([
                'institution_id' => $institutionId,
                'lms_course_id' => $input['lms_course_id'] ?? null,
                'student_id' => $input['student_id'] ?? null,
                'statement_key' => $input['statement_key'],
                'actor_reference_hash' => $input['actor_reference_hash'],
                'verb_iri' => $input['verb_iri'],
                'object_iri_hash' => $input['object_iri_hash'],
                'statement_checksum' => $input['statement_checksum'],
                'score_basis_points' => $score,
                'completion' => $input['completion'] ?? null,
                'success' => $input['success'] ?? null,
                'occurred_at' => $input['occurred_at'],
                'received_at' => now(),
                'extensions' => $input['extensions'] ?? [],
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $context->tenantId(),
                'actor_id' => $actor->getKey(),
                'action' => 'lms.xapi.statement_ingested',
                'aggregate_type' => 'lms_xapi_statement',
                'aggregate_id' => $statement->getKey(),
                'after' => [
                    'verb_iri' => $statement->verb_iri,
                    'completion' => $statement->completion,
                    'success' => $statement->success,
                ],
                'metadata' => [
                    'statement_checksum' => $statement->statement_checksum,
                    'actor_boundary' => 'pseudonymous_hash',
                ],
                'occurred_at' => now(),
            ]);

            return ['statement' => $statement, 'replayed' => false];
        }, attempts: 3);
    }
}
