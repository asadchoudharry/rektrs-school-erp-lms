# Flutter screen/API map

- Flutter manifest: `schoolapp`, version **5.0.0+1**, Dart SDK constraint **^3.8.1**
- Dart files under `lib`: **169**
- Screen files: **89**
- Modular API service files: **28**
- Direct service calls detected in screens: **206**

This static map must be verified against a running legacy API after the core application and a sanitized database are supplied.

| Screen | Detected service calls | Persona | Status |
| --- | --- | --- | --- |
| screens/about_school_page.dart | EnterpriseApiService.getSchoolDetails | student/parent; role verification pending | discovered |
| screens/add_document_page.dart | ApiService.uploadDocument, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/add_edit_assignment_page.dart | ApiService.addEditDailyAssignment, ApiService.getSubjectList, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/add_edit_daily_assignment_page.dart | ApiService.addEditDailyAssignment, ApiService.getDailyAssignments, AuthService.getStudentId, HomeworkApi.getSubjectList, LessonApi.getSyllabusSubjects | student/parent; role verification pending | discovered |
| screens/add_timeline_page.dart | ApiService.addEditTimeline, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/add_visitor_page.dart | ApiService.addVisitor, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/attendance_page.dart | ApiService.getAttendance, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/behaviour_comments_page.dart | ApiService.addIncidentComment, ApiService.deleteIncidentComment, ApiService.getIncidentComments, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/calendar_todo_page.dart | AuthService.getStudentId, AuthService.getUserId, PendingTasksApi.addTask, PendingTasksApi.getPendingTasks, PendingTasksApi.markTask, PendingTasksApi.updateTaskStatus | student/parent; role verification pending | discovered |
| screens/cbse_exam_result_page.dart | ApiService.getCBSEExamResult, ApiService.getCBSEExamTimetable, AuthService.getStudentSessionId | student/parent; role verification pending | discovered |
| screens/cbse_exam_schedule_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/change_password_page.dart | ProfileApi.changePassword | student/parent; role verification pending | discovered |
| screens/complete_assignment_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/course_detail_page.dart | ApiService.addCourseRating, ApiService.getCourseCurriculum, ApiService.getCourseDetail, ApiService.getCourseReviews, AuthService.getStudentId, CourseApi.deleteCertificateFile, CourseApi.downloadCertificate | student/parent; role verification pending | discovered |
| screens/course_payment_page.dart | AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/course_performance_page.dart | ApiService.getCourseCurriculum, ApiService.getCourseDetail, ApiService.getLessonAttachments, ApiService.updateCourseProgress, AuthService.getStudentId, CourseApi.deleteCertificateFile, CourseApi.downloadCertificate | student/parent; role verification pending | discovered |
| screens/daily_assignment_page.dart | ApiService.deleteDailyAssignment, ApiService.getDailyAssignments, AuthService.getStudentId, AuthService.getToken, AuthService.getUserProfile | student/parent; role verification pending | discovered |
| screens/dashboard_page.dart | ApiService.getNoticeBoard, ApiService.verifyAddon, AuthService.logout, ProfileApi.getUserProfile | student/parent; role verification pending | discovered |
| screens/document_viewer_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/download_center_page.dart | ApiService.getDownloadsLinks, ApiService.getVideoTutorial, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/edit_profile_page.dart | ProfileApi.updateProfile | student/parent; role verification pending | discovered |
| screens/edit_timeline_page.dart | ApiService.addEditTimeline, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/enterprise_download_center_page.dart | ApiService.getDownloadsLinks, ApiService.getVideoTutorial, AuthService.getStudentId, EnterpriseApiService.getDownloadsLinks, EnterpriseApiService.getVideoTutorial | student/parent; role verification pending | discovered |
| screens/enterprise_fees_page.dart | AuthService.getStudentId, FeesApi.getFees, FeesApi.getOfflineBankPayments, FeesApi.getProcessingFees | student/parent; role verification pending | discovered |
| screens/exam_result_page.dart | ApiService.getExamResult, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/exam_schedule_page.dart | ApiService.getExamSchedule | student/parent; role verification pending | discovered |
| screens/exam_taking_page.dart | AuthService.getStudentId, CourseApi.getQuestionByQuizId, OnlineExamApi.getOnlineExamQuestion, OnlineExamApi.saveOnlineExamWithAttachments | student/parent; role verification pending | discovered |
| screens/examination_page.dart | ApiService.getExamList, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/fees/fee_logic.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/fees/widgets/fee_card.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/fees/widgets/multi_fee_payment_dialog.dart | AuthService.getUserProfile, FeesApi.getFeesDiscount, FeesApi.payMultipleFees, FeesApi.payMultipleFeesV2 | student/parent; role verification pending | discovered |
| screens/fees/widgets/offline_payment_card.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/fees/widgets/processing_fee_card.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/fees_page.dart | AuthService.getStudentId, FeesApi.getFees, FeesApi.getOfflineBankPayments, FeesApi.getProcessingFees | student/parent; role verification pending | discovered |
| screens/forgot_password_page.dart | AuthApi.forgotPassword | student/parent; role verification pending | discovered |
| screens/gmeet_live_classes_page.dart | ApiService.getGmeetLiveClasses, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/homework_page.dart | ApiService.getHomework, ApiService.getHomeworkById, ApiService.submitHomework, AuthService.getToken, AuthService.getUserProfile | student/parent; role verification pending | discovered |
| screens/hostel_page.dart | AuthService.getStudentId, HostelApi.getHostelList | student/parent; role verification pending | discovered |
| screens/leave_list_page.dart | ApiService.deleteLeave, ApiService.getLeaveList, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/leave_page.dart | ApiService.addLeave, ApiService.getLeaveList, ApiService.updateLeave, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/lesson_detail_page.dart | AuthService.getStudentId, LessonApi.getLessonTopics, LessonApi.getSyllabusSubjects | student/parent; role verification pending | discovered |
| screens/lesson_page.dart | AuthService.getStudentId, LessonApi.getLessonPlan | student/parent; role verification pending | discovered |
| screens/lesson_plan_detail_page.dart | AuthService.getStudentId, AuthService.getUserProfile, LessonApi.deleteForumComment, LessonApi.getForumComments, LessonApi.getSyllabus, LessonApi.saveForumComment | student/parent; role verification pending | discovered |
| screens/lesson_plan_page.dart | AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/library_page.dart | AuthService.getStudentId, LibraryApi.getBooks, LibraryApi.getIssuedBooks | student/parent; role verification pending | discovered |
| screens/login_page.dart | AuthService.isLoggedIn, AuthService.switchChild, NotificationService.registerCurrentToken | student/parent; role verification pending | discovered |
| screens/my_documents_page.dart | AuthService.getStudentId, DocumentApi.getDocuments | student/parent; role verification pending | discovered |
| screens/notice_board_page.dart | ApiService.getNoticeBoard | student/parent; role verification pending | discovered |
| screens/notification_debug_page.dart | NotificationService.registerCurrentToken | student/parent; role verification pending | discovered |
| screens/notification_page.dart | ApiService.getNoticeBoard | student/parent; role verification pending | discovered |
| screens/offline_payment_page.dart | FeesApi.getFeesDiscount, FeesApi.submitOfflinePayment | student/parent; role verification pending | discovered |
| screens/online_course/course_assessment_detail_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/online_course/course_assessment_taking_page.dart | AuthService.getStudentId, QuizApi.saveOnlineCourseExam, QuizApi.submitQuizAnswers | student/parent; role verification pending | discovered |
| screens/online_course/course_lesson_content_page.dart | ApiService.getLessonAttachments, ApiService.updateCourseProgress, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/online_course/online_course_assignment_page.dart | CourseApi.addCourseAssignmentSubmission | student/parent; role verification pending | discovered |
| screens/online_course/online_course_main_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/online_course/quiz_attempt_page.dart | AuthService.getUserProfile, QuizApi.getQuestionsByQuizId, QuizApi.submitQuizAnswers | student/parent; role verification pending | discovered |
| screens/online_course/quiz_list_page.dart | AuthService.getUserProfile, QuizApi.getCourseCurriculum | student/parent; role verification pending | discovered |
| screens/online_course/quiz_result_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/online_course_page.dart | ApiService.getCourseList, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/online_exam_detail_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/online_exam_page.dart | AuthService.getStudentId, OnlineExamApi.getOnlineExam | student/parent; role verification pending | discovered |
| screens/online_exam_result_page.dart | AuthService.getStudentId, OnlineExamApi.getOnlineExamResult | student/parent; role verification pending | discovered |
| screens/online_examination_page.dart | AuthService.getStudentId, OnlineExamApi.getOnlineExam | student/parent; role verification pending | discovered |
| screens/payment_success_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/payment_webview_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/pdf_viewer_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/pending_tasks_page.dart | AuthService.getStudentId, AuthService.getUserId, PendingTasksApi.addTask, PendingTasksApi.deleteTask, PendingTasksApi.getPendingTasks, PendingTasksApi.markTask, PendingTasksApi.updateTaskStatus | student/parent; role verification pending | discovered |
| screens/profile_page.dart | ApiService.getImageUrl, ProfileApi.getUserProfile | student/parent; role verification pending | discovered |
| screens/report_card_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/school_verification_blocked_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/settings_page.dart | ApiService.forgotPassword, ApiService.testApiConnectivity, CurrencyApi.getCurrencyList, CurrencyApi.updateStudentCurrency, CurrencyApi.updateStudentLanguage | student/parent; role verification pending | discovered |
| screens/splash_screen.dart | AuthService.isLoggedIn | student/parent; role verification pending | discovered |
| screens/student_behaviour_page.dart | AuthService.getStudentId, StudentBehaviourApi.getStudentBehaviour | student/parent; role verification pending | discovered |
| screens/subjects_page.dart | AuthService.getStudentId, HomeworkApi.getSubjectList, LessonApi.getSyllabusSubjects | student/parent; role verification pending | discovered |
| screens/syllabus_detail_page.dart | ApiService.getForumMessage, ApiService.getSyllabus, ApiService.saveComment, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/syllabus_status_page.dart | ApiService.getSyllabusStatus, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/teacher_review_page.dart | ApiService.getImageUrl, AuthService.getStudentId, AuthService.getUserId, TeacherApi.addStaffRating, TeacherApi.getTeachersForReview | student/parent; role verification pending | discovered |
| screens/teachers_page.dart | ApiService.getTeachersList, AuthService.getClassId, AuthService.getSectionId, AuthService.getStudentId, AuthService.getUserId | student/parent; role verification pending | discovered |
| screens/timeline_page.dart | ApiService.deleteTimeline, ApiService.getTimeLineStatus, ApiService.getTimeline, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/timetable_page.dart | AuthService.getStudentId, TimetableApi.getClassSchedule | student/parent; role verification pending | discovered |
| screens/transport_routes_page.dart | AuthService.getStudentId, TransportApi.getTransportRoutes | student/parent; role verification pending | discovered |
| screens/upload_document_page.dart | ApiService.uploadDocument, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/url_page.dart | ApiService.getAppConfiguration, ApiService.verifySchoolRegistration | student/parent; role verification pending | discovered |
| screens/video_tutorials_page.dart | ApiService.getCourseList, ApiService.testCourseApiConnectivity, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/visitor_book_page.dart | AuthService.getStudentId, CommunicationApi.getVisitors | student/parent; role verification pending | discovered |
| screens/visitors_page.dart | ApiService.getVisitors, AuthService.getStudentId | student/parent; role verification pending | discovered |
| screens/youtube_video_player_page.dart | No direct service call; inspect provider/widget/navigation dependencies | student/parent; role verification pending | discovered |
| screens/zoom_live_classes_page.dart | ApiService.getZoomLiveClasses, AuthService.getStudentId | student/parent; role verification pending | discovered |
