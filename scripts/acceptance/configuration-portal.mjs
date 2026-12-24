import {readFileSync} from 'node:fs';
import {query} from './sql.mjs';
import {Blocked,requireProof} from './evidence.mjs';
export const configurationPortalQuery=readFileSync(new URL('../../apps/platform/tests/Fixtures/acceptance-configuration-portal.sql',import.meta.url),'utf8');
const required=['configuration_sets','configuration_versions','approved_configuration_versions','reference_catalogs','selectable_reference_values','active_number_sequences','number_allocations','configuration_audit_receipts','active_guardian_portal_identities','active_student_portal_identities','guardian_linked_students','student_portal_enrollments'];
export function verifyConfigurationPortal(actual,expected){
 if(!expected)throw new Blocked('Signed configuration and portal totals missing');
 const keys=[...required].sort();
 requireProof(JSON.stringify(Object.keys(actual).sort())===JSON.stringify(keys)&&JSON.stringify(Object.keys(expected).sort())===JSON.stringify(keys),'Configuration/portal metric coverage mismatch');
 for(const k of keys)requireProof(Number.isSafeInteger(actual[k])&&actual[k]>=0&&actual[k]===expected[k],'Configuration/portal count mismatch: '+k);
 return actual;
}
export function reconcileConfigurationPortal(tenant,expected,target=null){
 if(!expected)throw new Blocked('Signed configuration and portal totals missing');
 return verifyConfigurationPortal(query(tenant,configurationPortalQuery,target),expected);
}
