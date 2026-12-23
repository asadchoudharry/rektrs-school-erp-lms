<?php

use App\Domain\AcademicOperations\Support\GradeCalculator;

test('grade calculator uses scaled integers and inclusive boundaries', function (): void {
    $calculator = new GradeCalculator;
    $bands = [
        ['code' => 'GRADE_A', 'min_basis_points' => 9000, 'points_scaled' => 400],
        ['code' => 'GRADE_B', 'min_basis_points' => 8000, 'points_scaled' => 360],
        ['code' => 'GRADE_C', 'min_basis_points' => 7000, 'points_scaled' => 320],
        ['code' => 'GRADE_F', 'min_basis_points' => 0, 'points_scaled' => 0],
    ];

    expect($calculator->calculate('90.00', '100.00', $bands))
        ->toMatchArray([
            'marks_scaled' => 9000,
            'maximum_marks_scaled' => 10000,
            'percentage_basis_points' => 9000,
            'grade_code' => 'GRADE_A',
            'grade_points_scaled' => 400,
        ]);

    expect($calculator->calculate('89.99', '100.00', $bands))
        ->toMatchArray([
            'percentage_basis_points' => 8999,
            'grade_code' => 'GRADE_B',
        ]);
});

test('grade calculator rejects excess marks and excessive precision', function (): void {
    $calculator = new GradeCalculator;
    $bands = [['code' => 'GRADE_F', 'min_basis_points' => 0]];

    expect(fn () => $calculator->calculate('100.01', '100.00', $bands))
        ->toThrow(InvalidArgumentException::class, 'Marks cannot exceed maximum marks.');
    expect(fn () => $calculator->calculate('88.125', '100.00', $bands))
        ->toThrow(InvalidArgumentException::class, 'Marks must use at most two decimal places.');
});

test('grade calculator handles zero marks and unsorted synthetic grade bands', function (): void {
    $calculator = new GradeCalculator;
    $bands = [
        ['code' => 'GRADE_F', 'min_basis_points' => 0],
        ['code' => 'GRADE_A', 'min_basis_points' => 9000, 'points_scaled' => 400],
        ['code' => 'GRADE_C', 'min_basis_points' => 7000, 'points_scaled' => 320],
    ];

    expect($calculator->calculate('0.00', '100.00', $bands))
        ->toMatchArray([
            'marks_scaled' => 0,
            'maximum_marks_scaled' => 10000,
            'percentage_basis_points' => 0,
            'grade_code' => 'GRADE_F',
            'grade_points_scaled' => 0,
        ]);

    expect($calculator->calculate('90.00', '100.00', $bands))
        ->toMatchArray(['grade_code' => 'GRADE_A', 'grade_points_scaled' => 400]);
});

test('grade calculator rejects invalid maximum, negative marks and missing zero band', function (): void {
    $calculator = new GradeCalculator;

    expect(fn () => $calculator->calculate('0.00', '0.00', [
        ['code' => 'GRADE_F', 'min_basis_points' => 0],
    ]))->toThrow(InvalidArgumentException::class, 'Maximum marks must be greater than zero.');

    expect(fn () => $calculator->calculate('-0.01', '100.00', [
        ['code' => 'GRADE_F', 'min_basis_points' => 0],
    ]))->toThrow(InvalidArgumentException::class, 'Marks must use at most two decimal places.');

    expect(fn () => $calculator->calculate('10.00', '100.00', [
        ['code' => 'GRADE_A', 'min_basis_points' => 9000],
    ]))->toThrow(InvalidArgumentException::class, 'The grade scale must include a zero-percent band.');
});
