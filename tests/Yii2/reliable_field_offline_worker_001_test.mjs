// RELIABLE-FIELD-OFFLINE-001 A2/A8: production worker public fetch/message/lifecycle.
import vm from '../Support/worker_vm.mjs';import assert from 'node:assert/strict';import fs from 'node:fs';
const metadata=(userId,objectId,checklistUrl)=>({userId:Number(userId),objectId:Number(objectId),checklistUrl,address:'Fixture street',entrance:'1',registrationNumber:'FIX-'+objectId,completed:false});
const metadataAttribute=(userId,objectId,checklistUrl)=>Buffer.from(JSON.stringify(metadata(userId,objectId,checklistUrl))).toString('base64');
const source=fs.readFileSync(new URL('../../app/YiiRuntime/Assets/checklist-sw.js',import.meta.url),'utf8').replaceAll('__FMONITOR_WORKER_GENERATION__','a'.repeat(64));
class Cache{constructor(){this.values=new Map();}key(k){return new URL(typeof k==='string'?k:k.url,'https://field.test').href;}async put(k,v){this.values.set(this.key(k),v.clone());}async match(k){return this.values.get(this.key(k))?.clone();}async delete(k){return this.values.delete(this.key(k));}async keys(){return [...this.values.keys()].map(x=>new Request(x));}async addAll(paths){for(const p of paths){const r=await fetcher(p);if(!r.ok)throw Error('asset fail');await this.put(p,r);}}}
const manifestAssets=['shlz.css','pilot.css','field-offline.css','field-offline-store.js','field-offline-sync.js','field-offline-photo.js','field-offline.js','field-offline-preparation.js','field-offline-lifecycle.js','checklist.js','control-queue.js'].map(path=>'/pilot/assets/'+path+'?v=exact-fixture-version');
const stores=new Map(),listeners=new Map(),caches={async open(k){if(!stores.has(k))stores.set(k,new Cache());return stores.get(k);},async keys(){return [...stores.keys()];},async delete(k){return stores.delete(k);},async match(k){for(const cache of stores.values()){const r=await cache.match(k);if(r)return r;}}};
let mode='online',actor='73',epoch=0,skipCalls=0,lateRelease=null;let liveClients=[];const fetcher=async input=>{const url=new URL(typeof input==='string'?input:input.url,'https://field.test');if(url.pathname==='/pilot/assets/field-shell.json')return new Response(JSON.stringify({generation:'a'.repeat(64),assets:manifestAssets}),{headers:{'content-type':'application/json'}});if(mode==='asset-fail'&&url.pathname.includes('/assets/'))return new Response('asset unavailable',{status:503});if(mode==='delayed'&&url.pathname.endsWith('/checklist'))return new Promise(resolve=>lateRelease=()=>resolve(new Response('<main data-checklist data-user-id="73">late-private</main>',{headers:{'content-type':'text/html'}})));if(mode==='offline')throw new TypeError('unreachable');if(mode==='hang')return new Promise(()=>{});if(mode==='503')return new Response('Unavailable',{status:503});if(mode==='denied')return new Response('Login required',{status:403});if(url.pathname.endsWith('/offline'))return new Response('<main data-offline-shell></main>',{headers:{'content-type':'text/html'}});if(url.pathname.endsWith('/logout'))return new Response('',{status:200});if(url.pathname.includes('/assets/'))return new Response('resource:'+url.pathname+url.search,{headers:{'content-type':'text/javascript'}});return new Response(`<main data-checklist data-user-id="${actor}" data-object-id="4512" data-offline-cache="${metadataAttribute(actor,4512,url.pathname)}">cached-${actor}-${epoch}</main>`,{headers:{'content-type':'text/html'}});};
const self={location:new URL('https://field.test/pilot/assets/checklist-sw.js'),clients:{claim:async()=>{},matchAll:async()=>liveClients},skipWaiting:async()=>{skipCalls++;},addEventListener:(k,v)=>listeners.set(k,v)};
vm.runInNewContext(source,{self,caches,fetch:fetcher,URL,Request,Response,Headers,AbortController,AbortSignal,DOMException,setTimeout,clearTimeout,console,TextEncoder,crypto:globalThis.crypto});
async function nav(path='/pilot/objects/4512/checklist',method='GET'){let response;const request=new Request('https://field.test'+path,{method});Object.defineProperty(request,'mode',{value:'navigate'});Object.defineProperty(request,'destination',{value:'document'});listeners.get('fetch')({request,respondWith:p=>response=p,waitUntil:()=>{}});assert.ok(response,'INTENDED_RED A2 worker handles '+path);return await response;}
async function body(r){return {status:r.status,text:await r.text()};}
// Cold upgrade from a previously prepared v8 document: preserve bytes and promote
// the document to the complete new script generation before DBv3 can be used.
const legacyShell=await caches.open('fmonitor2-checklist-shell-v8');
await legacyShell.put('/pilot/__offline-active-user__',new Response('73'));
await legacyShell.put('/pilot/assets/checklist.js?v=old-contract',new Response('LEGACY_IDB_V2_SCRIPT'));
const legacyDocs=await caches.open('fmonitor2-checklist-doc-v8-73');
await legacyDocs.put('/pilot/objects/4999/checklist',new Response('<html><head><link rel="stylesheet" href="/pilot/assets/pilot.css?v=old-contract"></head><body><main data-checklist data-user-id="73" data-object-id="4999">legacy-private-checklist</main><script src="/pilot/assets/checklist.js?v=old-contract"></script></body></html>',{headers:{'content-type':'text/html'}}));
for(const type of ['install','activate']){let work;listeners.get(type)?.({waitUntil:p=>work=p});if(work)await work;}
// The old profile's server-confirmed own set authorizes its legacy document.
let ownWork,ownReply;listeners.get('message')({data:{type:'FIELD_SET_OWN_OBJECTS',userId:73,epoch:0,generation:'a'.repeat(64),setVersion:'legacy-confirmed',items:[metadata(73,4999,'/pilot/objects/4999/checklist')]},source:{id:'known-client',url:'https://field.test/pilot/construction-control'},ports:[{postMessage:value=>ownReply=value}],waitUntil:value=>ownWork=value});await ownWork;assert.equal(ownReply?.ok,true,'confirmed legacy own-set accepted');
mode='offline';const promoted=await nav('/pilot/objects/4999/checklist'),promotedHtml=await promoted.text();assert.equal(promoted.status,200,'A8 cold upgrade retains prepared private document');assert.ok(promotedHtml.includes('legacy-private-checklist'),'A8 retained checklist data survives promotion');assert.ok(!promotedHtml.includes('checklist.js?v=old-contract')&&promotedHtml.includes('field-offline-store.js?v=exact-fixture-version')&&promotedHtml.includes('field-offline-lifecycle.js?v=exact-fixture-version'),'A8 promoted HTML uses compatible full engine, not DBv2 script');assert.equal(await(await legacyShell.match('/pilot/assets/checklist.js?v=old-contract')).text(),'LEGACY_IDB_V2_SCRIPT','A8 migration preserves old bytes for existing clients');mode='online';await nav();mode='offline';for(const path of manifestAssets){let response;listeners.get('fetch')({request:new Request('https://field.test'+path),respondWith:value=>response=value,waitUntil:()=>{}});assert.ok(response,'versioned asset worker-owned');assert.equal(await(await response).text(),'resource:'+path,'exact installed content-version URL available offline');}assert.equal((await nav()).status,200,'A8 last confirmed document offline');
mode='503';assert.equal((await nav()).status,200,'INTENDED_RED A8 503 uses private last-known-good');
mode='hang';const timed=await Promise.race([nav().then(body),new Promise(r=>setTimeout(()=>r(null),3500))]);assert.ok(timed?.status===200,'A8 blackhole navigation bounded before cached document');
mode='denied';assert.equal((await nav()).status,403,'A8 authorization denial never serves old cache');
mode='online';await nav();mode='offline';const queue=await nav('/pilot/construction-control');assert.ok(queue.status===200&&(await queue.text()).includes('offline'),'A2 queue/PWA fallback');
// A8 late preparation cannot resurrect actor after logout.
actor='73';await nav();mode='delayed';let work;listeners.get('message')({data:{type:'CACHE_CHECKLIST',url:'https://field.test/pilot/objects/4998/checklist',scope:'queue:73',userId:73,epoch:0,generation:'a'.repeat(64)},ports:[],source:{id:'known-client',url:'https://field.test/pilot/construction-control'},waitUntil:p=>work=p});await new Promise(r=>setTimeout(r,10));mode='online';await nav('/pilot/logout','POST');lateRelease?.();if(work)await work;mode='offline';const late=await nav('/pilot/objects/4998/checklist');assert.ok(!(await late.text()).includes('late-private'),'A8 logout epoch fences late response');

