<?php

namespace App\Domain\Learning\Models;

use App\Domain\Shared\Models\TenantModel;

final class LmsQuiz extends TenantModel
{
    protected function casts(): array
    {
        return ['randomize_questions' => 'boolean'];
    }
}
