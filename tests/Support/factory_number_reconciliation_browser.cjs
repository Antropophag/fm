const [base,cookiesJson,moduleRoot,scope,artifacts]=process.argv.slice(2);
const {chromium}=require(moduleRoot);
const fs=require('node:fs');
const assert=require('node:assert/strict');
const layoutEvidence=async page=>page.evaluate(()=>{
 const tableRegion=document.querySelector('.fm2-reconcile-table-scroll');
 const table=tableRegion?.querySelector('table');
 const body=table?.tBodies[0];
 if(!tableRegion||!table||!body||!body.rows.length)throw new Error('reconciliation table geometry unavailable');
 const initialDocumentHeight=document.documentElement.scrollHeight;
 const originals=[...body.rows];
 const synthetic=[];for(let batch=0;batch<12;batch++)for(const row of originals){const clone=row.cloneNode(true);clone.removeAttribute('id');clone.querySelectorAll('[id]').forEach(node=>node.removeAttribute('id'));body.append(clone);synthetic.push(clone);}
 const grownDocumentHeight=document.documentElement.scrollHeight;
 const regionStyle=getComputedStyle(tableRegion);
 const nestedVerticalScroll=tableRegion.scrollHeight>tableRegion.clientHeight+1&&['auto','scroll'].includes(regionStyle.overflowY);
 const rgba=value=>{const match=value.match(/[\d.]+/g);return match?[+match[0],+match[1],+match[2],match[3]===undefined?1:+match[3]]:[0,0,0,0]};
 const effectiveBackground=node=>{let color=[0,0,0,0];for(let current=node;current;current=current.parentElement){const layer=rgba(getComputedStyle(current).backgroundColor);const alpha=layer[3]+color[3]*(1-layer[3]);if(alpha){color=[0,1,2].map(i=>(layer[i]*layer[3]+color[i]*color[3]*(1-layer[3]))/alpha).concat(alpha);}if(alpha>=.999)break;}return color.slice(0,3)};
 const luminance=rgb=>{const values=rgb.map(value=>{const channel=value/255;return channel<=.04045?channel/12.92:Math.pow((channel+.055)/1.055,2.4)});return .2126*values[0]+.7152*values[1]+.0722*values[2]};
 const contrast=(a,b)=>{const [lighter,darker]=[luminance(a),luminance(b)].sort((x,y)=>y-x);return (lighter+.05)/(darker+.05)};
 const supporting=[...document.querySelectorAll('.fm2-reconcile-head p,.fm2-reconcile-summary span,.shlz-field__label,.fm2-reconcile-muted,.fm2-reconcile-caption,.fm2-reconcile-value small,.fm2-reconcile-value div>span')].filter(node=>node.getClientRects().length&&node.textContent.trim());
 const contrasts=supporting.map(node=>({text:node.textContent.trim().slice(0,80),ratio:contrast(rgba(getComputedStyle(node).color).slice(0,3),effectiveBackground(node))}));
 const result={nestedVerticalScroll,documentGrew:grownDocumentHeight>initialDocumentHeight+500,minimumContrast:Math.min(...contrasts.map(item=>item.ratio)),contrastFailures:contrasts.filter(item=>item.ratio<4.5)};synthetic.forEach(row=>row.remove());return result;
});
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
  const desktopLayout=await layoutEvidence(page);
  const desktopOverflow=await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1);
  fs.mkdirSync(artifacts,{recursive:true});await page.screenshot({path:artifacts+'/reconciliation-desktop.png',fullPage:true});
  await page.setViewportSize({width:390,height:844});await page.reload();await page.locator('#object-4512').waitFor();
  const mobileLayout=await layoutEvidence(page);
  const mobileOverflow=await page.evaluate(()=>document.documentElement.scrollWidth>innerWidth+1);
  await page.screenshot({path:artifacts+'/reconciliation-mobile.png',fullPage:true});
  await page.setViewportSize({width:1440,height:1000});await page.goto(base+path+'&view=source');
  await page.locator('.fm2-reconcile-source-table').waitFor();
  const sourceLayout=await layoutEvidence(page);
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
  process.stdout.write(JSON.stringify({order,desktopOverflow,mobileOverflow,desktopLayout,mobileLayout,sourceLayout,preview,tokenValid:/^[0-9a-f]{64}$/.test(token),injected,errors,artifacts}));
 }finally{await browser.close();}
})().catch(error=>{process.stderr.write(error.stack||String(error));process.exit(1)});
