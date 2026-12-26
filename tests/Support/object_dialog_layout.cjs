const assert = require('node:assert/strict');

module.exports = async function checkObjectDialog(page, dialog, choices) {
  const initial = page.viewportSize();
  for (const width of [1440, 1024, 768, 390, 320]) {
    await page.setViewportSize({width, height: width === 320 ? 480 : 900});
    const result = await dialog.evaluate(async root => {
      await document.fonts.ready;
      const rect = el => el.getBoundingClientRect();
      const body = root.querySelector('.shlz-modal__body');
      const title = rect(root.querySelector('.shlz-modal__title'));
      const close = rect(root.querySelector('.shlz-modal__close'));
      const save = rect(root.querySelector('[type=submit]'));
      const inset = title.left - rect(root).left;
      const fields = [...body.querySelectorAll('.shlz-field:not([hidden])')];
      const controls = fields.map(field => field.querySelector('.shlz-field__control'));
      body.scrollTop = body.scrollHeight;
      const lastVisible = rect(controls.at(-1)).bottom <= rect(body).bottom + 1;
      body.scrollTop = 0;
      return {
        inset,
        aligned: Math.abs(close.right - save.right) < 1 && Math.abs(close.right - (rect(root).right - inset)) < 1 &&
          Math.abs(title.top + title.height / 2 - close.top - close.height / 2) < 1 &&
          Math.abs(rect(controls[0]).left - title.left) < 1 && Math.abs(rect(controls.at(-1)).right - save.right) < 1,
        fits: lastVisible && save.bottom <= innerHeight && title.top >= 0 && body.scrollWidth <= body.clientWidth + 1 &&
          controls.every((el, i) => Math.abs(rect(el).width - rect(fields[i]).width) < 1),
        choices: root.querySelectorAll('[data-shlz-select].is-enhanced .shlz-select__trigger[role=combobox]').length,
        bare: root.querySelectorAll('input.shlz-input:not(.shlz-field__control > *),textarea:not(.shlz-field__control > .shlz-textarea)').length,
      };
    });
    assert.deepEqual(result, {inset: width <= 680 ? 16 : 24, aligned: true, fits: true, choices, bare: 0}, `dialog ${width}: ${JSON.stringify(result)}`);
  }
  await page.setViewportSize(initial);
};
