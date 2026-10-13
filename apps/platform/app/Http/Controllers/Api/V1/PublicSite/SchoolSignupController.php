<?php

namespace App\Http\Controllers\Api\V1\PublicSite;

use App\Domain\Onboarding\Actions\ProvisionReviewedSchoolApplication;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SchoolSignupController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'school_name' => ['required', 'string', 'min:3', 'max:180'],
            'campus_name' => ['required', 'string', 'min:2', 'max:180'],
            'city' => ['required', 'string', 'min:2', 'max:120'],
            'school_level' => ['required', 'in:primary,secondary,higher_secondary,combined'],
            'owner_name' => ['required', 'string', 'min:2', 'max:120'],
            'owner_email' => ['required', 'email:rfc', 'max:254'],
            // Hidden field helps reduce bot noise, but never replaces throttling.
            'website' => ['nullable', 'string', 'max:0'],
            'privacy_accepted' => ['required', 'accepted'],
        ]);
        $key = $request->header('Idempotency-Key');
        abort_unless(is_string($key) && strlen($key) >= 16 && strlen($key) <= 180, 400, 'A valid request key is required.');

        $input = [
            'school_name' => trim($input['school_name']),
            'campus_name' => trim($input['campus_name']),
            'city' => trim($input['city']),
            'school_level' => $input['school_level'],
            'owner_name' => trim($input['owner_name']),
            'owner_email' => Str::lower(trim($input['owner_email'])),
        ];
        $keyHash = hash('sha256', $key);
        $fingerprint = hash_hmac('sha256', json_encode($input, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), (string) config('app.key'));

        $result = DB::transaction(function () use ($input, $keyHash, $fingerprint): array {
            // Serialize the not-yet-created key as well as existing rows.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['public.school-signup.'.$keyHash]);
            $existing = DB::table('school_signup_requests')
                ->where('request_key_hash', $keyHash)->lockForUpdate()->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->request_fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_key' => 'This request key was already used for a different application.']);
                }

                return ['id' => (string) $existing->id, 'created' => false, 'tracking_key' => null];
            }

            $id = (string) Str::uuid7();
            $trackingKey = bin2hex(random_bytes(32));
            DB::table('school_signup_requests')->insert([
                'id' => $id,
                'request_key_hash' => $keyHash,
                'request_fingerprint' => $fingerprint,
                'tracking_token_hash' => hash('sha256', $trackingKey),
                'school_name' => $input['school_name'],
                'campus_name' => $input['campus_name'],
                'city' => $input['city'],
                'school_level' => $input['school_level'],
                'owner_name_ciphertext' => Crypt::encryptString($input['owner_name']),
                'owner_email_ciphertext' => Crypt::encryptString($input['owner_email']),
                'owner_email_hash' => hash_hmac('sha256', $input['owner_email'], (string) config('app.key')),
                'status' => 'submitted',
                'consent_accepted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['id' => $id, 'created' => true, 'tracking_key' => $trackingKey];
        }, attempts: 3);

        return response()->json([
            'data' => [
                'id' => $result['id'],
                'status' => 'submitted',
                'tracking_key' => $result['tracking_key'],
                'next_step' => $result['created']
                    ? 'Save your reference and tracking key. The team will review your application before school provisioning.'
                    : 'This application was previously received. Your original tracking key cannot be reissued.',
            ],
        ], $result['created'] ? 201 : 200);
    }

    public function status(Request $request, string $application): JsonResponse
    {
        abort_unless(Str::isUuid($application), 404);
        $key = $request->header('X-Application-Key');
        abort_unless(is_string($key) && preg_match('/^[a-f0-9]{64}$/', $key) === 1, 404);
        $item = DB::table('school_signup_requests')
            ->where('id', $application)
            ->where('tracking_token_hash', hash('sha256', $key))
            ->first(['id', 'status', 'created_at', 'updated_at']);

        abort_unless($item !== null, 404);

        // No applicant contact details or tenant details leave this public read.
        return response()->json(['data' => [
            'id' => (string) $item->id,
            'status' => (string) $item->status,
            'received_at' => (string) $item->created_at,
            'updated_at' => (string) $item->updated_at,
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::forUser($request->user())->authorize('platform.onboarding.manage');

        $items = DB::table('school_signup_requests')
            ->orderByDesc('created_at')->limit(50)->get();

        return response()->json(['data' => $items->map(static fn (object $item): array => [
            'id' => (string) $item->id,
            'school_name' => (string) $item->school_name,
            'campus_name' => (string) $item->campus_name,
            'city' => (string) $item->city,
            'school_level' => (string) $item->school_level,
            'owner_name' => Crypt::decryptString((string) $item->owner_name_ciphertext),
            'owner_email' => Crypt::decryptString((string) $item->owner_email_ciphertext),
            'status' => (string) $item->status,
            'provisioned_tenant_id' => $item->provisioned_tenant_id === null ? null : (string) $item->provisioned_tenant_id,
            'created_at' => (string) $item->created_at,
        ])->all()]);
    }

    public function review(Request $request, string $application): JsonResponse
    {
        Gate::forUser($request->user())->authorize('platform.onboarding.manage');
        abort_unless(Str::isUuid($application), 404);
        $input = $request->validate(['status' => ['required', 'in:under_review,needs_information,declined']]);
        $updated = DB::table('school_signup_requests')->where('id', $application)
            ->whereIn('status', ['submitted', 'under_review', 'needs_information'])
            ->update(['status' => $input['status'], 'updated_at' => now()]);
        abort_unless($updated === 1, 409, 'The request was already finalized or does not exist.');

        return response()->json(['data' => ['id' => $application, 'status' => $input['status']]]);
    }
    public function provision(Request $request, string $application, ProvisionReviewedSchoolApplication $action): JsonResponse
    {
        abort_unless(Str::isUuid($application), 404);
        $input = $request->validate([
            'plan_code' => ['required', 'string', Rule::exists('plans', 'code')->where('is_active', true)],
            'slug' => ['required', 'string', 'max:80', 'regex:/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/'],
            'data_region' => ['required', 'string', 'max:32'],
            'currency' => ['required', 'string', 'size:3'],
            'locale' => ['required', 'string', 'max:12'],
            'timezone' => ['required', 'timezone:all'],
            'campus_code' => ['required', 'string', 'max:30'],
            'review_acknowledged' => ['required', 'accepted'],
        ]);
        $result = $action->handle($request->user(), $application, [
            ...$input,
            'review_acknowledged' => true,
        ]);

        return response()->json(['data' => [
            'application_id' => $result['application_id'],
            'tenant_id' => $result['tenant_id'],
            'status' => 'provisioned',
            'replayed' => $result['replayed'],
            'next_action' => 'Issue owner invitation using the platform fresh-setup workflow; review academic setup and obtain independent activation approval.',
        ]], $result['replayed'] ? 200 : 201);
    }

}
