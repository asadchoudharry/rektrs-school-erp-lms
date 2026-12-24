import { spawnSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { artifact, Blocked, loadProof, requireProof, sha256, uuid } from './evidence.mjs';
import { query, metricsQuery, rlsQuery, compareMetrics } from './sql.mjs';

import { reconcileAcademic } from './academic.mjs';
import { reconcileOperations } from './operations.mjs';
import { reconcileConfigurationPortal } from './configuration-portal.mjs';
import { verifyCommunicationDeliveryEvidence } from './communications.mjs';
import { verifyReleaseEvidence } from './aggregate.mjs';
import { expectedRelease } from './release.mjs';
import { fileURLToPath } from 'node:url';

const image='postgres:17.10-bookworm@sha256:17b6c778de50f4bb9a878c36e736110fbcd9b7020377d6fdfdf20f7c0347e40a';
function docker(args, input, timeout=120000) {
  const r=spawnSync('docker',args,{input,encoding:'utf8',timeout,maxBuffer:1024*1024});
  if(r.error?.code==='ENOENT') throw new Blocked('Docker unavailable');
  requireProof(r.status===0,'Isolated recovery command failed');
  return r.stdout.trim();
}
function restore(root, proof, tenant) {
  if(process.env.A1_ALLOW_SYNTHETIC_RESTORE!=='yes') throw new Blocked('Explicit synthetic recovery approval required');
  requireProof(!process.env.DOCKER_HOST && !process.env.DOCKER_CONTEXT &&
    docker(['context','inspect','--format','{{.Endpoints.docker.Host}}']).startsWith('unix://'),'Local Docker required');
  const backup=artifact(root,proof.backup?.path);
  requireProof(backup.subarray(0,5).toString()==='PGDMP' &&
    sha256(backup)===proof.backup.sha256,'Invalid custom-format backup');
  const started=Date.now();
  const name='rektrs-a1-restore-'+randomUUID();
  let id;
  try {
    id=docker(['run','-d','--pull=never','--network','none','--name',name,
      '--tmpfs','/var/lib/postgresql/data:rw','-e','POSTGRES_HOST_AUTH_METHOD=trust',
      '-e','POSTGRES_USER=school_admin','-e','POSTGRES_DB=postgres',image]);
    requireProof(/^[a-f0-9]{64}$/.test(id),'Unexpected isolated container ID');
    let ready=false;
    for(let i=0;i<30;i++){
      const r=spawnSync('docker',['exec',id,'pg_isready','-U','school_admin'],{timeout:5000});
      if(r.status===0){ready=true;break;}
      Atomics.wait(new Int32Array(new SharedArrayBuffer(4)),0,0,1000);
    }
    requireProof(ready,'Isolated PostgreSQL did not become ready');
    docker(['exec','-i',id,'psql','-U','school_admin','-d','postgres','-v','ON_ERROR_STOP=1'],
      "CREATE ROLE school_app LOGIN NOSUPERUSER NOBYPASSRLS;\nCREATE DATABASE school OWNER school_app;\n");
    docker(['exec','-i',id,'pg_restore','-U','school_admin','-d','school','--exit-on-error'],backup);
    const metrics=query(tenant,metricsQuery,id);
    compareMetrics(metrics,proof.expected_metrics);
    const academic=reconcileAcademic(tenant,proof.expected_academic_metrics,id);
    const operations=reconcileOperations(tenant,proof.expected_operations_metrics,id);
    const configurationPortal=reconcileConfigurationPortal(tenant,proof.expected_configuration_portal_metrics,id);
    const rls=query(tenant,rlsQuery,id);
    requireProof(rls.tables>0 && rls.missing===0,'Restored RLS mismatch');
    return {metrics,academic,operations,configurationPortal,rls,backup_sha256:proof.backup.sha256,restore_ms:Date.now()-started};
  } finally {
    if(id && /^[a-f0-9]{64}$/.test(id)) docker(['rm','-f','-v',id]);
  }
}
export async function reconcileGate({gate,root,tenant,proof:p}) {
  let observed={};
  if(gate==='G02'){
    requireProof(p.empty_before && ['students','households','guardians','enrollments','legacy_links'].every(k=>p.empty_before[k]===0),'Fresh empty baseline missing');
    observed=query(tenant,metricsQuery);
    compareMetrics(observed,p.expected_metrics);
    observed={...observed,academic:reconcileAcademic(tenant,p.expected_academic_metrics),operations:reconcileOperations(tenant,p.expected_operations_metrics),configurationPortal:reconcileConfigurationPortal(tenant,p.expected_configuration_portal_metrics)};
    requireProof(['students','enrollments','subjects','subject_offerings','family_accounts'].every(k=>observed[k]>0),'Pilot data not populated natively');
  } else if(gate==='G03'){
    requireProof(Array.isArray(p.deliveries) && p.deliveries.length>=2 &&
      new Set(p.deliveries.map(d=>d.id)).size===p.deliveries.length &&
      ['J23','J24'].every(j=>p.deliveries.some(d=>d.journey_id===j)),'Campaign and reminder receipts required');
    const rows=[];
    for(const d of p.deliveries){
      requireProof(uuid(d.id)&&/^[a-f0-9]{64}$/.test(d.provider_message_id_hash),'Invalid provider receipt identity');
      // IDs are validated UUIDs; no user-supplied SQL is accepted.
      const row=query(tenant,"SELECT coalesce((SELECT jsonb_build_object('status',status,'channel',channel,'provider_message_id_hash',provider_message_id_hash) FROM communication_deliveries WHERE id='"+d.id+"'), '{}'::jsonb)::text;");
      rows.push({...row,id:d.id});
    }
    observed=verifyCommunicationDeliveryEvidence(p.deliveries,rows);
  } else if(gate==='G05'){
    const other=p.other_tenant_id;
    requireProof(uuid(other)&&other!==tenant&&uuid(p.student_a)&&uuid(p.student_b)&&p.student_a!==p.student_b,'Two independent tenant probes required');
    const sql="SELECT jsonb_build_object('a',count(*) FILTER (WHERE id='"+p.student_a+"'),'b',count(*) FILTER (WHERE id='"+p.student_b+"'))::text FROM students;";
    const a=query(tenant,sql), b=query(other,sql), rls=query(tenant,rlsQuery);
    requireProof(a.a===1&&a.b===0&&b.a===0&&b.b===1&&rls.tables>0&&rls.missing===0,'RLS isolation proof failed');
    observed={a,b,rls};
  } else if(gate==='G06'){
    observed=restore(root,p,tenant);
    requireProof(Number.isSafeInteger(p.max_restore_ms)&&p.max_restore_ms>0&&observed.restore_ms<=p.max_restore_ms,'Recovery objective exceeded');
  } else if(gate==='G07'){
    observed=verifyReleaseEvidence({proof:p,evidenceRoot:root,...await expectedRelease(fileURLToPath(new URL('../../',import.meta.url)))});
  } else throw new Error('Unknown gate adapter');
  return observed;
}

export async function executeAdapter({gate, profile, commit, dir}) {
  const root=process.env.A1_EVIDENCE_DIR, tenant=process.env.A1_TENANT_ID;
  const loaded=loadProof({root,key:process.env.A1_TRUSTED_PUBLIC_KEY,commit,gate,profile,tenant});
  const p=loaded.proof;
  const observed=await reconcileGate({gate,root,tenant,proof:p});
  const result={gate_id:gate,commit_sha:commit,tenant_id:tenant,proof_sha256:loaded.digest,observed,
    journeys:p.journeys.map(j=>j.id)};
  const name=gate+'.observed.json';
  const bytes=JSON.stringify(result,null,2)+'\n';
  writeFileSync(join(dir,name),bytes,{mode:0o600,flag:'wx'});
  return {name,sha256:sha256(bytes),journeys:result.journeys};
}
