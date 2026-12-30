const fs=require('node:fs');
const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const {chromium}=require(c.playwright);
const check=(x,m)=>{if(!x)throw Error(m)};
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
  const context=await browser.newContext({viewport:{width:1440,height:1000}});
  await context.addCookies(Object.entries(c.cookies).map(([name,value])=>({name,value,url:c.origin})));
  const page=await context.newPage();page.setDefaultTimeout(7000);
  // Every required surface loads the real shared asset and submits its selected value.
  const areas=[['/pilot/address-register','Лес','REG-510101'],['/pilot/completion-register?mode=all','Лес','REG-510101'],['/pilot/installers?status=employed','Иван','Иванов Иван'],['/pilot/otiz','Лес','REG-510101'],['/pilot/otiz/objects?year=all','Лес','REG-510101'],['/pilot/otiz/calculations/'+c.calculationId+'?group=objects','Лес','REG-510101'],['/pilot/otiz/calculations/'+c.calculationId+'?group=employees&excludeDismissed=1','Иван','Иванов Иван']];
  for(const [path,q,value]of areas){await page.goto(c.origin+path);const field=page.locator('input[data-search-suggestions]');await field.fill(q);await page.getByRole('option').first().waitFor();check(!await field.getAttribute('aria-activedescendant'),'no automatic active option '+path);await page.getByRole('option').first().click();check(await field.inputValue()===value,'choice '+path);await field.press('Enter');await page.waitForURL(u=>u.searchParams.get('q')===value);for(const[k,v]of new URL(c.origin+path).searchParams)check(new URL(page.url()).searchParams.get(k)===v,'retained filter '+path+' '+k);check((await page.locator('body').innerText()).includes(value),'submitted choice is visible '+path);}
  for(const method of ['pointer','keyboard']){
   await page.goto(c.origin+'/pilot/objects?status=needs_assignment_order');
   const field=page.locator('input[data-search-suggestions]');
   await field.fill('Марьина');
   const options=page.getByRole('option');
   const target=options.filter({hasText:'строение 3 · подъезд 2'});
   await target.waitFor();
   if(method==='pointer') await target.click();
   else {
    const index=(await options.allTextContents()).indexOf(await target.textContent());
    for(let i=0;i<=index;i++)await field.press('ArrowDown');
    await field.press('Enter');
   }
   const value=await field.inputValue();
   check(value!==''&&value.length<=120,'bounded choice '+method);
   const submitted=page.waitForResponse(r=>new URL(r.url()).searchParams.get('q')===value&&!r.request().headers()['x-fmonitor-search']);
   if(method==='pointer') await page.getByRole('button',{name:'Найти',exact:true}).click();
   else await field.press('Enter');
   check((await submitted).status()===200,'submitted long address '+method);
   await page.waitForURL(u=>u.searchParams.get('q')===value);
   const params=new URL(page.url()).searchParams;
   check(params.get('status')==='needs_assignment_order'&&params.get('q')===value,'retained queue filter '+method);
   check(await page.locator('a[href="/pilot/objects/510102"]').count()>0,'selected long address found '+method);
  }
  await page.goto(c.origin+'/pilot/objects?page=2');
  const input=page.locator('input[data-search-suggestions]');
  await input.fill('Лес');await page.getByRole('option').first().waitFor();
  check((await page.getByRole('option').allTextContents()).some(x=>x.includes('Лесная')),'tail option');
  check(await input.getAttribute('role')==='combobox','combobox role');
  check(!await input.getAttribute('aria-activedescendant'),'no automatic active option');
  check(await input.evaluate(e=>{const controls=[e,e.closest('.shlz-field__control')].filter(Boolean);return document.activeElement===e&&controls.some(c=>{const x=getComputedStyle(c);return x.outlineStyle!=='none'||x.boxShadow!=='none'})}),'visible input focus');
  check(await input.getAttribute('aria-expanded')==='true','expanded state');
  await input.press('ArrowDown');check(!!await input.getAttribute('aria-activedescendant'),'active descendant');
  await input.press('Enter');check(await input.inputValue()==='REG-510101','keyboard selection fills value');
  check(new URL(page.url()).searchParams.get('page')==='2','selection does not submit');
  await input.press('Enter');await page.waitForURL(/q=REG-510101/);
  check(await page.locator('a[href="/pilot/objects/510101"]').count()>0,'normal submission finds choice');
  await input.fill('Берё');await page.getByRole('option').first().waitFor();
  await input.press('ArrowDown');const firstOption=await input.getAttribute('aria-activedescendant');await input.press('ArrowDown');check((await input.getAttribute('aria-activedescendant'))!==firstOption,'ArrowDown advances');await input.press('ArrowUp');check(await input.getAttribute('aria-activedescendant')===firstOption,'ArrowUp reverses navigation');
  await page.screenshot({path:c.artifacts+'/suggestions-desktop.png'});
  await input.press('Escape');check(await input.getAttribute('aria-expanded')==='false','escape closes');
  check(await input.inputValue()==='Берё','escape retains query');
  await input.fill('Лес');await page.getByRole('option').first().click();check(await input.inputValue()==='REG-510101','pointer selection');
  // Obsolete network response after a later query must never replace current candidates.
  await page.route('**/pilot/objects?**',async route=>{
   if(route.request().headers()['x-fmonitor-search']!=='1')return route.continue();
   const q=new URL(route.request().url()).searchParams.get('q');
   if(q==='Старый')await new Promise(r=>setTimeout(r,500));
   await route.fulfill({contentType:'application/json',body:JSON.stringify({suggestions:[{value:q,label:q}]})});
  });
  const first=page.waitForRequest(r=>r.headers()['x-fmonitor-search']==='1'&&new URL(r.url()).searchParams.get('q')==='Старый');
  await input.fill('Старый');await first;await input.fill('Новый');
  await page.getByRole('option',{name:'Новый',exact:true}).waitFor();await page.waitForTimeout(650);
  check(await page.getByRole('option',{name:'Старый',exact:true}).count()===0,'stale response ignored');
  await input.fill('');await page.waitForTimeout(300);check(await input.getAttribute('aria-expanded')==='false','clear closes');
  // Dismissal and changed filters invalidate a pending reply even when abort is ignored.
  for(const action of ['escape','filter']){
   const req=page.waitForRequest(r=>r.headers()['x-fmonitor-search']==='1'&&new URL(r.url()).searchParams.get('q')==='Старый');await input.fill('Старый');await req;
   if(action==='escape')await input.press('Escape');else await input.locator('xpath=ancestor::form').locator('input[name=status]').evaluate(e=>{e.value='completed';e.dispatchEvent(new Event('change',{bubbles:true}))});
   await page.waitForTimeout(700);check(await page.getByRole('option',{name:'Старый',exact:true}).count()===0,'pending response invalidated '+action);await input.fill('');
  }
  const old=page.waitForRequest(r=>r.headers()['x-fmonitor-search']==='1'&&new URL(r.url()).searchParams.get('q')==='Старый');await input.fill('Старый');await old;await page.goto(c.origin+'/pilot/objects');await page.waitForTimeout(600);check(await page.getByRole('option').count()===0,'navigation clears obsolete candidates');
  await input.fill('<img src=x onerror=window.suggestionXss=1>');await page.getByRole('option').first().waitFor();check(await page.getByRole('option').first().innerText()==='<img src=x onerror=window.suggestionXss=1>','hostile label displayed as text');check(await page.getByRole('option').locator('img').count()===0,'no injected markup');check(!await page.evaluate(()=>window.suggestionXss),'no script execution');
  await page.unrouteAll();
  await input.fill('НетТакогоАдреса');await page.getByRole('status').filter({hasText:/не найден|нет совпадений/i}).waitFor();check(await page.getByRole('option').count()===0,'empty feedback has no choice');
  await page.route('**/pilot/objects?**',route=>route.request().headers()['x-fmonitor-search']==='1'?route.fulfill({status:503,body:'unavailable'}):route.continue());
  await input.fill('Ошибка');await page.getByRole('status').filter({hasText:/недоступ|не удалось/i}).waitFor();check(await input.inputValue()==='Ошибка','failure preserves typed query');await input.press('Enter');await page.waitForURL(u=>u.searchParams.get('q')==='Ошибка');check(await input.inputValue()==='Ошибка','free-text submit remains usable after error');
  await page.unrouteAll();
  await page.setViewportSize({width:390,height:844});await input.fill('Лес');await page.getByRole('option').first().waitFor();
  const box=await page.getByRole('listbox').boundingBox();check(box&&box.x>=0&&box.x+box.width<=391,'mobile dropdown bounds');
  await page.screenshot({path:c.artifacts+'/suggestions-mobile.png'});
  const tabValue=await input.inputValue();await input.press('Tab');check(await input.getAttribute('aria-expanded')==='false','tab closes');check(await input.inputValue()===tabValue,'Tab neither selects nor clears');check(await input.evaluate(e=>document.activeElement!==e),'Tab naturally leaves combobox');
  await page.goto(c.origin+'/pilot/construction-control?ownership=all');const control=page.locator('[data-control-search]');await control.fill('Лес');await page.getByRole('option').first().waitFor();await page.waitForTimeout(500);check(!new URL(page.url()).searchParams.has('query'),'control does not auto-submit over open dropdown');await page.getByRole('option').first().click();check(await control.inputValue()==='REG-510101','control pointer choice');await control.locator('xpath=ancestor::form').getByRole('button',{name:'Показать',exact:true}).click();await page.waitForURL(/query=/);check(await page.locator('[data-control-row]').count()===1,'control explicit search');
  const noJs=await browser.newContext({javaScriptEnabled:false});await noJs.addCookies(Object.entries(c.cookies).map(([name,value])=>({name,value,url:c.origin})));const plain=await noJs.newPage();await plain.goto(c.origin+'/pilot/objects');await plain.locator('input[name=q]').fill('REG-510101');await plain.locator('input[name=q]').press('Enter');await plain.waitForURL(/q=REG-510101/);check(await plain.locator('a[href="/pilot/objects/510101"]').count()>0,'no JS fallback');
  console.log('PASS keyboard/pointer/stale/error/mobile/no-JS suggestions');
 }finally{await browser.close()}
})().catch(e=>{console.error(e);process.exitCode=1});
