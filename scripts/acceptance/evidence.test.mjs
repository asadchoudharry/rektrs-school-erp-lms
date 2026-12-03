import test from 'node:test';
import assert from 'node:assert/strict';
import { mkdtempSync, writeFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { generateKeyPairSync, sign } from 'node:crypto';
import { artifact, loadProof, sha256, Blocked } from './evidence.mjs';

test('signed evidence requires exact identities, coverage and artifact integrity',()=>{
  const root=mkdtempSync(join(tmpdir(),'a1-test-'));
  try{
    const {privateKey,publicKey}=generateKeyPairSync('ed25519');
    const key=join(root,'key.pem');
    writeFileSync(key,publicKey.export({type:'spki',format:'pem'}));
    const tenant='00000000-0000-7000-8000-000000000041',commit='a'.repeat(40),gate='G07';
    const profile={gates:[{id:gate,checks:['owner']}],journeys:[]};
    const args={root,key,tenant,commit,gate,profile};
    assert.throws(()=>loadProof(args),Blocked);
    const bytes=Buffer.from('synthetic test evidence');
    writeFileSync(join(root,'proof.txt'),bytes);
    const proof={schema_version:2,commit_sha:commit,tenant_id:tenant,gate_id:gate,
      checks:[{id:'owner',status:'PASS',artifacts:[{path:'proof.txt',sha256:sha256(bytes)}]}],journeys:[]};
    const json=Buffer.from(JSON.stringify(proof));
    writeFileSync(join(root,gate+'.json'),json);
    writeFileSync(join(root,gate+'.sig'),sign(null,json,privateKey));
    assert.equal(loadProof(args).digest,sha256(json));
    assert.throws(()=>loadProof({...args,commit:'b'.repeat(40)}));
    assert.throws(()=>artifact(root,'../escape'));
    writeFileSync(join(root,'proof.txt'),'changed');
    assert.throws(()=>loadProof(args));
  }finally{rmSync(root,{recursive:true,force:true});}
});
