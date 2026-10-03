# Fresh SaaS school setup

The application starts new schools with a fresh tenant scope. Never import old
students, households, guardians, relationships or enrollments. Supplied legacy
files describe features/schema only. No real legacy school data has been imported.

Use normal Laravel schema migrations for a new PostgreSQL database. Provision
the platform owner through the existing MFA/bootstrap workflow, then create a
school through the authorized platform tenant endpoint. Provisioning creates
only its tenant, institution, campus, subscription, entitlements, onboarding
evidence and audit records. No learner or family records are seeded.

New onboarding runs use `data_setup_mode=fresh_start`. Seven steps apply:

1. Organization — generated during provisioning.
2. Region and locale — generated during provisioning.
3. Commercial contract — generated during provisioning.
4. Fresh database — server verifies zero learner/family/enrollment/import rows.
5. Owner identity — authenticated operator records verified setup evidence.
6. Academic setup — configure the new school's sessions/classes/curriculum.
7. Launch readiness — record operational ownership and current readiness.

Fresh-database evidence is system generated and cannot be supplied manually.
Activation request and independent approval recheck exact completed step keys,
zero blockers and current empty-data evidence. No legacy import plan is needed.
After activation, create new records through native admissions/enrollment and
other authorized workflows. Normal ongoing school records do not need to remain
empty. Legacy onboarding plans, Smart School import batches and privileged SIS
executors reject fresh tenants, including after activation.

Historical onboarding rows retain their previous contract; the migration does
not convert, delete or copy their data. No database/volume is dropped or reset.
The SaaS Admin setup card is a source preview, not proof of authenticated
activation. Canonical runtime, live Dokploy smoke, owner/role browser acceptance
and recovery evidence must be reported separately. Production remains NO-GO
until its required gates pass.
