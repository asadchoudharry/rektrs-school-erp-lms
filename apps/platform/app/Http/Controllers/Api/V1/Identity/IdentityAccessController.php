<?php

namespace App\Http\Controllers\Api\V1\Identity;

use App\Domain\Identity\Actions\AcceptTenantInvitation;
use App\Domain\Identity\Actions\ApproveTenantSupportSession;
use App\Domain\Identity\Actions\AssignTenantRole;
use App\Domain\Identity\Actions\BeginMfaEnrollment;
use App\Domain\Identity\Actions\CreateTenantInvitation;
use App\Domain\Identity\Actions\ProvisionOperationsRoleProfiles;
use App\Domain\Identity\Actions\RecoverMfaAccess;
use App\Domain\Identity\Actions\RegisterTenantDomain;
use App\Domain\Identity\Actions\RequestTenantSupportSession;
use App\Domain\Identity\Actions\ReviewOperationsRoleProfiles;
use App\Domain\Identity\Actions\RevokeTenantSupportSession;
use App\Domain\Identity\Actions\UpsertTenantRole;
use App\Domain\Identity\Actions\VerifyMfaEnrollment;
use App\Domain\Identity\Actions\VerifyTenantDomain;
use App\Domain\Identity\Models\MfaEnrollment;
use App\Domain\Identity\Models\TenantDomain;
use App\Domain\Identity\Models\TenantInvitation;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Identity\Models\TenantSupportSession;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class IdentityAccessController extends Controller
{
    public function invite(Request $request, CreateTenantInvitation $create): JsonResponse
    {
        $result = $create->handle($request->user(), $request->validate([
            'invitation_key' => ['required', 'string', 'min:16', 'max:180'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'role_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{2,79}$/'],
            'permissions' => ['required', 'array', 'min:1', 'max:120'],
            'permissions.*' => ['required', 'string', 'max:160'],
            'expires_at' => ['required', 'date', 'after:now', 'before_or_equal:'.now()->addHours(72)->toIso8601String()],
        ]));

        return response()->json([
            'data' => $result['invitation'],
            'meta' => [
                'replayed' => $result['replayed'],
                'invitation_token' => $result['invitation_token'],
                'token_disclosure' => $result['replayed'] ? 'not_reissued' : 'one_time',
            ],
        ], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function accept(Request $request, TenantInvitation $invitation, AcceptTenantInvitation $accept): JsonResponse
    {
        $validated = $request->validate(['invitation_token' => ['required', 'string', 'size:64']]);
        $result = $accept->handle($request->user(), $invitation, $validated['invitation_token']);

        return response()->json([
            'data' => $result['membership'],
            'meta' => ['replayed' => $result['replayed']],
        ], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function beginMfa(Request $request, BeginMfaEnrollment $begin): JsonResponse
    {
        $validated = $request->validate(['method' => ['required', 'in:totp,webauthn']]);
        $result = $begin->handle($request->user(), $validated['method']);

        return response()->json([
            'data' => $result['enrollment'],
            'meta' => ['activation_payload' => $result['activation_payload'], 'disclosure' => 'one_time'],
        ], Response::HTTP_CREATED);
    }

    public function verifyMfa(
        Request $request,
        MfaEnrollment $enrollment,
        VerifyMfaEnrollment $verify,
    ): JsonResponse {
        $validated = $request->validate(['challenge_response' => ['required', 'string', 'min:6', 'max:4096']]);
        $result = $verify->handle($request->user(), $enrollment, $validated['challenge_response']);

        return response()->json([
            'data' => $result['enrollment'],
            'meta' => [
                'replayed' => $result['replayed'],
                'recovery_codes' => $result['recovery_codes'],
                'recovery_code_disclosure' => $result['replayed'] ? 'not_reissued' : 'one_time',
            ],
        ]);
    }

    public function recoverMfa(
        Request $request,
        MfaEnrollment $enrollment,
        RecoverMfaAccess $recover,
    ): JsonResponse {
        $validated = $request->validate([
            'recovery_key' => ['required', 'string', 'min:16', 'max:180'],
            'recovery_code' => ['required', 'string', 'size:16'],
        ]);

        return response()->json(['data' => $recover->handle(
            $request->user(),
            $enrollment,
            $validated['recovery_key'],
            $validated['recovery_code'],
        )], Response::HTTP_CREATED);
    }

    public function role(Request $request, UpsertTenantRole $upsert): JsonResponse
    {
        $result = $upsert->handle($request->user(), $request->validate([
            'role_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{2,79}$/'],
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'permissions' => ['required', 'array', 'min:1', 'max:120'],
            'permissions.*' => ['required', 'string', 'max:160'],
            'expected_version' => ['nullable', 'integer', 'min:1'],
        ]));

        return response()->json(['data' => $result['role']], $result['created'] ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    public function reviewOperationsRoles(Request $request, ReviewOperationsRoleProfiles $review): JsonResponse
    {
        return response()->json(['data' => $review->handle($request->user())]);
    }

    public function provisionOperationsRoles(Request $request, ProvisionOperationsRoleProfiles $provision): JsonResponse
    {
        return response()->json(['data' => $provision->handle($request->user())]);
    }

    public function assignRole(
        Request $request,
        TenantMembership $membership,
        AssignTenantRole $assign,
    ): JsonResponse {
        $result = $assign->handle($request->user(), $membership, $request->validate([
            'assignment_key' => ['required', 'string', 'min:16', 'max:180'],
            'role_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{2,79}$/'],
            'evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]));

        return response()->json([
            'data' => $result['membership'],
            'meta' => ['assignment_event' => $result['event'], 'replayed' => $result['replayed']],
        ]);
    }

    public function domain(Request $request, RegisterTenantDomain $register): JsonResponse
    {
        $result = $register->handle($request->user(), $request->validate([
            'domain_key' => ['required', 'string', 'min:16', 'max:180'],
            'hostname' => [
                'required',
                'string',
                'max:253',
                'regex:/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i',
            ],
        ]));

        return response()->json([
            'data' => $result['domain'],
            'meta' => [
                'replayed' => $result['replayed'],
                'verification_token' => $result['verification_token'],
                'token_disclosure' => $result['replayed'] ? 'not_reissued' : 'one_time',
            ],
        ], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function verifyDomain(
        Request $request,
        TenantDomain $domain,
        VerifyTenantDomain $verify,
    ): JsonResponse {
        $validated = $request->validate(['verification_token' => ['required', 'string', 'min:40', 'max:80']]);

        return response()->json(['data' => $verify->handle(
            $request->user(),
            $domain,
            $validated['verification_token'],
        )]);
    }

    public function requestSupport(Request $request, RequestTenantSupportSession $create): JsonResponse
    {
        $result = $create->handle($request->user(), $request->validate([
            'session_key' => ['required', 'string', 'min:16', 'max:180'],
            'purpose_code' => ['required', 'in:incident_response,data_repair,configuration_review,provider_diagnosis'],
            'scopes' => ['required', 'array', 'min:1', 'max:4'],
            'scopes.*' => ['required', 'in:tenant.read,tenant.write'],
            'approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/'],
        ]));

        return response()->json([
            'data' => $result['session'],
            'meta' => ['replayed' => $result['replayed']],
        ], $result['replayed'] ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function approveSupport(
        Request $request,
        TenantSupportSession $session,
        ApproveTenantSupportSession $approve,
    ): JsonResponse {
        $validated = $request->validate(['approval_evidence_checksum' => ['required', 'regex:/^[a-f0-9]{64}$/']]);
        $result = $approve->handle($request->user(), $session, $validated['approval_evidence_checksum']);

        return response()->json([
            'data' => $result['session'],
            'meta' => [
                'replayed' => $result['replayed'],
                'session_token' => $result['session_token'],
                'token_disclosure' => $result['replayed'] ? 'not_reissued' : 'one_time',
            ],
        ]);
    }

    public function revokeSupport(
        Request $request,
        TenantSupportSession $session,
        RevokeTenantSupportSession $revoke,
    ): JsonResponse {
        return response()->json(['data' => $revoke->handle($request->user(), $session)]);
    }
}
