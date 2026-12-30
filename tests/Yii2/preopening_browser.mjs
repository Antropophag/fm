import {checkOrderLayout} from '../Support/order_document_layout.mjs';
import fs from 'node:fs';
import {createRequire} from 'node:module';
const require=createRequire(import.meta.url),c=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const {chromium}=require(c.playwright),browser=await chromium.launch({headless:true});
const check=(value,message)=>{if(!value)throw new Error(message);};
const fillDate=async(scope,name,iso)=>{const hidden=scope.locator(`.shlz-date-picker input[type="hidden"][name="${name}"]`),visible=hidden.locator('xpath=ancestor::*[contains(concat(" ",normalize-space(@class)," ")," shlz-date-picker ")]').locator('.shlz-date-field__input'),[year,month,day]=iso.split('-');await visible.fill(`${day}.${month}.${year}`);await visible.press('Tab');check(await hidden.inputValue()===iso,name+' public picker ISO');};
try {
 const context=await browser.newContext({viewport:{width:1440,height:1000}}),page=await context.newPage(),uiFailures=[];const uiCheck=(value,message)=>{if(!value)uiFailures.push(message);};
 const pageErrors=[];page.on('pageerror',e=>pageErrors.push(e.message));const assetFailures=[];page.on('response',r=>{if(new URL(r.url()).pathname.startsWith('/pilot/assets/')&&r.status()>=400)assetFailures.push(r.status()+' '+r.url());});
 page.on('requestfailed',request=>{if(new URL(request.url()).pathname.startsWith('/pilot/assets/'))assetFailures.push('requestfailed '+request.url());});
 await page.goto(c.origin+'/pilot/login');await page.locator('[name=email]').fill(c.email);await page.locator('[name=email]').locator('xpath=ancestor::form').locator('button[type=submit]').click();await page.locator('[name=password]').fill(c.password);
 await Promise.all([page.waitForResponse(r=>r.url().endsWith('/pilot/login')&&r.status()===303),page.locator('[name=password]').locator('xpath=ancestor::form').locator('button[type=submit]').click()]);
 const card=await page.goto(c.origin+'/pilot/objects/4512');check(card.status()===200,'INTENDED_RED Yii preopening browser card');
 check((await page.getByRole('status').allTextContents()).some(x=>x.includes('повреждена')),'corrupt technical state visible');
 const nextAction=page.locator('.fm2-next-action');
 check((await nextAction.innerText()).includes('Не удалось проверить исходные данные объекта'),'corrupt evidence blocks opening');
 fs.writeFileSync(c.artifacts+'/corruption-observed','ok');
 const restoreDeadline=Date.now()+5000;
 while(!fs.existsSync(c.artifacts+'/snapshot-restored')&&Date.now()<restoreDeadline)await new Promise(resolve=>setTimeout(resolve,20));
 check(fs.existsSync(c.artifacts+'/snapshot-restored'),'valid snapshot restored before manual edits');
 await page.reload();
 check(!(await page.getByRole('status').allTextContents()).some(x=>x.includes('повреждена')),'restored technical state visible');
 check((await nextAction.innerText()).includes('Укажите количество остановок'),'missing stops explained before opening');
 const stylesheets=await page.locator('link[rel=stylesheet]').evaluateAll(links=>links.filter(link=>new URL(link.href).origin===location.origin).map(link=>({url:link.href,loaded:link.sheet!==null})));
 check(stylesheets.length>0&&stylesheets.every(sheet=>sheet.loaded),'all declared stylesheets actually loaded: '+JSON.stringify(stylesheets));
 const policy=card.headers()['content-security-policy'];const directives=new Map(policy.split(';').map(x=>x.trim().split(/\s+/)).filter(x=>x[0]).map(([key,...values])=>[key,values]));for(const key of ['script-src','connect-src'])check(JSON.stringify(directives.get(key))===JSON.stringify(["'self'"]),'exact '+key+' policy');for(const forbidden of ['unsafe-inline','unsafe-eval','blob:','worker-src'])check(!policy.includes(forbidden),'no broadened CSP '+forbidden);
 await page.getByRole('tab',{name:'Документы',exact:true}).click();await page.locator('#object-panel-documents').locator('a[href$="/assignment-order/prepare"],a[href$="/assignment-order/selection"]').first().click();await page.waitForURL(c.origin+'/pilot/objects/4512/assignment-order/selection');
 const selection=page.locator('[data-selection-picker]');await page.setViewportSize({width:320,height:568});const selectionTrigger=selection.locator('[data-dialog-open]');await selectionTrigger.focus();await page.keyboard.press('Enter');const installerDialog=page.locator('[data-installer-dialog][open]');await installerDialog.waitFor();check(await installerDialog.locator('.shlz-modal__close img[src$="/close.svg"]').count()===1,'selection modal uses public close icon');const dialogGeometry=await installerDialog.evaluate(el=>{const r=el.getBoundingClientRect(),body=el.querySelector('.shlz-modal__body'),footer=el.querySelector('.shlz-modal__footer');return{left:r.left,right:r.right,top:r.top,bottom:r.bottom,viewportWidth:innerWidth,viewportHeight:innerHeight,bodyOverflow:getComputedStyle(body).overflowY,footerVisible:Boolean(footer&&footer.getBoundingClientRect().bottom<=innerHeight+1),focusInside:el.contains(document.activeElement)};});check(dialogGeometry.left>=0&&dialogGeometry.right<=dialogGeometry.viewportWidth&&dialogGeometry.top>=0&&dialogGeometry.bottom<=dialogGeometry.viewportHeight,'INTENDED_RED selection dialog uses actual mobile viewport geometry');check(dialogGeometry.bodyOverflow==='auto'||dialogGeometry.bodyOverflow==='scroll','INTENDED_RED selection dialog body owns scroll');check(dialogGeometry.footerVisible&&dialogGeometry.focusInside,'INTENDED_RED selection dialog footer and focus remain reachable');await page.keyboard.press('Escape');check(await installerDialog.count()===0,'INTENDED_RED Escape closes selection dialog');check(await selectionTrigger.evaluate(el=>el===document.activeElement),'INTENDED_RED selection dialog returns focus');await selectionTrigger.click();await page.locator('[data-installer-dialog][open]').waitFor();await page.locator('[data-installer-search]').fill('7001');await page.locator('[data-result-id="7001"] input[type=checkbox]').focus();await page.keyboard.press('Space');await page.locator('[data-dialog-apply]').focus();await page.keyboard.press('Enter');check(await page.locator('[data-main-selection] [data-remove-installer] img[src$="/close.svg"]').count()===1,'selected installer chip uses public remove icon');
 await selectionTrigger.click();
 check(await installerDialog.locator('[data-installer-more]').isHidden(), 'no pagination after last result');
 check((await installerDialog.locator('[data-installer-results]').innerText()).includes('0 текущих работ'), 'zero work count');
 await installerDialog.locator('[data-modal-selection] [data-selected-installer] > span').evaluate(el => el.textContent = 'ДлиннаяФамилия'.repeat(6));
 await checkOrderLayout(page, installerDialog, ['.shlz-field__control:has([data-installer-search])']);
 await installerDialog.locator('[data-installer-search]').fill('НетТакогоМонтажника');
 await installerDialog.getByText('Ничего не найдено. Проверьте запрос.').waitFor();
 check(await installerDialog.locator('[data-installer-more]').isHidden(), 'empty state has no pagination');
 await installerDialog.locator('[data-dialog-apply]').click();
 await Promise.all([page.waitForResponse(r=>r.url().endsWith('/assignment-order/selection')&&r.request().method()==='POST'&&r.status()===303),selection.getByRole('button',{name:'Сохранить состав',exact:true}).click()]);await page.waitForURL(c.origin+'/pilot/objects/4512/assignment-order/selection');
 await fillDate(page,'appendixStartDate','2026-09-03');
 const blockedTemplate = page.waitForResponse(r => r.url().endsWith('/template') && r.request().method() === 'POST');
 await page.getByRole('button', {name:'Сформировать шаблон', exact:true}).click();
 const rejectedTemplate = await blockedTemplate;
 check(rejectedTemplate.status() === 422 && rejectedTemplate.headers()['x-template-error'] === 'stops_required', 'template rejected without stops');
 check((await page.locator('[data-template-error]').innerText()).includes('количество остановок'), 'template explains missing stops');
 await page.locator('a[href$="/originals/submit"]').first().click();
 const blockedForm = page.locator('[data-original-upload-form]');
 await blockedForm.locator('[name=original]').setInputFiles({name:'signed.pdf', mimeType:'application/pdf', buffer:Buffer.from(c.pdf,'base64')});
 await blockedForm.locator('[name=externalDocumentNumber]').fill('1C-DO-4512');
 await fillDate(blockedForm,'appendixStartDate','2026-09-03');
 const blockedUpload = page.waitForResponse(r => r.url().endsWith('/originals') && r.request().method() === 'POST');
 await blockedForm.locator('[data-original-submit]').click();
 const rejectedUpload = await blockedUpload;
 check(rejectedUpload.status() === 422 && (await rejectedUpload.json()).reasonCode === 'stops_required', 'original rejected without stops');
 await blockedForm.locator('[data-original-status]').filter({hasText:'количество остановок'}).waitFor();
 await page.goto(c.origin+'/pilot/objects/4512');
 await page.locator('[data-object-details-edit]').click();
 const details = page.locator('[data-object-details-dialog]');
 await details.locator('[name=stops]').fill('12');
 await details.locator('[name=weight]').fill('510');
 const saveDetails=()=>Promise.all([page.waitForNavigation(),details.getByRole('button',{name:'Сохранить',exact:true}).click()]);
 await saveDetails();
 check((await nextAction.innerText()).includes('нет нормы премии пассажирского лифта'),'valid counts with unsupported capacity do not enable opening');
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});
  check(await nextAction.evaluate(el=>el.scrollWidth<=el.clientWidth+1),'readiness warning wraps at '+width);
  await nextAction.screenshot({path:c.artifacts+'/readiness-'+width+'.png'});
 }
 await page.locator('[data-object-details-edit]').click();
 await details.locator('[name=weight]').fill('630');
 await saveDetails();
 check((await nextAction.innerText()).includes('Подготовить распоряжение ФН81'), 'manual stops and corrected capacity clear the warning');
 await page.locator('.fm2-next-action a[href$="/assignment-order/selection"]').click();
 await fillDate(page,'appendixStartDate','2026-09-03');
 const templateRequests=[];context.on('request',r=>{if(r.url().endsWith('/template'))templateRequests.push(r.method());});
 const downloadEvent=page.waitForEvent('download',{timeout:10000}).catch(()=>null);
 const templateResponse=context.waitForEvent('response',r=>r.url().endsWith('/template')&&r.request().method()==='POST');await page.getByRole('button',{name:'Сформировать шаблон',exact:true}).click();const template=await templateResponse;check(template.status()===200,'real template POST200');check(template.headers()['content-disposition']?.startsWith('attachment;'),'INTENDED_RED template POST must deliver attachment instead of unreloadable inline PDF');const templateDownload=await downloadEvent;check(templateDownload!==null,'one click produces browser download');const generatedPath=await templateDownload.path();check(fs.readFileSync(generatedPath).subarray(0,4).toString()==='%PDF','download is real PDF');check(JSON.stringify(templateRequests)===JSON.stringify(['POST']),'no GET retry needed for download');check(page.url().endsWith('/assignment-order/selection')&&context.pages().length===1,'download retains selection page without blank tab');
 await page.locator('a[href$="/originals/submit"]').first().click();await page.locator('[data-original-upload-form]').waitFor();const originalUrl=page.url();
 const deliveredReceipts=new Map();
 let lost=true,firstReceipt=null,resolveLost;const lostDone=new Promise(resolve=>{resolveLost=resolve;});
 await page.route('**/originals',async route=>{
  if(lost&&route.request().method()==='POST'){
   lost=false;const accepted=await route.fetch();check(accepted.status()===201,'server accepted before simulated response loss');firstReceipt=await accepted.json();await route.abort('failed');resolveLost();
  } else {
   // Capture the real server response before navigation disposes its browser body.
   const delivered=await route.fetch();const receipt=await delivered.json();deliveredReceipts.set(receipt.requestId,receipt);
   await route.fulfill({response:delivered});
  }
 });
 let form=page.locator('[data-original-upload-form]');await form.locator('[name=original]').setInputFiles({name:'signed.pdf',mimeType:'application/pdf',buffer:Buffer.from(c.pdf,'base64')});await form.locator('[name=externalDocumentNumber]').fill('1C-DO-4512');await fillDate(form,'appendixStartDate','2026-09-03');const intent=await form.locator('[name=requestId]').inputValue();
 await checkOrderLayout(page, form, ['.shlz-field__control:has([name=externalDocumentNumber])', '.shlz-date-field__control']);
 const signedDate=form.locator('.shlz-date-picker').filter({has:page.locator('[name=appendixStartDate]')});
 for(const width of [1440,390]){
  await page.setViewportSize({width,height:900});await signedDate.locator('[data-shlz-popover-trigger]').click();const calendar=signedDate.locator('.shlz-date-picker__popover');await calendar.waitFor({state:'visible'});
  const geometry=await calendar.evaluate(el=>{const r=el.getBoundingClientRect(),header=el.querySelector('.shlz-calendar__header'),title=el.querySelector('.shlz-calendar__title').getBoundingClientRect(),buttons=[...header.querySelectorAll('button')].filter(e=>e.getClientRects().length).map(e=>{const b=e.getBoundingClientRect();return{x:b.x,right:b.right,y:b.y,width:b.width};});return{left:r.left,right:r.right,buttons,title:{x:title.x,right:title.right,height:title.height},inputPadding:getComputedStyle(el.closest('.fm2-date-picker').querySelector('.shlz-date-field__input')).paddingLeft};});
  check(geometry.buttons.length===2&&geometry.buttons[0].right<=geometry.title.x+1&&geometry.buttons[1].x>=geometry.title.right-1,'calendar arrows occupy separate columns around title');
  check(Math.abs(geometry.buttons[0].y-geometry.buttons[1].y)<2&&geometry.title.height<=20,'calendar header retains public component geometry: '+JSON.stringify(geometry));
  check(parseFloat(geometry.inputPadding)===0,'form does not restyle nested date input');await page.screenshot({path:c.artifacts+'/appendix-calendar-'+width+'.png'});await page.keyboard.press('Escape');
 }
 await form.locator('[data-original-submit]').click();await lostDone;await page.waitForFunction(()=>{const b=document.querySelector('[data-original-submit]'),s=document.querySelector('[data-original-status]');return b&&!b.disabled&&s&&s.textContent.length>0;});
 check(page.url()===originalUrl,'network failure is not false success');check(await form.locator('[name=requestId]').inputValue()===intent,'network retry retains intent');check(await form.locator('[name=original]').evaluate(e=>e.files.length)===1,'network retry retains file');
 await Promise.all([page.waitForResponse(r=>r.url().endsWith('/originals')&&r.request().method()==='POST'&&r.status()===200),form.locator('[data-original-submit]').click()]);await page.waitForURL(c.origin+'/pilot/objects/4512');await page.getByText('Монтажные работы',{exact:true}).first().waitFor();
 await page.setViewportSize({width:390,height:844});await page.goto(originalUrl);check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'mobile original form overflow');form=page.locator('[data-original-upload-form]');await form.locator('[name=original]').setInputFiles({name:'corrected.pdf',mimeType:'application/pdf',buffer:Buffer.from(c.pdf2,'base64')});check(await form.locator('[name=appendixStartDate]').inputValue()==='2026-09-03','scan replacement preserves signed date');check(await form.locator('[name=externalDocumentNumber]').inputValue()==='1C-DO-4512','scan replacement preserves external number');await form.locator('[name=correctionReason]').fill('Заменён ошибочный скан');
 const correctedResponse=page.waitForResponse(r=>r.url().endsWith('/originals')&&r.request().method()==='POST'&&r.status()===201);await form.locator('[data-original-submit]').click();const deliveredCorrection=await correctedResponse;const postedCorrection=JSON.parse(Buffer.from(deliveredCorrection.request().headers()['x-fmonitor-original'],'base64').toString('utf8'));const corrected=deliveredReceipts.get(postedCorrection.requestId);check(Boolean(corrected),'actual correction receipt retained before navigation');await page.waitForURL(c.origin+'/pilot/objects/4512');
 await page.goto(originalUrl);await page.locator('a[href$="/originals/history"]').first().click();await page.getByRole('heading',{name:'История оригинала ФН81',exact:true}).waitFor();
 for(const [revision,encoded] of [[firstReceipt.currentRevisionId,c.pdf],[corrected.currentRevisionId,c.pdf2]]){const [download]=await Promise.all([page.waitForEvent('download'),page.locator('.shlz-file-row__actions a[href$="/'+revision+'/download"]').click()]);check(download.suggestedFilename()==='assignment-order-original.pdf','safe downloaded filename');const file=await download.path();check(fs.readFileSync(file).equals(Buffer.from(encoded,'base64')),'browser exact historical bytes');}
 await page.goto(c.origin+'/pilot/objects/4512');
 check(await page.getByRole('heading',{level:1}).isVisible(),'object identity heading visible');check((await page.getByRole('heading',{level:1}).innerText()).includes('Очень длинный адрес'),'long address rendered');check(await page.locator('.fm2-registration').getByText('Регистрационный номер',{exact:true}).isVisible(),'registration identity visible');check(await page.locator('.shlz-status').first().isVisible(),'business status visible');check(await page.locator('.fm2-next-action .shlz-button--primary:visible').count()===0,'working FKR card has no forbidden checklist command');for(const name of ['Сроки и готовность','Команда','Документы','История'])check(await page.getByRole('tab',{name,exact:true}).count()===1,'semantic tab '+name);await page.getByRole('tab',{name:'Команда',exact:true}).click();check(await page.getByText('Инженер строительного контроля',{exact:true}).first().isVisible(),'engineer context visible');await page.getByRole('tab',{name:'Сроки и готовность',exact:true}).click();
 check(await page.locator('.fm2-static-passport .fm2-fact').filter({hasText:'Количество остановок'}).locator('dd').innerText()==='12','saved stops remain visible after opening');
 check(await page.locator('[name=action][value=open_confirmed]').count()===0,'opened card no repeated opening form');await page.setViewportSize({width:1440,height:1000});check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'desktop overflow');await page.screenshot({path:c.artifacts+'/preopening-desktop.png',fullPage:true});
 await page.setViewportSize({width:390,height:844});check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'mobile overflow');await page.screenshot({path:c.artifacts+'/preopening-mobile.png',fullPage:true});
 c.email='engineer.preopening@shlz.ru';
 const noJs=await browser.newContext({javaScriptEnabled:false,viewport:{width:390,height:844}}),noJsPage=await noJs.newPage();await noJsPage.goto(c.origin+'/pilot/login');await noJsPage.locator('[name=email]').fill(c.email);await Promise.all([noJsPage.waitForNavigation(),noJsPage.locator('[name=email]').locator('xpath=ancestor::form').locator('button[type=submit]').click()]);await noJsPage.locator('[name=password]').fill(c.password);await Promise.all([noJsPage.waitForNavigation(),noJsPage.locator('[name=password]').locator('xpath=ancestor::form').locator('button[type=submit]').click()]);const noJsCard=await noJsPage.goto(c.origin+'/pilot/objects/4512');check(noJsCard.status()===200,'JavaScript-disabled card remains reachable');check(await noJsPage.getByRole('heading',{level:1}).isVisible(),'JavaScript-disabled SSR content visible');const noJsLink=noJsPage.locator('a[href="/pilot/objects/4512/checklist"]').first();check(await noJsLink.isVisible(),'JavaScript-disabled native workflow link visible');await Promise.all([noJsPage.waitForURL('**/pilot/objects/4512/checklist'),noJsLink.click()]);check(new URL(noJsPage.url()).pathname==='/pilot/objects/4512/checklist','JavaScript-disabled native workflow link operates');await noJs.close();
 const reader=await browser.newContext({viewport:{width:390,height:844}}),readerPage=await reader.newPage();await readerPage.goto(c.origin+'/pilot/login');await readerPage.locator('[name=email]').fill(c.readerEmail);await Promise.all([readerPage.waitForNavigation(),readerPage.locator('[name=email]').locator('xpath=ancestor::form').locator('button[type=submit]').click()]);await readerPage.locator('[name=password]').fill(c.password);await Promise.all([readerPage.waitForNavigation(),readerPage.locator('[name=password]').locator('xpath=ancestor::form').locator('button[type=submit]').click()]);await readerPage.goto(c.origin+'/pilot/objects/4512');check(await readerPage.locator('.fm2-next-action .shlz-button--primary').count()===0,'permission-limited actor has no forbidden primary action');check(await readerPage.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'permission-limited long degraded card has no overflow');await reader.close();
 for(const [width,height] of [[1536,864],[1366,768],[1280,800],[800,1280],[390,844],[360,800],[320,568]]){await page.setViewportSize({width,height});uiCheck(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'object card no page overflow '+width);}
 await page.setViewportSize({width:640,height:900});uiCheck(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'object card effective 200 percent reflow');await page.keyboard.press('Tab');uiCheck(await page.evaluate(()=>document.activeElement!==document.body&&getComputedStyle(document.activeElement).outlineStyle!=='none'),'object card visible keyboard focus');const firstFocus=await page.evaluateHandle(()=>document.activeElement);await page.keyboard.press('Tab');await page.keyboard.press('Shift+Tab');uiCheck(await page.evaluate(first=>document.activeElement===first,firstFocus),'object card reverse keyboard order');await firstFocus.dispose();await page.emulateMedia({reducedMotion:'reduce'});uiCheck(await page.evaluate(()=>[...document.querySelectorAll('main *')].every(e=>{const s=getComputedStyle(e);return s.animationDuration==='0s'&&(!s.transitionProperty.includes('transform')||s.transitionDuration==='0s');})),'reduced motion removes spatial transitions');
 const touch=await browser.newContext({storageState:await context.storageState(),hasTouch:true,isMobile:true,viewport:{width:390,height:844}}),touchPage=await touch.newPage();await touchPage.goto(c.origin+'/pilot/objects/4512');uiCheck(await touchPage.evaluate(()=>matchMedia('(pointer: coarse)').matches),'coarse pointer context');uiCheck(await touchPage.evaluate(()=>[...document.querySelectorAll('button,.shlz-button')].filter(e=>e.getClientRects().length>0).every(e=>{const r=e.getBoundingClientRect();return r.width>=44&&r.height>=44;})),'object card coarse targets 390');await touch.close();if(uiFailures.length)throw new Error('INTENDED_RED object card UI: '+uiFailures.join(' | '));
 check(pageErrors.length===0,'no uncaught browser errors: '+pageErrors.join(','));check(assetFailures.length===0,'assets all served: '+assetFailures.join(','));const logout=page.getByRole('button',{name:'Выйти',exact:true});check(await logout.isVisible(),'mobile logout');await logout.click();await page.waitForURL(c.origin+'/pilot/login');
 fs.writeFileSync(c.result,JSON.stringify({firstReceipt,corrected,intent,networkRetry:true,assetFailures}));
} finally {await browser.close();}
