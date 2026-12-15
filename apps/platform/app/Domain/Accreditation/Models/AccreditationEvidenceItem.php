<?php

namespace App\Domain\Accreditation\Models;

use App\Domain\Shared\Models\TenantModel;
use Illuminate\Database\Eloquent\Builder;

final class AccreditationEvidenceItem extends TenantModel
{
    public function scopeVisibleToCampus(Builder $query, ?string $campusId): Builder
    {
        if ($campusId === null) {
            return $query;
        }

        return $query->where(function (Builder $scope) use ($campusId): void {
            $scope->whereNull('campus_id')
                ->orWhere('campus_id', $campusId);
        });
    }

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'reviewed_at' => 'immutable_datetime',
        ];
    }
}
