# M1 teacher assignment authorization

Teachers may award points only when the selected tenant membership is active, has the explicit `rewards.points.award` permission, has role key `teacher`, and the target student's active enrollment belongs to a section with at least one active subject offering assigned to that teacher for the same tenant, institution, campus and academic session. Institution administrators retain the existing award permission path. Other roles are denied. Assignment is resolved from the authoritative `subject_offerings.teacher_user_id` field; no free-text assignment or new assignment store is introduced.

Pest coverage: assigned teacher succeeds; unassigned teacher denied; assignment to another section denied; inactive offering denied. Existing administrator and permission-denial cases remain. Supervisor must execute the target tests and canonical gate; source is not runtime-verified in this chat.
