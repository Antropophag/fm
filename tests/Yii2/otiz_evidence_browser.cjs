const {port, cookies, playwright} = JSON.parse(require('node:fs').readFileSync(0, 'utf8'));
const {chromium} = require(playwright);
const assert = require('node:assert/strict');
const url = `http://127.0.0.1:${port}`;

(async () => {
  const browser = await chromium.launch();
  try {
    const page = await browser.newPage();
    await page.context().addCookies(Object.entries(cookies).map(([name, value]) => ({name, value, url})));
    for (const path of ['reconciliation?classification=legacy_historical&state=unreviewed',
      'reconciliation/quarantine?category=legacy_historical&code=BAD_DATE', 'active-baselines']) {
      const response = await page.goto(`${url}/pilot/otiz/${path}`);
      assert.equal(response.status(), 200);
      await page.evaluate(() => document.fonts.ready);
      for (const width of [1440, 1024, 768, 390, 320]) {
        await page.setViewportSize({width, height: 900});
        await page.waitForFunction(() => {
          const root = document.querySelector('.fm2-shell .fm2-evidence');
          if (!root || document.documentElement.scrollWidth > innerWidth + 1) return false;
          const phone = innerWidth <= 680;
          return [...root.querySelectorAll('form')].every(form => {
            const rect = form.getBoundingClientRect();
            const style = getComputedStyle(form);
            const inner = rect.width - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            const fields = [...form.querySelectorAll('.shlz-field')];
            const submit = form.querySelector('button.shlz-button[type="submit"]')?.getBoundingClientRect();
            return fields.length && submit && submit.height >= (phone ? 44 : 40) &&
              (!phone || Math.abs(submit.width - inner) < 1) && fields.every(field => {
                const label = field.querySelector('.shlz-field__label');
                const control = field.querySelector('.shlz-field__control, textarea');
                const box = control.getBoundingClientRect();
                return label?.innerText.trim() && label.getBoundingClientRect().bottom <= box.top &&
                  box.left >= rect.left - 1 && box.right <= rect.right + 1 &&
                  Math.abs(box.width - field.getBoundingClientRect().width) < 1 &&
                  box.height >= (phone ? 44 : 40);
              });
          });
        }, null, {timeout: 3000}).catch(() => { throw Error(`${path}: field layout at ${width}px`); });
      }
      if (path === 'active-baselines') continue;
      const form = page.locator('.fm2-evidence form[method="post"]').first();
      const trigger = form.getByRole('combobox', {name: /Решение/});
      await trigger.press('Enter');
      await page.keyboard.press('ArrowDown');
      await page.keyboard.press('Enter');
      await form.getByLabel('Причина решения').fill('Проверено');
      const values = await form.evaluate(node => [...new FormData(node)]);
      assert.deepEqual(values.filter(([key]) => key === 'outcome'),
        [['outcome', path.includes('quarantine') ? 'reject_source_evidence' : 'reject_evidence']]);
      assert.equal(Object.fromEntries(values).reason, 'Проверено');
      assert.ok(Object.fromEntries(values)._csrf);
    }
  } finally { await browser.close(); }
})();
