<?php

namespace App\Domain\Sis\Support;

final class StudentLifecycleFingerprint
{
    /** @param array<string, mixed> $input */
    public function hash(string $transition, array $input): string
    {
        return hash('sha256', json_encode(
            $this->canonicalize([
                'transition' => $transition,
                'input' => $input,
            ]),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
        }

        ksort($value, SORT_STRING);
        foreach ($value as $key => $item) {
            $value[$key] = $this->canonicalize($item);
        }

        return $value;
    }
}
