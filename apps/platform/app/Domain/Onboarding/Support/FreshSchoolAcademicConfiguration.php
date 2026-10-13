<?php

namespace App\Domain\Onboarding\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class FreshSchoolAcademicConfiguration
{
    /** @return array<string, mixed> */
    public static function snapshot(string $tenantId): array
    {
        $institution = DB::table('institutions')->where('tenant_id', $tenantId)->first(['id', 'status']);
        $campus = DB::table('campuses')->where('tenant_id', $tenantId)->first(['id', 'institution_id', 'status']);
        $session = DB::table('academic_sessions')->where('tenant_id', $tenantId)
            ->first(['id', 'institution_id', 'campus_id', 'code', 'name', 'starts_on', 'ends_on', 'status', 'is_current']);
        $program = DB::table('academic_programs')->where('tenant_id', $tenantId)
            ->first(['id', 'institution_id', 'code', 'name', 'kind', 'status']);
        $invalid = $institution === null || $campus === null || $session === null || $program === null;
        if ($invalid) {
            self::reject();
        }
        if ($campus->institution_id !== $institution->id || $session->institution_id !== $institution->id
            || $session->campus_id !== $campus->id || $program->institution_id !== $institution->id
            || ! in_array($institution->status, ['onboarding', 'active'], true)
            || ! in_array($campus->status, ['onboarding', 'active'], true)
            || $session->status !== 'active' || ! (bool) $session->is_current
            || $program->status !== 'active' || $program->kind !== 'school'
            || (string) $session->ends_on <= (string) $session->starts_on
            || DB::table('academic_sessions')->where('tenant_id', $tenantId)->count() !== 1
            || DB::table('academic_programs')->where('tenant_id', $tenantId)->count() !== 1) {
            self::reject();
        }

        $classes = DB::table('academic_classes')->where('tenant_id', $tenantId)
            ->orderBy('sequence')->orderBy('code')->get(['id', 'academic_program_id', 'code', 'name', 'sequence', 'status']);
        $sections = DB::table('academic_sections')->where('tenant_id', $tenantId)
            ->orderBy('academic_class_id')->orderBy('code')
            ->get(['id', 'academic_class_id', 'campus_id', 'code', 'name', 'capacity', 'status']);
        if ($classes->isEmpty() || $sections->isEmpty() || $classes->count() > 12 || $sections->count() > 48) {
            self::reject();
        }
        $structure = [];
        $linkedSections = 0;
        foreach ($classes as $class) {
            if ($class->academic_program_id !== $program->id || $class->status !== 'active') {
                self::reject();
            }
            $ownedSections = [];
            foreach ($sections as $section) {
                if ($section->academic_class_id !== $class->id) {
                    continue;
                }
                if ($section->campus_id !== $campus->id || $section->status !== 'active') {
                    self::reject();
                }
                $ownedSections[] = [
                    'id' => (string) $section->id, 'code' => (string) $section->code,
                    'name' => (string) $section->name,
                    'capacity' => $section->capacity === null ? null : (int) $section->capacity,
                ];
                $linkedSections++;
            }
            if ($ownedSections === []) {
                self::reject();
            }
            $structure[] = [
                'id' => (string) $class->id, 'code' => (string) $class->code,
                'name' => (string) $class->name, 'sequence' => (int) $class->sequence,
                'sections' => $ownedSections,
            ];
        }
        if ($linkedSections !== $sections->count()) {
            self::reject();
        }

        return [
            'tenant_id' => $tenantId,
            'institution_id' => (string) $institution->id,
            'campus_id' => (string) $campus->id,
            'session' => [
                'id' => (string) $session->id, 'code' => (string) $session->code,
                'name' => (string) $session->name, 'starts_on' => (string) $session->starts_on,
                'ends_on' => (string) $session->ends_on, 'status' => (string) $session->status,
                'is_current' => (bool) $session->is_current,
            ],
            'program' => [
                'id' => (string) $program->id, 'code' => (string) $program->code,
                'name' => (string) $program->name, 'kind' => (string) $program->kind,
                'status' => (string) $program->status,
            ],
            'classes' => $structure,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    public static function summary(array $snapshot): array
    {
        return [
            'session' => $snapshot['session'], 'program' => $snapshot['program'],
            'classes' => $snapshot['classes'], 'class_count' => count($snapshot['classes']),
            'section_count' => array_sum(array_map(
                static fn (array $item): int => count($item['sections']), $snapshot['classes'],
            )),
        ];
    }

    private static function reject(): never
    {
        throw ValidationException::withMessages([
            'academic_setup' => 'A valid current academic session, school program, active classes and campus sections are required.',
        ]);
    }
}
