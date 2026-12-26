import assert from 'node:assert/strict';

export async function checkEditor(page, name) {
  const dialog = page.getByRole('dialog', {name, exact: true});
  await dialog.waitFor({state: 'visible'});
  const original = page.viewportSize();
  for (const width of [1440, 1024, 768, 390, 320]) {
    await page.setViewportSize({width, height: width === 320 ? 480 : 880});
    await page.evaluate(() => document.fonts.ready);
    const issues = await dialog.evaluate(root => {
      const surface = root.querySelector('.shlz-modal__surface');
      const body = surface.querySelector('.shlz-modal__body');
      const title = surface.querySelector('.shlz-modal__title').getBoundingClientRect();
      const close = surface.querySelector('.shlz-modal__close').getBoundingClientRect();
      const box = surface.getBoundingClientRect();
      const inset = innerWidth <= 680 ? 16 : 24;
      const errors = [];
      if (!root.matches('.shlz-modal:modal') || box.left < 15 || box.right > innerWidth - 15 || box.top < 0 || box.bottom > innerHeight) errors.push('surface');
      if (title.right > close.left || Math.abs(title.left - box.left - inset) >= 1 || Math.abs(box.right - close.right - inset) >= 1) errors.push('header');
      if (surface.scrollHeight > surface.clientHeight + 1 || body.scrollWidth > body.clientWidth + 1) errors.push('overflow');
      if (body.scrollHeight > body.clientHeight && getComputedStyle(body).overflowY !== 'auto') errors.push('body scroll');
      for (const control of body.querySelectorAll('.shlz-field__control, .shlz-button, [data-v2-decision-open]')) {
        const rect = control.getBoundingClientRect();
        if (rect.height < (innerWidth <= 680 ? 44 : 40)) errors.push('target');
        if (innerWidth <= 680 && (Math.abs(rect.left - title.left) >= 1 || Math.abs(rect.right - close.right) >= 1)) errors.push('alignment');
      }
      return errors;
    });
    assert.deepEqual(issues, [], `${name} at ${width}px`);
  }
  await page.setViewportSize(original);
}
