<?php

namespace App\Http\Controllers\Api\V1\Authentication;

use App\Domain\Authentication\Actions\DiscoverSchoolContexts;
use App\Domain\Authentication\Actions\IssueAccessToken;
use App\Domain\Authentication\Support\AuthenticationAudit;
use App\Http\Controllers\Controller;
use App\Http\Requests\DiscoverSchoolContextsRequest;
use App\Http\Requests\IssueAccessTokenRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

final class AccessTokenController extends Controller
{
    public function schoolContexts(DiscoverSchoolContextsRequest $request, DiscoverSchoolContexts $discover): JsonResponse
    {
        /** @var array{email:string,password:string} $input */
        $input = $request->validated();
        $contexts = $discover->handle($input, $request->ip(), $request->userAgent());

        return response()->json([
            'data' => [
                'type' => 'school_context_discovery',
                'id' => hash('sha256', $input['email']),
                'attributes' => [
                    'contexts' => $contexts,
                ],
            ],
            'meta' => [
                'credential_retention' => 'none',
                'selection_required' => count($contexts) > 1,
            ],
        ]);
    }

    public function store(IssueAccessTokenRequest $request, IssueAccessToken $issue): JsonResponse
    {
        /** @var array{email:string,password:string,device_name:string,tenant_id?:string|null,mfa_code?:string|null} $input */
        $input = $request->validated();
        $result = $issue->handle($input, $request->ip(), $request->userAgent());

        return response()->json([
            'data' => [
                'type' => 'access_tokens',
                'id' => (string) $result['access_token']->accessToken->getKey(),
                'attributes' => [
                    'token' => $result['access_token']->plainTextToken,
                    'token_type' => 'Bearer',
                    'expires_at' => $result['expires_at']->toIso8601String(),
                    'tenant_id' => $result['tenant_id'],
                    'abilities' => $result['abilities'],
                ],
            ],
            'meta' => ['token_disclosure' => 'one_time'],
        ], Response::HTTP_CREATED);
    }

    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);
        /** @var mixed $token */
        $token = $user->currentAccessToken();
        $persistedToken = $token instanceof PersonalAccessToken ? $token : null;

        return response()->json(['data' => [
            'type' => 'authenticated_identity',
            'id' => (string) $user->getKey(),
            'attributes' => [
                'name' => $user->name,
                'email' => $user->email,
                'platform_role' => $user->platform_role,
                'token_name' => $persistedToken?->name,
                'abilities' => $persistedToken instanceof PersonalAccessToken ? $persistedToken->abilities : [],
                'expires_at' => $persistedToken?->expires_at?->toIso8601String(),
            ],
        ]]);
    }

    public function destroyCurrent(Request $request, AuthenticationAudit $audit): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);
        /** @var mixed $token */
        $token = $user->currentAccessToken();
        $persistedToken = $token instanceof PersonalAccessToken ? $token : null;
        $tokenId = $persistedToken?->getKey();

        if ($persistedToken !== null) {
            $persistedToken->delete();
        }

        $audit->record(
            eventType: 'access_token_revoked',
            outcome: 'succeeded',
            email: $user->email,
            user: $user,
            tokenId: $tokenId,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            metadata: ['scope' => 'current'],
        );

        return response()->noContent();
    }

    public function destroyAll(Request $request, AuthenticationAudit $audit): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, Response::HTTP_UNAUTHORIZED);
        $revokedCount = $user->tokens()->count();
        $user->tokens()->delete();

        $audit->record(
            eventType: 'access_token_revoked',
            outcome: 'succeeded',
            email: $user->email,
            user: $user,
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            metadata: ['scope' => 'all', 'revoked_count' => $revokedCount],
        );

        return response()->noContent();
    }
}
