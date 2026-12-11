<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('executes independent academic reconciliation SQL under tenant scope', function (): void {
    runtimeTenantContext('a1-academic-reconciliation');

    $sql = file_get_contents(dirname(__DIR__).'/Fixtures/acceptance-academic.sql');
    expect($sql)->toBeString();

    $row = DB::selectOne((string) $sql);
    expect($row)->not->toBeNull();

    $metrics = json_decode((string) array_values((array) $row)[0], true, 512, JSON_THROW_ON_ERROR);

    expect($metrics)->toMatchArray([
        'subject_offerings' => 0,
        'attendance_registers' => 0,
        'attendance_entries' => 0,
        'attendance_errors' => 0,
        'exam_assessments' => 0,
        'assessment_scope_errors' => 0,
        'marks_total_scaled' => '0',
        'result_errors' => 0,
        'published_exams' => 0,
        'publication_errors' => 0,
    ]);
});
