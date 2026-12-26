const assert = require('node:assert/strict');

async function checkDialog(page, title) {
  const dialog = page.getByRole('dialog', {name: title, exact: true});
  await dialog.waitFor();
  const previous = page.viewportSize();
  for (const width of [320, 390, 768, 1024, 1440]) {
    await page.setViewportSize({width, height: width === 320 ? 568 : 844});
    const failures = await dialog.evaluate(el => {
      const problems = [];
      const rect = el.getBoundingClientRect();
      if (!el.matches('dialog.shlz-modal') || !el.contains(document.activeElement)) problems.push('modal focus');
      if (rect.left < 0 || rect.top < 0 || rect.right > innerWidth || rect.bottom > innerHeight) problems.push('viewport');
      for (const part of ['header', 'body', 'footer']) {
        const node = el.querySelector(`:scope > .shlz-modal__surface > .shlz-modal__${part}`);
        if (!node || node.scrollWidth > node.clientWidth + 1) problems.push(part);
      }
      for (const button of el.querySelectorAll('footer button')) {
        const box = button.getBoundingClientRect();
        if (button.hidden) { if (box.width) problems.push('hidden action'); continue; }
        if (!button.matches('.shlz-button') || box.bottom > rect.bottom || box.top < rect.top) problems.push('action');
        if (innerWidth <= 680 && (Math.abs(box.left - rect.left - 16) >= 1 || Math.abs(rect.right - box.right - 16) >= 1 || box.height < 44)) problems.push(box.toJSON());
      }
      return problems;
    });
    assert.deepEqual(failures, [], `${title} at ${width}px`);
  }
  await page.setViewportSize(previous);
  return dialog;
}

module.exports = async function checkChecklistDialogs(page) {
  const section = page.locator('[data-check-section]:has([data-check-item="28"])');
  const expand = section.locator('.fm2-section-toggle');
  if (await expand.getAttribute('aria-expanded') === 'false') await expand.click();
  const contrast = await section.locator('[data-item-sync]').filter({hasText: 'Не отмечено'}).first().evaluate(node => {
    const style = getComputedStyle(node);
    const [r, g, b] = style.color.match(/\d+/g).map(Number).map(x => x / 255).map(x => x <= .04045 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4);
    return parseFloat(style.fontSize) >= 13 && 1.05 / (.2126*r + .7152*g + .0722*b + .05) >= 4.5;
  });
  assert.ok(contrast, 'unmarked label contrast on white');
  const bulk = section.locator('[data-check-all]');
  await bulk.press('Enter');
  await checkDialog(page, 'Отметить весь раздел?');
  await page.keyboard.press('Escape');
  assert.ok(await bulk.evaluate(el => document.activeElement === el));
  const row = page.locator('[data-check-item="28"]');
  await row.locator('[data-installer-edit]').press('Enter');
  const crew = await checkDialog(page, 'Исполнители работы');
  assert.ok(await crew.locator('.shlz-modal__close img[src$="/close.svg"]').count());
  await page.keyboard.press('Escape');
  for (let attempt = 0; attempt < 2; attempt++) {
    await row.locator('.fm2-check-toggle').press('Enter');
    const reason = await checkDialog(page, 'Снять отметку?');
    await reason.locator('[data-reason-confirm]').click();
    await reason.getByRole('alert').waitFor();
    assert.ok(await reason.locator('textarea.shlz-textarea:focus').count());
    await page.keyboard.press('Escape');
  }
  assert.equal(await row.locator('.fm2-check-toggle').getAttribute('aria-checked'), 'true');
};
module.exports.checkDialog = checkDialog;