mode='online';await nav('/pilot/logout','POST');mode='offline';const after=await nav();assert.ok(!(await after.text()).includes('cached-73'),'A8 logout hides private document');
mode='online';actor='95';epoch++;await nav();mode='offline';const other=await nav();assert.ok(!(await other.text()).includes('cached-73'),'A8 account switch never exposes previous actor');
// A8 a required shell failure must not promote a half-installed worker.
mode='asset-fail';const previousSkip=skipCalls;let failedInstall;listeners.get('install')({waitUntil:p=>failedInstall=p});await assert.rejects(failedInstall,undefined,'A8 mandatory asset failure aborts install');assert.equal(skipCalls,previousSkip,'A8 partial install never activates');mode='offline';let retainedAsset;listeners.get('fetch')({request:new Request('https://field.test'+manifestAssets.at(-1)),respondWith:p=>retainedAsset=p,waitUntil:()=>{}});await assert.doesNotReject(async()=>{const kept=await retainedAsset;assert.equal(kept.status,200,'A8 failed same-generation install retains active exact asset');assert.equal(await kept.text(),'resource:'+manifestAssets.at(-1),'A8 failed reinstall preserves prior complete bytes');},'A8 failed same-generation install must remain usable offline');
// A8 a live old page and its exact content-versioned resources survive activation.
const oldShell=await caches.open('fmonitor2-checklist-shell-v8');await oldShell.put('/pilot/assets/checklist.js?v=old-contract',new Response('OLD_VERSION_BYTES'));
const oldDocs=await caches.open('fmonitor2-checklist-doc-v8-73');await oldDocs.put('/pilot/objects/4999/checklist',new Response('<script src="/pilot/assets/checklist.js?v=old-contract"></script>'));
liveClients=[{id:'old-client',url:'https://field.test/pilot/objects/4999/checklist',postMessage:()=>{}}];mode='online';let activate;listeners.get('activate')({waitUntil:p=>activate=p});await activate;assert.ok(stores.has('fmonitor2-checklist-doc-v8-73')&&await oldDocs.match('/pilot/objects/4999/checklist'),'A8 old referenced document preserved');assert.equal(await(await oldShell.match('/pilot/assets/checklist.js?v=old-contract')).text(),'OLD_VERSION_BYTES','A8 exact old resource bytes preserved');
console.log('PASS: RELIABLE-FIELD-OFFLINE-001 A2/A8 worker faults/identity');

