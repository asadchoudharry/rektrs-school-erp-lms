<?php

namespace App\Http\Controllers\Api\V1\PublicSite;

use App\Domain\ControlPlane\Models\Plan;
use App\Domain\Onboarding\Support\SelfServiceIntakeScope;
use App\Domain\Onboarding\Support\SelfServiceMailTransport;
use App\Jobs\ProvisionSelfServiceSchool;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SelfServiceSignupController
{
    public function plans(): JsonResponse
    {
        abort_unless(config('onboarding.self_service'), 404);

        return response()->json(['data' => Plan::query()->where('is_active', true)
            ->whereIn('code', config('onboarding.plan_codes'))->orderBy('code')
            ->get(['code', 'name', 'description', 'billing_intervals', 'features', 'limits'])]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless(config('onboarding.self_service'), 404);
        $input = $request->validate([
            'school_name' => ['required', 'string', 'min:3', 'max:180'],
            'campus_name' => ['required', 'string', 'min:2', 'max:180'],
            'owner_email' => ['required', 'email:rfc', 'max:254'],
            'plan_code' => ['required', Rule::in(config('onboarding.plan_codes')), Rule::exists('plans', 'code')->where('is_active', true)],
            'privacy_accepted' => ['required', 'accepted'],
            'website' => ['prohibited'],
        ]);
        abort_unless(SelfServiceMailTransport::available(), 503, 'School registration is temporarily unavailable.');
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && preg_match('/^[A-Za-z0-9_-]{16,180}$/D', $key) === 1, 400);
        $input = [
            'school_name' => trim($input['school_name']), 'campus_name' => trim($input['campus_name']),
            'owner_email' => Str::lower(trim($input['owner_email'])), 'plan_code' => $input['plan_code'],
        ];
        $hash = hash('sha256', $key);
        $fingerprint = hash_hmac('sha256', json_encode($input, JSON_THROW_ON_ERROR), config('app.key'));
        $id = SelfServiceIntakeScope::run('key_hash', $hash, function () use ($hash, $fingerprint, $input): string {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['self-service:'.$hash]);
            $existing = DB::table('self_service_onboarding_requests')->where('key_hash', $hash)->first();
            if ($existing) {
                if (! hash_equals($existing->fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_key' => 'Request key already used.']);
                }

                return $existing->id;
            }
            $id = (string) Str::uuid7();
            DB::table('self_service_onboarding_requests')->insert([
                'id' => $id, 'key_hash' => $hash, 'fingerprint' => $fingerprint,
                'payload' => Crypt::encryptString(json_encode($input, JSON_THROW_ON_ERROR)),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return $id;
        });
        ProvisionSelfServiceSchool::dispatch($id)->afterCommit();

        return response()->json(['data' => ['id' => $id, 'status' => 'accepted']], 202);
    }
}
