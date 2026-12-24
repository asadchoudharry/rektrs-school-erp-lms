import test from 'node:test';
import assert from 'node:assert/strict';
import { verifyOperations } from './operations.mjs';
const good={employees:1,active_employees:1,pending_leave:0,approved_leave:1,approved_leave_minutes:'60',leave_errors:0,
payroll_review:0,approved_payroll_runs:1,approved_payroll_entries:1,payroll_totals:{PKR:{gross_minor:'10000',deduction_minor:'1000',net_minor:'9000'}},payroll_errors:0,
library_items:1,open_loans:0,returned_loans:1,loan_errors:0,library_state_errors:0,loan_fines_minor:'0',
inventory_items:1,below_reorder:0,inventory_movements:2,inventory_receipts:1,inventory_issues:1,stock_by_unit:{EA:{quantity:'7',net_movement:'7'}},stock_errors:0};
test('matches exact independent operations totals',()=>{
 assert.deepEqual(verifyOperations(good,structuredClone(good)),good);
 assert.throws(()=>verifyOperations(good,null));
 assert.throws(()=>verifyOperations(good,{...good,approved_leave_minutes:'61'}));
 assert.throws(()=>verifyOperations(good,{...good,extra:0}));
});
test('rejects equal but invalid evidence',()=>{
 for(const patch of [{payroll_errors:1},{leave_errors:1},{loan_errors:1},{library_state_errors:1},{stock_errors:1},{returned_loans:0},{inventory_receipts:0},
 {payroll_totals:{PKR:{gross_minor:'10000',deduction_minor:'1000',net_minor:'8999'}}},
 {stock_by_unit:{EA:{quantity:'8',net_movement:'7'}}}]){
 const bad={...good,...patch};assert.throws(()=>verifyOperations(bad,bad));
 }
});
