<?php

return [
    'self_service' => env('SELF_SERVICE_ONBOARDING', false),
    'plan_codes' => ['school-starter'],
    'region' => 'pk-south',
    'currency' => 'PKR',
    'locale' => 'en-PK',
    'timezone' => 'Asia/Karachi',
    'system_actor_id' => env('ONBOARDING_SYSTEM_ACTOR_ID', '019b0000-0000-7000-8000-000000000001'),
    'claim_origin' => env('ONBOARDING_CLAIM_ORIGIN', env('APP_URL')),
];
