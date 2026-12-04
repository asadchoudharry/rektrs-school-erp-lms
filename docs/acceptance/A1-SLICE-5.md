# A1 slice 5 — settings and portals

G02/G06 now require expected_configuration_portal_metrics. Independent SQL reconciles governed configuration sets/versions, selectable reference values, numbering sequences/allocations, audit receipts and guardian/student portal identities with linked learners/enrollments. The Pest test creates only synthetic tenant settings and portal identities through LinkSisPortalIdentity, then switches tenant context to verify isolation. No legacy imports, new UI or invented PreSkool elements. Existing authenticated browser journeys remain required.

Node: node --test scripts/acceptance/configuration-portal.test.mjs. Pest: AcceptanceConfigurationPortalReconciliationTest.php.
