<?php

declare(strict_types=1);

namespace App\Domain\Finance\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Models\PaymentGatewayCredentialToken;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class IssueGatewayCredentialToken
{
    /** @return array{token:string,expires_at:string} */
    public function handle(string $profileId, string $merchantReference, string $secret, ?\DateTimeInterface $expiresAt = null): array
    {
        $context = app(TenantContext::class);
        $tenantId = $context->tenantId();
        $institutionId = $context->institutionId() ?? throw ValidationException::withMessages(['context' => 'Institution context is required.']);
        $expiresAt ??= now()->addMinutes(15);

        return DB::transaction(function () use ($profileId, $merchantReference, $secret, $expiresAt, $tenantId, $institutionId, $context): array {
            $profile = PaymentGatewayProfile::query()->whereKey($profileId)->where('tenant_id', $tenantId)->where('institution_id', $institutionId)
                ->where(function ($query) use ($context): void {
                    $query->whereNull('campus_id')->orWhere('campus_id', $context->campusId());
                })->lockForUpdate()->firstOrFail();
            if ($profile->mode !== 'sandbox' || $profile->status !== 'disabled') {
                throw ValidationException::withMessages(['profile' => 'Only disabled sandbox profiles can receive credentials.']);
            }
            $token = (string) Str::uuid();
            PaymentGatewayCredentialToken::query()->create([
                'id' => $token, 'tenant_id' => $tenantId, 'institution_id' => $institutionId,
                'payment_gateway_profile_id' => $profileId,
                'encrypted_payload' => ['merchant' => $merchantReference, 'secret' => $secret],
                'status' => 'active', 'expires_at' => $expiresAt,
            ]);

            return ['token' => $token, 'expires_at' => $expiresAt->format(DATE_ATOM)];
        }, attempts: 3);
    }
}
