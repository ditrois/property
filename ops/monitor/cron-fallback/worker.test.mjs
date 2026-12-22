import test from 'node:test';
import assert from 'node:assert/strict';
import {tick} from './worker.ts';
const T=Date.parse('2026-12-22T13:27:33Z');
const ROOT='https://api.github.com/repositories/1078603133';
const FLOW='https://api.github.com/repos/ditrois/property-private/actions/workflows/442645395';
const repo={id:1078603133,name:'property-private',full_name:'ditrois/property-private',
  owner:{login:'ditrois'},private:true,visibility:'private',archived:false,disabled:false,has_issues:true};
const env={MONITOR_FALLBACK_ENABLED:'true',GITHUB_MONITOR_TOKEN:'github_pat_synthetic_only'};
function fake(rows=[],metadata=repo,status=200){
  const calls=[];
  return {calls,async request(url,options){
    calls.push({url,method:options.method});
    assert.equal(options.redirect,'error');
    if(url===ROOT)return Response.json(metadata);
    assert.ok(url.startsWith(FLOW),'Actions must use the immutable numeric workflow ID');
    if(options.method==='GET')return status===200?Response.json({workflow_runs:rows}):new Response(null,{status});
    assert.equal(url,FLOW+'/dispatches');
    assert.equal(JSON.parse(options.body).ref,'prod');
    return new Response(null,{status:204});
  }};
}
function run(status,conclusion){return {id:123,status,conclusion,head_branch:'prod',created_at:new Date(T-30000).toISOString(),
  html_url:'https://github.com/ditrois/property-private/actions/runs/123',repository:{id:1078603133}};}
test('new private alias dispatches one missing health check by stable workflow ID',async()=>{
  const f=fake();const v=await tick(env,T,f.request,T);assert.equal(v.action,'dispatched');assert.equal(f.calls.filter(x=>x.method==='POST').length,1);
});
test('active health check is not dispatched twice',async()=>{
  const f=fake([run('queued',null)]);assert.equal((await tick(env,T,f.request,T)).action,'already_active');assert.ok(f.calls.every(x=>x.method==='GET'));
});
test('fresh successful check is not dispatched again',async()=>{
  const f=fake([run('completed','success')]);assert.equal((await tick(env,T,f.request,T)).action,'recent_success');assert.ok(f.calls.every(x=>x.method==='GET'));
});
test('wrong public identity is rejected before any workflow route',async()=>{
  const f=fake([], {...repo,id:1494898489,private:false});await assert.rejects(tick(env,T,f.request,T));assert.equal(f.calls.length,1);
});
test('unavailable workflow remains a safe hold without POST',async()=>{
  const f=fake([],repo,404);await assert.rejects(tick(env,T,f.request,T),/run-list HTTP 404/);assert.ok(f.calls.every(x=>x.method==='GET'));
});
test('expired scheduler slot makes no request',async()=>{
  const f=fake();await assert.rejects(tick(env,T-16*60000,f.request,T));assert.equal(f.calls.length,0);
});