// Independent multi-generation lifecycle: the active worker must stay pinned while
// another build installs, and logout must survive subsequent builds/restarts.
{
 const generationStores=new Map();let build='1'.repeat(64),network=true,assetFailure=false,failIdentityWrite=false,failedLogin=false,loginRedirect=false,putHook=null;const deletedGenerationCaches=[];
 const pathsFor=g=>['shlz.css','pilot.css','field-offline-store.js','field-offline-sync.js','field-offline-photo.js','field-offline.js','field-offline-lifecycle.js','checklist.js'].map(p=>'/pilot/assets/'+p+'?v='+g.slice(0,12));
 const generationFetch=async input=>{
  if(!network)throw new TypeError('offline');
  const url=new URL(typeof input==='string'?input:input.url,'https://generation.test');
  if(['/pilot/login','/pilot/otiz/login'].includes(url.pathname)&&failedLogin)return new Response('<form>Invalid password</form>',{headers:{'content-type':'text/html'}});
  if(['/pilot/login','/pilot/otiz/login'].includes(url.pathname)&&loginRedirect)return new Response('',{status:303,headers:{Location:'/pilot/objects'}});
  if(url.pathname==='/pilot/assets/field-shell.json')return new Response(JSON.stringify({generation:build,assets:pathsFor(build)}),{headers:{'content-type':'application/json'}});
  if(url.pathname.includes('/assets/'))return new Response('bytes:'+url.pathname+url.search,{status:assetFailure?503:200});
  if(url.pathname.endsWith('/logout'))return new Response('logged out');
  return new Response(`<html><body><main data-checklist data-user-id="73" data-object-id="4900" data-offline-cache="${metadataAttribute(73,4900,url.pathname)}">retained-field-private</main><script src="/pilot/assets/checklist.js?v=${build.slice(0,12)}"></script></body></html>`,{headers:{'content-type':'text/html'}});
 };
 class GenerationCache extends Cache{constructor(name){super();this.name=name;}async put(key,value){if(failIdentityWrite&&this.key(key).endsWith('/pilot/__field-identity__')){failIdentityWrite=false;throw Error('injected identity persistence failure');}await super.put(key,value);if(putHook)await putHook(this.name,this.key(key));}key(value){return new URL(typeof value==='string'?value:value.url,'https://generation.test').href;}async addAll(paths){const responses=await Promise.all(paths.map(generationFetch));if(responses.some(r=>!r.ok))throw Error('mandatory resource unavailable');for(let i=0;i<paths.length;i++)await this.put(paths[i],responses[i]);}}
 const generationCaches={async open(name){if(!generationStores.has(name))generationStores.set(name,new GenerationCache(name));return generationStores.get(name);},async keys(){return [...generationStores.keys()];},async delete(name){deletedGenerationCaches.push(name);return generationStores.delete(name);},async match(key){for(const cache of generationStores.values()){const found=await cache.match(key);if(found)return found;}}};
 const generationNotices=[];
 function worker(g){const handlers=new Map();const instance={location:new URL('https://generation.test/pilot/assets/checklist-sw.js'),clients:{matchAll:async()=>[{id:'generation-client',url:'https://generation.test/pilot/objects',postMessage:message=>generationNotices.push(message)}],claim:async()=>{throw Error('must not claim old clients')}},skipWaiting:async()=>{throw Error('must not activate over old clients')},addEventListener:(type,handler)=>handlers.set(type,handler)};vm.runInNewContext(fs.readFileSync(new URL('../../app/YiiRuntime/Assets/checklist-sw.js',import.meta.url),'utf8').replaceAll('__FMONITOR_WORKER_GENERATION__',g),{self:instance,caches:generationCaches,fetch:generationFetch,URL,Request,Response,Headers,AbortController,AbortSignal,DOMException,setTimeout,clearTimeout,TextEncoder,console,crypto:globalThis.crypto});return{
  async lifecycle(type){let work;handlers.get(type)({waitUntil:value=>work=value});await work;},
  async message(data){let work,reply;handlers.get('message')({data,ports:[{postMessage:value=>reply=value}],waitUntil:value=>work=value});await work;return reply;},
  async fetch(path,method='GET',navigation=true,form=null){let response;const request=new Request('https://generation.test'+path,{method,...(form?{body:form,headers:{'content-type':'application/x-www-form-urlencoded'}}:{})});if(navigation)Object.defineProperty(request,'mode',{value:'navigate'});Object.defineProperty(request,'destination',{value:'document'});handlers.get('fetch')({request,respondWith:value=>response=value,waitUntil:()=>{}});if(!response&&path==='/pilot/objects')return generationFetch(request);assert.ok(response,'public fetch owned');return response;}
 };}
 const first=worker(build);await first.lifecycle('install');await first.lifecycle('activate');assert.equal(generationNotices.length,0,'first installation has no newer version to announce');await first.fetch('/pilot/objects/4900/checklist');
 // Two install events are controlled through CacheStorage completion, not worker internals.
 const stagingFailures=[];const firstAsset=pathsFor(build).at(-1);let heldStage,releaseStage,stageReached;const atStage=new Promise(r=>stageReached=r),stageGate=new Promise(r=>releaseStage=r);let stagePaused=false;
 putHook=async(name,key)=>{if(!stagePaused&&name.includes('staging')&&key.endsWith(pathsFor(build)[0])){stagePaused=true;heldStage=name;stageReached();await stageGate;}};
 const overlappingFirst=first.lifecycle('install');await atStage;const deleteOffset=deletedGenerationCaches.length;
 let overlapError;try{await first.lifecycle('install');assert.ok(!deletedGenerationCaches.slice(deleteOffset).includes(heldStage),'A8 concurrent install must not delete another live attempt staging cache');}catch(error){overlapError=error;}finally{putHook=null;releaseStage();await overlappingFirst;}if(overlapError)stagingFailures.push(overlapError.message);
 await first.lifecycle('activate');assert.equal([...generationStores.keys()].filter(name=>name.startsWith('fmonitor2-field-staging-'+build+'-')).length,0,'A8 successful activation reclaims every completed same-build staging cache');
 network=false;assert.equal(await(await first.fetch(firstAsset,'GET',false)).text(),'bytes:'+firstAsset,'overlapping same-generation installs retain active exact bytes');network=true;
 build='2'.repeat(64);const second=worker(build);let releaseCopy,copyReached;const atCopy=new Promise(r=>copyReached=r),copyGate=new Promise(r=>releaseCopy=r);let copyPaused=false;
 putHook=async(name,key)=>{if(!copyPaused&&name==='fmonitor2-field-shell-'+build&&key.endsWith(pathsFor(build)[0])){copyPaused=true;copyReached();await copyGate;}};
 const installingSecond=(async()=>{await second.lifecycle('install');await second.lifecycle('activate');})();await atCopy;network=false;let publicationError;
 try{await assert.rejects(first.fetch(pathsFor(build)[0],'GET',false),undefined,'A8 incomplete generation must not be visible through old-worker asset fallback');}catch(error){publicationError=error;}finally{network=true;putHook=null;releaseCopy();await installingSecond;}if(publicationError)stagingFailures.push(publicationError.message);assert.deepEqual(stagingFailures,[],'A8 staging ownership and publication isolation');network=false;
 assert.ok((await(await first.fetch('/pilot/objects/4900/checklist')).text()).includes('checklist.js?v=111111111111'),'another build does not switch the old worker document generation');
 assert.equal(await(await first.fetch(firstAsset,'GET',false)).text(),'bytes:'+firstAsset,'another build preserves exact old-worker asset bytes');
 await second.lifecycle('activate');assert.equal(generationNotices.filter(x=>x.type==='FIELD_UPDATE_READY'&&x.generation===build).length,1,'replacing a distinct prior generation announces an update');await second.lifecycle('activate');assert.equal(generationNotices.filter(x=>x.type==='FIELD_UPDATE_READY'&&x.generation===build).length,1,'same generation activation does not repeat update notice');const promoted=await(await second.fetch('/pilot/objects/4900/checklist')).text();assert.ok(promoted.includes('retained-field-private')&&promoted.includes('field-offline-lifecycle.js?v=222222222222')&&!promoted.includes('checklist.js?v=111111111111'),'activated field generation promotes newest prior data to complete compatible scripts');
 await assert.rejects(second.fetch('/pilot/logout','POST'));build='3'.repeat(64);network=true;const third=worker(build);await third.lifecycle('install');await third.lifecycle('activate');network=false;assert.ok(!(await(await third.fetch('/pilot/objects/4900/checklist')).text()).includes('retained-field-private'),'durable logout tombstone survives new shell generation');
 network=true;await third.fetch('/pilot/login','POST');assert.equal((await third.message({type:'CONSUME_LOGIN_CONFIRM',userId:73,url:'https://generation.test/pilot/objects'})).confirmed,false,'authenticated response without password attempt cannot prove a fresh login');failedLogin=true;await third.fetch('/pilot/login','POST',true,'password=incorrect');failedLogin=false;await third.fetch('/pilot/objects');assert.equal((await third.message({type:'CONSUME_LOGIN_CONFIRM',userId:73,url:'https://generation.test/pilot/objects'})).confirmed,false,'failed password followed by valid surviving-cookie GET cannot prove login');loginRedirect=true;await third.fetch('/pilot/otiz/login','POST',true,'password=fixture-success');loginRedirect=false;const proof=await third.message({type:'CONSUME_LOGIN_CONFIRM',userId:73,url:'https://generation.test/pilot/objects'});assert.ok(proof.confirmed,'explicit login proves actor');failIdentityWrite=true;await assert.rejects(third.message({type:'FIELD_ACTOR_CONFIRMED',userId:73,epoch:2,nonce:proof.proof.nonce}));const retainedProof=await third.message({type:'CONSUME_LOGIN_CONFIRM',userId:73});assert.equal(retainedProof.proof?.nonce,proof.proof.nonce,'identity write failure retains login proof');const confirmed=await third.message({type:'FIELD_ACTOR_CONFIRMED',userId:73,epoch:2,nonce:proof.proof.nonce});assert.equal(confirmed.ok,true,'same confirmed login safely resumes after write failure');assert.equal((await third.message({type:'FIELD_ACTOR_CONFIRMED',userId:73,epoch:2,nonce:proof.proof.nonce})).ok,true,'duplicate acknowledgement is idempotent only for exact active identity');network=false;await assert.rejects(third.fetch('/pilot/logout','POST'));assert.equal((await third.message({type:'FIELD_ACTOR_CONFIRMED',userId:73,epoch:2,nonce:proof.proof.nonce})).ok,false,'used proof cannot clear later logout');
 build='4'.repeat(64);network=true;assetFailure=true;const failed=worker(build);await assert.rejects(failed.lifecycle('install'));network=false;const priorAsset=pathsFor('3'.repeat(64)).at(-1);assert.equal(await(await third.fetch(priorAsset,'GET',false)).text(),'bytes:'+priorAsset,'failed mandatory install preserves complete active generation');const retainedShell=await(await third.fetch('/pilot/construction-control')).text();assert.ok(retainedShell.includes('checklist.js?v=333333333333')&&!retainedShell.includes('444444444444'),'failed install does not change active offline navigation generation');assert.ok(!(await(await third.fetch('/pilot/objects/4900/checklist')).text()).includes('retained-field-private'),'failed build cannot clear active tombstone');
 console.log('PASS: RELIABLE-FIELD-OFFLINE-001 generation activation/privacy continuity');
}

