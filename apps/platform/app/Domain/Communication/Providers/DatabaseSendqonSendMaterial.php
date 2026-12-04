<?php

namespace App\Domain\Communication\Providers;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Communication\Contracts\SendqonSendMaterial;
use App\Domain\Communication\Models\CommunicationCampaign;
use App\Domain\Communication\Models\CommunicationDelivery;
use App\Domain\Communication\Models\CommunicationDeliveryAttempt;
use App\Domain\Communication\Models\CommunicationMessageTemplate;
use App\Domain\Finance\Models\PaymentGatewayProfile;
use App\Domain\Sis\Models\Guardian;
use Illuminate\Support\Facades\DB;

final class DatabaseSendqonSendMaterial implements SendqonSendMaterial
{
    public function __construct(private readonly TenantContext $context) {}

    public function resolve(string $tenantId, string $deliveryId, string $secretReferenceId, string $credentialProfileId): ?array
    {
        if (! hash_equals($this->context->tenantId(), $tenantId)) {
            return null;
        }
        $delivery = CommunicationDelivery::query()->whereKey($deliveryId)->first();
        if ($delivery === null || $delivery->status !== 'claimed' || $delivery->channel !== 'sms' || $delivery->recipient_type !== 'guardian') {
            return null;
        }
        $attempt = CommunicationDeliveryAttempt::query()
            ->where('communication_delivery_id', $deliveryId)
            ->where('provider', SendqonSmsProfile::CODE)
            ->where('status', 'claimed')
            ->where('provider_secret_reference_id', $secretReferenceId)
            ->where('provider_credential_profile_id', $credentialProfileId)->first();
        if ($attempt === null) {
            return null;
        }
        $secret = DB::table('tenant_integration_secret_references')
            ->where('tenant_id', $tenantId)->where('id', $secretReferenceId)
            ->where('profile_id', $attempt->provider_profile_id)
            ->where('status', 'active')->whereNull('revoked_at')
            ->where('activated_at', '<=', now())->where('expires_at', '>', now())->first();
        if ($secret === null || ! DB::table('tenant_integration_profiles')
            ->where('tenant_id', $tenantId)->where('id', $secret->profile_id)
            ->where('provider_code', SendqonSmsProfile::CODE)->where('environment', 'sandbox')
            ->where('status', 'active')->exists()) {
            return null;
        }
        $credentialProfile = PaymentGatewayProfile::query()
            ->whereKey($credentialProfileId)->where('provider', SendqonSmsProfile::CODE)
            ->where('institution_id', $this->context->institutionId())
            ->where(fn ($query) => $query->whereNull('campus_id')->orWhere('campus_id', $this->context->campusId()))
            ->where('mode', 'sandbox')->where('status', 'active')->whereNotNull('verified_at')->first();
        $credentials = $credentialProfile?->decryptedCredentials();
        $token = $credentials['secret'] ?? null;
        if (! is_string($token) || trim($token) === '') {
            return null;
        }
        $guardian = Guardian::query()->whereKey($delivery->recipient_id)
            ->whereHas('household', fn ($query) => $query->where('institution_id', $this->context->institutionId()))
            ->where('status', 'active')->first();
        if ($guardian === null || ! is_string($guardian->phone_ciphertext) || trim($guardian->phone_ciphertext) === '') {
            return null;
        }
        $phone = preg_replace('/[^\d+]/', '', $guardian->phone_ciphertext);
        if (! is_string($phone) || ! preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone)
            || ! hash_equals((string) $delivery->destination_hash, hash('sha256', $phone))) {
            return null;
        }
        $campaign = CommunicationCampaign::query()->whereKey($delivery->communication_campaign_id)
            ->where('institution_id', $this->context->institutionId())->first();
        if ($campaign === null || $campaign->status !== 'scheduled' || ! in_array('sms', $campaign->channels ?? [], true)) {
            return null;
        }
        $template = CommunicationMessageTemplate::query()
            ->where('institution_id', $campaign->institution_id)
            ->where('template_key', $campaign->template_key)->where('channel', 'sms')
            ->where('status', 'published')->first();
        if ($template === null || ! is_string($template->body_encrypted)
            || ! hash_equals((string) $campaign->content_checksum, hash('sha256', $template->body_encrypted))
            || ! hash_equals((string) $template->content_checksum, hash('sha256', $template->body_encrypted))) {
            return null;
        }

        return ['token' => $token, 'to' => $phone, 'body' => $template->body_encrypted];
    }
}
