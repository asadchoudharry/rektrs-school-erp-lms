import { readFileSync } from 'node:fs';
import { query } from './sql.mjs';
import { Blocked, requireProof } from './evidence.mjs';

export const operationsQuery=readFileSync(new URL('../../apps/platform/tests/Fixtures/acceptance-operations.sql',import.meta.url),'utf8');
const positive=['employees','active_employees','approved_leave','approved_payroll_runs','approved_payroll_entries',
 'library_items','returned_loans','inventory_items','inventory_movements','inventory_receipts','inventory_issues'];
const zero=['leave_errors','payroll_errors','loan_errors','library_state_errors','stock_errors'];
const counts=[...positive,...zero,'pending_leave','payroll_review','open_loans','below_reorder'];
const amounts=['approved_leave_minutes','loan_fines_minor'];
const maps={payroll_totals:['gross_minor','deduction_minor','net_minor'],stock_by_unit:['quantity','net_movement']};
const decimal=x=>typeof x==='string'&&/^(0|[1-9][0-9]*)$/.test(x);
function exactKeys(a,keys){return a&&typeof a==='object'&&!Array.isArray(a)&&JSON.stringify(Object.keys(a).sort())===JSON.stringify([...keys].sort());}
export function verifyOperations(actual,expected){
 if(!expected) throw new Blocked('Signed independent operations totals missing');
 const keys=[...counts,...amounts,...Object.keys(maps)];
 requireProof(exactKeys(actual,keys)&&exactKeys(expected,keys),'Operations metric coverage mismatch');
 for(const k of counts) requireProof(Number.isSafeInteger(actual[k])&&actual[k]>=0&&actual[k]===expected[k],'Operations count mismatch: '+k);
 for(const k of amounts) requireProof(decimal(actual[k])&&actual[k]===expected[k],'Operations amount mismatch: '+k);
 for(const k of positive) requireProof(actual[k]>0,'Missing operations journey: '+k);
 for(const k of zero) requireProof(actual[k]===0,'Operations invariant failed: '+k);
 requireProof(BigInt(actual.approved_leave_minutes)>0n,'No approved leave minutes');
 for(const [name,fields] of Object.entries(maps)){
 const groups=Object.keys(actual[name]??{});
 requireProof(groups.length>0&&exactKeys(expected[name],groups)&&exactKeys(actual[name],groups),'Operations group coverage mismatch: '+name);
 for(const group of groups){
 const row=actual[name][group],want=expected[name][group];
 requireProof(exactKeys(row,fields)&&exactKeys(want,fields),'Operations group fields mismatch');
 for(const field of fields) requireProof(decimal(row[field])&&row[field]===want[field],'Operations grouped amount mismatch');
 if(name==='payroll_totals') requireProof(BigInt(row.gross_minor)-BigInt(row.deduction_minor)===BigInt(row.net_minor),'Payroll arithmetic mismatch');
 else requireProof(row.quantity===row.net_movement,'Zero-opening stock reconciliation failed');
 }
 }
 requireProof(actual.active_employees<=actual.employees&&actual.below_reorder<=actual.inventory_items,'Operations subset mismatch');
 return actual;
}
export function reconcileOperations(tenant,expected,target=null){
 if(!expected) throw new Blocked('Signed independent operations totals missing');
 return verifyOperations(query(tenant,operationsQuery,target),expected);
}
