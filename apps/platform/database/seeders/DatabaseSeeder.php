<?php

namespace Database\Seeders;

use App\Domain\Onboarding\Support\SystemActor;
use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (config('onboarding.self_service')) {
            SystemActor::run(static fn () => null);
            $this->call(SelfServicePlanSeeder::class);
        }
    }
}
