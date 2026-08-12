<?php

namespace App\Domain\ControlPlane\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

abstract class ControlPlaneModel extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (Model $model): void {
            $model->setAttribute(
                $model->getKeyName(),
                $model->getAttribute($model->getKeyName()) ?? (string) Str::uuid7(),
            );
        });
    }
}

