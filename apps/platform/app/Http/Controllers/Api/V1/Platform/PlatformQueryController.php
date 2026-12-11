<?php

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\ControlPlane\Models\Tenant;
use App\Domain\Onboarding\Support\FreshSchoolSetupStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PlatformQueryController extends Controller
{
    public function __construct(
        private readonly PostgresTenantScope $tenantScope,
    ) {}

    public function overview(): JsonResponse
    {
        $statusCounts = DB::table('tenants')
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->orderBy('status')
            ->get()
            ->mapWithKeys(fn (object $row): array => [(string) $row->status => (int) $row->aggregate])
            ->all();

        $recent = $this->tenantRoots()
            ->orderByDesc('tenants.created_at')
            ->limit(8)
            ->get()
            ->map(fn (object $row): array => $this->tenantRoot($row))
            ->values()
            ->all();

        return $this->document('platform_overviews', 'global', [
            'tenants' => [
                'total' => array_sum($statusCounts),
                'by_status' => $statusCounts,
            ],
            'plans' => [
                'total' => DB::table('plans')->count(),
                'active' => DB::table('plans')->where('is_active', true)->count(),
            ],
            'recent_tenants' => $recent,
            'privacy_boundary' => $this->privacyBoundary(),
        ]);
    }

    public function tenants(Request $request): JsonResponse
    {
        $limit = min(50, max(1, (int) $request->integer('limit', 20)));
        $page = max(1, (int) $request->integer('page', 1));
        $query = $this->tenantRoots();

        $search = trim((string) $request->query('q', ''));
        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->whereLike('tenants.legal_name', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('tenants.slug', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('plans.name', "%{$search}%", caseSensitive: false)
                    ->orWhereLike('plans.code', "%{$search}%", caseSensitive: false);
            });
        }

        $status = trim((string) $request->query('status', ''));
        if ($status !== '') {
            $query->where('tenants.status', $status);
        }

        $planCode = trim((string) $request->query('plan', ''));
        if ($planCode !== '') {
            $query->where('plans.code', $planCode);
        }

        $total = (clone $query)->count('tenants.id');
        $rows = $query
            ->orderBy('tenants.legal_name')
            ->offset(($page - 1) * $limit)
            ->limit($limit)
            ->get();

        $tenants = $rows->map(function (object $row): array {
            $tenant = $this->tenantRoot($row);
            $tenant['portfolio'] = $this->tenantPortfolio((string) $row->id, includeDetails: false);

            return $tenant;
        })->values()->all();

        return response()->json([
            'data' => [
                'type' => 'platform_tenant_portfolios',
                'id' => 'global',
                'attributes' => [
                    'tenants' => $tenants,
                    'privacy_boundary' => $this->privacyBoundary(),
                ],
            ],
            'meta' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $total,
                'pages' => (int) ceil($total / $limit),
            ],
        ]);
    }

    public function tenant(Request $request, Tenant $tenant): JsonResponse
    {
        $row = $this->tenantRoots()
            ->where('tenants.id', $tenant->getKey())
            ->firstOrFail();

        $attributes = $this->tenantRoot($row);
        $attributes['portfolio'] = $this->tenantPortfolio((string) $tenant->getKey(), includeDetails: true, actor: $request->user());

        return $this->document('platform_tenants', (string) $tenant->getKey(), $attributes);
    }

    public function plans(): JsonResponse
    {
        $tenantCounts = DB::table('tenants')
            ->selectRaw('plan_id, COUNT(*) AS aggregate')
            ->groupBy('plan_id')
            ->pluck('aggregate', 'plan_id');

        $plans = DB::table('plans')
            ->select([
                'id', 'code', 'name', 'description', 'billing_intervals', 'features', 'limits', 'is_active',
                'created_at', 'updated_at',
            ])
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->get()
            ->map(function (object $row) use ($tenantCounts): array {
                return [
                    'id' => (string) $row->id,
                    'code' => (string) $row->code,
                    'name' => (string) $row->name,
                    'description' => $row->description === null ? null : (string) $row->description,
                    'billing_intervals' => $this->jsonObject($row->billing_intervals),
                    'features' => $this->jsonList($row->features),
                    'limits' => $this->jsonObject($row->limits),
                    'is_active' => (bool) $row->is_active,
                    'tenant_count' => (int) ($tenantCounts[(string) $row->id] ?? 0),
                    'created_at' => $this->scalarDate($row->created_at),
                    'updated_at' => $this->scalarDate($row->updated_at),
                ];
            })
            ->values()
            ->all();

        return $this->document('platform_plans', 'global', [
            'plans' => $plans,
            'privacy_boundary' => $this->privacyBoundary(),
        ]);
    }

    private function tenantRoots(): Builder
    {
        return DB::table('tenants')
            ->join('plans', 'plans.id', '=', 'tenants.plan_id')
            ->select([
                'tenants.id', 'tenants.slug', 'tenants.legal_name', 'tenants.status', 'tenants.data_region',
                'tenants.currency', 'tenants.locale', 'tenants.timezone', 'tenants.trial_ends_at',
                'tenants.archived_at', 'tenants.created_at', 'tenants.updated_at',
                'plans.id as plan_id', 'plans.code as plan_code', 'plans.name as plan_name',
            ]);
    }

    /** @return array<string,mixed> */
    private function tenantRoot(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'slug' => (string) $row->slug,
            'legal_name' => (string) $row->legal_name,
            'status' => (string) $row->status,
            'data_region' => (string) $row->data_region,
            'currency' => (string) $row->currency,
            'locale' => (string) $row->locale,
            'timezone' => (string) $row->timezone,
            'trial_ends_at' => $this->scalarDate($row->trial_ends_at),
            'archived_at' => $this->scalarDate($row->archived_at),
            'created_at' => $this->scalarDate($row->created_at),
            'updated_at' => $this->scalarDate($row->updated_at),
            'plan' => [
                'id' => (string) $row->plan_id,
                'code' => (string) $row->plan_code,
                'name' => (string) $row->plan_name,
            ],
        ];
    }

    /** @return array<string,mixed> */
    private function tenantPortfolio(string $tenantId, bool $includeDetails, ?User $actor = null): array
    {
        if (! Str::isUuid($tenantId)) {
            abort(422, 'A valid tenant identifier is required.');
        }

        $this->tenantScope->activate($tenantId);

        try {
            $institutionCount = DB::table('institutions')->count();
            $campusCount = DB::table('campuses')->count();
            $enabledEntitlements = DB::table('feature_entitlements')->where('enabled', true)->count();
            $entitlementCount = DB::table('feature_entitlements')->count();
            $subscription = DB::table('subscriptions')
                ->select([
                    'id', 'plan_id', 'provider', 'status', 'cycle', 'seats', 'version',
                    'trial_ends_at', 'ends_at', 'created_at', 'updated_at',
                ])
                ->orderByRaw("CASE WHEN status IN ('active', 'trialing') THEN 0 ELSE 1 END")
                ->orderByDesc('created_at')
                ->first();
            $onboarding = DB::table('tenant_onboarding_runs')
                ->select([
                    'id', 'tenant_id', 'data_setup_mode', 'status', 'required_steps', 'completed_step_count', 'blocking_item_count',
                    'activation_requested_at', 'activated_at', 'created_at', 'updated_at',
                ])
                ->first();

            $portfolio = [
                'institution_count' => $institutionCount,
                'campus_count' => $campusCount,
                'entitlements' => [
                    'enabled' => $enabledEntitlements,
                    'total' => $entitlementCount,
                ],
                'subscription' => $subscription === null ? null : $this->subscription($subscription),
                'onboarding' => $onboarding === null ? null : $this->onboarding($onboarding),
            ];

            if (! $includeDetails) {
                return $portfolio;
            }

            $portfolio['fresh_setup'] = $onboarding === null || $actor === null
                ? null : FreshSchoolSetupStatus::read($actor, $onboarding);

            $portfolio['institutions'] = DB::table('institutions')
                ->select(['id', 'name', 'status', 'timezone', 'locale', 'created_at', 'updated_at'])
                ->orderBy('name')
                ->get()
                ->map(fn (object $row): array => [
                    'id' => (string) $row->id,
                    'name' => (string) $row->name,
                    'status' => (string) $row->status,
                    'timezone' => (string) $row->timezone,
                    'locale' => (string) $row->locale,
                    'created_at' => $this->scalarDate($row->created_at),
                    'updated_at' => $this->scalarDate($row->updated_at),
                ])->values()->all();
            $portfolio['campuses'] = DB::table('campuses')
                ->select(['id', 'institution_id', 'name', 'code', 'status', 'timezone', 'created_at', 'updated_at'])
                ->orderBy('name')
                ->get()
                ->map(fn (object $row): array => [
                    'id' => (string) $row->id,
                    'institution_id' => (string) $row->institution_id,
                    'name' => (string) $row->name,
                    'code' => (string) $row->code,
                    'status' => (string) $row->status,
                    'timezone' => (string) $row->timezone,
                    'created_at' => $this->scalarDate($row->created_at),
                    'updated_at' => $this->scalarDate($row->updated_at),
                ])->values()->all();
            $portfolio['feature_entitlements'] = DB::table('feature_entitlements')
                ->select(['feature_key', 'enabled', 'source', 'limits', 'created_at', 'updated_at'])
                ->orderBy('feature_key')
                ->get()
                ->map(fn (object $row): array => [
                    'feature_key' => (string) $row->feature_key,
                    'enabled' => (bool) $row->enabled,
                    'source' => (string) $row->source,
                    'limits' => $this->jsonObject($row->limits),
                    'created_at' => $this->scalarDate($row->created_at),
                    'updated_at' => $this->scalarDate($row->updated_at),
                ])->values()->all();
            $portfolio['onboarding_steps'] = $onboarding === null
                ? []
                : DB::table('tenant_onboarding_steps')
                    ->where('tenant_onboarding_run_id', $onboarding->id)
                    ->select(['step_key', 'status', 'template_version', 'completed_at', 'created_at'])
                    ->orderBy('completed_at')
                    ->get()
                    ->map(fn (object $row): array => [
                        'step_key' => (string) $row->step_key,
                        'status' => (string) $row->status,
                        'template_version' => $row->template_version === null ? null : (string) $row->template_version,
                        'completed_at' => $this->scalarDate($row->completed_at),
                        'created_at' => $this->scalarDate($row->created_at),
                    ])->values()->all();
            $portfolio['recent_audit_actions'] = DB::table('audit_events')
                ->select(['id', 'action', 'aggregate_type', 'aggregate_id', 'occurred_at'])
                ->orderByDesc('occurred_at')
                ->limit(25)
                ->get()
                ->map(fn (object $row): array => [
                    'id' => (string) $row->id,
                    'action' => (string) $row->action,
                    'aggregate_type' => (string) $row->aggregate_type,
                    'aggregate_id' => $row->aggregate_id === null ? null : (string) $row->aggregate_id,
                    'occurred_at' => $this->scalarDate($row->occurred_at),
                ])->values()->all();

            return $portfolio;
        } finally {
            $this->tenantScope->clear();
        }
    }

    /** @return array<string,mixed> */
    private function subscription(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'plan_id' => (string) $row->plan_id,
            'provider' => $row->provider === null ? null : (string) $row->provider,
            'status' => (string) $row->status,
            'cycle' => (string) $row->cycle,
            'seats' => (int) $row->seats,
            'version' => (int) $row->version,
            'trial_ends_at' => $this->scalarDate($row->trial_ends_at),
            'ends_at' => $this->scalarDate($row->ends_at),
            'created_at' => $this->scalarDate($row->created_at),
            'updated_at' => $this->scalarDate($row->updated_at),
        ];
    }

    /** @return array<string,mixed> */
    private function onboarding(object $row): array
    {
        return [
            'id' => (string) $row->id,
            'data_setup_mode' => (string) $row->data_setup_mode,
            'status' => (string) $row->status,
            'required_steps' => $this->jsonList($row->required_steps),
            'completed_step_count' => (int) $row->completed_step_count,
            'blocking_item_count' => (int) $row->blocking_item_count,
            'activation_requested_at' => $this->scalarDate($row->activation_requested_at),
            'activated_at' => $this->scalarDate($row->activated_at),
            'created_at' => $this->scalarDate($row->created_at),
            'updated_at' => $this->scalarDate($row->updated_at),
        ];
    }

    /** @return array<string,bool> */
    private function privacyBoundary(): array
    {
        return [
            'provider_customer_ids_disclosed' => false,
            'provider_subscription_ids_disclosed' => false,
            'actor_identity_disclosed' => false,
            'audit_before_after_disclosed' => false,
            'audit_metadata_disclosed' => false,
            'onboarding_checksums_disclosed' => false,
            'onboarding_actor_hashes_disclosed' => false,
        ];
    }

    /**
     * @param  array<string,mixed>  $attributes
     */
    private function document(string $type, string $id, array $attributes): JsonResponse
    {
        return response()->json(['data' => [
            'type' => $type,
            'id' => $id,
            'attributes' => $attributes,
        ]]);
    }

    /** @return array<string,mixed> */
    private function jsonObject(mixed $value): array
    {
        $decoded = $this->decodeJson($value);

        return is_array($decoded) ? $decoded : [];
    }

    /** @return list<mixed> */
    private function jsonList(mixed $value): array
    {
        $decoded = $this->decodeJson($value);
        if (! is_array($decoded)) {
            return [];
        }

        return array_values($decoded);
    }

    private function decodeJson(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        return json_decode($value, true);
    }

    private function scalarDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (string) $value;
    }
}