// CHECKLIST-SYNC-UPDATE-001: public readiness must use a compatible active worker
// while a later generation waits; compatibility and identity still precede use.
{
 const lifecycleSource=fs.readFileSync(new URL('../../app/YiiRuntime/Assets/field-offline-lifecycle.js',import.meta.url),'utf8');
 async function lifecycleCase(options={}) {
  const {protocol=3, generation='a'.repeat(64), waiting=false, installing=false,
   firstInstall=false, activeState='activated', actorUser=73, actorEpoch=0,
   workerUser=73, workerEpoch=0, tombstone=false, managedCache=true, expected=null}=options;
  let opens=0, compatibilityChecked=false, installingObserved=false;
  const notices=[], messages=[];
  class Channel { constructor() {
   this.port1={onmessage:null};
   this.port2={postMessage:value=>queueMicrotask(()=>this.port1.onmessage?.({data:value}))};
  }}
  const active={state:activeState,
   addEventListener(type,listener) { queueMicrotask(()=>{this.state='activated';listener();}); },
   removeEventListener() {},
   postMessage(message,ports) {
    messages.push(message.type);
    if(message.type==='FIELD_RUNTIME_INFO') {
     assert.equal(opens,0,'compatibility handshake must precede DB open');
     assert.equal(this.state,'activated','only activated worker can authorize readiness');
     compatibilityChecked=protocol===3 && typeof generation==='string' && generation!=='';
     if(protocol!==null) ports[0].postMessage({protocol,generation,...(managedCache?{capabilities:['managed-field-cache-v1']}:{})});
    } else if(message.type==='FIELD_CHECK_ACTOR') {
     ports[0].postMessage({ok:true,identity:{userId:workerUser,epoch:workerEpoch,tombstone:false}});
    } else ports[0].postMessage({ok:false});
   }
  };
  const neverUseWaiting={postMessage(){throw Error('must not use waiting worker');}};
  const registration={active:firstInstall?null:active,waiting:waiting?neverUseWaiting:null,installing:null};
  if(installing) registration.installing={state:'installing',
   addEventListener(type,listener) {
    installingObserved=true;
    if(installing==='stalled') return;
    queueMicrotask(()=>{this.state=installing==='failed'?'redundant':'installed';registration.waiting=this.state==='installed'?neverUseWaiting:null;listener();});
   }, removeEventListener() {}
  };
  const privateShell={setAttribute(){}};
  const element=()=>({dataset:{},setAttribute(){},replaceChildren(){},append(){},textContent:''});
  const document={body:{dataset:{authenticatedUserId:'73'},prepend:el=>notices.push(el)},
   querySelector:selector=>selector==='.fm2-shell'?privateShell:null,
   createElement:element,createTextNode:text=>text};
  const store={
   async open(){assert(compatibilityChecked,'store must not open before compatibility');opens++;},
   async deviceId(){return 'device';},
   async actorState(){return {deviceInstallationId:'device',activeUserId:actorUser,epoch:actorEpoch,tombstonedAt:tombstone?1:null};},
   onActorChange(){},publicMessage:message=>message
  };
  const serviceWorker={controller:firstInstall?null:active,
   getRegistration:async()=>registration, register:async()=>registration,
   get ready(){return Promise.resolve().then(()=>{registration.active=active;return registration;});},
   addEventListener(){}}
  const sandbox={document,navigator:{serviceWorker},isSecureContext:true,
   location:{href:'https://field.test/pilot/objects/2797/checklist'},FMonitorFieldStore:store,
   MessageChannel:Channel,setTimeout:(fn,ms)=>setTimeout(fn,Math.min(ms,20)),clearTimeout,console,URL};
  vm.runInNewContext(lifecycleSource,sandbox);
  if(expected) {
   await assert.rejects(sandbox.FMonitorFieldLifecycle.ready,error=>error.code===expected,
    'real incompatibility/authentication failures remain fail-closed');
   if(expected==='UPDATE_WAITING') {
    assert.equal(opens,0,'incompatible worker cannot migrate device store');
    assert.equal(notices.length,0,'incompatible worker does not insert global update banner');
   } else assert(messages.includes('CONSUME_LOGIN_CONFIRM'),'actor mismatch requires explicit login proof');
  } else {
   await sandbox.FMonitorFieldLifecycle.ready;
   assert.equal(opens,1,'compatible active worker permits store open despite waiting update');
   assert(messages.includes('FIELD_CHECK_ACTOR'),'readiness must still check worker actor');
   assert.equal(messages.includes('FIELD_CLIENT_GENERATION'),managedCache,'only managed workers receive optional generation RPC');
   assert.equal(notices.length,0,'compatible waiting update is not an error');
   if(installing && !firstInstall) assert(!installingObserved,'working active worker must not wait on new installation');
  }
 }
 const cases=[
  ['compatible active',{}],
  ['old core-compatible active with waiting update',{waiting:true,managedCache:false}],
  ['compatible active with waiting update',{waiting:true}],
  ['compatible active while installing update',{installing:true}],
  ['compatible active while installation is stalled',{installing:'stalled'}],
  ['compatible active while installation fails',{installing:'failed'}],
  ['first installation waits for active',{firstInstall:true}],
  ['selected activating worker settles',{activeState:'activating'}],
  ['nonresponsive active',{protocol:null,expected:'UPDATE_WAITING'}],
  ['incompatible active',{protocol:2,expected:'UPDATE_WAITING'}],
  ['incompatible active with waiting update',{protocol:2,waiting:true,expected:'UPDATE_WAITING'}],
  ['incompatible active while installing',{protocol:2,installing:true,expected:'UPDATE_WAITING'}],
  ['missing generation with waiting update',{generation:'',waiting:true,expected:'UPDATE_WAITING'}],
  ['redundant worker',{activeState:'redundant',expected:'UPDATE_WAITING'}],
  ['tombstone with waiting update',{tombstone:true,waiting:true,expected:'AUTH_REQUIRED'}],
  ['other local actor with waiting update',{actorUser:95,waiting:true,expected:'AUTH_REQUIRED'}],
  ['other worker actor with waiting update',{workerUser:95,waiting:true,expected:'AUTH_REQUIRED'}],
  ['worker epoch mismatch with waiting update',{workerEpoch:1,waiting:true,expected:'AUTH_REQUIRED'}],
 ];
 const failures=[];
 for(const [name,options] of cases) {
  try {await lifecycleCase(options);console.log('PASS lifecycle: '+name);}
  catch(error) {failures.push(name+': '+error.message);console.log('FAIL lifecycle: '+name+': '+error.message);}
 }
 assert.deepEqual(failures,[],'INTENDED_RED CHECKLIST-SYNC-UPDATE-001 readiness during compatible update');
 console.log('PASS: CHECKLIST-SYNC-UPDATE-001 lifecycle '+cases.length+' cases');
}

