import fs from 'node:fs';
import {createRequire} from 'node:module';
const c=JSON.parse(fs.readFileSync(process.argv[2],'utf8')),require=createRequire(import.meta.url);
const {chromium}=require(c.playwright),browser=await chromium.launch({headless:true});
const check=(value,message)=>{if(!value)throw new Error(message);};
try {
 const context=await browser.newContext({viewport:{width:1440,height:1000}}),page=await context.newPage(),errors=[];
 page.on('pageerror',error=>errors.push(error.message));page.on('response',response=>{if(new URL(response.url()).pathname.startsWith('/pilot/assets/')&&response.status()>=400)errors.push(response.url());});
 async function login(email){await page.goto(c.origin+'/pilot/login');await page.locator('[name=email]').fill(email);await page.locator('[name=email]').locator('xpath=ancestor::form').locator('button[type=submit]').click();await page.locator('[name=password]').fill(c.password);await Promise.all([page.waitForResponse(r=>r.url().endsWith('/pilot/login')&&r.status()===303),page.locator('[name=password]').locator('xpath=ancestor::form').locator('button[type=submit]').click()]);}
 await login(c.email);let response=await page.goto(c.origin+'/pilot/installers');check(response.status()===200,'INTENDED_RED directory '+response.status());const showLayout=async()=>page.getByRole('button',{name:'Показать',exact:true}).evaluate(el=>{const s=getComputedStyle(el),r=el.getBoundingClientRect();return{whiteSpace:s.whiteSpace,scrollWidth:el.scrollWidth,clientWidth:el.clientWidth,right:r.right,viewport:document.documentElement.clientWidth};});let show=await showLayout();check(show.whiteSpace==='nowrap'&&show.scrollWidth<=show.clientWidth+1&&show.right<=show.viewport+1,'INTENDED_RED show button is single-line and contained '+JSON.stringify(show));
 check(await page.locator('nav[aria-label="Основная навигация"] a[href="/pilot/installers"][aria-current="page"]').count()===1,'current nav');check((await page.textContent('body')).includes('fkr.preopening@shlz.ru'),'identity');check(await page.getByRole('button',{name:'Выйти'}).count()===1,'logout');check(!(await page.textContent('body')).includes('10.09.2026 07:40'),'source date hidden');check(await page.locator('tbody tr').count()===50,'page50');
 check(await page.locator('[name=q]').evaluate(element=>element.labels.length>0),'q label');check(await page.locator('[name=q]').getAttribute('maxlength')==='120','search bound');const choice=name=>page.locator('[data-shlz-select]').filter({has:page.locator(`input[type="hidden"][name="${name}"]`)});const readyChoice=async name=>{const root=choice(name);await page.waitForFunction(name=>{const roots=[...document.querySelectorAll('[data-shlz-select]')].filter(root=>root.querySelector(`input[type="hidden"][name="${name}"]`));if(roots.length!==1)return false;const root=roots[0],input=root.querySelector(`input[type="hidden"][name="${name}"]`),native=root.querySelector('.shlz-select-fallback select');return root.classList.contains('is-enhanced')&&!input.disabled&&native?.disabled&&native.getClientRects().length===0;},name);check(await root.getByRole('combobox').count()===1,name+' exactly one accessible enhanced combobox');return root;};for(const name of ['status','availability']){const root=await readyChoice(name);check(await root.count()===1,name+' official choice root');check((await root.getByRole('combobox').getAttribute('aria-labelledby'))?.length>0,name+' accessible label');check(await root.locator('xpath=ancestor::*[contains(concat(" ",normalize-space(@class)," ")," shlz-field ")]').count()===0,'INTENDED_RED '+name+' full Field is not nested in another Field');check(await root.locator('.shlz-field__label').count()===1,'INTENDED_RED '+name+' has one visible label');}
 // Compare outer controls, not the borderless input inside a shlz field.
 const objects=await context.newPage();
 await objects.goto(c.origin+'/pilot/objects');
 await objects.locator('.fm2-object-filters [data-shlz-select].is-enhanced').first().waitFor();
 async function checkDirectoryHeader(width, filtered) {
  const aligned = await page.locator('.fm2-installer-directory-head').evaluate(async (head, filtered) => {
   await document.fonts.ready;
   const title = head.querySelector('h1').getBoundingClientRect();
   const badge = head.querySelector('.fm2-result-count').getBoundingClientRect();
   const card = document.querySelector('.fm2-directory-summary').getBoundingClientRect();
   const link = document.querySelector('.fm2-installer-actions [data-assignment-export]');
   const button = link.getBoundingClientRect();
   const show = link.parentElement.querySelector('button[type=submit]').getBoundingClientRect();
   return Math.abs(badge.right - card.right) < 1 && Math.abs(title.left - card.left) < 1 &&
    (filtered && badge.top >= title.bottom || badge.left >= title.right + 8 && Math.abs(title.top + title.bottom - badge.top - badge.bottom) < 2) &&
    link.innerText.trim() === 'Скачать закрепления в Excel' && link.scrollWidth <= link.clientWidth + 1 &&
    button.height === show.height && button.right <= card.right &&
    (innerWidth <= 680
     ? Math.abs(button.top - show.bottom - 12) < 1 && Math.abs(button.left - show.left) < 1 &&
       Math.abs(button.width - show.width) < 1 && Math.abs(button.width - link.parentElement.clientWidth) < 1
     : Math.abs(button.top - show.top) < 1 && Math.abs(button.left - show.right - 12) < 1);
  }, filtered);
  check(aligned, `${width}: count at right edge and full export action below Show on mobile, beside it on desktop`);
 }
 for(const width of [320,390,768,1024,1440]){
  const titles=[];
  for(const [screen,choices] of [[objects,1],[page,4]]){
   await screen.setViewportSize({width,height:900});
   const form=screen.locator('.fm2-directory-filters');
   check(await form.locator('[data-shlz-select].is-enhanced .shlz-select__trigger[role="combobox"]').count()===choices,`${width}: shared choices only`);
   check(await form.locator('select:visible, [role="combobox"]:not(.shlz-select__trigger, input.shlz-input[data-search-suggestions])').count()===0,`${width}: no duplicate pickers`);
   const metrics=await form.evaluate(async root=>{
    await document.fonts.ready;
    const title=getComputedStyle(document.querySelector('h1'));
    const bounds=root.getBoundingClientRect();
    const controls=[...root.querySelectorAll('.shlz-field__control,.shlz-button,.shlz-link')];
    return {title:[title.fontFamily,title.fontSize,title.fontWeight,title.lineHeight],
     primary:!!root.querySelector('button.shlz-button--primary[type="submit"]'),
     fits:controls.every(el=>{const r=el.getBoundingClientRect();return r.left>=bounds.left-1&&r.right<=Math.min(bounds.right,innerWidth)+1&&r.height===(innerWidth<=680?44:40);})};
   });
   check(metrics.primary&&metrics.fits,`${width} ${screen.url()}: aligned controls inside filters ${JSON.stringify(metrics)}`);
   titles.push(metrics.title);
  }
  check(JSON.stringify(titles[0])===JSON.stringify(titles[1])&&titles[0][2]==='500',`${width}: directory heading typography`);
  await checkDirectoryHeader(width, false);
  const status=objects.locator('.fm2-queue-table .shlz-status').filter({hasText:'Требуется распоряжение'});
  const contained=await status.first().evaluate(badge=>{
   const range=document.createRange();
   range.selectNodeContents(badge);
   const box=badge.getBoundingClientRect(), panel=badge.closest('.shlz-table-wrap').getBoundingClientRect();
   const style=getComputedStyle(badge);
   return box.left>=panel.left-1 && box.right<=panel.right+1 && [...range.getClientRects()].every(line=>
    line.left>=box.left+parseFloat(style.paddingLeft)-1 && line.right<=box.right-parseFloat(style.paddingRight)+1 &&
    line.top>=box.top-1 && line.bottom<=box.bottom+1);
  });
  check(contained,`${width}: every line of the status fits inside the padded badge`);
  if(width===1440){
   const aligned=await status.first().evaluate(badge=>{
    const row=badge.closest('tr');
    const tops=selector=>[...row.querySelectorAll(selector)].map(el=>{
     const range=document.createRange();
     range.selectNodeContents(el.firstChild);
     return range.getBoundingClientRect().top;
    });
    const same=(values,count)=>values.length===count&&Math.max(...values)-Math.min(...values)<1;
    return same(tops('.fm2-object-identity strong, [data-label="Адрес"] > span, .fm2-queue-plan-dates'),4)&&
     same(tops('.fm2-object-identity small, [data-label="Адрес"] small, .fm2-queue-plan-dates small'),4);
   });
   check(aligned,'desktop: object, address and dates share both text lines');
   const offsets=await objects.locator('.fm2-queue-table').evaluate(table=>{
    const textBox=element=>{
     const range=document.createRange();
     range.selectNodeContents(element);
     return range.getClientRects()[0];
    };
    const middle=rect=>rect.left+rect.width/2;
    const headings=table.tHead.rows[0].cells;
    return [...table.tBodies[0].rows[0].cells].filter(cell=>cell.hasAttribute('data-label')).map(cell=>{
     const heading=textBox(headings[cell.cellIndex]);
     if(cell.hasAttribute('data-completion-progress'))return middle(heading)-middle(textBox(cell));
     const badge=cell.querySelector('.shlz-status');
     const content=badge?badge.getBoundingClientRect():textBox(cell);
     return heading.left-content.left;
    });
   });
   check(offsets.length===7&&offsets.every(delta=>Math.abs(delta)<1),`desktop: column alignment offsets ${offsets}`);
  }
 }
 await objects.close();
 await page.setViewportSize({width:1440,height:1000});
 const search=await page.locator('[name=q]').elementHandle();
 await page.locator('[name=q]').fill('Монтажник 125');await Promise.all([page.waitForURL(url=>url.searchParams.get('q')==='Монтажник 125'),page.locator('[name=q]').press('Enter')]);
 check(await search.evaluate(el=>el.isConnected),'keyboard search preserves directory controls');
 check(await page.locator('tbody tr').count()===1,'search replaces rows');
 check((await page.textContent('body')).includes('Монтажник 125'),'keyboard search');check(await page.locator('a[href="/pilot/installers"]',{hasText:'Сбросить'}).count()===1,'reset visible');await page.locator('a[href="/pilot/installers"]',{hasText:'Сбросить'}).click();
 for(const [name,value] of [['status','dismissed'],['availability','free']]){const root=await readyChoice(name);await root.getByRole('combobox').click();await root.locator(`[role="option"][data-value="${value}"]`).click();check(await root.locator(`input[type="hidden"][name="${name}"]`).inputValue()===value,name+' hidden submitted value');}const filters=await page.locator('.fm2-user-toolbar').elementHandle();
 await Promise.all([page.waitForURL(url=>url.searchParams.get('availability')==='free'),page.getByRole('button',{name:'Показать'}).click()]);
 check(await filters.evaluate(el=>el.isConnected),'combined filter keeps toolbar');
 check(await page.locator('[data-filtered-count]').getAttribute('data-filtered-count')==='40','filtered count updated');
 for (const width of [320,390,768,1024,1440]) {
  await page.setViewportSize({width,height:900});
  await checkDirectoryHeader(width, true);
 }
 const href = await page.getByRole('link',{name:'Скачать закрепления в Excel'}).getAttribute('href');
 const query = new URL(href,page.url()).searchParams;
 check(query.get('export')==='assignments' && query.get('status')==='dismissed' && query.get('availability')==='free' && !query.has('page'),'export follows applied filters');
 check((await page.textContent('body')).includes('Найдено: 40 по заданным фильтрам'),'filter40');await page.reload();for(const name of ['status','availability'])await readyChoice(name);check((await page.textContent('body')).includes('Найдено: 40 по заданным фильтрам'),'refresh preserves filters');
 for(const [width,height] of [[1536,864],[1366,768],[1280,800],[800,1280],[390,844],[360,800]]){await page.setViewportSize({width,height});check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'no overflow '+width);show=await showLayout();check(show.whiteSpace==='nowrap'&&show.scrollWidth<=show.clientWidth+1&&show.right<=show.viewport+1,'INTENDED_RED show button remains readable '+width+' '+JSON.stringify(show));const row=page.locator('tbody tr').first();for(const text of ['Монтажник','таб.','Уволен','Закреплений нет'])check((await row.textContent()).includes(text),'row content '+text+' '+width);check(!(await row.textContent()).includes('1С ЗУП'),'row source hidden '+width);await page.screenshot({path:c.artifacts+`/directory-${width}.png`,fullPage:true});}
 await page.goto(c.origin+'/pilot/installers?page=1');for(const name of ['status','availability'])await readyChoice(name);check(await page.locator('nav.shlz-pagination a[aria-current="page"]').count()===1,'one current pagination page');const shell=await page.locator('.fm2-sidebar').elementHandle();await page.getByRole('link',{name:'2',exact:true}).focus();await page.keyboard.press('Enter');await page.waitForURL('**page=2');check(await shell.evaluate(el=>el.isConnected),'keyboard pagination keeps sidebar');for(const name of ['status','availability'])await readyChoice(name);check(new URL(page.url()).searchParams.get('page')==='2','keyboard pagination');check(await page.locator('nav.shlz-pagination a[aria-current="page"]',{hasText:'2'}).count()===1,'second page current');
 await page.goto(c.origin+'/pilot/installers');for(const name of ['status','availability'])await readyChoice(name);await page.locator('a[href="/pilot/objects/5001"]').first().focus();await page.keyboard.press('Enter');await page.waitForURL('**/pilot/objects/5001');check(new URL(page.url()).pathname==='/pilot/objects/5001','keyboard object link');
 await page.goto(c.origin+'/pilot/installers');for(const name of ['status','availability'])await readyChoice(name);await page.getByRole('button',{name:'Выйти'}).click();await page.waitForURL('**/pilot/login');await login('reader.preopening@shlz.ru');response=await page.goto(c.origin+'/pilot/installers');check(response.status()===200,'reader directory');for(const name of ['status','availability'])await readyChoice(name);check(await page.locator('a[href="/pilot/admin/users"],a[href="/pilot/admin/roles"],a[href="/pilot/construction-control"]').count()===0,'forbidden navigation absent');check(await page.locator('a[href="/pilot/objects"],a[href="/pilot/installers"]').count()>=2,'permitted navigation present');
 check(errors.length===0,'browser errors '+errors.join(';'));fs.writeFileSync(c.result,JSON.stringify({passed:true}));
} finally {await browser.close();}
