import {createRequire} from 'node:module';
const require=createRequire(import.meta.url);let raw='';for await(const part of process.stdin)raw+=part;
const input=JSON.parse(raw),{chromium}=require(input.playwright),browser=await chromium.launch({headless:true});
const check=(v,m)=>{if(!v)throw Error(m)};
async function open(width){const context=await browser.newContext({viewport:{width,height:900}});await context.addCookies(Object.entries(input.cookies).map(([name,value])=>({name,value,url:input.url+'/pilot'})));const page=await context.newPage();return{context,page};}
try{
 for(const [label,width] of [['desktop',1440],['mobile',390]]){
  const {context,page}=await open(width);await page.goto(input.url+'/pilot/objects');
  const nav=page.getByRole('link',{name:'Календарь',exact:true});check(await nav.count()===1,'calendar link in Mount');await nav.click();await page.waitForURL('**/pilot/calendar');
  check(await page.locator('a[href="/pilot/calendar"][aria-current="page"]').count()===1,'calendar current');
  check(await page.locator('[data-shlz-calendar-grid-state="today"]').count()>0,'today state in default window');for(let step=0;step<6&&await page.locator('[data-calendar-date="2026-10-15"]').count()===0;step++){await page.getByRole('link',{name:'Позже',exact:true}).click();await page.waitForFunction(()=>Boolean(document.querySelector('[data-calendar-date="2026-10-15"]')));}
  const grid=page.locator('[data-shlz-calendar-grid]');check(await grid.isVisible(),'shlz Calendar Grid visible');check(await grid.locator('table').count()===1,'semantic calendar table');
  const disclosure=grid.getByRole('button',{name:'Ещё 1',exact:true});const clickDisclosure=async()=>{await disclosure.evaluate(e=>e.scrollIntoView({block:'center',inline:'end',behavior:'instant'}));const handle=await disclosure.elementHandle();await page.waitForFunction(e=>{const r=e.getBoundingClientRect(),hit=document.elementFromPoint(r.x+r.width/2,r.y+r.height/2);return hit===e||e.contains(hit);},handle);await handle.dispose();await disclosure.click();};check(await disclosure.count()===1,'third same-type event is disclosed');const overflowId=await disclosure.getAttribute('aria-controls');const overflow=grid.locator('#'+overflowId);check(await overflow.isHidden()&&await disclosure.getAttribute('aria-expanded')==='false','overflow starts hidden');await clickDisclosure();check(await overflow.isVisible()&&await disclosure.getAttribute('aria-expanded')==='true'&&await overflow.locator('[data-object-id]').count()===1,'one click reveals all hidden events');await clickDisclosure();check(await overflow.isHidden()&&await disclosure.getAttribute('aria-expanded')==='false','second click collapses all hidden events');
  check(await page.locator('[data-calendar-page]').count()===1,'calendar page owner');
  check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'no viewport overflow');
  check(await grid.evaluate(e=>getComputedStyle(e).overflowX==='auto'||e.scrollWidth<=e.clientWidth),'grid scroll containment');
  await page.evaluate(()=>window.scrollTo({top:0,behavior:'instant'}));await page.waitForFunction(()=>scrollY===0);
  const day=page.locator('[data-calendar-date="2026-10-15"]');check(await day.count()===1,'selectable day');check((await day.locator('xpath=ancestor::form').getAttribute('action'))==='/pilot/calendar','day selection has no jump fragment');await day.click();await page.waitForURL(u=>u.searchParams.get('date')==='2026-10-15');await page.waitForFunction(()=>document.querySelector('[data-calendar-date="2026-10-15"]')?.getAttribute('aria-pressed')==='true');
  check(new URL(page.url()).hash===''&&await page.evaluate(()=>scrollY<80),'day selection does not jump down the page');
  check((await page.locator('[data-calendar-agenda]').innerText()).includes('15.10.2026')||await page.getByText('15.10.2026',{exact:true}).count()===1,'selected agenda date');
  const objects=await page.locator('[data-calendar-agenda] [data-object-id]').evaluateAll(es=>es.map(e=>Number(e.dataset.objectId)));check(JSON.stringify(objects.slice(0,2))==='[7,19]','numeric object order');
  check(await page.locator('[data-calendar-date]').count()<=42,'bounded date window');check(await day.getAttribute('aria-pressed')==='true','selected state accessible');
  const firstObject=page.locator('[data-calendar-agenda] a[href^="/pilot/objects/"]').first();check(await firstObject.isVisible(),'object return link');
  await page.screenshot({path:input.artifacts+'/calendar-'+label+'.png',fullPage:true});
  if(label==='mobile')check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'mobile shell no overflow');
  if (label === 'desktop') {
    for (const width of [1440, 1024, 768, 390, 320]) {
      await page.setViewportSize({width, height: 900});
      await page.evaluate(() => document.fonts.ready);
      await page.waitForFunction(() => {
        const grid = document.querySelector('[data-shlz-calendar-grid]');
        const day = grid.querySelector('[aria-pressed="true"]').getBoundingClientRect();
        const nav = document.querySelector('.fm2-primary-nav [aria-current="page"]').getBoundingClientRect();
        return day.left >= grid.querySelector('thead th').getBoundingClientRect().right &&
          day.right <= grid.getBoundingClientRect().right && day.height >= 44 &&
          nav.left >= 0 && nav.right <= innerWidth && nav.height >= 44 &&
          document.documentElement.scrollWidth <= innerWidth + 1;
      }, null, {timeout: 3000}).catch(() => { throw Error(`selected day or menu clipped at ${width}px`); });
    }
    await day.focus();
    await page.keyboard.press('Tab');
    await page.keyboard.press('Enter');
    await page.waitForURL(u => u.searchParams.get('date') === '2026-10-16');
    check(await page.locator('[data-calendar-date="2026-10-16"][aria-pressed="true"]:focus').count() === 1, 'keyboard focus follows day');
    await page.goBack();
    await day.locator('xpath=self::*[@aria-pressed="true"]').waitFor();
  }
  await context.close();
 }
 console.log('PASS calendar shlz-ui grid desktop/mobile');
}finally{await browser.close();}
