import assert from 'node:assert/strict';

export async function checkConfirmation(page, dialog) {
  const original = page.viewportSize();
  const reason = dialog.getByLabel(/Причина/);
  if (await reason.count()) {
    await dialog.locator('button[type="submit"]').click();
    assert.ok(await reason.evaluate(el => el.validity.valueMissing), 'missing reason blocks submit');
    await reason.fill('Длинное обоснование решения. '.repeat(60));
  }
  for (const width of [1440, 1024, 768, 390, 320]) {
    await page.setViewportSize({width, height: width === 320 ? 480 : 840});
    await page.evaluate(() => document.fonts.ready);
    const failures = await dialog.evaluate(root => {
      const box = selector => root.querySelector(selector).getBoundingClientRect();
      const surface = box('.shlz-modal__surface');
      const title = box('.shlz-modal__title');
      const close = box('.shlz-modal__close');
      const amount = box('.fm2-otiz-confirm-amount');
      const footer = box('.shlz-modal__footer');
      const body = root.querySelector('.shlz-modal__body');
      const phone = innerWidth <= 680;
      const error = [];
      if (!root.matches('dialog.shlz-modal:modal') || !root.getAttribute('aria-labelledby')) error.push('modal');
      if (surface.top < 0 || surface.bottom > innerHeight || body.scrollWidth > body.clientWidth + 1) error.push('overflow');
      if (title.right > close.left || close.width < 40 || close.height < 40) error.push('header');
      if (amount.height > 32 || Math.abs(title.left - amount.left) > 1) error.push('amount');
      if (footer.top < body.getBoundingClientRect().bottom - 1) error.push('overlap');
      for (const button of root.querySelectorAll('.shlz-modal__footer .shlz-button')) {
        const b = button.getBoundingClientRect();
        if (b.height < (phone ? 44 : 40) || b.bottom > surface.bottom || b.right > surface.right) error.push('button');
        if (phone && (Math.abs(b.left - surface.left - 16) > 1 || Math.abs(surface.right - b.right - 16) > 1)) error.push('inset');
      }
      return error;
    });
    assert.deepEqual(failures, [], `${await dialog.getAttribute('aria-labelledby')} at ${width}px`);
  }
  await page.setViewportSize(original);
  if (await reason.count()) await reason.fill('');
}
