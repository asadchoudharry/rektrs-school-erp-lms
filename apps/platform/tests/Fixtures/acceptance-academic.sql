WITH attendance AS (
 SELECT r.id,r.present_count,r.absent_count,r.late_count,r.excused_count,
 count(e.id) FILTER (WHERE e.status IN ('present','remote')) AS present,
 count(e.id) FILTER (WHERE e.status='absent') AS absent,
 count(e.id) FILTER (WHERE e.status='late') AS late,
 count(e.id) FILTER (WHERE e.status IN ('excused','leave')) AS excused,
 count(e.id) AS entries,
 count(e.id) FILTER (WHERE n.id IS NULL OR n.academic_session_id IS DISTINCT FROM r.academic_session_id
 OR n.academic_section_id IS DISTINCT FROM r.academic_section_id OR n.campus_id IS DISTINCT FROM r.campus_id) AS scope_errors
 FROM attendance_registers r LEFT JOIN attendance_entries e ON e.attendance_register_id=r.id
 LEFT JOIN enrollments n ON n.id=e.enrollment_id WHERE r.status IN ('submitted','locked') GROUP BY r.id
), marks AS (
 SELECT r.*,a.maximum_marks_scaled,x.status AS exam_status,
 n.id AS visible_enrollment,n.academic_section_id AS enrollment_section,a.academic_section_id AS section_id,
 n.academic_session_id AS enrollment_session,x.academic_session_id AS session_id,
 (r.marks_scaled::bigint*10000)/NULLIF(a.maximum_marks_scaled,0) AS computed_bp,
 band.code AS computed_grade,band.points AS computed_points
 FROM assessment_results r JOIN exam_assessments a ON a.id=r.exam_assessment_id
 JOIN exams x ON x.id=a.exam_id LEFT JOIN enrollments n ON n.id=r.enrollment_id
 LEFT JOIN grade_scales g ON g.id=x.grade_scale_id
 LEFT JOIN LATERAL (
 SELECT b->>'code' AS code,COALESCE((b->>'points_scaled')::integer,0) AS points
 FROM jsonb_array_elements(g.bands) b
 WHERE (b->>'min_basis_points')::integer <= (r.marks_scaled::bigint*10000)/NULLIF(a.maximum_marks_scaled,0)
 ORDER BY (b->>'min_basis_points')::integer DESC LIMIT 1
 ) band ON true WHERE r.status<>'draft'
)
SELECT jsonb_build_object(
 'subject_offerings',(SELECT count(*) FROM subject_offerings),
 'scheduled_with_subject',(SELECT count(*) FROM timetable_entries WHERE status='scheduled' AND subject_offering_id IS NOT NULL),
 'timetable_scope_errors',(SELECT count(*) FROM timetable_entries t LEFT JOIN subject_offerings o ON o.id=t.subject_offering_id
 WHERE t.status='scheduled' AND t.subject_offering_id IS NOT NULL AND
 (o.id IS NULL OR o.academic_session_id IS DISTINCT FROM t.academic_session_id OR o.academic_section_id IS DISTINCT FROM t.academic_section_id)),
 'attendance_registers',(SELECT count(*) FROM attendance),
 'attendance_entries',(SELECT COALESCE(sum(entries),0) FROM attendance),
 'attendance_present',(SELECT COALESCE(sum(present),0) FROM attendance),
 'attendance_absent',(SELECT COALESCE(sum(absent),0) FROM attendance),
 'attendance_late',(SELECT COALESCE(sum(late),0) FROM attendance),
 'attendance_excused',(SELECT COALESCE(sum(excused),0) FROM attendance),
 'attendance_errors',(SELECT count(*) FROM attendance WHERE present_count<>present OR absent_count<>absent OR late_count<>late
 OR excused_count<>excused OR entries<>present+absent+late+excused OR scope_errors<>0),
 'approved_corrections',(SELECT count(*) FROM attendance_corrections WHERE status='approved'),
 'correction_checker_errors',(SELECT count(*) FROM attendance_corrections WHERE status='approved'
 AND (requested_by IS NULL OR approved_by IS NULL OR requested_by=approved_by OR approved_at IS NULL)),
 'exam_assessments',(SELECT count(*) FROM exam_assessments),
 'assessment_scope_errors',(SELECT count(*) FROM exam_assessments a JOIN exams x ON x.id=a.exam_id
 LEFT JOIN subject_offerings o ON o.id=a.subject_offering_id WHERE o.id IS NULL
 OR o.academic_session_id IS DISTINCT FROM x.academic_session_id OR o.academic_section_id IS DISTINCT FROM a.academic_section_id),
 'graded_results',(SELECT count(*) FROM marks WHERE attendance_status<>'absent'),
 'marks_total_scaled',(SELECT COALESCE(sum(marks_scaled),0)::text FROM marks),
 'result_errors',(SELECT count(*) FROM marks WHERE visible_enrollment IS NULL OR enrollment_section IS DISTINCT FROM section_id
 OR enrollment_session IS DISTINCT FROM session_id OR
 (attendance_status='absent' AND (marks_scaled IS NOT NULL OR percentage_basis_points IS NOT NULL OR grade_code IS NOT NULL OR grade_points_scaled IS NOT NULL))
 OR (attendance_status<>'absent' AND (computed_grade IS NULL OR marks_scaled IS NULL OR maximum_marks_scaled<=0
 OR marks_scaled>maximum_marks_scaled OR percentage_basis_points IS DISTINCT FROM computed_bp
 OR grade_code IS DISTINCT FROM computed_grade OR grade_points_scaled IS DISTINCT FROM computed_points))),
 'published_exams',(SELECT count(*) FROM exams WHERE status='published'),
 'published_results',(SELECT count(*) FROM marks WHERE exam_status='published' AND attendance_status<>'absent'),
 'publication_errors',(SELECT count(*) FROM exams x WHERE x.status='published' AND
 (x.marks_locked_by IS NULL OR x.approved_by IS NULL OR x.marks_locked_by=x.approved_by OR x.published_by IS NULL OR x.published_at IS NULL
 OR NOT EXISTS (SELECT 1 FROM result_publications p WHERE p.exam_id=x.id AND p.status='published' AND p.published_at IS NOT NULL)))
)::text;
