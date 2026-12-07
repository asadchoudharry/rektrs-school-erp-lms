import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { generateKeyPairSync, sign, createHash } from 'node:crypto';
import { verifyPilotExecutionPacket } from './pilot-execution.mjs';

const hash = bytes => createHash('sha256').update(bytes).digest('hex');
const ids = Array.from({length:17},(_,i)=>'P'+String(i+1).padStart(2,'0'));
function fixture(root) {
  const {privateKey,publicKey}=generateKeyPairSync('ed25519');
  const pem=publicKey.export({type:'spki',format:'pem'});
  const evidence=Buffer.from('sanitized synthetic API evidence');
  writeFileSync(join(root,'p01.json'),evidence);
  const journeys=ids.map(id=>{
    const known=['P13','P14','P15','P16','P17'].includes(id);
    const status=id==='P11'?'PASS_REDUCED':known?'KNOWN_FAIL':'PASS';
    const operation={method:known?'POST':'GET',path:'/api/v1/'+(known?'test/write':'test/read'),
      http_status:known?422:200,expected_http_status:id==='P15'?403:known?201:200,correlation_id:'corr-'+id};
    const row={id,source_journey_ref:'original-'+id,actor_role:'synthetic-owner',fixture_ref:'fixture-'+id,
      expected:'documented outcome',actual:known?'governed failure':'completed',
      status,operations:[operation],artifacts:[{path:'p01.json',sha256:hash(evidence),sanitized:true}],
      persisted:{before_sha256:'a'.repeat(64),after_sha256:'b'.repeat(64),no_partial_writes:true,scope_verified:true},
      reviewer:'supervisor-reviewer'};
    if(known)row.known_blocker='Documented missing workflow';
    if(id==='P15')row.same_actor_denied=true;
    return row;
  });
  const packet={schema_version:1,task:'A1-S1',
    run:{id:'run-20261207-0001',deployed_sha:'c'.repeat(40),origin:'https://staging.rektrs.com',executed_at:'2026-12-07T00:00:00Z'},
    authorization:{supervisor_ref:'SUP-APPROVAL-1',authorized_at:'2026-12-06T23:00:00Z',scope:'synthetic-staging-only'},
    tenant_scope:{tenant_a:'00000000-0000-7000-8000-000000000041',tenant_b:'00000000-0000-7000-8000-000000000042'},
    original_journey_report_sha256:'d'.repeat(64),synthetic_manifest_sha256:'e'.repeat(64),
    prerequisites:Object.fromEntries(['merged_source_confirmed','dokploy_deployment_confirmed','release_identity_confirmed','canonical_gate_green','owner_live_bootstrap_authorized','authorized_test_identities_available','original_journey_mapping_confirmed','synthetic_manifest_approved','tenant_scoped_sql_access_available','second_tenant_approved'].map(k=>[k,true])),
    journeys};
  const bytes=Buffer.from(JSON.stringify(packet));
  return {privateKey,pem,packet,bytes,args:{manifestBytes:bytes,signature:sign(null,bytes,privateKey),publicKeyPem:pem,artifactRoot:root,expectedCommit:'c'.repeat(40),expectedOrigin:'https://staging.rektrs.com'}};
}
test('accepts a signed, fully evidenced P01–P17 synthetic pilot packet without implying production approval',()=>{
  const root=mkdtempSync(join(tmpdir(),'a1-pilot-'));
  try{
    const f=fixture(root), result=verifyPilotExecutionPacket(f.args);
    assert.equal(result.ready_for_supervisor_review,true);
    assert.equal(result.journey_counts.PASS,11);
    assert.equal(result.journey_counts.PASS_REDUCED,1);
    assert.equal(result.journey_counts.KNOWN_FAIL,5);
    assert.equal(result.production_posture,'NO_GO');
  }finally{rmSync(root,{recursive:true,force:true});}
});
test('rejects unsigned, tampered, stale-commit and wrong-origin packets',()=>{
  const root=mkdtempSync(join(tmpdir(),'a1-pilot-'));
  try{
    const f=fixture(root);
    assert.throws(()=>verifyPilotExecutionPacket({...f.args,signature:Buffer.from('bad')}));
    const changed=Buffer.from(f.bytes);changed[10]^=1;
    assert.throws(()=>verifyPilotExecutionPacket({...f.args,manifestBytes:changed}));
    assert.throws(()=>verifyPilotExecutionPacket({...f.args,expectedCommit:'f'.repeat(40)}));
    assert.throws(()=>verifyPilotExecutionPacket({...f.args,expectedOrigin:'https://wrong.example'}));
  }finally{rmSync(root,{recursive:true,force:true});}
});
test('fails closed while any live execution prerequisite is absent',()=>{
  const root=mkdtempSync(join(tmpdir(),'a1-pilot-'));
  try{
    const f=fixture(root);f.packet.prerequisites.second_tenant_approved=false;
    const bytes=Buffer.from(JSON.stringify(f.packet));
    assert.throws(()=>verifyPilotExecutionPacket({...f.args,manifestBytes:bytes,signature:sign(null,bytes,f.privateKey)}),/mandatory prerequisites/);
  }finally{rmSync(root,{recursive:true,force:true});}
});
test('rejects missing, duplicate or invented journey identities',()=>{
  const root=mkdtempSync(join(tmpdir(),'a1-pilot-'));
  try{
    const f=fixture(root);
    for(const journeys of [f.packet.journeys.slice(1),[...f.packet.journeys.slice(0,16),f.packet.journeys[0]]]){
      const bytes=Buffer.from(JSON.stringify({...f.packet,journeys}));
      assert.throws(()=>verifyPilotExecutionPacket({...f.args,manifestBytes:bytes,signature:sign(null,bytes,f.privateKey)}));
    }
  }finally{rmSync(root,{recursive:true,force:true});}
});
test('rejects a claimed success with failed HTTP evidence and a KNOWN_FAIL without rollback proof',()=>{
  const root=mkdtempSync(join(tmpdir(),'a1-pilot-'));
  try{
    const f=fixture(root);
    const bad=[...f.packet.journeys];bad[0]={...bad[0],operations:[{...bad[0].operations[0],http_status:500}]};
    let bytes=Buffer.from(JSON.stringify({...f.packet,journeys:bad}));
    assert.throws(()=>verifyPilotExecutionPacket({...f.args,manifestBytes:bytes,signature:sign(null,bytes,f.privateKey)}),/unexpected HTTP result/);
    const broken=[...f.packet.journeys];broken[12]={...broken[12],persisted:{...broken[12].persisted,no_partial_writes:false}};
    bytes=Buffer.from(JSON.stringify({...f.packet,journeys:broken}));
    assert.throws(()=>verifyPilotExecutionPacket({...f.args,manifestBytes:bytes,signature:sign(null,bytes,f.privateKey)}),/atomicity or tenant-scope/);
  }finally{rmSync(root,{recursive:true,force:true});}
});
test('accepts expected negative-path HTTP 422 and same-actor 403 when the journey is otherwise complete',()=>{
  const root=mkdtempSync(join(tmpdir(),'a1-pilot-'));
  try{
    const f=fixture(root);
    const rows=[...f.packet.journeys];
    rows[12]={...rows[12],status:'PASS',operations:[{method:'POST',path:'/api/v1/academics/subject-offerings',http_status:422,expected_http_status:422,correlation_id:'corr-p13-validation'}],known_blocker:undefined};
    rows[14]={...rows[14],status:'PASS',same_actor_denied:true,operations:[{method:'POST',path:'/api/v1/finance/fee-plans',http_status:403,expected_http_status:403,correlation_id:'corr-p15-maker-checker'}]};
    const bytes=Buffer.from(JSON.stringify({...f.packet,journeys:rows}));
    const result=verifyPilotExecutionPacket({...f.args,manifestBytes:bytes,signature:sign(null,bytes,f.privateKey)});
    assert.equal(result.ready_for_supervisor_review,true);
    assert.equal(result.journey_counts.PASS,13);
    assert.equal(result.journey_counts.KNOWN_FAIL,3);
  }finally{rmSync(root,{recursive:true,force:true});}
});
test('does not accept unsafe artifacts or incomplete reviewer/scope metadata',()=>{
  const root=mkdtempSync(join(tmpdir(),'a1-pilot-'));
  try{
    const f=fixture(root);
    const journeys=[...f.packet.journeys];journeys[0]={...journeys[0],artifacts:[{path:'../outside',sha256:'a'.repeat(64),sanitized:true}]};
    let bytes=Buffer.from(JSON.stringify({...f.packet,journeys}));
    assert.throws(()=>verifyPilotExecutionPacket({...f.args,manifestBytes:bytes,signature:sign(null,bytes,f.privateKey)}));
    const bad=[...f.packet.journeys];bad[1]={...bad[1],reviewer:''};
    bytes=Buffer.from(JSON.stringify({...f.packet,journeys:bad}));
    assert.throws(()=>verifyPilotExecutionPacket({...f.args,manifestBytes:bytes,signature:sign(null,bytes,f.privateKey)}));
  }finally{rmSync(root,{recursive:true,force:true});}
});
