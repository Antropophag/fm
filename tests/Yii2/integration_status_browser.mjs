import {createRequire} from 'node:module';
const require=createRequire(import.meta.url);
let raw='';for await(const part of process.stdin)raw+=part;
const input=JSON.parse(raw),{chromium}=require(input.playwright);
const browser=await chromium.launch({headless:true}),failures=[];
const ok=(v,m)=>{if(!v)failures.push(m);};
try {
 for(const width of [1440,768,390]){
  const context=await browser.newContext({viewport:{width,height:900}});
  await context.addCookies(Object.entries(input.adminCookies).map(([name,value])=>({name,value,url:input.url+'/pilot'})));
  const page=await context.newPage();
  await page.goto(input.url+'/pilot/admin/integrations');
  await page.getByRole('heading',{name:'Состояние интеграций'}).waitFor();await page.evaluate(()=>document.fonts.ready);
  ok(await page.getByText('Последняя попытка',{exact:true}).count()>=3,'attempts visible');
  ok(await page.getByText(/Последн(ий|яя) (подтверждённый )?успех/).count()>=3,'successes visible');
  ok(await page.locator('table.shlz-table').count()>=4,'diagnostic tables');
  const layout=await page.evaluate(()=>{
   const main=document.getElementById('main-content');
   const groups=['documents-summary','workforce-summary','equipment-summary','jobs-list'].map(id=>document.getElementById(id).closest('section'));
   const rects=groups.map(e=>e.getBoundingClientRect());
   const details=['workforce','equipment'].map(name=>document.getElementById(name+'-summary').closest('section'));
   return {gaps:rects.slice(1).map((r,i)=>r.top-rects[i].bottom),padding:groups.map(e=>parseFloat(getComputedStyle(e).paddingLeft)),groups:details.map((e,i)=>e.contains(document.getElementById(['workforce-list','equipment-list'][i]))),statusLines:details.flatMap(e=>[...e.querySelectorAll('dd')].map(dd=>{const badge=dd.querySelector('.shlz-status'),detail=dd.querySelector('small');return !!badge&&!!detail&&detail.getBoundingClientRect().top>=badge.getBoundingClientRect().bottom-1;})),vertical:[...main.querySelectorAll('.shlz-table-wrap')].some(e=>e.scrollHeight>e.clientHeight+1)};
  });
  console.log(JSON.stringify({width,layout}));
  ok(layout.groups.every(Boolean),'INTENDED_RED grouped source summaries and diagnostics '+width);
  ok(layout.gaps.every(g=>g>=24),'INTENDED_RED ordered integration groups with 24px separation '+width);
  ok(layout.padding.every(p=>p>=16),'INTENDED_RED all four source group insets '+width);
  ok(layout.statusLines.length===4&&layout.statusLines.every(Boolean),'INTENDED_RED status and result on separate lines '+width);
  ok(!layout.vertical,'no nested vertical table scroll '+width);
  ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'no document overflow '+width);
  if(input.artifacts)await page.screenshot({path:input.artifacts+'/integrations-'+width+'.png',fullPage:true});
  // Distinct incoming values prove every sibling parameter is retained, even when its own list clamps it.
  const params={documentsPage:'1',workforcePage:'2',equipmentPage:'3',jobsPage:'4'};
  await page.goto(input.url+'/pilot/admin/integrations?'+new URLSearchParams(params));
  for(const [heading,param] of [['documents-summary','documentsPage'],['workforce-list','workforcePage'],['equipment-list','equipmentPage'],['jobs-list','jobsPage']]){
   const section=page.locator('#'+heading).locator('xpath=ancestor::section[1]');
   const link=section.locator('nav a').first();ok(await link.count()===1,'queue pager exists '+param);
   if(!await link.count())continue;
   await link.focus();ok(await link.evaluate(e=>document.activeElement===e),'keyboard pager '+param);
   const href=await link.getAttribute('href'),target=new URL(href,input.url).searchParams;
   for(const [key,value] of Object.entries(params))ok(target.get(key)===(key===param?(param==='documentsPage'?'2':'1'):value),'preserved independent page '+param+' / '+key);
  }
  const next=page.locator('a[aria-label="Следующая страница"]').first();
  ok(await next.count()===1,'next destination');await next.click();ok(new URL(page.url()).searchParams.get('documentsPage')==='2','document pagination navigates');
  ok(await page.locator('script:not([src])').count()===0,'no injected inline script');
  await context.close();
 }
 if(failures.length)throw Error(failures.join('\n'));
 console.log('PASS integration status browser geometry and independent pagination');
} finally {await browser.close();}
