<?php

use Illuminate\Support\Str;

if (! function_exists('cafeteriaMenuInput')) {
    /** @return array{name: string, request_key: string, status: string} */
    function cafeteriaMenuInput(): array
    {
        return [
            'name' => 'Lunch Menu',
            'request_key' => (string) Str::uuid7(),
            'status' => 'active',
        ];
    }
}
