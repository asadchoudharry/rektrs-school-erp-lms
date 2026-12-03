<?php

namespace Database\Seeders;

use App\Domain\ControlPlane\Models\Plan;
use Illuminate\Database\Seeder;

final class SelfServicePlanSeeder extends Seeder
{
    public function run(): void
    {
        Plan::query()->firstOrCreate(['code' => 'school-starter'], [
            'name' => 'School Starter', 'description' => 'Fresh school trial',
            'billing_intervals' => [], 'features' => ['sis.students'], 'limits' => [], 'is_active' => true,
        ]);
    }
}
