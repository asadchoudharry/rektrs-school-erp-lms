<?php

use App\Domain\AcademicOperations\Support\GradeCalculator;

test('grade calculator uses scaled integers and inclusive boundaries', function (): void {
    $calculator = new GradeCalculator();
    $bands = [
        ['code' => 'A+', 'min_basis_points' => 9000, 'points_scaled' => 400],
        ['code' => 'A', 'min_basis_points' => 8000, 'points_scaled' => 360],
        ['code' => 'B', 'min_basis_points' => 7000, 'points_scaled' => 320],
        ['code' => 'F', 'min_basis_points' => 0, 'points_scaled' => 0],
    ];

    expect($calculator->calculate('90.00', '100.00', $bands))
        ->toMatchArray([
            'marks_scaled' => 9000,
            'maximum_marks_scaled' => 10000,
            'percentage_basis_points' => 9000,
            'grade_code' => 'A+',
            'grade_points_scaled' => 400,
        ]);

    expect($calculator->calculate('89.99', '100.00', $bands))
        ->toMatchArray([
            'percentage_basis_points' => 8999,
            'grade_code' => 'A',
        ]);
});

test('grade calculator rejects excess marks and excessive precision', function (): void {
    $calculator = new GradeCalculator();
    $bands = [['code' => 'F', 'min_basis_points' => 0]];

    expect(fn () => $calculator->calculate('100.01', '100.00', $bands))
        ->toThrow(InvalidArgumentException::class, 'Marks cannot exceed maximum marks.');
    expect(fn () => $calculator->calculate('88.125', '100.00', $bands))
        ->toThrow(InvalidArgumentException::class, 'Marks must use at most two decimal places.');
});
