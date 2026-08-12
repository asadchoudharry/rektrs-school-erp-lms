# Legacy database catalogue

Status: Smart School 7.2 install schema plus structural add-on evidence. This
is a complete install-schema catalogue, but not a sanitized production data
dump or a claim that every production customization has been observed.

- Core install tables: **196**
- Core 7.2 updater additions: **4**
- SQL files inspected from add-on installer/updater evidence: **83**
- Unique add-on table identifiers observed: **79**
- Every core table is listed in `core-table-catalog.csv`.
- Production record counts, balance reconciliation, orphan detection and
  custom schema drift remain gated on a sanitized production database.

| Module | Observed tables | Identifiers |
| --- | --- | --- |
| behaviour_records | 4 | `behaviour_settings`, `student_behaviour`, `student_incident_comments`, `student_incidents` |
| cbse_examination | 28 | `cbse_category`, `cbse_exam_assessment_types`, `cbse_exam_assessments`, `cbse_exam_class_sections`, `cbse_exam_grades`, `cbse_exam_grades_range`, `cbse_exam_observations`, `cbse_exam_student_subject_rank`, `cbse_exam_students`, `cbse_exam_timetable`, `cbse_exam_timetable_assessment_types`, `cbse_exams`, `cbse_marksheet_type`, `cbse_observation_class_section`, `cbse_observation_parameters`, `cbse_observation_subparameter`, `cbse_observation_term_student_subparameter`, `cbse_observation_terms`, `cbse_student_exam_ranks`, `cbse_student_subject_marks`, `cbse_student_subject_result`, `cbse_student_template_rank`, `cbse_template`, `cbse_template_admitcards`, `cbse_template_class_sections`, `cbse_template_term_exams`, `cbse_template_terms`, `cbse_terms` |
| gmeet_live_class | 5 | `gmeet`, `gmeet_history`, `gmeet_sections`, `gmeet_settings`, `gmeet_staff` |
| multi_branch | 1 | `multi_branch` |
| online_course | 29 | `aws_s3_settings`, `course_category`, `course_lesson_quiz_order`, `course_progress`, `course_quiz_answer`, `course_quiz_question`, `course_rating`, `guest`, `online_course_assignment`, `online_course_assignment_evaluation`, `online_course_assignment_submit`, `online_course_certificate_template`, `online_course_class_sections`, `online_course_exam`, `online_course_exam_attempts`, `online_course_exam_marks`, `online_course_exam_question`, `online_course_exam_result`, `online_course_lesson`, `online_course_lesson_attachment`, `online_course_payment`, `online_course_processing_payment`, `online_course_quiz`, `online_course_section`, `online_course_settings`, `online_course_start_date`, `online_course_tag`, `online_courses`, `student_quiz_status` |
| qr_code_attendance | 1 | `QR_code_settings` |
| quick_fees_create | 0 | No table DDL found |
| thermal_print | 1 | `thermal_print_settings` |
| two_factor_authentication | 2 | `google_authenticator`, `user_google_authenticate_codes` |
| whatsapp_messaging | 1 | `whatsapp_config` |
| zoom_live_class | 7 | `conference_sections`, `conference_staff`, `conferences`, `conferences_history`, `sch_settings`, `staff`, `zoom_settings` |
