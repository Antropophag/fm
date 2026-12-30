const [base,cookiesJson,moduleRoot,materialCode,materialLabel]=process.argv.slice(2);
const{chromium}=require(moduleRoot);
(async()=>{
  const browser=await chromium.launch({headless:true});
  try{
    const context=await browser.newContext();
    const cookies=JSON.parse(cookiesJson);
    await context.addCookies(Object.entries(cookies).map(([name,value])=>({name,value,url:base+'/pilot/'})));
    const page=await context.newPage();page.setDefaultTimeout(3000);
    await page.goto(base+'/pilot/objects/4512');
    const trigger=page.getByRole('button',{name:'Редактировать данные объекта'});await trigger.click();
    const dialog=page.getByRole('dialog',{name:'Редактировать данные объекта'});
    await require('./object_dialog_layout.cjs')(page,dialog,4);
    const groups=await dialog.locator('fieldset').count();
    const initialFocus=await dialog.evaluate(element=>element.contains(document.activeElement));
    const hasKshah=await dialog.getByLabel('Кшах').count()>0;
    const box=await dialog.getByRole('button',{name:'Закрыть'}).boundingBox();
    const contract=dialog.getByLabel('Договор',{exact:true});
    const number=await contract.inputValue();
    if(!number)throw new Error('contract number was not loaded from the object');
    await contract.fill('');
    if(!await contract.evaluate(input=>input.validity.valueMissing))throw new Error('contract number must be required');
    await dialog.getByRole('button',{name:'Отмена'}).click();const cancelClosed=!(await dialog.isVisible());
    const viewport=page.viewportSize();
    await page.setViewportSize({width:320,height:480});
    await trigger.click();
    if(await contract.inputValue()!==number)throw new Error('cancel must restore the contract number');
    const body=dialog.locator('.shlz-modal__body');
    await body.evaluate(el=>el.scrollTop=el.scrollHeight);
    await page.keyboard.press('Escape');const escapeClosed=!(await dialog.isVisible());
    await trigger.click();
    if(await body.evaluate(el=>el.scrollTop!==0))throw new Error('editor must reopen at the first field');
    await page.keyboard.press('Escape');
    await page.setViewportSize(viewport);
    await trigger.click();await dialog.click({position:{x:2,y:2}});const backdropClosed=!(await dialog.isVisible());
    await trigger.click();
    const submissions=[];
    page.on('request',request=>{
      if(request.method()==='POST'&&request.url().endsWith('/pilot/objects/4512/details')){
        submissions.push(new URLSearchParams(request.postData()||''));
      }
    });
    const cardUrl=page.url();
    for(const reverted of [false,true]){
      if(reverted){
        await contract.fill(number+'1');
        await contract.fill(number);
      }
      await dialog.getByRole('button',{name:'Сохранить'}).click();
      if(submissions.length||page.url()!==cardUrl||await dialog.isVisible()){
        throw new Error('Unchanged Save must close the editor without POST or navigation; reverted='+reverted);
      }
      await trigger.click();
    }
    await dialog.getByRole('combobox',{name:/Материал шахты/}).click();
    await dialog.getByRole('option',{name:materialLabel,exact:true}).click();
    await dialog.getByRole('button',{name:'Сохранить'}).click();
    await page.waitForLoadState('domcontentloaded');
    const validationOpen=await dialog.isVisible();let savedHistory=false;
    if(!validationOpen){await page.getByRole('tab',{name:'История'}).click();savedHistory=await page.getByText(new RegExp(`Материал шахты:.*${materialLabel}`)).count()>0;}
    if(submissions.length!==1)throw new Error('expected exactly one details POST');
    const [submitted]=submissions;
    const patchKeys=[...submitted.keys()].filter(key=>!['_csrf','requestId','expectedRevision'].includes(key)).sort();
    process.stdout.write(JSON.stringify({groups,hasKshah,closeTarget:!!box&&box.width>=40&&box.height>=40,cancelClosed,escapeClosed,backdropClosed,initialFocus,savedHistory,validationOpen,patchKeys}));
  }finally{await browser.close();}
})().catch(error=>{process.stderr.write(error.stack||String(error));process.exit(1)});
