import { spawnSync } from 'node:child_process';
import { Blocked, requireProof, uuid } from './evidence.mjs';

export const metricsQuery = String.raw`
SELECT jsonb_build_object(
 'students', (SELECT count(*) FROM students),
 'households', (SELECT count(*) FROM households),
 'guardians', (SELECT count(*) FROM guardians),
 'enrollments', (SELECT count(*) FROM enrollments),
 'subjects', (SELECT count(*) FROM subjects),
 'subject_offerings', (SELECT count(*) FROM subject_offerings),
 'family_accounts', (SELECT count(*) FROM family_accounts),
 'legacy_links', (SELECT count(*) FROM legacy_record_links),
 'finance', COALESCE((SELECT jsonb_object_agg(currency, totals) FROM (
   SELECT currency, jsonb_build_object(
     'debit_minor', sum(debit_minor)::text,
     'credit_minor', sum(credit_minor)::text,
     'balance_minor', sum(debit_minor-credit_minor)::text) totals
   FROM finance_ledger_entries GROUP BY currency) x), '{}'::jsonb),
 'invoice_arithmetic_errors', (SELECT count(*) FROM finance_documents
   WHERE total_minor <> subtotal_minor-discount_minor+tax_minor),
 'allocation_errors', (SELECT count(*) FROM finance_payments p
   WHERE p.status='posted' AND p.amount_minor <> p.unallocated_minor +
     COALESCE((SELECT sum(a.amount_minor) FROM finance_payment_allocations a
       WHERE a.finance_payment_id=p.id),0))
)::text;
`;

export const roleQuery = "SELECT jsonb_build_object('role',current_user,'super',rolsuper,'bypass',rolbypassrls)::text FROM pg_roles WHERE rolname=current_user;";
export const rlsQuery = String.raw`
SELECT jsonb_build_object('tables',count(*),'missing',count(*) FILTER (WHERE
 NOT c.relrowsecurity OR NOT c.relforcerowsecurity OR
 (SELECT count(*) FROM pg_policies p WHERE p.schemaname=n.nspname AND p.tablename=c.relname)<>1 OR
 NOT EXISTS (SELECT 1 FROM pg_policies p WHERE p.schemaname=n.nspname AND p.tablename=c.relname
 AND p.policyname='tenant_isolation' AND p.permissive='PERMISSIVE' AND p.cmd='ALL'
 AND regexp_replace(lower(p.qual),'[[:space:]]+','','g')='((tenant_id)::text=nullif(current_setting(''app.tenant_id''::text,true),''''::text))'
 AND regexp_replace(lower(p.with_check),'[[:space:]]+','','g')='((tenant_id)::text=nullif(current_setting(''app.tenant_id''::text,true),''''::text))')))::text
 FROM pg_class c JOIN pg_namespace n ON n.oid=c.relnamespace
 WHERE n.nspname=current_schema() AND c.relkind='r'
 AND EXISTS (SELECT 1 FROM pg_attribute a WHERE a.attrelid=c.oid AND a.attname='tenant_id' AND NOT a.attisdropped);
`;

export function query(tenant, sql, target = null) {
  requireProof(uuid(tenant), 'Invalid tenant scope');
  if (!target && !process.env.A1_PGSERVICE) throw new Blocked('Read-only pilot PostgreSQL service not configured');
  const args = ['-X','-qAt','-v','ON_ERROR_STOP=1','-v','tenant='+tenant];
  const input = "BEGIN READ ONLY;\nSET LOCAL statement_timeout='15s';\nSELECT set_config('app.tenant_id', :'tenant', true);\n" +
    roleQuery + '\n' + sql + '\nROLLBACK;\n';
  const result = target
    ? spawnSync('docker',['exec','-i',target,'psql','-U','school_app','-d','school',...args],{input,encoding:'utf8',timeout:30000})
    : spawnSync('psql',args,{input,encoding:'utf8',timeout:30000,env:{...process.env,PGSERVICE:process.env.A1_PGSERVICE}});
  if (result.error?.code === 'ENOENT') throw new Blocked('PostgreSQL client unavailable');
  requireProof(result.status === 0, 'Read-only PostgreSQL query failed');
  const lines=result.stdout.trim().split('\n');
  requireProof(lines.length===3 && lines[0]===tenant,'Unexpected SQL evidence');
  const role=JSON.parse(lines[1]);
  requireProof(role.role==='school_app' && role.super===false && role.bypass===false,'Privileged or incorrect application role');
  return JSON.parse(lines[2]);
}
export function compareMetrics(actual, expected) {
  function canonical(x) {
    if (x && typeof x==='object' && !Array.isArray(x)) return Object.fromEntries(Object.keys(x).sort().map(k=>[k,canonical(x[k])]));
    return x;
  }
  requireProof(JSON.stringify(canonical(actual))===JSON.stringify(canonical(expected)), 'Independent SQL totals differ');
  requireProof(actual.legacy_links===0 && actual.invoice_arithmetic_errors===0 &&
    actual.allocation_errors===0, 'Data integrity violation');
}
