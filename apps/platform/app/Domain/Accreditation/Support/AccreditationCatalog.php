<?php

namespace App\Domain\Accreditation\Support;

/**
 * Starter quality frameworks are configurable starting points, not official
 * regulator standards or a substitute for jurisdiction-specific accreditation rules.
 */
final class AccreditationCatalog
{
    private const FRAMEWORKS = [
        'school_quality' => [
            'label' => 'School Quality Assurance',
            'description' => 'Starter framework for school governance, learning quality and learner protection.',
            'standards' => [
                'governance_leadership' => 'Governance and leadership',
                'curriculum_delivery' => 'Curriculum design and delivery',
                'assessment_integrity' => 'Assessment integrity',
                'learner_wellbeing' => 'Learner wellbeing and safeguarding',
                'staff_competence' => 'Staff qualifications and development',
                'campus_safety' => 'Campus safety and facilities',
                'family_engagement' => 'Family engagement',
            ],
        ],
        'early_years_quality' => [
            'label' => 'Early Years Quality Assurance',
            'description' => 'Starter framework for early childhood care, development and family partnership.',
            'standards' => [
                'child_safeguarding' => 'Child safeguarding and authorized handover',
                'development_observation' => 'Developmental observation and planning',
                'caregiver_competence' => 'Caregiver qualifications and supervision',
                'family_partnership' => 'Family partnership and consent',
                'learning_environment' => 'Learning environment and care routines',
            ],
        ],
        'higher_education_quality' => [
            'label' => 'Higher Education Quality Assurance',
            'description' => 'Starter framework for programme governance, research and student support.',
            'standards' => [
                'academic_governance' => 'Academic governance',
                'programme_design' => 'Programme design and learning outcomes',
                'research_integrity' => 'Research integrity and ethics',
                'student_support' => 'Student support and advising',
                'faculty_competence' => 'Faculty qualifications and development',
                'learning_resources' => 'Learning resources and facilities',
            ],
        ],
        'training_provider_quality' => [
            'label' => 'Training Provider Quality Assurance',
            'description' => 'Starter framework for training delivery and competency assessment.',
            'standards' => [
                'training_design' => 'Training design and delivery',
                'trainer_competence' => 'Trainer qualifications and supervision',
                'practical_assessment' => 'Practical assessment and verification',
                'learner_outcomes' => 'Learner outcomes and progression',
                'workplace_safety' => 'Workshop and workplace safety',
            ],
        ],
        'corporate_learning_quality' => [
            'label' => 'Corporate Learning Quality Assurance',
            'description' => 'Starter framework for workforce learning and compliance programmes.',
            'standards' => [
                'skills_alignment' => 'Skills and role alignment',
                'training_compliance' => 'Mandatory training compliance',
                'assessment_validity' => 'Assessment validity',
                'learning_effectiveness' => 'Learning effectiveness',
            ],
        ],
        'vocational_quality' => [
            'label' => 'Vocational and Technical Quality Assurance',
            'description' => 'Starter framework for occupational skills and practical training.',
            'standards' => [
                'occupational_standards' => 'Occupational standards alignment',
                'practical_competence' => 'Practical competency evidence',
                'workshop_safety' => 'Workshop and equipment safety',
                'employer_partnerships' => 'Employer and apprenticeship partnerships',
            ],
        ],
    ];

    /** @return list<array{code: string, label: string, description: string, standards: list<array{code: string, label: string}>}> */
    public static function frameworks(): array
    {
        $frameworks = [];

        foreach (self::FRAMEWORKS as $code => $framework) {
            $standards = [];
            foreach ($framework['standards'] as $standardCode => $label) {
                $standards[] = ['code' => $standardCode, 'label' => $label];
            }

            $frameworks[] = [
                'code' => $code,
                'label' => $framework['label'],
                'description' => $framework['description'],
                'standards' => $standards,
            ];
        }

        return $frameworks;
    }

    /** @return list<string> */
    public static function frameworkCodes(): array
    {
        return array_keys(self::FRAMEWORKS);
    }

    /** @return list<string> */
    public static function standardCodes(): array
    {
        $codes = [];
        foreach (self::FRAMEWORKS as $framework) {
            $codes = array_merge($codes, array_keys($framework['standards']));
        }

        return array_values(array_unique($codes));
    }

    public static function hasStandard(string $frameworkCode, string $standardCode): bool
    {
        return isset(self::FRAMEWORKS[$frameworkCode]['standards'][$standardCode]);
    }

    public static function frameworkLabel(string $frameworkCode): string
    {
        return self::FRAMEWORKS[$frameworkCode]['label'] ?? $frameworkCode;
    }

    public static function standardLabel(string $frameworkCode, string $standardCode): string
    {
        return self::FRAMEWORKS[$frameworkCode]['standards'][$standardCode] ?? $standardCode;
    }
}
