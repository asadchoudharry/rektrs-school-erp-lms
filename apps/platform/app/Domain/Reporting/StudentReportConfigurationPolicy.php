<?php

namespace App\Domain\Reporting;

use App\Models\User;

final class StudentReportConfigurationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('academic_reports.read');
    }

    public function create(User $user): bool
    {
        return $user->can('academic_reports.export');
    }
}
