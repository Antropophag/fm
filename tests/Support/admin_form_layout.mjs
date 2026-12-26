import assert from 'node:assert/strict';

export async function checkAdminForm(page, selector) {
  const previous = page.viewportSize();
  const root = page.locator(selector);
  await root.waitFor();
  await page.evaluate(() => document.fonts.ready);
  for (const width of [320, 390, 768, 1024, 1440]) {
    await page.setViewportSize({width, height: width === 320 ? 640 : 850});
    const problems = await root.evaluate(container => {
      const errors = [];
      if (document.documentElement.scrollWidth > innerWidth || container.scrollWidth > container.clientWidth + 1) errors.push('overflow');
      const bounds = container.getBoundingClientRect();
      const style = getComputedStyle(container);
      const left = bounds.left + parseFloat(style.paddingLeft) + parseFloat(style.borderLeftWidth);
      const right = bounds.right - parseFloat(style.paddingRight) - parseFloat(style.borderRightWidth);
      const mobile = innerWidth <= 540;
      for (const el of container.querySelectorAll('.shlz-field__control, .shlz-button, .fm2-auth-error, .fm2-auth-identity')) {
        if (!el.getClientRects().length) continue;
        const box = el.getBoundingClientRect();
        if (el.scrollWidth > el.clientWidth + 1 || box.left < left - 1 || box.right > right + 1) errors.push(el.className);
        if (mobile && (Math.abs(box.left - left) >= 1 || Math.abs(box.right - right) >= 1)) errors.push(['insets',el.className]);
        if (mobile && el.matches('.shlz-field__control,.shlz-button') && box.height < 44) errors.push(['height',el.className]);
      }
      return errors;
    });
    assert.deepEqual(problems, [], `${selector} at ${width}px`);
  }
  await page.setViewportSize(previous);
}
