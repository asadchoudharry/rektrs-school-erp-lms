<?php

namespace App\Http\Controllers\Api\V1\Authentication;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\Tenant;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Onboarding\Actions\AutoActivateSelfServiceSchool;
use App\Domain\Onboarding\Actions\ConfigureFreshSchoolAcademics;
use App\Domain\Onboarding\Support\FreshSchoolAcademicConfiguration;
use App\Domain\Onboarding\Support\FreshSchoolOwnerIdentity;
use App\Domain\Onboarding\Support\OnboardingEvidence;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class FreshOwnerAcademicSetupController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly PostgresTenantScope $scope,
    ) {}

    /** Invitation-claimed owner obtains only a short, tenant-bound onboarding capability. */
    public function session(Request $request): JsonResponse
    {
        $input = $request->validate([
            'tenant_id' => ['required', 'uuid'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'password' => ['required', 'string'],
        ]);
        $email = Str::lower(trim($input['email']));
        $user = User::query()->where('email', $email)->first();
        $correct = $user !== null
            ? Hash::check($input['password'], $user->password)
            : Hash::check($input['password'], (string) config('auth.dummy_password_hash'));

        // No public school or owner enumeration. Rate limiting is a separate gate.
        /** @var mixed $lockedUntil */
        $lockedUntil = $user?->getAttribute('locked_until');
        $isLocked = $lockedUntil instanceof DateTimeInterface
            && $lockedUntil->getTimestamp() > time();
        if (! $correct || ! $user instanceof User || $user->isPlatformIdentity()
            || $user->email_verified_at === null || ($user->status ?? 'active') !== 'active'
            || $isLocked) {
            throw ValidationException::withMessages(['email' => 'School owner credentials or setup context are invalid.']);
        }

        return $this->withOnboardingSchool($input['tenant_id'], function (object $run) use ($user): JsonResponse {
            $this->assertClaimedOwner($user, $run);
            $abilities = ['onboarding:academic-setup', 'onboarding:tenant:'.$run->tenant_id];
            $expires = CarbonImmutable::now()->addMinutes(10);
            $token = $user->createToken('school-owner-initial-academic-setup', $abilities, $expires);

            return response()->json([
                'data' => [
                    'token' => $token->plainTextToken,
                    'tenant_id' => (string) $run->tenant_id,
                    'abilities' => $abilities,
                    'expires_at' => $expires->toIso8601String(),
                    'next_step' => $this->automaticActivationAvailable((string) $run->tenant_id)
                        ? 'Configure first academic year, classes and sections. The server verifies readiness and activates the school automatically.'
                        : 'Configure first academic year, classes and sections. A separate platform approver activates the school.',
                ],
                'meta' => ['token_disclosure' => 'one_time'],
            ], 201);
        });
    }

    public function status(Request $request): JsonResponse
    {
        $tenantId = $this->requestedTenantId($request);

        return $this->withOnboardingSchool($tenantId, function (object $run) use ($request): JsonResponse {
            $this->assertSetupToken($request, $run);
            $step = DB::table('tenant_onboarding_steps')
                ->where('tenant_id', $run->tenant_id)
                ->where('tenant_onboarding_run_id', $run->id)
                ->where('step_key', 'academic_setup')
                ->where('status', 'completed')
                ->first();
            $configuration = null;
            if ($step !== null) {
                $snapshot = FreshSchoolAcademicConfiguration::snapshot((string) $run->tenant_id);
                if (! hash_equals((string) $step->evidence_checksum, OnboardingEvidence::checksum($snapshot))) {
                    throw ValidationException::withMessages([
                        'academic_setup' => 'Academic configuration integrity requires administrator review.',
                    ]);
                }
                $configuration = FreshSchoolAcademicConfiguration::summary($snapshot);
            }

            return response()->json(['data' => [
                'status' => $step === null ? 'awaiting_academic_setup' : 'academic_setup_completed',
                'academic_configuration' => $configuration,
                'next_step' => $step === null
                    ? 'Enter your school year, academic program, classes and sections.'
                    : ($this->automaticActivationAvailable((string) $run->tenant_id)
                        ? 'Your academic structure is saved. Automatic activation requires successful server readiness verification.'
                        : 'Your academic structure is saved. The platform must independently verify launch readiness and approve activation.'),
            ]]);
        });
    }

    public function configure(Request $request, ConfigureFreshSchoolAcademics $action): JsonResponse
    {
        $tenantId = $this->requestedTenantId($request);
        $input = $request->validate([
            'session' => ['required', 'array:code,name,starts_on,ends_on'],
            'session.code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'session.name' => ['required', 'string', 'min:3', 'max:120'],
            'session.starts_on' => ['required', 'date_format:Y-m-d'],
            'session.ends_on' => ['required', 'date_format:Y-m-d', 'after:session.starts_on'],
            'program' => ['required', 'array:code,name'],
            'program.code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'program.name' => ['required', 'string', 'min:3', 'max:140'],
            'classes' => ['required', 'array', 'min:1', 'max:12'],
            'classes.*' => ['required', 'array:code,name,sections'],
            'classes.*.code' => ['required', 'string', 'min:1', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'classes.*.name' => ['required', 'string', 'min:2', 'max:120'],
            'classes.*.sections' => ['required', 'array', 'min:1', 'max:4'],
            'classes.*.sections.*' => ['required', 'array:code,name,capacity'],
            'classes.*.sections.*.code' => ['required', 'string', 'min:1', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'classes.*.sections.*.name' => ['required', 'string', 'min:1', 'max:120'],
            'classes.*.sections.*.capacity' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);
        $codes = array_map(static fn (array $class): string => Str::lower($class['code']), $input['classes']);
        if (count($codes) !== count(array_unique($codes))) {
            throw ValidationException::withMessages(['classes' => 'Class codes must be unique.']);
        }
        foreach ($input['classes'] as $class) {
            $sections = array_map(static fn (array $section): string => Str::lower($section['code']), $class['sections']);
            if (count($sections) !== count(array_unique($sections))) {
                throw ValidationException::withMessages(['classes' => 'Section codes must be unique within each class.']);
            }
        }

        return $this->withOnboardingSchool($tenantId, function (object $run) use ($request, $action, $input): JsonResponse {
            $this->assertSetupToken($request, $run);
            $result = DB::transaction(function () use ($request, $run, $input, $action): array {
                $result = $action->handle($request->user(), (string) $run->tenant_id, $input, true);
                app(AutoActivateSelfServiceSchool::class)->handle((string) $run->tenant_id);

                return $result;
            });

            return response()->json([
                'data' => [
                    'step_key' => $result['step']->step_key,
                    'status' => $result['step']->status,
                    'completed_at' => $result['step']->completed_at,
                    'tenant_status' => Tenant::query()->whereKey((string) $run->tenant_id)->value('status'),
                ],
                'meta' => ['replayed' => $result['replayed']],
            ], $result['replayed'] ? 200 : 201);
        });
    }

    private function automaticActivationAvailable(string $tenantId): bool
    {
        return (bool) config('onboarding.self_service')
            && DB::table('self_service_onboarding_requests')->where('provisioned_tenant_id', $tenantId)->exists();
    }

    private function requestedTenantId(Request $request): string
    {
        $id = $request->header('X-Onboarding-Tenant-ID');
        abort_unless(is_string($id) && Str::isUuid($id), 400, 'Onboarding school context is required.');

        return $id;
    }

    private function assertSetupToken(Request $request, object $run): void
    {
        $user = $request->user();
        abort_unless($user instanceof User
            && $user->tokenCan('onboarding:academic-setup')
            && $user->tokenCan('onboarding:tenant:'.$run->tenant_id)
            && ! $user->tokenCan('tenant:access')
            && ! $user->tokenCan('platform:operator'), 403, 'Restricted school setup token is required.');
        $this->assertClaimedOwner($user, $run);
    }

    private function assertClaimedOwner(User $user, object $run): void
    {
        abort_unless(FreshSchoolOwnerIdentity::claimed($run), 403);
        $membership = TenantMembership::query()
            ->where('user_id', $user->getKey())
            ->where('role_key', 'tenant_owner')
            ->where('status', 'pending_mfa')
            ->whereNotNull('mfa_required_at')
            ->first();
        abort_unless($membership !== null, 403, 'A claimed school owner identity is required.');
    }

    /** @param Closure(object):JsonResponse $callback */
    private function withOnboardingSchool(string $tenantId, Closure $callback): JsonResponse
    {
        $tenant = Tenant::query()->whereKey($tenantId)->where('status', 'onboarding')->firstOrFail();
        $this->context->initialize(tenantId: (string) $tenant->getKey());

        try {
            $this->scope->activate((string) $tenant->getKey());
            $run = DB::table('tenant_onboarding_runs')
                ->where('tenant_id', $tenantId)
                ->where('data_setup_mode', 'fresh_start')
                ->whereIn('status', ['in_progress', 'ready_for_activation'])
                ->firstOrFail();

            return $callback($run);
        } finally {
            $this->scope->clear();
            $this->context->clear();
        }
    }
}
