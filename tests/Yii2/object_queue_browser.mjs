import fs from 'node:fs';
import {createRequire} from 'node:module';
const require=createRequire(import.meta.url),c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const {chromium}=require(c.playwright),browser=await chromium.launch({headless:true});
const check=(value,message)=>{if(!value)throw new Error(message);};
try {
 const context=await browser.newContext({viewport:{width:1440,height:1000}}),page=await context.newPage();
 const assetFailures=[];page.on('response',r=>{if(new URL(r.url()).pathname.startsWith('/pilot/assets/')&&r.status()>=400)assetFailures.push(r.status()+' '+r.url());});
 await page.goto(c.origin+'/pilot/login');await page.locator('[name=email]').fill(c.email);
 await page.locator('[name=email]').locator('xpath=ancestor::form').locator('button[type=submit]').click();
 await page.locator('[name=password]').fill(c.password);
 await Promise.all([page.waitForResponse(r=>r.url().endsWith('/pilot/login')&&r.status()===303),page.locator('[name=password]').locator('xpath=ancestor::form').locator('button[type=submit]').click()]);
 const response=await page.goto(c.origin+'/pilot/objects');check(response.status()===200,'INTENDED_RED Yii queue missing');
 await page.getByRole('heading',{name:'Объекты монтажа',exact:true}).waitFor();
 // Compare server-rendered and enhanced layouts independently of script timing.
 const nativeContext=await browser.newContext({javaScriptEnabled:false,storageState:await context.storageState()});
 const native=await nativeContext.newPage();
 await native.goto(c.origin+'/pilot/objects');
 const status='.fm2-object-filters .shlz-select-root';
 const rowTop=p=>p.locator('.fm2-object-identity').first().evaluate(async el=>{await document.fonts.ready;return el.getBoundingClientRect().top;});
 for(const width of [1440,1080,390]){
  for(const p of [native,page])await p.setViewportSize({width,height:1000});
  check(await native.locator(status+' select').isVisible(),'native status filter available without JS');
  check(await page.locator(status+' [role=combobox]').isVisible(),'enhanced status filter available');
  check(Math.abs(await rowTop(page)-await rowTop(native))<1,`status enhancement moved the first object at ${width}px`);
 }
 await nativeContext.close();
 await page.setViewportSize({width:1440,height:1000});
 const sections=await context.newPage();
 for(const width of [1440,390]){
  await sections.setViewportSize({width,height:900});
  let reference;
  for(const path of ['objects','dashboard','calendar','activity-journal','completion-register','admin/users']){
   await sections.goto(c.origin+'/pilot/'+path);
   const issues=await sections.evaluate(()=>{
    const problems=[];
    for(const el of document.querySelectorAll('input,textarea,select,[role=combobox]')){
     if(!el.getClientRects().length||getComputedStyle(el).visibility==='hidden')continue;
     const name=el.name||el.getAttribute('role')||el.tagName;
     if(el.matches('select,input[type=date]'))problems.push(`${name}: visible native picker`);
     if(el.matches('input:not([type=hidden],[type=checkbox],[type=radio],[type=file],[type=date]),textarea')){
      if(!el.matches('.shlz-input,.shlz-textarea,.shlz-date-field__input')||!el.closest('.shlz-field__control,.shlz-date-field__control'))problems.push(`${name}: missing shared field`);
     }
     if(el.matches('[role=combobox]:not(input)')&&!el.closest('[data-shlz-select]'))problems.push(`${name}: custom picker`);
    }
    if(document.querySelector('.shlz-field .shlz-field'))problems.push('nested field');
    return problems;
   });
   check(!issues.length,`${path} ${width}px: ${issues.join(', ')}`);
   const title=await sections.locator('.fm2-main h1').first().evaluate(async el=>{
    await document.fonts.ready;
    const rect=el.getBoundingClientRect(),style=getComputedStyle(el);
    return [rect.x,rect.y,style.fontSize,style.lineHeight,style.fontWeight,style.letterSpacing];
   });
   reference??=JSON.stringify(title);
   check(JSON.stringify(title)===reference,`${path} heading shifted at ${width}: ${title} vs ${reference}`);
  }
 }
 await sections.close();
 const button=page.locator('[data-inspection-schedule]').first();await button.focus();await page.keyboard.press('Enter');
 const dialog=page.locator('dialog[open]');await dialog.waitFor();
 const today=new Intl.DateTimeFormat('en-CA',{timeZone:'Europe/Moscow',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
 const inspectionHidden=dialog.locator('.shlz-date-picker input[type="hidden"][name=inspectionDate]'),inspectionRoot=inspectionHidden.locator('xpath=ancestor::*[contains(concat(" ",normalize-space(@class)," ")," shlz-date-picker ")]'),inspectionVisible=inspectionRoot.locator('.shlz-date-field__input'),inspectionNative=dialog.locator('input[type="date"][data-native-date-name=inspectionDate]');
 check(await inspectionHidden.inputValue()===today,'default date Moscow today');check(await inspectionNative.getAttribute('min')===today,'minimum date Moscow today');
 check(await dialog.locator('[name=_csrf]').count()===1,'native CSRF in dialog');
 await inspectionVisible.fill('12.09.2099');await inspectionVisible.press('Tab');check(await inspectionHidden.inputValue()==='2099-09-12','public picker owns exact inspection ISO date');
 await Promise.all([page.waitForResponse(r=>r.url().endsWith('/inspection-schedule')&&r.status()===303),dialog.locator('button[type=submit]').click()]);
 await page.waitForURL(c.origin+'/pilot/objects?inspectionScheduled=2099-09-12');await page.getByText(/Инспекция запланирована на 12\.09\.2099/).waitFor();
 check(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'desktop has no page overflow');
 const feedbackOverlay=await page.locator('.fm2-feedback-fab').evaluate(element=>{const box=element.getBoundingClientRect(),style=getComputedStyle(element);return{width:box.width,height:box.height,right:innerWidth-box.right,bottom:innerHeight-box.bottom,border:parseFloat(style.borderTopWidth),shadow:style.boxShadow,background:style.backgroundColor};});check(feedbackOverlay.width>=48&&feedbackOverlay.height>=48&&feedbackOverlay.right>=16&&feedbackOverlay.bottom>=16,'feedback overlay stays fully inset');check(feedbackOverlay.border>=2&&feedbackOverlay.shadow!=='none','feedback overlay has distinct edge and elevation');
 await page.screenshot({path:c.artifacts+'/queue-desktop.png',fullPage:true});
 await page.goto(c.origin+'/pilot/objects');
 const originalFilters=await page.locator('.fm2-object-filters').elementHandle();
 await page.locator('.shlz-pagination a[rel=next]').click();
 await page.waitForURL(/page=2/);
 check(await originalFilters.evaluate(el=>el.isConnected),'pagination preserves filter controls');
 await page.goBack();
 await page.locator('.shlz-pagination a[rel=next]').waitFor();
 await page.locator('.shlz-pagination a[rel=next]').click();
 await page.waitForURL(/page=2/);
 const originalShell=await page.locator('.fm2-sidebar').elementHandle();
 await page.locator('[name=q]').fill('NO-MATCH-999999');
 await page.locator('.fm2-object-filters button[type=submit]').click();
 await page.locator('.fm2-queue-empty').waitFor();
 check(await page.locator('.shlz-pagination').count()===0,'empty search removes stale pagination');
 const statusField=page.locator('.fm2-object-filters .shlz-select-root');
 for(const [width,height] of [[1440,900],[390,900],[390,540]]){
  await page.setViewportSize({width,height});
  await statusField.getByRole('combobox').click();
  const last=statusField.getByRole('option').last();
  await last.waitFor();
  if(height===540)check(await statusField.getByRole('listbox').evaluate(el=>el.getBoundingClientRect().bottom<=el.parentElement.getBoundingClientRect().top),'low menu opens above the trigger');
  await statusField.getByRole('listbox').evaluate(el=>{el.scrollTop=el.scrollHeight;});
  check(await last.evaluate(el=>{
   const box=el.getBoundingClientRect();
   return el.contains(document.elementFromPoint(box.x+box.width/2,box.y+box.height/2));
  }),`last option clipped over empty results at ${width}px`);
  await last.click();
  await statusField.getByRole('combobox').click();
  await statusField.getByRole('option').first().click();
 }
 await page.setViewportSize({width:1440,height:1000});
 check((await page.locator('[name=q]').count())===1,'search on actual second page');
 await page.locator('[name=q]').fill('REG-451201');
 const search=page.locator('[name=q]').locator('xpath=ancestor::form');await search.locator('button[type=submit]').click();await page.waitForURL(/q=REG-451201/);
 check(await originalShell.evaluate(el=>el.isConnected),'search preserves the shell');
 check(await page.locator('a[href="/pilot/objects/451201"]').count()>0,'filtered object link remains');check(!new URL(page.url()).searchParams.has('page'),'new browser search drops page2');
 await page.setViewportSize({width:390,height:844});await page.screenshot({path:c.artifacts+'/queue-mobile.png',fullPage:true});
 check(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1),'mobile has no page overflow');
 await page.locator('[data-inspection-schedule]').first().click();await page.locator('dialog[open]').waitFor();await page.keyboard.press('Escape');
 check(await page.locator('dialog[open]').count()===0,'Escape closes dialog');
 await page.getByRole('link',{name:'Сбросить',exact:true}).click();await page.waitForURL(c.origin+'/pilot/objects');check(await page.locator('[name=q]').inputValue()==='','reset clears query');
 await page.route(/\/pilot\/objects\?.*q=REG-451201/,route=>route.fulfill({contentType:'text/html',body:'<p>Not a queue</p>'}),{times:1});
 await page.locator('[name=q]').fill('REG-451201');
 await Promise.all([page.waitForEvent('request',r=>r.isNavigationRequest()&&r.url().includes('q=REG-451201')),page.locator('.fm2-object-filters button[type=submit]').click()]);
 await page.waitForURL(/q=REG-451201/);
 await page.locator('a[href="/pilot/objects/451201"]').first().waitFor();
 const nav=page.getByRole('navigation',{name:'Основная навигация'});
 for(const name of ['Объекты монтажа','Пользователи','Роли'])check(await nav.getByRole('link',{name,exact:true}).isVisible(),'mobile navigation remains accessible: '+name);
 await page.emulateMedia({reducedMotion:'reduce'});
 const users=nav.getByRole('link',{name:'Пользователи',exact:true});
 const feedback=await users.evaluate(el=>{
  // Observe after the application click handler, without leaving the test page.
  let result;
  window.addEventListener('click',event=>{
   result=!event.defaultPrevented&&!['progress','wait'].includes(getComputedStyle(el).cursor)&&el.hasAttribute('data-fm2-pending')&&!el.hasAttribute('aria-current')&&getComputedStyle(el,'::after').animationName==='none';
   event.preventDefault();
  },{once:true});
  el.click();
  return result;
 });
 check(feedback,'pending link respects reduced motion and current page');
 await page.keyboard.press('Escape');
 check(await users.getAttribute('data-fm2-pending')===null,'escape clears pending navigation');
 await Promise.all([page.waitForResponse(r=>new URL(r.url()).pathname==='/pilot/admin/users'&&r.status()===200),users.click()]);
 await page.waitForURL(c.origin+'/pilot/admin/users');
 await Promise.all([page.waitForResponse(r=>new URL(r.url()).pathname==='/pilot/admin/roles'&&r.status()===200),page.getByRole('navigation',{name:'Основная навигация'}).getByRole('link',{name:'Роли',exact:true}).click()]);
 await page.waitForURL(c.origin+'/pilot/admin/roles');await page.goto(c.origin+'/pilot/objects');
 const logout=page.getByRole('button',{name:'Выйти',exact:true});check(await logout.isVisible(),'mobile logout visible');await logout.click();await page.waitForURL(c.origin+'/pilot/login');
 check(assetFailures.length===0,'assets loaded: '+assetFailures.join(','));
 fs.writeFileSync(c.result,JSON.stringify({scheduled:true,desktop:true,mobile:true,assetFailures}));
} finally {await browser.close();}
