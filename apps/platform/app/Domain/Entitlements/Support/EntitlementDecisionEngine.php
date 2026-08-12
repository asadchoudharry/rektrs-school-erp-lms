<?php

namespace App\Domain\Entitlements\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class EntitlementDecisionEngine
{
    /** @return array{allowed:bool,reason_code:string,entitlement_version:int,decision_checksum:string} */
    public function decide(
        string $tenantId,
        string $featureKey,
        string $subjectReferenceHash,
        ?string $meterKey = null,
    ): array {
        abort_unless(Str::isUuid($tenantId), 400);
        abort_unless((bool) preg_match('/^[a-f0-9]{64}$/', $subjectReferenceHash), 400);

        $entitlement = DB::table('feature_entitlements')
            ->where('tenant_id', $tenantId)
            ->where('feature_key', $featureKey)
            ->first();
        $allowed = (bool) ($entitlement?->enabled ?? false);
        $reason = $allowed ? 'entitled' : 'not_entitled';
        $version = (int) ($entitlement?->version ?? 0);

        if ($allowed && $entitlement->override_expires_at && now()->greaterThanOrEqualTo($entitlement->override_expires_at)) {
            $allowed = false;
            $reason = 'override_expired';
        }

        $control = DB::table('tenant_feature_control_requests')
            ->where('tenant_id', $tenantId)
            ->where('feature_key', $featureKey)
            ->where('status', 'active')
            ->where('effective_at', '<=', now())
            ->where('expires_at', '>', now())
            ->orderByDesc('approved_at')
            ->first();

        if ($allowed && $control?->control_type === 'kill_switch' && $control->desired_state === 'disabled') {
            $allowed = false;
            $reason = 'kill_switch_active';
        } elseif ($allowed && $control?->control_type === 'rollout') {
            $bucket = hexdec(substr(hash('sha256', "{$tenantId}:{$featureKey}:{$subjectReferenceHash}"), 0, 8)) % 10000;
            $allowed = $control->desired_state === 'enabled'
                && $bucket < (int) $control->allocation_basis_points;
            $reason = $allowed ? 'rollout_included' : 'rollout_excluded';
        }

        if ($allowed && $meterKey) {
            $latest = DB::table('tenant_usage_meter_events')
                ->where('tenant_id', $tenantId)
                ->where('meter_key', $meterKey)
                ->orderByDesc('observed_at')
                ->first();
            if ($latest && $latest->decision === 'limit_exceeded') {
                $allowed = false;
                $reason = 'quota_exceeded';
            }
        }

        $checksum = EntitlementEvidence::checksum([
            'tenant_id' => $tenantId,
            'feature_key' => $featureKey,
            'subject_reference_hash' => $subjectReferenceHash,
            'meter_key' => $meterKey,
            'allowed' => $allowed,
            'reason_code' => $reason,
            'entitlement_version' => $version,
        ]);
        $evaluatedAt = now();
        DB::table('tenant_entitlement_evaluation_receipts')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $tenantId,
            'feature_key' => $featureKey,
            'meter_key' => $meterKey,
            'subject_reference_hash' => $subjectReferenceHash,
            'allowed' => $allowed,
            'reason_code' => $reason,
            'entitlement_version' => $version,
            'decision_checksum' => $checksum,
            'evaluated_at' => $evaluatedAt,
            'expires_at' => $evaluatedAt->copy()->addMinutes(5),
            'created_at' => $evaluatedAt,
        ]);

        return [
            'allowed' => $allowed,
            'reason_code' => $reason,
            'entitlement_version' => $version,
            'decision_checksum' => $checksum,
        ];
    }
}
