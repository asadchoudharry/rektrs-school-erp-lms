import test from 'node:test';
import assert from 'node:assert/strict';
import {verifyConfigurationPortal} from './configuration-portal.mjs';
import {Blocked} from './evidence.mjs';
const keys=['configuration_sets','configuration_versions','approved_configuration_versions','reference_catalogs','selectable_reference_values','active_number_sequences','number_allocations','configuration_audit_receipts','active_guardian_portal_identities','active_student_portal_identities','guardian_linked_students','student_portal_enrollments'];
const good=Object.fromEntries(keys.map(k=>[k,1]));
test('requires complete independent configuration and portal totals',()=>{
 assert.deepEqual(verifyConfigurationPortal(good,structuredClone(good)),good);
 assert.throws(()=>verifyConfigurationPortal(good,null),Blocked);
 assert.throws(()=>verifyConfigurationPortal(good,{...good,number_allocations:2}));
 assert.throws(()=>verifyConfigurationPortal(good,{...good,unplanned_metric:0}));
});
