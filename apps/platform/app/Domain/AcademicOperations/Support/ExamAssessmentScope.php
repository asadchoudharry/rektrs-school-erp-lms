<?php

namespace App\Domain\AcademicOperations\Support;

use App\Contracts\Tenancy\TenantContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class ExamAssessmentScope
{
    public function sections(): Builder
    {
        $context = app(TenantContext::class);

        return DB::table('academic_sections')
            ->where('academic_sections.tenant_id', $context->tenantId())
            ->where('academic_sections.campus_id', $context->campusId())
            ->whereIn('academic_sections.academic_class_id', DB::table('academic_classes')
                ->select('academic_classes.id')
                ->join('academic_programs', 'academic_programs.id', '=', 'academic_classes.academic_program_id')
                ->where('academic_classes.tenant_id', $context->tenantId())
                ->where('academic_programs.tenant_id', $context->tenantId())
                ->where('academic_programs.institution_id', $context->institutionId()))
            ->whereExists(function (Builder $query) use ($context): void {
                $query->selectRaw('1')
                    ->from('academic_sessions')
                    ->where('academic_sessions.id', $context->academicSessionId())
                    ->where('academic_sessions.tenant_id', $context->tenantId())
                    ->where('academic_sessions.institution_id', $context->institutionId())
                    ->whereColumn('academic_sessions.campus_id', 'academic_sections.campus_id');
            });
    }

    public function offerings(): Builder
    {
        $context = app(TenantContext::class);

        return DB::table('subject_offerings')
            ->where('subject_offerings.tenant_id', $context->tenantId())
            ->where('subject_offerings.academic_session_id', $context->academicSessionId())
            ->where('subject_offerings.status', 'active')
            ->whereIn('subject_offerings.academic_section_id', $this->sections()->select('academic_sections.id'))
            ->whereIn('subject_offerings.subject_id', DB::table('subjects')
                ->select('subjects.id')
                ->where('subjects.tenant_id', $context->tenantId())
                ->where('subjects.institution_id', $context->institutionId()));
    }
}
