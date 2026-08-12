<?php

namespace App\Domain\Learning\Support;

use Illuminate\Validation\ValidationException;

final class LmsInteroperabilityCatalog
{
    /** @return array<string, array<string, mixed>> */
    public static function profiles(): array
    {
        return [
            'scorm_1_2' => [
                'standard' => 'scorm',
                'version' => '1.2',
                'manifest' => 'imsmanifest.xml',
                'launch_boundary' => 'sandboxed_same_origin_disabled',
                'score_boundary' => 'integer_basis_points',
            ],
            'scorm_2004_4th' => [
                'standard' => 'scorm',
                'version' => '2004-4th-edition',
                'manifest' => 'imsmanifest.xml',
                'launch_boundary' => 'sandboxed_same_origin_disabled',
                'score_boundary' => 'integer_basis_points',
            ],
            'xapi_1_0_3' => [
                'standard' => 'xapi',
                'version' => '1.0.3',
                'statement_identity' => 'tenant_plus_statement_key',
                'actor_boundary' => 'pseudonymous_hash',
            ],
            'lti_1_3' => [
                'standard' => 'lti',
                'version' => '1.3',
                'security_profile' => 'oidc_jwt_jwks_nonce_state',
                'secret_boundary' => 'secret_reference_only',
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function require(string $profile): array
    {
        $definition = self::profiles()[$profile] ?? null;
        if ($definition === null) {
            throw ValidationException::withMessages([
                'profile' => 'Unsupported LMS interoperability profile.',
            ]);
        }

        return $definition;
    }
}
