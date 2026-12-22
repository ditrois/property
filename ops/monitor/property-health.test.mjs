import test from 'node:test';
import assert from 'node:assert/strict';
import {run,validated,notification,selectAlert,MARKER,TITLE,fingerprint} from './property-health.mjs';
const good={id:1078603133,owner:{id:101233630,login:'ditrois'},private:true,archived:false,has_issues:true,full_name:'ditrois/property-private'};
const url='https://github.com/ditrois/property-private/actions/runs/123';
const healthy={ok:true,problems:[]};
const failed={ok:false,problems:['Synthetic probe only']};
function fake({identity=good,issues=[],comments=[]}={}) {
 const writes=[];
 const gh=args=>{
  if(args[0]!=='api') throw Error('Only ID-based API operations allowed');
  const path=args.find(v=>v.startsWith('repositories/'));
  if(args.includes('POST')) {writes.push(args);return {number:12,id:42};}
  if(args.includes('PATCH')) {writes.push(args);return {number:12,state:'closed',state_reason:'completed'};}
  if(path==='repositories/1078603133')return identity;
  if(path.includes('/comments'))return [comments];
  if(path.includes('/issues?'))return {count:issues.length,issues};
  throw Error('Unexpected read');
 };return {gh,writes};
}
test('healthy observation does not write',()=>{const x=fake();assert.equal(run(healthy,x.gh,url,{propertyTrackerEnabled:true}).action,'none');assert.equal(x.writes.length,0);});
test('unconfigured legacy routing is refused before any call',()=>assert.throws(()=>run(failed,()=>assert.fail('No API call allowed'),url)));
for (const change of [{id:1494898489},{private:false},{archived:true},{has_issues:false},{owner:{id:1,login:'ditrois'}},{full_name:'ditrois/other'}]) {
 test('reject changed identity '+JSON.stringify(change),()=>{const x=fake({identity:{...good,...change}});assert.throws(()=>run(failed,x.gh,url,{propertyTrackerEnabled:true}));assert.equal(x.writes.length,0);});
}
test('old private alias is accepted only with the exact private ID',()=>{const x=fake({identity:{...good,full_name:'ditrois/property'}});assert.equal(run(healthy,x.gh,'https://github.com/ditrois/property/actions/runs/123',{propertyTrackerEnabled:true}).action,'none');});
test('wrong workflow origin never writes',()=>{const x=fake();assert.throws(()=>run(failed,x.gh,'https://github.com/ditrois/property-code/actions/runs/123',{propertyTrackerEnabled:true}));assert.equal(x.writes.length,0);});
test('one synthetic failing report targets only the verified tracker',()=>{const x=fake();assert.equal(run(failed,x.gh,url,{propertyTrackerEnabled:true}).action,'create');assert.equal(x.writes.length,1);assert(x.writes[0].includes('repositories/1078603133/issues'));});
test('matching fingerprint does not create/comment again',()=>{const issue={number:12,title:TITLE,body:MARKER+'\n<!-- ovh-health-fingerprint:'+fingerprint(failed.problems)+' -->'};const x=fake({issues:[issue]});assert.equal(run(failed,x.gh,url,{propertyTrackerEnabled:true}).action,'none');assert.equal(x.writes.length,0);});
test('recovery comments and closes only the matching dedicated alert',()=>{const x=fake({issues:[{number:12,title:TITLE,body:MARKER}]});assert.equal(run(healthy,x.gh,url,{propertyTrackerEnabled:true}).action,'resolve');assert.equal(x.writes.length,2);assert(x.writes.every(r=>r.includes('repositories/1078603133/issues/12')||r.includes('repositories/1078603133/issues/12/comments')));});
test('duplicate dedicated alerts are a hold',()=>assert.throws(()=>selectAlert([{number:1,title:TITLE,body:MARKER},{number:2,title:TITLE,body:MARKER}])));
test('expected maintenance never resolves a real alert',()=>assert.equal(notification({...healthy,expected_maintenance:true},{number:12}),'none'));
for(const value of [{ok:true,problems:['wrong']},{ok:false,problems:[null]},{ok:false,problems:['x'.repeat(251)]}])test('invalid report '+JSON.stringify(value),()=>assert.throws(()=>validated(value)));
