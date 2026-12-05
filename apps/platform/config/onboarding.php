<?php

return [
    'self_service' => env('SELF_SERVICE_ONBOARDING', false),
    'plan_codes' => ['school-starter'],
    'region' => 'pk-south',
    'currency' => 'PKR',
    'locale' => 'en-PK',
    'timezone' => 'Asia/Karachi',
    'claim_origin' => env('ONBOARDING_CLAIM_ORIGIN', env('APP_URL')),
];
