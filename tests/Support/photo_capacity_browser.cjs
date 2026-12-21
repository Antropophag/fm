const fs=require('node:fs'),assert=require('node:assert/strict');
const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8')),{chromium}=require(c.playwright);
const pause=ms=>new Promise(r=>setTimeout(r,ms));
async function until(fn,label){for(let n=0;n<300;n++){if(await fn())return;await pause(50);}throw Error(label);}
(async()=>{
 const browser=await chromium.launch({headless:true}),context=await browser.newContext({viewport:{width:393,height:852}}),page=await context.newPage();
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 try{
 await page.goto(c.origin+'/pilot/login');await page.locator('[name=email]').fill(c.email);await page.locator('button[type=submit]').click();await page.locator('[name=password]').fill(c.password);await page.locator('button[type=submit]').click();await page.waitForURL(u=>!u.pathname.includes('/login'));
 await page.goto(c.origin+'/pilot/objects/4512/checklist');await page.locator('[data-field-ready=true]').waitFor();
 // Actual image preparation and decoder concurrency observation (mobile viewport, not hardware).
 const measured=await page.evaluate(async({large,boundary})=>{
  const file=(bytes,name)=>new File([Uint8Array.from(bytes)],name,{type:'image/jpeg'});
  const original=createImageBitmap;let live=0,peak=0,calls=0;const decoded=[];
  globalThis.createImageBitmap=async(...args)=>{if(args[0]?.name==='wide.png'&&(!args[1]?.resizeWidth||args[1].resizeWidth>2560))throw Error('INTENDED_RED wide-raster decode request is unbounded');calls++;live++;peak=Math.max(peak,live);try{const image=await original(...args);decoded.push([image.width,image.height]);return image;}finally{live--;}};
  const start=performance.now();const photos=await Promise.all([FMonitorFieldPhoto.preparePhoto(file(large,'real-size.jpg')),FMonitorFieldPhoto.preparePhoto(file(boundary,'boundary.jpg'))]);
  const png=async(w,h,name)=>{const cv=document.createElement('canvas');cv.width=w;cv.height=h;cv.getContext('2d').fillRect(0,0,w,h);const blob=await new Promise(r=>cv.toBlob(r,'image/png'));cv.width=cv.height=1;return new File([blob],name,{type:'image/png'});};
  const small=await png(8,2,'small.png'),smallResult=await FMonitorFieldPhoto.preparePhoto(small);const unchanged=smallResult.blob===small;
  const wide=await png(16000,1,'wide.png'),wideResult=await FMonitorFieldPhoto.preparePhoto(wide),wideBitmap=await original(wideResult.blob);const wideGeometry=[wideBitmap.width,wideBitmap.height];wideBitmap.close();
  const geometry=[];for(const p of photos){const im=await original(p.blob);geometry.push([im.width,im.height,p.size,p.sha256.length]);im.close();}
  // Valid JPEG header with64008000 pixels: must be rejected before bitmap API.
  const bytes=Uint8Array.from(boundary);for(let i=2;i<bytes.length-9;i++){if(bytes[i]===255&&[192,193,194].includes(bytes[i+1])){bytes[i+5]=8001>>8;bytes[i+6]=8001&255;break;}}
  const prior=calls;let rejected='';try{await FMonitorFieldPhoto.preparePhoto(file(bytes,'oversize.jpg'));}catch(e){rejected=e.message;}
  const invalid=[];
  for(const type of ['image/jpeg','image/png','image/webp']){const before=calls;let message='';try{await FMonitorFieldPhoto.preparePhoto(new File(['broken'], 'bad', {type}));}catch(e){message=e.message;}invalid.push({type,message,calls:calls-before});}
  for(const type of ['image/png','image/webp']){const b=new Uint8Array(30),v=new DataView(b.buffer);if(type==='image/png'){v.setUint32(0,0x89504e47);v.setUint32(16,8000);v.setUint32(20,8001);}else{b.set([82,73,70,70],0);b.set([87,69,66,80,86,80,56,88],8);b[24]=7999&255;b[25]=7999>>8;b[27]=8000&255;b[28]=8000>>8;}const before=calls;let message='';try{await FMonitorFieldPhoto.preparePhoto(new File([b],'oversize',{type}));}catch(e){message=e.message;}invalid.push({type,message,calls:calls-before});}
  globalThis.createImageBitmap=original;return{invalid,peak,decoded,unchanged,wideGeometry,geometry,elapsed:performance.now()-start,rejected,extraCalls:calls-prior};
 },{large:Array.from(fs.readFileSync(c.large)),boundary:Array.from(fs.readFileSync(c.boundary))});
 assert(measured.decoded.every(([w,h])=>Math.max(w,h)<=2560),'bitmap allocation remains bounded for all aspect ratios');assert(measured.unchanged,'small PNG keeps exact bytes');assert(measured.decoded.some(([w,h])=>w===8&&h===2),'small image never upscaled');assert.deepEqual(measured.wideGeometry,[2560,1]);
 assert.equal(measured.peak,1,'preparation serializes concurrent callers');assert.deepEqual(measured.geometry.map(x=>x.slice(0,2)),[[2560,1920],[2560,2560]]);assert(measured.geometry.every(x=>x[2]<=5242880&&x[3]===64));assert(measured.rejected);assert.equal(measured.extraCalls,0,'oversize before decode');
 assert(measured.invalid.every(x=>x.message&&x.calls===0),'all malformed/oversize headers reject before decoder');
 fs.writeFileSync(c.artifacts+'/browser-measurement.json',JSON.stringify(measured));
 await page.locator('[data-open-gallery]').click();assert.equal(await page.locator('[data-gallery] a').count(),270,'all historical photos linked');
 assert.equal(await page.locator('[data-gallery] img[loading=lazy]').count(),270,'gallery defers offscreen decode');
 await page.locator('[data-gallery] a').last().scrollIntoViewIfNeeded();assert(await page.locator('[data-gallery] a').last().getAttribute('href'));
 const expectedLinks=await page.evaluate(()=>JSON.parse(atob(document.querySelector('[data-checklist]').dataset.projection)).photos.map(p=>p.viewUrl));assert.deepEqual(await page.locator('[data-gallery] a').evaluateAll(a=>a.map(x=>x.getAttribute('href'))),expectedLinks,'every historical original maps to its own section/photo URL');
 await page.locator('[data-gallery] img').last().evaluate(img=>img.decode());assert(await page.locator('[data-gallery] img').last().isVisible(),'last historical preview visibly available');fs.writeFileSync(c.artifacts+'/gallery-layout.json',JSON.stringify(await page.locator('[data-gallery] img').last().evaluate(img=>({rect:img.getBoundingClientRect().toJSON(),scrollY,innerHeight,width:img.naturalWidth,css:getComputedStyle(img).cssText,html:img.outerHTML,ancestors:Array.from((function*(e){while(e){yield {tag:e.tagName,cls:e.className,rect:e.getBoundingClientRect().toJSON(),display:getComputedStyle(e).display};e=e.parentElement;}})(img))}))));await page.screenshot({path:c.artifacts+'/gallery-120-mobile.png'});await page.locator('[data-close-gallery]').click();
 await context.setOffline(true);
 const files=[];for(let n=0;n<31;n++){const data=await page.evaluate(n=>{const cv=document.createElement('canvas');cv.width=4;cv.height=4;const ctx=cv.getContext('2d');ctx.fillStyle=`rgb(${n+130},20,70)`;ctx.fillRect(0,0,4,4);return cv.toDataURL().split(',')[1];},n);files.push({name:`new-${n}.png`,mimeType:'image/png',buffer:Buffer.from(data,'base64')});}
 const general=page.locator('[data-general-photos]');
 const local=()=>page.evaluate(async()=>{const s=FMonitorFieldStore,d=await s.deviceId();return s.list(s.scopeFor(73,d,4512),true);});
 await general.locator('[data-photo-input][multiple]').setInputFiles([{name:'failed.png',mimeType:'image/png',buffer:Buffer.from('broken')},files[0]]);
 await until(async()=> (await local()).filter(o=>o.type==='photo_uploaded').length===1,'one bad file does not lose following valid file');
 const survivor=(await local())[0];assert.equal(survivor.originalName,'new-0.png');
 await general.locator('[data-photo-input][multiple]').setInputFiles({...files[1],name:'failed.png'});
 await until(async()=> (await local()).length===2,'retry chosen file succeeds');
 assert.equal((await local()).find(o=>o.originalName==='new-0.png').clientOperationId,survivor.clientOperationId,'retry retains other identity');
 await general.locator('[data-photo-input][multiple]').setInputFiles(files.slice(2));
 await until(async()=> (await local()).filter(o=>o.type==='photo_uploaded').length===30,'thirty remaining slots queued');
 await page.locator('[data-toast][data-state=error]:visible').waitFor();assert.match(await page.locator('[data-toast]').innerText(),/1/,'overflow count remains visible');
 // Two independent calls/tabs race for last local slot in another section via real IndexedDB transactions.
 const race=async(p)=>p.evaluate(async()=>{
  const s=FMonitorFieldStore,d=await s.deviceId(),a=await s.actorState(d),scope=s.scopeFor(73,d,9999);
  const projection={revision:1,photos:Array.from({length:149},(_,i)=>({id:i+1,sectionId:1,clientOperationId:'old-'+i}))};
  try{await s.enqueue({scope,userId:73,objectId:9999,deviceInstallationId:d,actor:{deviceInstallationId:d,activeUserId:73,epoch:a.epoch},type:'photo_uploaded',payload:{sectionId:1,mime:'image/png',size:1,sha256:'a'.repeat(64),originalName:'race.png'},blob:new Blob(['x']),projection});return'accepted';}catch(e){return e.code;}
 });
 await context.setOffline(false);const other=await context.newPage();await other.goto(c.origin+'/pilot/objects/4512/checklist');await other.locator('[data-field-ready=true]').waitFor();
 assert.deepEqual((await Promise.all([race(page),race(other)])).sort(),['PHOTO_LIMIT_REACHED','accepted']);await other.close();
 // Fresh server projection can already contain an unacknowledged local operation.
 const reservations=await page.evaluate(async()=>{
  const s=FMonitorFieldStore,d=await s.deviceId(),state=await s.actorState(d),scope=s.scopeFor(73,d,9998),actor={deviceInstallationId:d,activeUserId:73,epoch:state.epoch};
  const base={scope,userId:73,objectId:9998,deviceInstallationId:d,actor,type:'photo_uploaded',payload:{sectionId:0,mime:'image/png',size:1,sha256:'b'.repeat(64),originalName:'reservation.png'},blob:new Blob(['y'])};
  const photos=Array.from({length:148},(_,i)=>({id:i+1,sectionId:0,clientOperationId:'old-'+i}));
  const first=await s.enqueue({...base,projection:{revision:1,photos}});
  const fresh={revision:2,photos:[...photos,{id:149,sectionId:0,clientOperationId:first.clientOperationId}]};
  let second;try{second=await s.enqueue({...base,projection:fresh});}catch(e){return{error:e.code};}
  await s.enqueue({...base,type:'photo_revoked',payload:{sectionId:0,photoId:1,reason:'pending'},blob:null,projection:fresh});
  let blocked='';try{await s.enqueue({...base,projection:fresh});}catch(e){blocked=e.code;}
  return{second:!!second,blocked};
 });
 assert.deepEqual(reservations,{second:true,blocked:'PHOTO_LIMIT_REACHED'},'receipt visibility not double-counted; pending revoke cannot free slot');
 const terminal=await page.evaluate(async()=>{
  const s=FMonitorFieldStore,d=await s.deviceId(),state=await s.actorState(d),actor={deviceInstallationId:d,activeUserId:73,epoch:state.epoch};const results=[];
  for(const [index,status]of ['discarded','superseded','rejected','conflict'].entries()){
   const scope=s.scopeFor(73,d,9900+index),projection={revision:1,photos:Array.from({length:149},(_,i)=>({id:i+1,sectionId:1,clientOperationId:'old-'+i}))};
   const args={scope,userId:73,objectId:9900+index,deviceInstallationId:d,actor,type:'photo_uploaded',payload:{sectionId:1,mime:'image/png',size:1,sha256:'c'.repeat(64),originalName:'terminal.png'},blob:new Blob(['z']),projection};
   const op=await s.enqueue(args),token=crypto.randomUUID();await s.acquireLease(scope,token,actor);
   if(status==='discarded')await s.discard(scope,op.clientOperationId,actor);
   else{await s.dispatch(scope,op.clientOperationId,token,1,actor);await s.retryState(scope,op.clientOperationId,token,{status:status==='superseded'?'conflict':status},actor);if(status==='superseded'){const replacement=await s.resolve(scope,op.clientOperationId,1,actor);await s.discard(scope,replacement.clientOperationId,actor);}}
   const before=await s.list(scope);await s.enqueue(args);results.push(before.some(o=>o.status===status));await s.releaseLease(scope,token);
  }return results;
 });assert.deepEqual(terminal,[true,true,true,true],'terminal reservations release quota through public queue API');

 await until(async()=> (await local()).filter(o=>o.status==='accepted').length===30,'automatic synchronization');
 await page.reload();await page.locator('[data-field-ready=true]').waitFor();assert.equal(await page.locator('[data-photo-total]').innerText(),'300');
 await page.locator('[data-open-gallery]').click();assert.equal(await page.locator('[data-gallery] a').count(),300);await page.locator('[data-gallery] a').last().scrollIntoViewIfNeeded();
 await page.setViewportSize({width:1366,height:900});await page.locator('[data-gallery] img').last().scrollIntoViewIfNeeded();await page.locator('[data-gallery] img').last().evaluate(img=>img.decode());assert(await page.locator('[data-gallery] img').last().isVisible(),'last preview visibly available');await page.screenshot({path:c.artifacts+'/gallery-150-desktop.png'});
 assert.equal(await page.locator('[data-total-progress]').innerText(),'0');assert.deepEqual(errors,[]);console.log('PASS browser capacity',JSON.stringify(measured));
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});
