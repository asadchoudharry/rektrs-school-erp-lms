import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { artifact, loadProof, requireProof, sha256, Blocked } from './evidence.mjs';
import { verifyReportEnvelope, verifyObservedEnvelope, verifyReleaseEvidence } from './aggregate.mjs';
import { expectedRelease } from './release.mjs';

const root=fileURLToPath(new URL('../../',import.meta.url));
const profile=JSON.parse(readFileSync(join(root,'apps/platform/tests/Fixtures/acceptance-pilot.json'),'utf8'));
try {
  const [path,commit]=process.argv.slice(2);
  requireProof(path&&/^[a-f0-9]{40}$/.test(commit??''),'Usage: verify-evidence.sh REPORT FULL_SHA');
  const head=spawnSync('git',['rev-parse','HEAD'],{cwd:root,encoding:'utf8'});
  const dirty=spawnSync('git',['status','--porcelain'],{cwd:root,encoding:'utf8'});
  requireProof(head.status===0&&head.stdout.trim()===commit&&dirty.status===0&&!dirty.stdout.trim(),'Verifier checkout mismatch');
  const report=JSON.parse(readFileSync(path,'utf8'));
  if (!process.env.A1_TENANT_ID) throw new Blocked('Expected pilot tenant required');
  verifyReportEnvelope(report,profile,commit,process.env.A1_TENANT_ID);
  for(const spec of profile.gates){
    const g=report.gates.find(x=>x.id===spec.id);
    requireProof(g&&g.required===spec.required,'Gate mismatch');
    if(!spec.required){requireProof(g.status==='NOT_APPLICABLE','Mobile must remain excluded');continue;}
    if(g.status==='BLOCKED'||g.status==='NOT_RUN')throw new Blocked('Required gate incomplete: '+g.id);
    requireProof(g.status==='PASS','Required gate failed: '+g.id);
    if(g.id==='G01'){
      const runtime=join(dirname(path),'runtime');
      requireProof(sha256(artifact(runtime,'result.env'))===g.evidence.result_sha256,'Runtime result mismatch');
      const result=spawnSync('bash',['scripts/verify-runtime-evidence.sh',runtime,commit,g.evidence.runtime_run_id],{cwd:root,stdio:'inherit'});
      requireProof(result.status===0,'Canonical runtime evidence rejected');
      continue;
    }
    const loaded=loadProof({root:process.env.A1_EVIDENCE_DIR,key:process.env.A1_TRUSTED_PUBLIC_KEY,commit,gate:g.id,profile,tenant:report.tenant_id});
    requireProof(g.evidence.name===g.id+'.observed.json','Unexpected observed evidence path');
    const bytes=artifact(dirname(path),g.evidence.name);
    requireProof(sha256(bytes)===g.evidence.sha256,'Observed evidence checksum mismatch');
    const observed=JSON.parse(bytes);
    const actual=verifyObservedEnvelope({observed,gate:g,proof:loaded.proof,proofDigest:loaded.digest,commit,tenant:report.tenant_id,profile});
    if(g.id==='G07'){
      const release=verifyReleaseEvidence({proof:loaded.proof,evidenceRoot:process.env.A1_EVIDENCE_DIR,...await expectedRelease(root)});
      requireProof(Object.keys(actual).length===Object.keys(release).length &&
        Object.entries(release).every(([key,value])=>actual[key]===value),'Observed release evidence mismatch');
    }
  }
  for(const j of profile.journeys)requireProof(report.journeys.find(x=>x.id===j.id)?.status==='PASS','Journey incomplete: '+j.id);
  requireProof(report.automated_status==='PASS','Aggregate verdict mismatch');
  console.log('Pilot evidence verified; supervisor review remains required; production NO_GO.');
}catch(error){
  console.error(error instanceof Blocked?error.message:'Aggregate evidence rejected');
  process.exitCode=error instanceof Blocked?2:4;
}
