import type { SchoolSession } from "./school-session";
import type { SchoolRouteId } from "./school-routes";
import { hasSchoolAbility, schoolPermissionAbility } from "./school-route-access";

export function schoolRouteLoader(routeId: SchoolRouteId, session: SchoolSession): () => Promise<unknown> {
  const { sis, academic, admissionsFinance, learning, operations, studentCare, intelligence } = session.clients;
  const allowed = (permissionName: string) => hasSchoolAbility(session.abilities, schoolPermissionAbility(permissionName));
  const portal = allowed("sis.portal.self");
  const whenAllowed = <T>(isAllowed: boolean, load: () => Promise<T>): Promise<T | null> => isAllowed ? load() : Promise.resolve(null);

  const commandCenter = () => Promise.all([
    whenAllowed(allowed("sis.students.read"), () => sis.listStudents({ perPage: 10 })),
    whenAllowed(allowed("academic_operations.overview.read"), () => academic.getOverview()),
    whenAllowed(allowed("admissions.applications.read"), () => admissionsFinance.getAdmissionsOverview()),
    whenAllowed(allowed("finance.family_accounts.read") || portal, () => admissionsFinance.getFinanceOverview()),
    whenAllowed(allowed("lms.overview.read") || portal, () => learning.getLearningOverview()),
    whenAllowed(allowed("operations.overview.read"), () => operations.getOverview()),
    whenAllowed(allowed("student_care.overview.read") || portal, () => studentCare.getOverview()),
  ]);

  switch (routeId) {
    case "cafeteria":
      return async () => null; // The dedicated workspace owns its scoped API reads.
    case "rewards":
      return async () => null; // Dedicated workspace owns the cancellable reads.
    case "students":
      return () => whenAllowed(allowed("sis.students.read"), () => sis.listStudents({ perPage: 100 }));
    case "digital-id":
      return async () => null; // Dedicated workspace owns permission-scoped card and subject reads.
    case "academics":
      return () => whenAllowed(allowed("academics.structure.read"), () => sis.getAcademicStructure());
    case "admissions":
      return () => Promise.all([
        whenAllowed(allowed("admissions.applications.read"), () => admissionsFinance.getAdmissionsOverview()),
        whenAllowed(allowed("admissions.applications.read"), () => admissionsFinance.getAdmissionApplications({ perPage: 50 })),
      ]);
    case "finance":
      return () => Promise.all([
        whenAllowed(allowed("finance.family_accounts.read") || portal, () => admissionsFinance.getFinanceOverview()),
        whenAllowed(allowed("finance.family_accounts.read") || portal, () => admissionsFinance.getFamilyAccounts({ perPage: 50 })),
      ]);
    case "attendance":
      return () => Promise.all([
        whenAllowed(allowed("academic_operations.overview.read"), () => academic.getOverview()),
        whenAllowed(allowed("attendance.registers.read"), () => academic.getAttendance({ perPage: 100 })),
      ]);
    case "timetable":
      return () => Promise.all([
        whenAllowed(allowed("academic_operations.overview.read"), () => academic.getOverview()),
        whenAllowed(allowed("timetable.entries.read"), () => academic.getTimetable({ perPage: 100 })),
      ]);
    case "examinations":
      return () => Promise.all([
        whenAllowed(allowed("academic_operations.overview.read"), () => academic.getOverview()),
        whenAllowed(allowed("exams.read"), () => academic.getExamWorkspace({ perPage: 100 })),
      ]);
    case "lms":
      return () => Promise.all([
        whenAllowed(allowed("lms.overview.read") || portal, () => learning.getLearningOverview()),
        whenAllowed(allowed("lms.courses.read") || portal, () => learning.getLearningCourses({ perPage: 50 })),
        whenAllowed(allowed("lms.assessments.read") || portal, () => learning.getLearningAssessments()),
      ]);
    case "communications":
      return () => Promise.all([
        whenAllowed(allowed("lms.overview.read") || portal, () => learning.getLearningOverview()),
        whenAllowed(allowed("communications.campaigns.read") || portal, () => learning.getCommunicationCampaigns()),
      ]);
    case "hr":
      return () => Promise.all([
        whenAllowed(allowed("operations.overview.read"), () => operations.getOverview()),
        whenAllowed(allowed("operations.people.read"), () => operations.getPeople({ perPage: 100 })),
      ]);
    case "library":
      return () => Promise.all([
        whenAllowed(allowed("operations.overview.read"), () => operations.getOverview()),
        whenAllowed(allowed("operations.library.read"), () => operations.getLibrary({ perPage: 100 })),
      ]);
    case "transport":
      return () => Promise.all([
        whenAllowed(allowed("operations.overview.read"), () => operations.getOverview()),
        whenAllowed(allowed("operations.transport.read"), () => operations.getTransport()),
      ]);
    case "hostel":
      return () => Promise.all([
        whenAllowed(allowed("operations.overview.read"), () => operations.getOverview()),
        whenAllowed(allowed("operations.hostel.read"), () => operations.getHostel()),
      ]);
    case "inventory":
      return () => Promise.all([
        whenAllowed(allowed("operations.overview.read"), () => operations.getOverview()),
        whenAllowed(allowed("operations.inventory.read"), () => operations.getInventory({ perPage: 100 })),
      ]);
    case "student-care":
      return () => Promise.all([
        whenAllowed(allowed("student_care.overview.read") || portal, () => studentCare.getOverview()),
        whenAllowed(allowed("family_engagement.services.read") || portal, () => studentCare.getFamilyServices({ perPage: 50 })),
        whenAllowed(allowed("campus_safety.readiness.read") || portal, () => studentCare.getSafetyReadiness()),
        whenAllowed(allowed("wellbeing.support.read") || portal, () => studentCare.getWellbeingSupport()),
      ]);
    case "reports":
      return () => Promise.all([
        whenAllowed(allowed("academic_reports.read"), () => academic.getReportJobs({ perPage: 100 })),
        whenAllowed(allowed("analytics.metrics.read"), () => intelligence.getAnalytics()),
      ]);
    case "ai":
      return () => Promise.all([
        whenAllowed(allowed("intelligence.overview.read"), () => intelligence.getOverview()),
        whenAllowed(allowed("intelligence.risk_signals.read"), () => intelligence.getRiskSignals()),
        whenAllowed(allowed("intelligence.ai_governance.read"), () => intelligence.getAiGovernance()),
      ]);
    case "student":
    case "parent":
      return () => Promise.all([
        whenAllowed(portal, () => sis.getPortalView()),
        whenAllowed(portal, () => learning.getLearningOverview()),
        whenAllowed(portal, () => admissionsFinance.getFinanceOverview()),
        whenAllowed(portal, () => studentCare.getOverview()),
      ]);
    case "staff":
      return () => session.clients.operations.getStaffSelfService();
    case "teacher":
      return () => Promise.all([
        whenAllowed(allowed("academic_operations.overview.read"), () => academic.getOverview()),
        whenAllowed(allowed("attendance.registers.read"), () => academic.getAttendance({ perPage: 50 })),
        whenAllowed(allowed("timetable.entries.read"), () => academic.getTimetable({ perPage: 50 })),
        whenAllowed(allowed("lms.overview.read"), () => learning.getLearningOverview()),
      ]);
    case "principal":
    case "admin":
    case "dashboard":
      return commandCenter;
    case "settings":
      return async () => ({
        context: {
          tenantId: session.tenantId,
          institutionId: session.institutionId,
          campusId: session.campusId,
          academicSessionId: session.academicSessionId,
        },
        abilities: session.abilities,
        expiresAt: session.expiresAt,
      });
  }
}
