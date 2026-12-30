import {createRequire} from 'node:module';
import {checkAdminForm} from '../Support/admin_form_layout.mjs';
const require=createRequire(import.meta.url);
let raw='';for await(const part of process.stdin)raw+=part;
const input=JSON.parse(raw),{chromium}=require(input.playwright);
const browser=await chromium.launch({headless:true}),failures=[];
const check=(condition,message)=>{if(!condition)failures.push(message);};
try {
 for(const width of [1440,768,390]){
  const context=await browser.newContext({viewport:{width,height:900}});
  await context.addCookies(Object.entries(input.adminCookies).map(([name,value])=>({name,value,url:input.url+'/pilot'})));
  const page=await context.newPage();
  await page.goto(input.url+'/pilot/admin/users?q=Layout&status=active&role=9210');
  await page.locator('.fm2-user-table').waitFor();await page.evaluate(()=>document.fonts.ready);
  if (width === 1440) {
    await checkAdminForm(page, '.fm2-invite-panel');
    const roles = await context.newPage();
    await roles.goto(input.url+'/pilot/admin/roles');
    await roles.locator('.fm2-role-name').first().evaluate(el => el.textContent = 'ДлинноеНазвание'.repeat(8));
    await roles.setViewportSize({width:320,height:640});
    const disclosure = roles.locator('.fm2-role-surface summary').first();
    await disclosure.focus();
    await disclosure.press('Enter');
    check(await roles.locator('.fm2-role-surface details[open] a[href^="/pilot/admin/roles?members="]').first().isVisible(), 'role opens from keyboard and links to assignments');
    check(await roles.locator('.fm2-role-surface').evaluate(el => el.scrollWidth <= el.clientWidth && document.documentElement.scrollWidth <= innerWidth), 'long role names wrap without horizontal scrolling');
    await roles.close();
  }
  const geometry=await page.evaluate(()=>{
   const nav=document.querySelector('nav[aria-label="Страницы пользователей"]');
   const links=[...nav.querySelectorAll('a')],one=links.find(e=>e.textContent.trim()==='1').getBoundingClientRect(),two=links.find(e=>e.textContent.trim()==='2').getBoundingClientRect();
   const wrap=document.querySelector('.fm2-user-table').parentElement,style=getComputedStyle(nav);
   return {pageGap:two.left-one.right,sameRow:Math.abs(two.top-one.top)<2,innerVertical:wrap.scrollHeight>wrap.clientHeight+1,overflow:document.documentElement.scrollWidth>innerWidth,rows:document.querySelectorAll('.fm2-user-table tbody tr').length,padding:[style.paddingTop,style.paddingRight,style.paddingBottom,style.paddingLeft].map(parseFloat)};
  });
  console.log(JSON.stringify({width,...geometry}));
  check(geometry.sameRow&&geometry.pageGap>=0&&geometry.pageGap<=16,`INTENDED_RED ${width}: page numbers must remain adjacent`);
  check(!geometry.innerVertical,`INTENDED_RED ${width}: table must not have nested vertical scroll`);
  check(!geometry.overflow,`${width}: no document horizontal overflow`);
  check(geometry.rows===25,`${width}: full page of users`);
  check(geometry.padding.every(v=>v>=12),`INTENDED_RED ${width}: pagination inset`);
  await page.screenshot({path:input.artifacts+`/users-${width}.png`,fullPage:true});
  const second=page.getByRole('navigation',{name:'Страницы пользователей'}).getByRole('link',{name:'2',exact:true});
  await second.focus();check(await second.evaluate(e=>document.activeElement===e),`${width}: keyboard focus`);
  await second.click();const query=new URL(page.url()).searchParams;
  check(['Layout','active','9210','2'].every((value,i)=>query.get(['q','status','role','page'][i])===value),`${width}: query survives pagination`);
  check(await page.locator('.fm2-user-table tbody tr').count()===2,`${width}: page two rows`);
  check(await page.getByRole('navigation',{name:'Страницы пользователей'}).locator('a[aria-current="page"]').textContent()==='2',`${width}: current page`);
  await page.locator('[data-user-editor-open]').first().click();await page.locator('[data-user-editor-dialog][open]').waitFor();
  if (width === 1440) await checkAdminForm(page, '[data-user-role-form]');
  const dialog=page.getByRole('dialog',{name:'Доступ пользователя'});
  await dialog.waitFor();
  const roleForm=dialog.locator('[data-user-role-form]');
  check(await roleForm.locator('[data-shlz-select] .shlz-select__trigger[role="combobox"]').count()===1,
   `${width}: assign roles with the shared shlz select`);
  check(await dialog.locator('select:visible, [role="combobox"]:not(.shlz-select__trigger), button[type="submit"]:not(.shlz-button,.shlz-tag__remove)').count()===0,
   `${width}: no parallel picker or unstyled actions in the editor`);
  if(width===390)await page.setViewportSize({width:320,height:480});
  const usable=await dialog.evaluate(root=>{
   const body=root.querySelector('[data-user-editor-host]');
   const last=body.querySelector('[data-user-editor]').lastElementChild;
   body.scrollTop=body.scrollHeight;
   const bounds=body.getBoundingClientRect();
   return !body.querySelector('[data-user-editor-back]') && body.scrollWidth<=body.clientWidth &&
    body.querySelector('h1').getBoundingClientRect().left-bounds.left>=16 &&
    last.getBoundingClientRect().bottom<=bounds.bottom+1 &&
    root.querySelector('footer').getBoundingClientRect().bottom<=innerHeight;
  });
  check(usable,`${width}: user editor content fits and last action scrolls into view`);
  await page.locator(width===390?'[data-user-editor-done]':'[data-user-editor-close]').click();
  check(await page.locator('[data-user-editor-open]').first().evaluate(e=>e===document.activeElement),`${width}: editor restores focus`);
  await context.close();
 }
 // CHECKLIST-SYNC-UPDATE-001: compatible updates stay usable; real incompatibility stays contextual.
 for(const state of ['waiting','incompatible-waiting','activated','auth-required']){
  const context=await browser.newContext();
  await context.route('**/pilot/layout-notice-test',route=>route.fulfill({contentType:'text/html',body:'<body data-authenticated-user-id="73"><div class="fm2-shell"><main>Рабочая страница</main></div></body>'}));
  const page=await context.newPage();await page.goto(input.url+'/pilot/layout-notice-test');
  await page.evaluate(state=>{
   window.fixtureWrites=0;window.fixtureOpens=0;window.fixtureWorkerCalls=[];window.fixtureWaitingCalls=[];window.fixtureListeners={};
   const active={state:'activated',postMessage(message,ports){window.fixtureWorkerCalls.push(message.type);ports[0].postMessage(message.type==='FIELD_RUNTIME_INFO'?{protocol:state==='incompatible-waiting'?2:3,generation:'a'.repeat(64)}:message.type==='FIELD_CHECK_ACTOR'?{ok:true,identity:{userId:73,epoch:0,tombstone:false}}:{ok:true});}};
   const registration={active,waiting:state.includes('waiting')?{postMessage(message){window.fixtureWaitingCalls.push(message.type);}}:null};
   Object.defineProperty(navigator,'serviceWorker',{configurable:true,value:{getRegistration:async()=>registration,register:async()=>registration,controller:active,addEventListener(type,fn){window.fixtureListeners[type]=fn;}}});
   window.FMonitorFieldStore={open:async()=>{window.fixtureOpens++;},deviceId:async()=>'device',actorState:async()=>({activeUserId:73,epoch:0,tombstonedAt:state==='auth-required'?1:null}),putActorState:async()=>{window.fixtureWrites++;},onActorChange(){},publicMessage:message=>message};
  },state);
  await page.addScriptTag({path:new URL('../../app/YiiRuntime/Assets/field-offline-lifecycle.js',import.meta.url).pathname});
  const ready=await page.evaluate(()=>FMonitorFieldLifecycle.ready.then(()=>({ok:true}),e=>({ok:false,code:e.code})));
  if(state==='activated')await page.evaluate(()=>{for(let i=0;i<3;i++)window.fixtureListeners.message?.({data:{type:'FIELD_UPDATE_READY'}});});
  if(state==='auth-required')check(await page.locator('[data-field-identity-alert]').count()===1&&await page.locator('.fm2-shell').isHidden(),'authentication warning and private hide retained');
  else {
   check(await page.locator('[data-field-refresh-notice]').count()===0,'INTENDED_RED no global offline update banner '+state);
   check(await page.locator('.fm2-shell').isVisible(),'ordinary work remains visible '+state);
  }
  check(state==='incompatible-waiting'?ready.code==='UPDATE_WAITING':state==='auth-required'?ready.code==='AUTH_REQUIRED':ready.ok,'truthful lifecycle readiness '+state);
  check(await page.evaluate(()=>window.fixtureWrites)===0,'notice does not alter local data '+state);
  if(state.includes('waiting'))check(await page.evaluate(()=>window.fixtureWaitingCalls.length)===0,'waiting worker is not messaged or forcibly activated');
  if(state==='waiting')check(await page.evaluate(()=>window.fixtureWorkerCalls.includes('FIELD_RUNTIME_INFO')),'compatible active worker is checked before readiness');
  if(state==='incompatible-waiting')check(await page.evaluate(()=>window.fixtureOpens)===0,'incompatible active worker cannot open device store');
  await context.close();
 }
 if(failures.length)throw Error(failures.join('\n'));
 console.log('PASS ADMIN-LAYOUT-001 users desktop/tablet/mobile geometry and paging');
} finally {await browser.close();}
