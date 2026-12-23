<?php

namespace App\Console\Commands;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\DataLifecycle\Support\DataLifecycleEvidence;
use App\Domain\Operations\Models\HostelVisitor;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PurgeExpiredHostelVisitors extends Command
{
    protected $signature = 'hostel:purge-expired-visitors
        {tenant : Tenant UUID whose retention policy is being enforced}
        {--limit=500 : Maximum records to process}
        {--execute : Permanently delete eligible visitor records; otherwise preview only}';

    protected $description = 'Preview or purge expired hostel visitor PII under the approved tenant retention policy.';

    public function handle(TenantContext $context, PostgresTenantScope $databaseScope): int
    {
        $tenantId = (string) $this->argument('tenant');
        $limit = max(1, min(5000, (int) $this->option('limit')));
        if (! Str::isUuid($tenantId)) {
            $this->error('A valid tenant UUID is required.');

            return self::INVALID;
        }

        $context->initialize($tenantId);
        $databaseScope->activate($tenantId);

        try {
            return DB::transaction(function () use ($tenantId, $limit): int {
                // Serialize against legal-hold inserts and policy changes, including new rows.
                DB::statement('LOCK TABLE tenant_legal_holds, tenant_data_retention_policies IN SHARE MODE');

                $policy = DB::table('tenant_data_retention_policies')
                    ->where('tenant_id', $tenantId)
                    ->where('status', 'active')
                    ->whereNotNull('approved_by_hash')
                    ->whereNotNull('approval_evidence_checksum')
                    ->whereNotNull('approved_at')
                    ->where(fn ($query) => $query->whereNull('effective_at')->orWhere('effective_at', '<=', now()))
                    ->orderByDesc('version')
                    ->first();

                if (! $policy) {
                    $this->error('No effective approved tenant retention policy exists; purge failed closed.');

                    return self::FAILURE;
                }

                $rules = is_array($policy->retention_rules)
                    ? $policy->retention_rules
                    : json_decode((string) $policy->retention_rules, true, 512, JSON_THROW_ON_ERROR);
                $days = $rules['operations'] ?? null;
                if (! is_int($days) || $days < 1 || $days > 3650) {
                    $this->error('The approved retention policy has no valid operations retention rule; purge failed closed.');

                    return self::FAILURE;
                }

                $cutoff = now()->subDays($days);
                $eligible = HostelVisitor::query()
                    ->where('tenant_id', $tenantId)
                    ->whereIn('status', ['expected', 'checked_out', 'cancelled'])
                    ->where('retention_expires_at', '<=', now())
                    ->where('created_at', '<=', $cutoff)
                    ->whereNotExists(function ($query): void {
                        $query->selectRaw('1')
                            ->from('tenant_legal_holds')
                            ->whereColumn('tenant_legal_holds.tenant_id', 'hostel_visitors.tenant_id')
                            ->where('tenant_legal_holds.status', 'active')
                            ->where(fn ($hold) => $hold->whereNull('tenant_legal_holds.expires_at')
                                ->orWhere('tenant_legal_holds.expires_at', '>', now()))
                            ->where(function ($hold): void {
                                $hold->where(function ($scope): void {
                                    $scope->where('tenant_legal_holds.scope_type', 'record')
                                        ->whereColumn(
                                            'tenant_legal_holds.record_reference_hash',
                                            DB::raw("encode(sha256(convert_to(hostel_visitors.id::text, 'UTF8')), 'hex')"),
                                        );
                                })->orWhere(function ($scope): void {
                                    $scope->where('tenant_legal_holds.scope_type', 'operations')
                                        ->where('tenant_legal_holds.record_reference_hash', DataLifecycleEvidence::referenceHash('hostel_visitors'));
                                });
                            });
                    });

                $ids = (clone $eligible)->orderBy('created_at')->orderBy('id')->limit($limit)->lockForUpdate()->pluck('id');
                if ($ids->isEmpty()) {
                    $this->info('hostel-visitor-purge|eligible=0|deleted=0');

                    return self::SUCCESS;
                }

                if (! $this->option('execute')) {
                    $this->info('hostel-visitor-purge|eligible='.$ids->count().'|deleted=0|mode=preview');

                    return self::SUCCESS;
                }

                $deleted = (clone $eligible)->whereIn('hostel_visitors.id', $ids)->delete();

                AuditEvent::query()->create([
                    'tenant_id' => $tenantId,
                    'actor_id' => null,
                    'action' => 'operations.hostel.visitors.retention_purged',
                    'aggregate_type' => 'hostel_visitor_retention_batch',
                    'aggregate_id' => $tenantId,
                    'before' => ['eligible_count' => $ids->count()],
                    'after' => ['deleted_count' => $deleted, 'policy_version' => $policy->version ?? null],
                    'metadata' => ['cutoff' => $cutoff->toIso8601String()],
                    'occurred_at' => now(),
                ]);

                $this->info('hostel-visitor-purge|eligible='.$ids->count().'|deleted='.$deleted.'|mode=execute');

                return self::SUCCESS;
            });
        } finally {
            try {
                $databaseScope->clear();
            } finally {
                $context->clear();
            }
        }
    }
}
