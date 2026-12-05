<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (config('onboarding.self_service')) {
            User::query()->firstOrCreate(['id' => config('onboarding.system_actor_id')], [
                'name' => 'Onboarding automation',
                'email' => 'onboarding-automation@service.invalid',
                'password' => Str::random(96),
                'platform_role' => 'platform_system',
                'status' => 'active',
            ]);
            $this->call(SelfServicePlanSeeder::class);
        }
    }
}
