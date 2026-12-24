# Role and permission catalogue

The Smart School install schema contains **6 staff role records**, **30
permission groups**, **244 permission categories**, and **466 role-permission
assignments**. The observed staff roles are Admin, Teacher, Accountant,
Librarian, Receptionist, and Super Admin. Student and parent/guardian access is
implemented through separate portal controllers and tables rather than those
six staff-role records.

The new platform defines **28 role template/groups**. Mapping these templates to
legacy permissions is contextual: the evidence is now present, while
institution/campus/class/child scope and runtime policy behavior still require
verification.

| Role template/group | Evidence | Status |
| --- | --- | --- |
| Platform Super Admin | Master rebuild specification | specified; source verification pending |
| Platform Support Agent | Master rebuild specification | specified; source verification pending |
| Tenant Owner | Master rebuild specification | specified; source verification pending |
| Institution/Organization Admin | Master rebuild specification | specified; source verification pending |
| Campus/Branch Admin | Master rebuild specification | specified; source verification pending |
| Principal/Rector/Dean/Director | Master rebuild specification | specified; source verification pending |
| Registrar/Academic Administrator | Master rebuild specification | specified; source verification pending |
| Head of Department/Program Coordinator | Master rebuild specification | specified; source verification pending |
| Admission Officer/Front Desk | Master rebuild specification | specified; source verification pending |
| Finance Manager/Accountant/Bursar/Cashier/Auditor | Master rebuild specification | specified; source verification pending |
| HR Manager/Payroll Officer | Master rebuild specification | specified; source verification pending |
| Teacher/Instructor/Tutor/Teaching Assistant/Substitute | Master rebuild specification | specified; source verification pending |
| Examination Controller/Invigilator | Master rebuild specification | specified; source verification pending |
| Librarian | Master rebuild specification | specified; source verification pending |
| Transport Manager/Dispatcher/Driver/Attendant | Master rebuild specification | specified; source verification pending |
| Hostel Manager/Warden | Master rebuild specification | specified; source verification pending |
| Inventory/Procurement/Store/Asset Officer | Master rebuild specification | specified; source verification pending |
| Counselor/Nurse/Doctor/Safeguarding Officer | Master rebuild specification | specified; source verification pending |
| Security/Visitor Desk | Master rebuild specification | specified; source verification pending |
| IT Administrator/Helpdesk Agent | Master rebuild specification | specified; source verification pending |
| Student/Learner | Master rebuild specification | specified; source verification pending |
| Parent/Guardian/Sponsor | Master rebuild specification | specified; source verification pending |
| Alumni | Master rebuild specification | specified; source verification pending |
| Corporate L&D Manager/Supervisor/Employee Learner | Master rebuild specification | specified; source verification pending |
| Agency/Franchise Owner/Branch Operator | Master rebuild specification | specified; source verification pending |
| Vendor/Service Provider | Master rebuild specification | specified; source verification pending |
| Government/Regulator/Accreditation Auditor | Master rebuild specification | specified; source verification pending |
| Custom tenant-defined role | Master rebuild specification | specified; source verification pending |

## Rewards permissions

Institution administrators: rewards.points.read, rewards.points.award, rewards.badges.read, rewards.badges.manage, rewards.badges.award, rewards.leaderboard.read. Teachers: rewards.points.award and rewards.badges.award only for active assigned sections. Explicit membership permissions remain mandatory; no existing membership is automatically elevated. Other roles have no rewards authority in this slice.
