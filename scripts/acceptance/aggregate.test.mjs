import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { verifyReportEnvelope, verifyObservedEnvelope, verifyReleaseEvidence } from './aggregate.mjs';
import { Blocked, sha256 } from './evidence.mjs';

const commit='a'.repeat(40), tenant='00000000-0000-7000-8000-000000000041';
const profile={gates:[{id:'G01',title:'Runtime',required:true},{id:'G04',title:'Mobile',required:false},{id:'G07',title:'UAT',required:true,checks:['release-identity']}],journeys:[{id:'J01',title:'Setup',actor:'owner',gates:['G07']}]};
const report={schema_version:2,task:'A1',profile:'pilot',commit_sha:commit,tenant_id:tenant,mode:'execute',selected_gate:null,production_posture:'NO_GO',pilot_accepted:false,automated_status:'PASS',gates:[
 {...profile.gates[0],status:'PASS',runtime_exit_code:0,evidence_exit_code:0,evidence:{runtime_run_id:'123',result_sha256:'b'.repeat(64)}},
 {...profile.gates[1],status:'NOT_APPLICABLE'},
 {...profile.gates[2],status:'PASS',evidence:{name:'G07.observed.json',sha256:'c'.repeat(64),journeys:['J01']}}
],journeys:[{...profile.journeys[0],status:'PASS'}]};
const validate=r=>verifyReportEnvelope(r,profile,commit,tenant);
test('accepts exact complete report without promoting production',()=>validate(report));
test('rejects foreign tenant, stale commit, partial gate run and production promotion',()=>{
 for(const patch of [{tenant_id:'00000000-0000-7000-8000-000000000042'},{commit_sha:'d'.repeat(40)},{selected_gate:'G07'},{production_posture:'GO'},{pilot_accepted:true}])
  assert.throws(()=>validate({...report,...patch}));
});
test('rejects missing and duplicate coverage and forged journey mapping',()=>{
 assert.throws(()=>validate({...report,gates:report.gates.slice(1)}));
 assert.throws(()=>validate({...report,gates:[report.gates[0],report.gates[0],report.gates[2]]}));
 assert.throws(()=>validate({...report,journeys:[{...report.journeys[0],gates:['G04']}]}));
});
test('blocks incomplete required gate and rejects excluded evidence',()=>{
 const r=structuredClone(report);r.gates[0].status='BLOCKED';assert.throws(()=>validate(r),Blocked);
 const s=structuredClone(report);s.gates[1].evidence={};assert.throws(()=>validate(s));
});
test('binds observed report and exact signed journey identities',()=>{
 const gate=report.gates[2],proof={journeys:[{id:'J01'}]},proofDigest='e'.repeat(64);
 const observed={gate_id:'G07',commit_sha:commit,tenant_id:tenant,proof_sha256:proofDigest,journeys:['J01'],observed:{owner_approval_attested:true}};
 const args={observed,gate,proof,proofDigest,commit,tenant,profile};
 assert.deepEqual(verifyObservedEnvelope(args),observed.observed);
 assert.throws(()=>verifyObservedEnvelope({...args,observed:{...observed,proof_sha256:'f'.repeat(64)}}));
 assert.throws(()=>verifyObservedEnvelope({...args,observed:{...observed,journeys:['J01','J01']}}));
});
test('requires signed release marker, exact source digest, health and owner approval',()=>{
 const root=mkdtempSync(join(tmpdir(),'a1-release-'));
 try{
  const expectedMarker={schema_version:2,source_digest:'a'.repeat(64),deployment_branch:'staging'};
  const expectedOrigin='https://staging.rektrs.com';
  const bytes=JSON.stringify(expectedMarker);writeFileSync(join(root,'marker.json'),bytes);
  const marker={path:'marker.json',sha256:sha256(bytes)};
  const proof={owner_approval:true,checks:[{id:'release-identity',artifacts:[marker]}],release:{origin:expectedOrigin,frontend_status:200,backend_status:200,marker}};
  const args={proof,evidenceRoot:root,expectedMarker,expectedOrigin};
  assert.equal(verifyReleaseEvidence(args).source_digest,expectedMarker.source_digest);
  assert.throws(()=>verifyReleaseEvidence({...args,proof:{...proof,release:undefined}}),Blocked);
  assert.throws(()=>verifyReleaseEvidence({...args,proof:{...proof,owner_approval:false}}));
  assert.throws(()=>verifyReleaseEvidence({...args,proof:{...proof,checks:[]}}));
  assert.throws(()=>verifyReleaseEvidence({...args,proof:{...proof,release:{...proof.release,backend_status:403}}}));
  assert.throws(()=>verifyReleaseEvidence({...args,expectedMarker:{...expectedMarker,source_digest:'b'.repeat(64)}}));
  writeFileSync(join(root,'marker.json'),'tampered');assert.throws(()=>verifyReleaseEvidence(args));
 }finally{rmSync(root,{recursive:true,force:true});}
});
