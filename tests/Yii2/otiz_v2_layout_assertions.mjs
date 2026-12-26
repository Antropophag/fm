import assert from "node:assert/strict";

export async function verifyOtizLayout(page, name) {
  const issues = await page.locator(".fm2-otiz-page").evaluate((root) => {
    const issues = [];
    const visible = (el) => el.getClientRects().length > 0;
    for (const input of root.querySelectorAll("input.shlz-input")) {
      if (!visible(input)) continue;
      const box = input.getBoundingClientRect();
      if (box.height < 28 || box.height > 56)
        issues.push(`field ${input.name} has unusable height ${box.height}`);
      if (!input.closest(".shlz-field__control"))
        issues.push(`field ${input.name} lacks the public SHLZ control container`);
    }
    for (const cell of root.querySelectorAll(".shlz-table th, .shlz-table td")) {
      if (!visible(cell)) continue;
      if (!cell.classList.contains("shlz-table__cell"))
        issues.push("table cell lacks public SHLZ spacing and alignment");
      if (parseFloat(getComputedStyle(cell).paddingLeft) < 6)
        issues.push("table cell has no readable horizontal spacing");
    }
    const textNodes = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    while (textNodes.nextNode()) {
      const node = textNodes.currentNode;
      if (!/^[−-]?[\d\s.,]+₽$/.test(node.textContent.trim())) continue;
      if (!node.parentElement.closest(".shlz-table") || !visible(node.parentElement)) continue;
      const range = document.createRange();
      range.selectNodeContents(node);
      if ([...range.getClientRects()].filter((r) => r.width > 0 && r.height > 0).length > 1)
        issues.push("monetary amount wraps across lines and cannot be scanned");
    }
    if (window.innerWidth >= 1200) {
      for (const wrap of root.querySelectorAll("dialog[open] .fm2-otiz-v2-preview .shlz-table-wrap")) {
        if (wrap.scrollWidth > wrap.clientWidth + 2)
          issues.push("desktop editor clips the before/after monetary preview");
      }
    }
    const toolbar = root.querySelector('form[method="get"]');
    const table = root.querySelector(".shlz-table-wrap");
    if (toolbar && table && visible(toolbar) && visible(table)) {
      const bottom = toolbar.getBoundingClientRect().bottom;
      for (const control of toolbar.querySelectorAll("input,button,.shlz-field")) {
        if (visible(control) && control.getBoundingClientRect().bottom > bottom + 2)
          issues.push("filter control escapes its toolbar and overlaps following content");
      }
      if (table.getBoundingClientRect().top < bottom - 2)
        issues.push("table overlaps filter toolbar");
    }
    if (document.documentElement.scrollWidth > window.innerWidth + 2)
      issues.push("page overflows viewport instead of containing table scroll");
    return [...new Set(issues)];
  });
  assert.deepEqual(issues, [], `${name}: approved OTIZ layout remains usable`);
}

