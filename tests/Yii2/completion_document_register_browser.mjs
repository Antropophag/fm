import {createRequire} from 'node:module';
import {checkRegister} from '../Support/register_layout.mjs';
const require=createRequire(import.meta.url);let raw='';for await(const part of process.stdin)raw+=part;
const input=JSON.parse(raw),{chromium}=require(input.playwright),browser=await chromium.launch({headless:true});
const check=(value,message)=>{if(!value)throw Error(message)};
async function context(width){const context=await browser.newContext({viewport:{width,height:900}});await context.addCookies(Object.entries(input.cookies).map(([name,value])=>({name,value,url:input.url+'/pilot'})));return{context,page:await context.newPage()};}
try{
 const desktop=await context(1440),page=desktop.page;
 const registerUrl=input.url+'/pilot/completion-register?mode=pto_without_declaration&q=TEST&page=1';await page.goto(registerUrl);
 check(await page.getByRole('heading',{name:'ПТО и декларации'}).isVisible(),'register heading');
 check(await page.locator('.fm2-result-count').innerText()==='1 объект','single object count');
 await checkRegister(page, '.fm2-user-toolbar');
 check(await page.locator('.shlz-table-wrap').evaluate(e=>getComputedStyle(e).overflowX==='auto'||e.scrollWidth<=e.clientWidth),'desktop table contained');
 for(const selector of ['input[name=q]','.shlz-date-field__input','.shlz-select__trigger']){
  const field=page.locator('.fm2-user-toolbar '+selector).first();
  await field.focus();
  check(await field.evaluate(el=>{
   const shell=el.closest('.shlz-field__control,.shlz-date-field__control');
   const style=getComputedStyle(shell);
   return style.outlineWidth==='2px'&&style.boxShadow==='none'&&
    (el===shell||getComputedStyle(el).outlineWidth==='0px');
  }),`single focus outline on ${selector}`);
 }
 const searchBox=await page.locator('input[name=q]').elementHandle();
 for(const q of ['NO-MATCH-999999','TEST']){
  await searchBox.fill(q);
  await searchBox.press('Enter');
  await page.waitForURL(url=>url.searchParams.get('q')===q&&!url.searchParams.has('page'));
  check(await searchBox.evaluate(el=>el.isConnected),'search preserves completion controls');
  check(new URL(page.url()).searchParams.get('mode')==='pto_without_declaration','mode preserved');
  check(await page.locator('.shlz-table__empty').count()===(q==='TEST'?0:1),'empty state follows filter');
 }
 check(await page.locator('[data-object-id="4512"] td').first().evaluate(cell=>cell.querySelector('small').getBoundingClientRect().top>=cell.querySelector('strong').getBoundingClientRect().bottom),'address below registration number');
 const target=page.locator('a[href="/pilot/objects/4512#completion"]');check(await target.isVisible(),'direct completion link');await target.click();await page.waitForURL('**/pilot/objects/4512#completion');
 check(await page.locator('#completion').isVisible(),'completion target visible');
 const form=page.locator('[data-completion-form="record_declaration"]');check(await form.isVisible(),'existing declaration form');
 await form.locator('[name="declarationDate"]').evaluate((element)=>{element.value='2026-09-06';element.dispatchEvent(new Event('change',{bubbles:true}));});await form.locator('[name="declarationDetails"]').fill('BROWSER-DECL-268');await form.getByRole('button',{name:'Завершить работы'}).click();
 await page.locator('#completion').getByText('Документы зафиксированы. Монтажные работы завершены.',{exact:true}).waitFor();await form.waitFor({state:'detached'});await page.goto(registerUrl);
 check(!(await page.content()).includes('/pilot/objects/4512#completion'),'object left queue after existing writer');await page.screenshot({path:input.artifacts+'/completion-register-desktop.png',fullPage:true});await desktop.context.close();
 const narrow=await context(390),mobile=narrow.page;await mobile.goto(input.url+'/pilot/completion-register?mode=complete&q=BROWSER-DECL-268&page=1');
 check(await mobile.locator('[data-object-id="4512"]').isVisible(),'saved declaration searchable on narrow');
 check(await mobile.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'narrow shell no viewport overflow');
 const wrap=mobile.locator('.shlz-table-wrap');check(await wrap.evaluate(e=>getComputedStyle(e).overflowX==='auto'&&e.scrollWidth>e.clientWidth),'narrow table has local scrolling');await wrap.evaluate(e=>{e.scrollLeft=e.scrollWidth});
 const action=mobile.locator('[data-object-id="4512"] td:last-child a');await action.scrollIntoViewIfNeeded();check(await action.isVisible(),'narrow action reachable after local scroll');
 const nav=mobile.locator('.fm2-sidebar'),actionBox=await action.boundingBox(),navBox=await nav.boundingBox();check(actionBox&&navBox&&actionBox.y+actionBox.height<=navBox.y,'fixed navigation does not obscure row action');
 const search=mobile.locator('input[name="q"]');await search.focus();check(await search.evaluate(e=>document.activeElement===e),'visible keyboard focus target');
 await mobile.screenshot({path:input.artifacts+'/completion-register-narrow.png',fullPage:false});await narrow.context.close();
 console.log('PASS completion register desktop/narrow journey');
}finally{await browser.close();}
