<?php

namespace App\Http\Controllers\Api\V1\Communication;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Communication\Actions\ReconcileSendqonDeliveryReceipt;
use App\Domain\Communication\Providers\SendqonSmsProfile;
use App\Domain\Communication\Support\ProfileBoundSendqonReceiptVerifier;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Identity\Models\TenantMembership;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

final class SendqonDeliveryCallbackController extends Controller
{
    public function __invoke(Request $request, string $profile, ReconcileSendqonDeliveryReceipt $reconcile): JsonResponse
    {
        $context = app(TenantContext::class);
        $actor = $request->user();
        abort_unless($actor && $actor->status === 'active' && ! $actor->isPlatformIdentity(), 403);
        $input = $request->validate([
            'configuration_version' => ['required', 'integer', 'min:1'],
            'payload' => ['required', 'array'],
            'signature' => ['required', 'string', 'max:8192'],
        ]);

        return DB::transaction(function () use ($context, $actor, $profile, $reconcile, $input): JsonResponse {
            $credentialProfile = PaymentGatewayProfile::query()->whereKey($profile)
                ->where('provider', SendqonSmsProfile::CODE)
                ->where('institution_id', $context->institutionId())
                ->where(function ($query) use ($context): void {
                    $query->whereNull('campus_id')->orWhere('campus_id', $context->campusId());
                })->where('system_actor_id', $actor->getKey())->lockForUpdate()->firstOrFail();
            $membership = TenantMembership::query()->where('user_id', $actor->getKey())
                ->where('role_key', 'communications_delivery_worker')->where('status', 'active')->first();
            abort_if($membership === null, 403);
            $permissions = $membership->getAttribute('permissions');
            abort_unless(is_array($permissions) && array_values($permissions) === ['communications.delivery_events.ingest'], 403);
            $token = $actor->currentAccessToken();
            abort_unless($this->hasDeliveryAccess($token, (string) $credentialProfile->getKey(), $context->tenantId()), 403);
            abort_unless($credentialProfile->encrypted_credentials !== null, 422);
            $verifier = new ProfileBoundSendqonReceiptVerifier($profile, (int) $input['configuration_version']);
            $result = $reconcile->handle($actor, SendqonSmsProfile::CODE, $input['payload'], $input['signature'], $verifier);

            return response()->json([
                'data' => ['id' => $result['receipt']->getKey()],
                'meta' => ['replayed' => $result['replayed'], 'applied' => $result['applied']],
            ]);
        }, attempts: 3);
    }

    private function hasDeliveryAccess(mixed $token, string $profileId, string $tenantId): bool
    {
        return $token instanceof PersonalAccessToken
            && $token->name === 'sendqon-delivery-'.$profileId
            && $token->can('tenant:'.$tenantId)
            && $token->can('communications.delivery_events.ingest');
    }
}
