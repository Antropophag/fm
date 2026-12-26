import {checkOrderLayout} from '../Support/order_document_layout.mjs';
import fs from 'node:fs';
import path from 'node:path';
import {createRequire} from 'node:module';
import assert from 'node:assert/strict';

const config=JSON.parse(fs.readFileSync(process.argv[2],'utf8'));
const {chromium}=createRequire(import.meta.url)(config.playwright);
const browser=await chromium.launch({headless:true});
try {
  const page=await browser.newPage({viewport:{width:1280,height:900}});
  await page.goto(`${config.origin}/pilot/login`);
  await page.locator('input[name="email"]').fill(config.email);
  await page.locator('input[name="email"]').locator('xpath=ancestor::form').locator('button[type="submit"]').click();
  await page.locator('input[name="password"]').fill(config.password);
  await Promise.all([page.waitForURL(/\/pilot\/objects/),page.locator('button[type="submit"]').click()]);
  await page.goto(`${config.origin}/pilot/objects/4512#completion`);
  const form=page.locator('[data-completion-form="correct_declaration"]');
  assert.equal(await form.count(),1,'INTENDED_RED completion recovery form hook');
  const initialDetails=form.locator('xpath=ancestor::details');
  assert.equal(await initialDetails.evaluate(node=>node.open),false,'ordinary correction starts closed');
  await initialDetails.locator('summary').click();
  assert.equal(await initialDetails.evaluate(node=>node.open),true,'user opens correction form');
  await form.locator('textarea[name="reason"]').fill('Черновик после неизвестного результата');
  await form.locator('input[name="declarationDetails"]').fill('Д-BROWSER-RECOVERY');
  await checkOrderLayout(page, form, ['.shlz-date-field__control', '.shlz-field__control:has([name=declarationDetails])', '.shlz-field__control:has(textarea[name=reason])']);
  const dateRoot=form.locator('.shlz-date-picker');
  await dateRoot.locator('.shlz-date-field__input').fill('04.09.2026');await dateRoot.locator('.shlz-date-field__input').press('Tab');
  assert.equal(await dateRoot.locator('input[type="hidden"][name="declarationDate"]').inputValue(),'2026-09-04','initial public picker owns ISO value');

  let posts=0,resolveSecond;
  const secondCompleted=new Promise(resolve=>{resolveSecond=resolve;});
  await page.route('**/pilot/objects/4512/completion',async route=>{
    if(route.request().method()!=='POST')return route.continue();
    posts+=1;
    if(posts===1){await new Promise(resolve=>setTimeout(resolve,200));return route.abort('failed');}
    if(posts===2){await route.fulfill({status:503,contentType:'text/plain; charset=UTF-8',body:'Service unavailable.\n'});resolveSecond();return;}
    return route.continue();
  });
  await form.evaluate(node=>{node.requestSubmit();node.requestSubmit();});
  await page.getByText('Результат сохранения не подтверждён. Проверьте актуальные документы перед повторной отправкой.').waitFor();
  assert.equal(posts,1,'double submit produces one in-flight POST');
  assert.equal(await form.locator('input[name="declarationDetails"]').inputValue(),'Д-BROWSER-RECOVERY');
  assert.equal(await form.locator('textarea[name="reason"]').inputValue(),'Черновик после неизвестного результата');
  assert.equal(await form.locator('button[type="submit"]').isEnabled(),true,'unknown result unlocks form');
  await page.waitForTimeout(500);assert.equal(posts,1,'unknown result has no delayed automatic retry');

  await form.evaluate(node=>node.requestSubmit());
  await secondCompleted;await form.locator('button[type="submit"]').waitFor({state:'visible'});
  await page.waitForFunction(()=>!document.querySelector('[data-completion-form="correct_declaration"] button[type="submit"]')?.disabled);
  assert.equal(posts,2,'non-HTML failure is one unconfirmed request');assert.equal(await form.locator('input[name="declarationDetails"]').inputValue(),'Д-BROWSER-RECOVERY');

  await form.locator('textarea[name="reason"]').fill('   ');
  await form.evaluate(node=>node.requestSubmit());
  const corrected=page.locator('[data-completion-form="correct_declaration"]');
  await corrected.locator('[name="reason"][aria-invalid="true"]').waitFor();
  assert.equal(await corrected.locator('input[name="declarationDetails"]').inputValue(),'Д-BROWSER-RECOVERY');
  assert.equal(await corrected.locator('.shlz-date-picker').count(),1,'422 recovery restores public DatePicker');
  assert.equal(await corrected.locator('.shlz-date-picker input[type="hidden"][name="declarationDate"]').inputValue(),'2026-09-04','422 recovery retains ISO date');
  assert.equal(await corrected.locator('textarea[name="reason"]').inputValue(),'   ');
  assert.equal(await corrected.locator('textarea[name="reason"]').evaluate(node=>document.activeElement===node),true,'invalid field focused');
  assert.equal(await corrected.locator('xpath=ancestor::details').getAttribute('open'),'','correction remains open');
  assert.equal(await page.locator('#object-tab-readiness').getAttribute('aria-selected'),'true','containing tab active');
  const box=await corrected.locator('textarea[name="reason"]').boundingBox();assert.ok(box&&box.y>=0&&box.y<900,'focused error is scrolled into viewport');

  await corrected.locator('input[name="factId"]').evaluate(node=>node.value='999999');
  await corrected.locator('textarea[name="reason"]').fill('Конфликт актуальности');
  await corrected.evaluate(node=>node.requestSubmit());
  const conflicted=page.locator('[data-completion-form="correct_declaration"]');await conflicted.getByText('Исправляемая запись не найдена.').waitFor();
  assert.equal(await conflicted.locator('[data-completion-focus="true"]').evaluate(node=>document.activeElement===node),true,'409 general error focused');
  assert.equal(await conflicted.locator('input[name="declarationDetails"]').inputValue(),'Д-BROWSER-RECOVERY','409 retains submitted details');
  assert.equal(await conflicted.locator('.shlz-date-picker').count(),1,'409 recovery restores public DatePicker');
  assert.equal(await conflicted.locator('.shlz-date-picker input[type="hidden"][name="declarationDate"]').inputValue(),'2026-09-04','409 recovery retains ISO date');
  assert.equal(await conflicted.locator('textarea[name="reason"]').inputValue(),'Конфликт актуальности','409 retains submitted reason');
  assert.equal(await conflicted.locator('xpath=ancestor::details').getAttribute('open'),'','409 correction remains open');
  assert.equal(await page.locator('#object-tab-readiness').getAttribute('aria-selected'),'true','409 containing tab active');
  const conflictBox=await conflicted.locator('[data-completion-focus="true"]').boundingBox();assert.ok(conflictBox&&conflictBox.y>=0&&conflictBox.y<900,'409 focused error is scrolled into viewport');

  await conflicted.locator('textarea[name="reason"]').fill('Подтверждено в браузере');
  await Promise.all([page.waitForNavigation(),conflicted.locator('button[type="submit"]').click()]);
  assert.equal(new URL(page.url()).pathname,'/pilot/objects/4512','confirmed navigation returns to the same object');
  assert.equal(new URL(page.url()).hash,'#completion','confirmed navigation returns to completion section');
  assert.match(await page.locator('#completion').textContent(),/Подтверждено в браузере/,'confirmed correction is present after navigation');
  fs.writeFileSync(config.result,JSON.stringify({passed:true,posts}),{mode:0o600});
} finally {
  await browser.close();
}
