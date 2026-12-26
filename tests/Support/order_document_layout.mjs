import assert from 'node:assert/strict';

export async function checkOrderLayout(page, root, selectors) {
  const previous = page.viewportSize();
  for (const width of [320, 390, 768, 1024, 1440]) {
    await page.setViewportSize({width, height: width === 320 ? 568 : 900});
    const issues = await root.evaluate((form, selectors) => {
      const problems = [];
      if (form.scrollWidth > form.clientWidth + 1) problems.push('overflow');
      for (const selector of selectors) {
        const field = form.querySelector(selector);
        if (!field) { problems.push(`missing ${selector}`); continue; }
        const rect = field.getBoundingClientRect();
        const axis = form.querySelector('[data-installer-status]') ?? field.closest('.shlz-field, .shlz-date-picker');
        const bounds = axis.getBoundingClientRect();
        if (Math.abs(rect.left - bounds.left) >= 1 || Math.abs(rect.right - bounds.right) >= 1 ||
            rect.left < 0 || rect.right > innerWidth || rect.height < (innerWidth <= 680 ? 44 : 40)) {
          problems.push([selector, rect.toJSON(), bounds.toJSON()]);
        }
      }
      if (innerWidth <= 680 && form.matches('[data-completion-form="correct_declaration"]')) {
        const card = form.closest('.fm2-completion');
        const edge = card.getBoundingClientRect();
        const button = form.querySelector('button[type=submit]').getBoundingClientRect();
        const reason = form.querySelector('.shlz-field__control:has(textarea)').getBoundingClientRect();
        const gaps = [button.left - edge.left - card.clientLeft,
          edge.left + card.clientLeft + card.clientWidth - button.right,
          edge.top + card.clientTop + card.clientHeight - button.bottom, button.top - reason.bottom];
        if (gaps.some(gap => Math.abs(gap - 16) >= 1) || button.height !== 44 ||
            Math.abs(reason.left - button.left) >= 1 || Math.abs(reason.right - button.right) >= 1) {
          problems.push(['correction button', gaps, button.toJSON()]);
        }
      }
      return problems;
    }, selectors);
    assert.deepEqual(issues, [], `Document controls at ${width}px`);
  }
  await page.setViewportSize(previous);
}
