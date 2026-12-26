import assert from 'node:assert/strict';

export async function checkRegister(page, formSelector) {
  const previous = page.viewportSize();
  await page.evaluate(() => document.fonts.ready);
  for (const width of [320, 390, 768, 1024, 1440]) {
    await page.setViewportSize({width, height: 844});
    const errors = await page.locator(formSelector).evaluate(form => {
      const issues = [];
      if (document.documentElement.scrollWidth > innerWidth || form.scrollWidth > form.clientWidth + 1) issues.push('horizontal overflow');
      const search = form.querySelector('input[type=search]').closest('.shlz-field__control');
      const box = search.getBoundingClientRect();
      if (box.height < (innerWidth <= 680 ? 44 : 40) || Math.abs(box.width - search.closest('.shlz-field').getBoundingClientRect().width) >= 1) issues.push(['search', box.toJSON()]);
      if (form.matches('.fm2-register-search')) {
        const table = document.querySelector('.fm2-register-table-scroll');
        if (table.scrollWidth <= table.clientWidth || getComputedStyle(table).overflowX !== 'auto') issues.push('local table scrolling');
        const header = table.querySelector('th[data-column=completionProgress]');
        const range = document.createRange();
        range.selectNodeContents(header);
        if (range.getClientRects().length !== 1 || getComputedStyle(header).textAlign !== 'center' || getComputedStyle(table.querySelector('td[data-column=completionProgress]')).textAlign !== 'center') issues.push('progress column');
      }
      if (form.matches('.fm2-control-toolbar')) {
        for (const label of document.querySelectorAll('.fm2-activity--never')) {
          const actions = label.closest('tr').querySelector('.fm2-control-status-actions');
          const range = document.createRange();
          range.selectNodeContents(label);
          if (range.getBoundingClientRect().right > actions.getBoundingClientRect().left) issues.push('activity overlaps actions');
        }
      }
      if (form.matches('.fm2-user-toolbar')) {
        const mode = form.querySelector('[data-shlz-select-value]');
        if (mode.scrollWidth > mode.clientWidth + 1 || mode.scrollHeight > mode.clientHeight + 1) issues.push('truncated mode');
      }
      if (form.matches('.fm2-journal-filters') && innerWidth <= 680) {
        for (const node of form.querySelectorAll(':scope > .shlz-field, .fm2-journal-actions button')) {
          if (Math.abs(node.getBoundingClientRect().width - box.width) >= 1) issues.push('journal axes');
        }
      }
      return issues;
    });
    assert.deepEqual(errors, [], `${formSelector} at ${width}px`);
  }
  await page.setViewportSize(previous);
}
