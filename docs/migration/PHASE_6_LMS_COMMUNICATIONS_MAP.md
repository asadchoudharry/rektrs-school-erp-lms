# Smart School 7.2 to Phase 6 learning map

This map preserves authorized legacy identifiers for reconciliation while
normalizing learning, live-class and communication data into tenant-owned
aggregates.

| Legacy source | New target | Migration decision |
| --- | --- | --- |
| `online_courses` | `lms_courses` | Create immutable course version identity; calculate content checksum |
| `online_course_section` | `lms_course_sections` | Preserve order and release date under one course version |
| `online_course_lesson`, `online_course_lesson_attachment` | `lms_learning_items` | Normalize content kind, storage reference, checksum and retention |
| `online_course_start_date`, class-section links | `lms_enrollments` | Resolve student/course/session and generate stable enrollment key |
| `online_course_assignment` | `lms_assignments` | Preserve due date, attempt limit and rubric evidence |
| `online_course_assignment_submit`, evaluation | `lms_submissions`, `lms_gradebook_entries` | Preserve attempts; convert scores to integer basis points |
| `online_course_quiz`, exam/question tables | `lms_quizzes` | Freeze question-bank checksum per published quiz version |
| `student_quiz_status`, exam attempts/results | `lms_quiz_attempts`, `lms_gradebook_entries` | Preserve attempt number, response checksum and score |
| `course_progress` | `lms_enrollments.progress_basis_points` | Recalculate only after item identity reconciliation |
| `conferences`, `gmeet`, settings | `live_provider_profiles`, `live_class_sessions` | Provider adapter with secret reference; hash external meeting identity |
| `conferences_history`, `gmeet_history` | `live_class_attendance_events` | Import replay-safe join/leave evidence and review unmatched participants |
| Course comments/discussions | `learning_discussions`, `learning_discussion_posts` | Apply moderation policy and checksum every post |
| Notices, push/SMS/WhatsApp events | `communication_campaigns` | Normalize audience, channel, consent, quiet hours and content checksum |
| Provider delivery callbacks | `communication_deliveries` | Retain hashed destination, provider receipt state and timestamps |
| SCORM archives and lesson launch metadata | `learning_artifacts`, `lms_interoperability_packages` | Quarantine archive, validate manifest, checksum content and require tenant storage prefix |
| xAPI/LRS activity exports | `lms_xapi_statements` | Preserve stable statement key, pseudonymous actor/object hashes and integer score evidence |
| External learning tools | `lms_lti_tool_registrations`, `lms_lti_launches` | Normalize as LTI 1.3 registrations; store secret reference only and reject nonce replay |
| Course comment review history | `learning_discussion_moderation_events` | Preserve append-only decision, reason and evidence checksum |
| Online course certificates | `learning_certificate_templates`, `learning_certificate_issuances` | Separate template publication and issuance; link published grade evidence and verification hash |
| Course files, submissions, certificates, recordings | `learning_artifacts` | Tenant-prefixed path, checksum, retention class, expiry and artifact purpose |
| Notification retries and realtime activity | `communication_delivery_attempts`, `learning_realtime_events` | Preserve attempt identity, request/receipt hashes, audience policy and expiry |

## Blocking review reasons

- Missing course, section, assignment, live-session or campaign parent
- Duplicate enrollment, submission, quiz, provider session or attendance event
  identity
- Score outside integer basis-point range `0..10000`
- Invalid content, payload or message checksum
- Campaign without a unique non-empty channel list or consent basis
- Raw destination, join URL, recording URL or other direct identifier
- Delivery destination without a 64-character hash
- Interoperability package without a course/artifact parent or valid manifest checksum
- Duplicate xAPI statement, LTI nonce/launch, moderation, certificate, artifact,
  delivery-attempt or realtime identity
- LTI/xAPI/certificate evidence containing a malformed pseudonymous hash
- Learning artifact outside its tenant prefix or outside the accepted size limit
- Realtime event without an approved audience policy or expiry

The sanitized sample intentionally contains blocking items so the review queue
and repeatable source fingerprint can be tested before real production data is
approved.