export async function verifyOtizRegisterLayouts(page, c) {
  for (const width of [1440, 1024, 768, 390, 320]) {
    await page.setViewportSize({ width, height: 1000 });
    for (const route of ["objects", "payments"]) {
      await page.goto(c.origin + "/pilot/otiz/" + route);
      await page.locator('.fm2-otiz-v2-toolbar .shlz-select__trigger').first().waitFor();
      await page.evaluate(() => document.fonts.ready);
      await verifyOtizLayout(page, `${route} at ${width}px`);
      const problems = await page.locator('.fm2-otiz-directory').evaluate(root => {
        const errors = [];
        const heading = getComputedStyle(root.querySelector('h1'));
        const mobile = innerWidth <= 680;
        if (heading.fontWeight !== '500' || heading.fontSize !== (mobile ? '22px' : '24px')) errors.push('heading');
        for (const form of root.querySelectorAll('form')) {
          const box = form.getBoundingClientRect();
          for (const item of form.querySelectorAll('.shlz-field__control,.shlz-date-field__control,.shlz-button')) {
            const rect = item.getBoundingClientRect();
            if (!rect.width) continue;
            if (mobile && Math.abs(rect.width - form.querySelector('.shlz-button').getBoundingClientRect().width) > 1) errors.push('mobile width');
            if (rect.height !== (mobile ? 44 : 40) || rect.left < box.left - 1 || rect.right > box.right + 1) errors.push([item.className, rect.height]);
          }
        }
        const badge = root.querySelector('.fm2-result-count');
        if (badge && badge.getBoundingClientRect().right > badge.parentElement.getBoundingClientRect().right + 1) errors.push('count');
        for (const value of root.querySelectorAll('.fm2-otiz-register-summary strong')) {
          const original = value.textContent;
          value.textContent = '1 234 567 890,12 ₽';
          const rect = value.getBoundingClientRect();
          if (value.scrollWidth > value.clientWidth || rect.top < value.previousElementSibling.getBoundingClientRect().bottom || rect.bottom > value.nextElementSibling.getBoundingClientRect().top) errors.push('summary');
          value.textContent = original;
        }
        return errors;
      });
      assert.deepEqual(problems, [], `${route} at ${width}px`);
      const select = page.locator('.fm2-otiz-v2-toolbar .shlz-select__trigger').first();
      await select.press('Enter');
      assert.equal(await select.getAttribute('aria-expanded'), 'true');
      await page.keyboard.press('Escape');
      assert.equal(await select.getAttribute('aria-expanded'), 'false');
      await page.screenshot({ path: `${c.artifacts}/layout-${route}-${width}.png`, fullPage: true });
    }
  }
  await page.setViewportSize({ width: 1440, height: 1000 });
}

// OTIZ-TABLE-LAYOUT-001: actions stay contextual; footer controls have usable insets.
export async function verifyCalculationTableFooter(page, config) {
  const issues = [];
  await page.goto(config.origin + `/pilot/otiz/calculations/${config.pagedDraft.calculationId}?pageSize=10`);
  for (const width of [1440, 390]) {
    await page.setViewportSize({ width, height: 1000 });
    for (const [axis, label] of [["objects", "По объектам"], ["employees", "По монтажникам"]]) {
      await page.getByRole("radio", { name: label, exact: true }).check();
      const measurements = await page.locator(`[data-grouping="${axis}"]`).evaluate(panel => {
        const footer = panel.querySelector(".fm2-otiz-v2-pagination-row");
        const box = footer.getBoundingClientRect();
        const controls = [...footer.children].map(el => el.getBoundingClientRect());
        return {
          left: Math.min(...controls.map(rect => rect.left)) - box.left,
          right: box.right - Math.max(...controls.map(rect => rect.right)),
          top: Math.min(...controls.map(rect => rect.top)) - box.top,
          bottom: box.bottom - Math.max(...controls.map(rect => rect.bottom)),
          overflow: document.documentElement.scrollWidth > innerWidth + 2,
        };
      });
      for (const edge of ["left", "right", "top", "bottom"]) {
        const minimum = ["left", "right"].includes(edge) ? 16 : 12;
        if (measurements[edge] < minimum - 1) issues.push(`${axis} at ${width}px: ${edge} inset ${measurements[edge]} < ${minimum}`);
      }
      if (measurements.overflow) issues.push(`${axis} at ${width}px: document overflows`);
      const looseActions = await page.locator("[data-v2-decision-open], [data-v2-deduction-open]").evaluateAll(nodes => nodes.filter(el => !el.closest("table, dialog")).length);
      if (looseActions) issues.push(`${axis} at ${width}px: ${looseActions} duplicate actions outside table`);
    }
  }
  await page.setViewportSize({ width: 1440, height: 1000 });
  assert.deepEqual(issues, [], "OTIZ-TABLE-LAYOUT-001 contextual actions and pagination insets");
}
