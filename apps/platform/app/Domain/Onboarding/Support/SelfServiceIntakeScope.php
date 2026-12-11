<?php

namespace App\Domain\Onboarding\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class SelfServiceIntakeScope
{
    /**
     * @template TCallbackResult
     *
     * @param  Closure(): TCallbackResult  $callback
     */
    public static function run(string $kind, string $value, Closure $callback): mixed
    {
        $setting = match ($kind) {
            'key_hash' => preg_match('/^[a-f0-9]{64}$/D', $value) === 1 ? 'app.onboarding_key_hash' : null,
            'request_id' => Str::isUuid($value) ? 'app.onboarding_request_id' : null,
            default => null,
        };
        if ($setting === null) {
            throw new InvalidArgumentException('Invalid onboarding intake scope.');
        }

        return DB::transaction(function () use ($setting, $value, $callback): mixed {
            $previous = DB::selectOne('SELECT current_setting(?, true) AS value', [$setting])->value;
            DB::select('SELECT set_config(?, ?, true)', [$setting, $value]);

            try {
                return DB::transaction($callback);
            } finally {
                DB::select('SELECT set_config(?, ?, true)', [$setting, $previous ?? '']);
            }
        });
    }
}
