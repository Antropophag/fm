const [base,cookiesJson,moduleRoot,scope,artifacts]=process.argv.slice(2);
const {chromium}=require(moduleRoot);
const fs=require('node:fs');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true});
 try{
  const context=await browser.newContext({viewport:{width:1440,height:1000}});
  await context.addCookies(Object.entries(JSON.parse(cookiesJson)).map(([name,value])=>({name,value,url:base+'/pilot/'})));
  await context.route('**/*',route=>new URL(route.request().url()).origin===base?route.continue():route.abort());
  const page=await context.newPage();page.setDefaultTimeout(5000);const errors=[];page.on('pageerror',e=>errors.push(String(e)));
  const path='/pilot/admin/factory-number-reconciliation?scope='+scope;
  await page.goto(base+path);await page.locator('#object-4512').waitFor();
  const order=await page.locator('[id^="object-"]').evaluateAll(nodes=>nodes.map(n=>n.id));
  const desktopOverflow=await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1);
  fs.mkdirSync(artifacts,{recursive:true});await page.screenshot({path:artifacts+'/reconciliation-desktop.png',fullPage:true});
  await page.setViewportSize({width:390,height:844});await page.reload();await page.locator('#object-4512').waitFor();
  const mobileOverflow=await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1);
  await page.screenshot({path:artifacts+'/reconciliation-mobile.png',fullPage:true});
  await page.setViewportSize({width:1440,height:1000});await page.goto(base+path+'&view=source');
  await page.getByText('Исправить прочтение адреса',{exact:true}).first().click();
  const form=page.locator('form[action$="/preview"]').first();
  let releaseHouses;const housesGate=new Promise(resolve=>{releaseHouses=resolve;});
  await page.route('**/factory-number-reconciliation/houses?*',async route=>{await housesGate;await route.continue();});
  await form.getByLabel('Найти дом',{exact:true}).fill('Тестовая');
  const searchButton=form.getByRole('button',{name:'Найти дом',exact:true});await searchButton.click();
  assert.equal(await form.locator('[data-house-options]').isDisabled(),true,'house selection must wait for the pending search result');
  assert.equal(await form.getByRole('button',{name:'Показать изменения',exact:true}).isDisabled(),true,'preview cannot submit a pending house search');
  releaseHouses();
  await page.waitForFunction(button=>!button.disabled,await searchButton.elementHandle());
  const house=form.getByLabel('Дом ФИАС',{exact:true});
  if(await house.evaluate(n=>n.tagName==='SELECT'))await house.selectOption('house-1');
  else{await house.click();await page.getByRole('option',{name:/Тестовая/}).first().click();}
  await form.getByLabel('Номер подъезда или лифта',{exact:true}).fill('1а');
  await form.getByLabel('Причина',{exact:true}).fill('Проверено в браузере');
  await form.getByRole('button',{name:'Показать изменения',exact:true}).click();
  await page.getByRole('heading',{name:'Проверка адресного исправления',exact:true}).waitFor();
  const preview=await page.getByText('Проверено в браузере',{exact:true}).count()>0;
  const token=await page.locator('input[name="fingerprint"]').inputValue();
  const injected=await page.evaluate(()=>Boolean(window.erpInjected));
  process.stdout.write(JSON.stringify({order,desktopOverflow,mobileOverflow,preview,tokenValid:/^[0-9a-f]{64}$/.test(token),injected,errors,artifacts}));
 }finally{await browser.close();}
})().catch(error=>{process.stderr.write(error.stack||String(error));process.exit(1)});