// OFFLINE-WORKER-COMPATIBILITY-001: the managed commands added after protocol3
// need their own capability; preserve the older checklist/identity protocol.
{
 const preparationSource=fs.readFileSync(new URL('../../app/YiiRuntime/Assets/field-offline-preparation.js',import.meta.url),'utf8');
 const capability='managed-field-cache-v1';
 async function preparationCase({capabilities,offline=false,acceptOwn=true}) {
  const messages=[],writes=[],count={textContent:''},details={textContent:''},login={hidden:true};
  let finish;
  const finished=new Promise(resolve=>finish=resolve);
  const summary={dataset:{},setAttribute(){},querySelector(){return details;},set title(value){this.detail=value;if(this.dataset.state!=='preparing')queueMicrotask(finish);}};
  const offlineState={set textContent(value){this.text=value;queueMicrotask(finish);}};
  const queue={dataset:{userId:'73'}},shell={dataset:{userId:'73'}};
  const document={querySelector(selector){return {
   '[data-control-queue]':offline?null:queue,'[data-offline-shell]':offline?shell:null,
   '[data-offline-summary]':summary,'[data-offline-count]':count,
   '[data-offline-state]':offlineState,'[data-offline-login]':login,
   '[data-offline-list]':{replaceChildren(){}},
  }[selector]??null;}};
  class Channel {constructor(){this.port1={};this.port2={postMessage:value=>queueMicrotask(()=>this.port1.onmessage?.({data:value}))};}}
  const worker={postMessage(message,ports){
   messages.push(message.type);
   if(message.type==='FIELD_RUNTIME_INFO')ports[0].postMessage({protocol:3,generation:'a'.repeat(64),capabilities});
   else if(message.type==='FIELD_CHECK_ACTOR')ports[0].postMessage({ok:true,identity:{userId:73,epoch:0,tombstone:false}});
   else if(Array.isArray(capabilities)&&capabilities.includes(capability)&&message.type==='FIELD_SET_OWN_OBJECTS')ports[0].postMessage({ok:acceptOwn});
   // The real pre-managed protocol3 worker silently ignores unknown commands.
  }};
  const registration={active:worker,waiting:{postMessage(){throw Error('must not activate waiting worker');}}};
  const store={async open(){},async deviceId(){return 'device';},async actorState(){return {activeUserId:73,epoch:0};},async getPreparation(){return null;},async putPreparationFenced(value){writes.push(value);},onActorChange(){},publicMessage:m=>m};
  const sandbox={document,window:new EventTarget(),navigator:{serviceWorker:{register:async()=>registration,ready:Promise.resolve(registration),controller:worker}},isSecureContext:true,
   location:{origin:'https://field.test',href:'https://field.test/pilot/construction-control'},
   FMonitorFieldStore:store,FMonitorFieldLifecycle:{ready:Promise.resolve()},
   fetch:async()=>({ok:true,status:200,redirected:false,headers:new Headers({'content-type':'application/json'}),json:async()=>({userId:73,items:[],total:0,pages:1,page:1,setVersion:'empty'})}),
   MessageChannel:Channel,AbortSignal,AbortController,URL,Headers,crypto:globalThis.crypto,Intl,Date,
   setTimeout:(fn,ms)=>setTimeout(fn,Math.min(ms,25)),clearTimeout,console};
  vm.runInNewContext(preparationSource,sandbox);
  await Promise.race([finished,new Promise((_,reject)=>setTimeout(()=>reject(Error('UI did not settle')),250))]);
  return {messages,writes,count,summary,offlineState,login,emit:type=>sandbox.window.dispatchEvent(new Event(type))};
 }
 for(const capabilities of [undefined,[],['unrelated'],capability,{}]) {
  const result=await preparationCase({capabilities});
  assert.equal(result.count.textContent,'Обновите ФМ2','INTENDED_RED old protocol3 must explain update instead of timing out');
  assert.match(result.summary.detail,/Закройте все вкладки/);
  assert(!result.messages.includes('FIELD_SET_OWN_OBJECTS'),'unsupported command must not be sent');
  assert.equal(result.writes.length,0,'update cannot rewrite preparation or pending data');
 }
 const ready=await preparationCase({capabilities:[capability]});
 assert.equal(ready.summary.dataset.state,'ready','managed worker still prepares empty own set');
 assert(ready.messages.includes('FIELD_SET_OWN_OBJECTS'));
 const rejected=await preparationCase({capabilities:[capability],acceptOwn:false});
 assert.equal(rejected.summary.dataset.state,'error','real rejection cannot become ready/update');
 const attempts=result=>result.messages.filter(type=>type==='FIELD_SET_OWN_OBJECTS').length;
 const beforeBurst=attempts(ready),beforeRetry=attempts(rejected);
 for(let i=0;i<3;i++)ready.emit('fm:personal-list-changed');
 rejected.emit('online');
 await new Promise(resolve=>setTimeout(resolve,100));
 assert.equal(attempts(ready),beforeBurst+1,'three quick changes trigger one preparation');
 assert.equal(attempts(rejected),beforeRetry+1,'reconnect retries failed preparation');
 const offline=await preparationCase({offline:true});
 assert.match(offline.offlineState.text,/Закройте все вкладки/,'offline shell explains version mismatch');
 assert.equal(offline.login.hidden,true,'worker update is not an authentication failure');
 assert(!offline.messages.includes('FIELD_CACHE_STATUS'),'offline shell must not send unsupported RPC');
 let runtimeReply;
 listeners.get('message')({data:{type:'FIELD_RUNTIME_INFO'},ports:[{postMessage:value=>runtimeReply=value}]});
 assert(runtimeReply.capabilities.includes(capability),'real worker advertises its managed commands');
 console.log('PASS OFFLINE-WORKER-COMPATIBILITY-001 preparation, offline shell and real worker capability');
}
