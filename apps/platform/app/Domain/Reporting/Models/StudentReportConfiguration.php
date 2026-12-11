<?php

namespace App\Domain\Reporting\Models;

use App\Domain\Shared\Models\TenantModel;

final class StudentReportConfiguration extends TenantModel
{
    public const REPORT_TYPES = ['report_card', 'marksheet', 'transcript'];

    public const FORMATS = ['pdf', 'xlsx', 'csv'];
}
