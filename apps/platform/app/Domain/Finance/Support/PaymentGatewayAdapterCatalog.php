<?php

namespace App\Domain\Finance\Support;

use Illuminate\Validation\ValidationException;

final class PaymentGatewayAdapterCatalog
{
    /**
     * Source profiles describe the verification and normalization boundary.
     * Credentials stay behind secret_reference and official sandbox fixtures
     * remain an executable acceptance gate.
     *
     * @return array<string, array<string, mixed>>
     */
    public function profiles(): array
    {
        return [
            'jazzcash' => [
                'verification' => 'hmac_sha256_pp_fields',
                'event_identity' => ['pp_TxnRefNo', 'pp_RetreivalReferenceNo'],
                'paid_status' => ['pp_ResponseCode' => '000'],
                'supports' => ['wallet', 'card', 'voucher', 'refund'],
            ],
            'easypaisa' => [
                'verification' => 'official_merchant_callback',
                'event_identity' => ['orderId', 'transactionId'],
                'paid_status' => ['transactionStatus' => 'PAID'],
                'supports' => ['wallet', 'card', 'otc', 'refund'],
            ],
            'stripe' => [
                'verification' => 'raw_body_stripe_signature',
                'event_identity' => ['id'],
                'paid_status' => ['type' => 'payment_intent.succeeded'],
                'supports' => ['card', 'wallet', 'refund'],
            ],
            'paypal' => [
                'verification' => 'raw_body_certificate_or_verify_api',
                'event_identity' => ['id'],
                'paid_status' => ['event_type' => 'PAYMENT.CAPTURE.COMPLETED'],
                'supports' => ['wallet', 'card', 'refund'],
            ],
            '2checkout' => [
                'verification' => 'official_ipn_hash',
                'event_identity' => ['IPN_PID', 'IPN_PNAME', 'REFNO'],
                'paid_status' => ['ORDERSTATUS' => 'COMPLETE'],
                'supports' => ['card', 'wallet', 'refund'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public function profile(string $provider): array
    {
        $profile = $this->profiles()[strtolower($provider)] ?? null;

        if ($profile === null) {
            throw ValidationException::withMessages([
                'provider' => 'Unsupported payment gateway provider.',
            ]);
        }

        return $profile;
    }
}
