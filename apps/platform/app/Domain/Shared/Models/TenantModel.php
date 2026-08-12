<?php

namespace App\Domain\Shared\Models;

use App\Contracts\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LogicException;

abstract class TenantModel extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $builder->where(
                $builder->qualifyColumn('tenant_id'),
                app(TenantContext::class)->tenantId(),
            );
        });

        static::creating(function (Model $model): void {
            $tenantId = app(TenantContext::class)->tenantId();
            $providedTenantId = $model->getAttribute('tenant_id');

            if ($providedTenantId !== null && $providedTenantId !== $tenantId) {
                throw new LogicException('A tenant-owned record cannot cross the active tenant context.');
            }

            $model->setAttribute('tenant_id', $tenantId);
            $model->setAttribute(
                $model->getKeyName(),
                $model->getAttribute($model->getKeyName()) ?? (string) Str::uuid7(),
            );
        });
    }
}
