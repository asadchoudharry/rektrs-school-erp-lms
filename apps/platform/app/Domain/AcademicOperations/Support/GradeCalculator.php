<?php

namespace App\Domain\AcademicOperations\Support;

use InvalidArgumentException;

final class GradeCalculator
{
    private const SCALE = 100;

    /**
     * @param  list<array{code:string,min_basis_points:int,points_scaled?:int}>  $bands
     * @return array{marks_scaled:int,maximum_marks_scaled:int,percentage_basis_points:int,grade_code:string,grade_points_scaled:int}
     */
    public function calculate(string $marks, string $maximumMarks, array $bands): array
    {
        $marksScaled = $this->parseScaledDecimal($marks);
        $maximumScaled = $this->parseScaledDecimal($maximumMarks);

        if ($maximumScaled <= 0) {
            throw new InvalidArgumentException('Maximum marks must be greater than zero.');
        }

        if ($marksScaled > $maximumScaled) {
            throw new InvalidArgumentException('Marks cannot exceed maximum marks.');
        }

        $basisPoints = intdiv($marksScaled * 10000, $maximumScaled);
        $band = collect($bands)
            ->sortByDesc('min_basis_points')
            ->first(fn (array $candidate): bool => $basisPoints >= $candidate['min_basis_points']);

        if ($band === null) {
            throw new InvalidArgumentException('The grade scale must include a zero-percent band.');
        }

        return [
            'marks_scaled' => $marksScaled,
            'maximum_marks_scaled' => $maximumScaled,
            'percentage_basis_points' => $basisPoints,
            'grade_code' => $band['code'],
            'grade_points_scaled' => $band['points_scaled'] ?? 0,
        ];
    }

    private function parseScaledDecimal(string $value): int
    {
        $normalized = trim($value);

        if (! preg_match('/^\d{1,6}(?:\.\d{1,2})?$/', $normalized)) {
            throw new InvalidArgumentException('Marks must use at most two decimal places.');
        }

        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '');

        return ((int) $whole * self::SCALE)
            + (int) str_pad($fraction, 2, '0');
    }
}
