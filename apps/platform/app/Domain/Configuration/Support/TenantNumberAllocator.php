<?php

namespace App\Domain\Configuration\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

final class TenantNumberAllocator
{
    /** @return array{id:string,rendered_number:string} */
    public function allocate(
        string $tenantId,
        string $sequenceCode,
        string $scopeType,
        ?string $scopeId,
        string $aggregateId,
        string $requestKeyHash,
        string $sequenceId,
        string $periodKey,
        string $label,
        int $maxLength = 64,
    ): array {
        if (DB::connection()->transactionLevel() < 1) {
            throw new LogicException('Tenant numbers must be allocated inside the aggregate transaction.');
        }

        $sequence = DB::table('tenant_number_sequences')
            ->where('tenant_id', $tenantId)
            ->where('id', $sequenceId)
            ->where('sequence_code', $sequenceCode)
            ->where('scope_type', $scopeType)
            ->where('scope_id', $scopeId)
            ->where('status', 'active')
            ->lockForUpdate()
            ->first();
        if ($sequence === null) {
            throw ValidationException::withMessages([
                'number_sequence_id' => "An active {$label}-number sequence is required.",
            ]);
        }

        $allocatedValue = (int) $sequence->next_value;
        if ($allocatedValue < 1 || $allocatedValue === PHP_INT_MAX) {
            throw ValidationException::withMessages([
                'number_sequence_id' => "The {$label}-number sequence is exhausted or invalid.",
            ]);
        }

        $renderedNumber = str_replace(
            ['{period}', '{number}'],
            [$periodKey, str_pad((string) $allocatedValue, (int) $sequence->padding_width, '0', STR_PAD_LEFT)],
            (string) $sequence->format_pattern,
        );
        if (
            $renderedNumber === ''
            || mb_strlen($renderedNumber) > $maxLength
            || str_contains($renderedNumber, '{')
            || str_contains($renderedNumber, '}')
        ) {
            throw ValidationException::withMessages([
                'number_sequence_id' => "The {$label}-number sequence format is invalid.",
            ]);
        }

        $allocationId = (string) Str::uuid7();
        $allocationChecksum = hash('sha256', implode('|', [
            $tenantId,
            $sequenceCode,
            $sequenceId,
            $aggregateId,
            $periodKey,
            (string) $allocatedValue,
            $renderedNumber,
        ]));
        DB::table('tenant_number_allocations')->insert([
            'id' => $allocationId,
            'tenant_id' => $tenantId,
            'sequence_id' => $sequenceId,
            'allocation_key_hash' => $requestKeyHash,
            'aggregate_id' => $aggregateId,
            'period_key' => $periodKey,
            'allocated_value' => $allocatedValue,
            'rendered_number' => $renderedNumber,
            'allocation_checksum' => $allocationChecksum,
            'allocated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $updated = DB::table('tenant_number_sequences')
            ->where('tenant_id', $tenantId)
            ->where('id', $sequenceId)
            ->where('version', $sequence->version)
            ->update([
                'next_value' => $allocatedValue + 1,
                'version' => ((int) $sequence->version) + 1,
                'updated_at' => now(),
            ]);
        if ($updated !== 1) {
            throw ValidationException::withMessages([
                'number_sequence_id' => "The {$label}-number sequence changed during allocation.",
            ]);
        }

        return ['id' => $allocationId, 'rendered_number' => $renderedNumber];
    }
}
