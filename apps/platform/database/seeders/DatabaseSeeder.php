<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (config('onboarding.self_service')) {
            $this->call(SelfServicePlanSeeder::class);
        }
    }
}
