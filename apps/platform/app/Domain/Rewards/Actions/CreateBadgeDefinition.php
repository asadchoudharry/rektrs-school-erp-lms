<?php

namespace App\Domain\Rewards\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Identity\Models\TenantMembership;
use App\Domain\Rewards\Models\RewardBadgeDefinition;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CreateBadgeDefinition
{
    /** @param array<string, mixed> $input */
    public function handle(User $actor, array $input): RewardBadgeDefinition
    {
        $context = app(TenantContext::class);
        $tenant = $context->tenantId();
        $institution = $context->institutionId();
        Gate::forUser($actor)->authorize('rewards.badges.manage');
        abort_unless(TenantMembership::query()->where('user_id', $actor->getKey())
            ->where('status', 'active')->where('role_key', 'institution_admin')->exists(), 403);
        if (! is_string($institution) || ! Str::isUuid($institution)
            || ! DB::table('institutions')->where('tenant_id', $tenant)->where('id', $institution)->exists()) {
            throw ValidationException::withMessages(['context' => 'Valid institution context is required.']);
        }

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'icon' => ['required', 'in:medal,trophy,star'],
            'criteria' => ['required', 'string', 'max:250'],
        ])->validate();
        $name = trim((string) $validated['name']);
        $criteria = trim((string) $validated['criteria']);
        if ($name === '' || $criteria === '') {
            throw ValidationException::withMessages(['name' => 'Badge name and criteria are required.']);
        }

        return DB::transaction(function () use ($actor, $tenant, $institution, $name, $criteria, $validated): RewardBadgeDefinition {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['reward-badge:'.$tenant.':'.$institution.':'.$name]);
            if (RewardBadgeDefinition::query()->where('institution_id', $institution)->where('name', $name)->exists()) {
                throw ValidationException::withMessages(['name' => 'A badge with this name already exists.']);
            }
            $badge = RewardBadgeDefinition::query()->create([
                'institution_id' => $institution,
                'name' => $name,
                'icon' => $validated['icon'],
                'criteria' => $criteria,
            ]);
            AuditEvent::query()->create([
                'tenant_id' => $tenant,
                'actor_id' => $actor->getKey(),
                'action' => 'rewards.badge.created',
                'aggregate_type' => 'reward_badge_definition',
                'aggregate_id' => $badge->getKey(),
                'after' => ['name' => $name, 'icon' => $validated['icon'], 'criteria' => $criteria],
                'occurred_at' => now(),
            ]);

            return $badge;
        }, attempts: 3);
    }
}
