<?php

namespace App\Domain\Finance\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class FeeAssignmentIdentityLock
{
    public function lock(string $tenantId, string $assignmentKey): string
    {
        $hash = hash('sha256', trim($assignmentKey));
        $this->lockHashes($tenantId, [$hash]);

        return $hash;
    }

    /**
     * Acquire assignment identities in a stable order before any family-account
     * or fee-plan row locks. Bulk and single assignment paths share this order.
     *
     * @param  list<mixed>  $hashes
     */
    public function lockHashes(
        string $tenantId,
        array $hashes,
        ?ConnectionInterface $connection = null,
    ): void {
        if ($tenantId === '') {
            throw new InvalidArgumentException('Tenant identity is required for fee-assignment locking.');
        }

        $validatedHashes = [];
        foreach ($hashes as $hash) {
            if (! is_string($hash) || preg_match('/^[a-f0-9]{64}$/', $hash) !== 1) {
                throw new InvalidArgumentException('Fee-assignment lock identities must be SHA-256 hashes.');
            }
            $validatedHashes[] = $hash;
        }
        $hashes = array_values(array_unique($validatedHashes));
        sort($hashes, SORT_STRING);

        $connection ??= DB::connection();
        foreach ($hashes as $hash) {
            $connection->select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ["fee-assignment:{$tenantId}:{$hash}"],
            );
        }
    }
}
