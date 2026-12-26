import assert from 'node:assert/strict';

export async function checkInspectionDialog(page, opener) {
  const initial = page.viewportSize();
  const dialog = page.getByRole('dialog', {name:'Запланировать инспекцию', exact:true});
  const trigger = dialog.locator('.shlz-date-field__trigger');
  await dialog.waitFor();
  assert.equal(await dialog.locator('.shlz-date-picker').count(), 1);
  assert.equal(await dialog.locator('[name=inspectionDate]:enabled').count(), 1);
  assert.equal(await dialog.locator('.shlz-date-field__input').evaluate(el=>el===document.activeElement), true);
  for (const width of [1440,1024,768,390,320]) {
    await page.setViewportSize({width,height:width===320 ? 568 : 844});
    const aligned = await dialog.evaluate(async root=>{
      await document.fonts.ready;
      const box = selector=>root.querySelector(selector).getBoundingClientRect();
      const title=box('.shlz-modal__title'), close=box('.shlz-modal__close');
      const field=box('.shlz-date-field__control'), submit=box('[data-inspection-submit]');
      const inset=innerWidth<=680 ? 16 : 24;
      return Math.abs(title.left-root.getBoundingClientRect().left-inset)<1 &&
        Math.abs(title.left-field.left)<1 && Math.abs(close.right-field.right)<1 &&
        Math.abs(field.right-submit.right)<1 && Math.abs(title.top+title.height/2-close.top-close.height/2)<1 &&
        submit.bottom<=innerHeight && root.scrollWidth<=root.clientWidth+1;
    });
    assert.ok(aligned, `inspection header, field and actions at ${width}`);
    await trigger.click();
    const calendar=dialog.locator('.shlz-calendar');
    await calendar.waitFor();
    assert.ok(await calendar.evaluate(el=>{
      const r=el.getBoundingClientRect();
      return r.left>=0 && r.right<=innerWidth && r.top>=0 && r.bottom<=innerHeight &&
        el.contains(document.elementFromPoint(r.left+r.width/2,r.bottom-12));
    }), `calendar is in the viewport and not clipped at ${width}`);
    await page.keyboard.press('Escape');
    await calendar.waitFor({state:'hidden'});
    assert.ok(await dialog.isVisible(), 'first Escape closes only the picker');
  }
  await page.setViewportSize(initial);
  await page.keyboard.press('Escape');
  assert.ok(await opener.evaluate(el=>el===document.activeElement), 'dialog returns focus to opener');
  await opener.press('Enter');
  await dialog.waitFor();
}
