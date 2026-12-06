<?php

namespace App\Domain\Cafeteria\Actions;

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Cafeteria\Models\MealPlan;
use App\Domain\Cafeteria\Models\Menu;
use App\Domain\Cafeteria\Models\MenuItem;
use App\Domain\ControlPlane\Models\AuditEvent;
use App\Domain\Shared\Models\TenantModel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class CreateCatalogRecord
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{record: TenantModel, replayed: bool}
     */
    public function handle(User $actor, string $resource, array $input): array
    {
        Gate::forUser($actor)->authorize('cafeteria.catalog.manage');

        $context = app(TenantContext::class);
        $scope = [
            'tenant_id' => $context->tenantId(),
            'institution_id' => $context->institutionId(),
            'campus_id' => $context->campusId(),
        ];

        abort_unless(
            is_string($scope['institution_id']) && is_string($scope['campus_id']),
            422,
            'Institution and campus context are required.',
        );

        $model = match ($resource) {
            'menus' => Menu::class,
            'menu-items' => MenuItem::class,
            'meal-plans' => MealPlan::class,
            default => abort(404),
        };

        $rules = [
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:2000'],
            'request_key' => ['required', 'string', 'max:120'],
            'status' => ['sometimes', 'in:active,inactive'],
            'tenant_id' => ['prohibited'],
            'institution_id' => ['prohibited'],
            'campus_id' => ['prohibited'],
            'created_by' => ['prohibited'],
            'currency' => ['prohibited'],
        ];

        if ($resource !== 'menus') {
            $rules['menu_id'] = ['required', 'uuid'];
            $rules['price_minor'] = ['required', 'integer', 'min:0', 'max:999999999999'];
        }

        if ($resource === 'meal-plans') {
            $rules['starts_on'] = ['required', 'date_format:Y-m-d'];
            $rules['ends_on'] = ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'];
        }

        $data = Validator::make($input, $rules)->validate();
        $data['status'] ??= 'active';
        $data['description'] ??= null;

        if (isset($data['price_minor'])) {
            $data['price_minor'] = (int) $data['price_minor'];
        }

        ksort($data, SORT_STRING);
        $key = (string) $data['request_key'];
        $checksum = hash('sha256', json_encode([
            'resource' => $resource,
            'actor' => (string) $actor->getKey(),
            'scope' => $scope,
            'input' => $data,
        ], JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($actor, $resource, $model, $scope, $key, $checksum, $data): array {
            DB::select(
                'SELECT pg_advisory_xact_lock(hashtextextended(?, 0))',
                ['cafeteria:'.$scope['tenant_id'].':'.$scope['institution_id'].':'.$scope['campus_id'].':'.$resource.':'.$key],
            );

            $existing = $model::query()->where('institution_id', $scope['institution_id'])
                ->where('campus_id', $scope['campus_id'])
                ->where('request_key', $key)->lockForUpdate()->first();

            if ($existing !== null) {
                if (! hash_equals((string) $existing->getAttribute('request_checksum'), $checksum)) {
                    throw ValidationException::withMessages([
                        'request_key' => 'Request replay does not match.',
                    ]);
                }

                return ['record' => $existing, 'replayed' => true];
            }

            if ($resource !== 'menus') {
                $menu = Menu::query()
                    ->where('institution_id', $scope['institution_id'])
                    ->where('campus_id', $scope['campus_id'])
                    ->where('status', 'active')
                    ->lockForUpdate()
                    ->find($data['menu_id']);

                if ($menu === null) {
                    throw ValidationException::withMessages([
                        'menu_id' => 'Select an available menu.',
                    ]);
                }

                $currency = DB::table('tenants')->where('id', $scope['tenant_id'])->value('currency');

                abort_unless(
                    is_string($currency) && preg_match('/^[A-Z]{3}$/D', $currency) === 1,
                    422,
                    'Tenant currency is not configured.',
                );

                $data['currency'] = $currency;
            }

            $record = $model::query()->create([
                ...$data,
                ...$scope,
                'created_by' => $actor->getKey(),
                'request_checksum' => $checksum,
            ]);

            AuditEvent::query()->create([
                'tenant_id' => $scope['tenant_id'],
                'actor_id' => $actor->getKey(),
                'action' => 'cafeteria.'.$resource.'.created',
                'aggregate_type' => $record->getTable(),
                'aggregate_id' => $record->getKey(),
                'after' => [
                    'name' => $record->getAttribute('name'),
                    'status' => $record->getAttribute('status'),
                ],
                'metadata' => [
                    'request_checksum' => $checksum,
                    'institution_id' => $scope['institution_id'],
                    'campus_id' => $scope['campus_id'],
                ],
                'occurred_at' => now(),
            ]);

            return ['record' => $record, 'replayed' => false];
        }, attempts: 3);
    }
}
