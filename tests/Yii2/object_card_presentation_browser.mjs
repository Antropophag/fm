import fs from "node:fs";
import { createRequire } from "node:module";
const require = createRequire(import.meta.url),
  config = JSON.parse(fs.readFileSync(process.argv[2], "utf8")),
  failures = [];
const check = (value, message) => {
  if (!value) failures.push(message);
};
const { chromium } = require(config.playwright),
  browser = await chromium.launch({ headless: true });
const login = async (page) => {
  await page.goto(config.origin + "/pilot/login");
  await page.locator("[name=email]").fill(config.email);
  await Promise.all([
    page.waitForNavigation(),
    page
      .locator("[name=email]")
      .locator("xpath=ancestor::form")
      .locator("button[type=submit]")
      .click(),
  ]);
  await page.locator("[name=password]").fill(config.password);
  await Promise.all([
    page.waitForNavigation(),
    page
      .locator("[name=password]")
      .locator("xpath=ancestor::form")
      .locator("button[type=submit]")
      .click(),
  ]);
};
try {
  const context = await browser.newContext({
      viewport: { width: 1440, height: 1000 },
    }),
    page = await context.newPage();
  await login(page);
  await page.goto(config.origin + "/pilot/objects/4512", {
    waitUntil: "networkidle",
  });
  const tabs = page.getByRole("tab"),
    count = await tabs.count();
  const expectedTabs = 6;
  check(count === expectedTabs, "six tabs including RSKR with reclamation access");
  check(await page.locator(".fm2-sidebar").isVisible(), "production sidebar");
  check(
    await page.evaluate(
      () =>
        getComputedStyle(document.body).backgroundColor !==
        "rgb(255, 255, 255)",
    ),
    "gray canvas",
  );
  check(
    await page.evaluate(
      () => document.documentElement.scrollWidth <= innerWidth + 1,
    ),
    "desktop overflow",
  );
  const passport = page.locator(".fm2-static-passport");
  const workspace = page.locator(".fm2-object-workspace");
  const [passportBox, workspaceBox] = await Promise.all([
    passport.boundingBox(),
    workspace.boundingBox(),
  ]);
  check(
    Boolean(
      passportBox &&
        workspaceBox &&
        passportBox.x < workspaceBox.x &&
        passportBox.width < workspaceBox.width &&
        Math.abs(passportBox.y - workspaceBox.y) <= 2,
    ),
    "desktop passport-left workspace-right composition",
  );
  check(
    (await workspace.locator(":scope > .fm2-next-action").count()) === 1,
    "primary action inside right workspace",
  );
  for (const label of ["Этажность", "Грузоподъёмность, кг", "Скорость, м/с", "Тип лифта", "Тип шахты", "Материал шахты"]) {
    check(
      (await passport.getByText(label, { exact: true }).count()) === 1,
      "passport technical " + label,
    );
  }
  check(
    (await passport.getByText("Очередность", { exact: true }).count()) === 0,
    "passport excludes work sequence",
  );
  check(
    (await page
      .locator("#object-panel-readiness")
      .getByText("Этажность", { exact: true })
      .count()) === 0,
    "readiness excludes passport technical data",
  );
  // The passport and sidebar can leave a narrow workspace even on desktop.
  await page.evaluate(() => document.fonts.ready);
  for (const width of [440, 584, 621, 720]) {
    const problems = await page.locator('#object-panel-readiness').evaluate((panel, size) => {
      const sections = panel.querySelectorAll('.fm2-readiness-timing, .fm2-readiness-summary');
      const original = Array.from(sections, section => section.style.inlineSize);
      sections.forEach(section => { section.style.inlineSize = `${size}px`; });
      const errors = [];
      try {
        for (const label of ['Начало работ', 'Дата ПТО', 'Оригинал распоряжения']) {
          const term = Array.from(panel.querySelectorAll('dt')).find(dt => dt.textContent === label);
          if (!term && label === 'Начало работ') continue; // Pre-opening fixture has no actual start.
          if (!term) { errors.push(label); continue; }
          for (const cell of [term, term.nextElementSibling]) {
            if (cell.offsetHeight > parseFloat(getComputedStyle(cell).lineHeight) + 1 || cell.scrollWidth > cell.clientWidth + 1) errors.push(label);
          }
        }
        const transfer = panel.querySelector('.fm2-deadline-transfer');
        if (transfer && transfer.scrollWidth > transfer.clientWidth + 1) errors.push('transfer');
      } finally {
        sections.forEach((section, i) => { section.style.inlineSize = original[i]; });
      }
      return errors;
    }, width);
    check(!problems.length, `readiness ${width}px: ${problems.join(', ')}`);
  }
  if (count === expectedTabs) {
    const state = async (active, label) => {
      for (let i = 0; i < count; i++) {
        const control = await tabs.nth(i).getAttribute("aria-controls"),
          panel = page.locator("#" + control),
          on = i === active;
        check(
          (await tabs.nth(i).getAttribute("aria-selected")) === String(on),
          label + " selected " + i,
        );
        check(
          (await tabs.nth(i).getAttribute("tabindex")) === (on ? "0" : "-1"),
          label + " tabindex " + i,
        );
        check(
          (await panel.getAttribute("hidden")) === (on ? null : ""),
          label + " hidden " + i,
        );
        check((await panel.isVisible()) === on, label + " visible " + i);
      }
    };
    for (let i = 0; i < count; i++) {
      const id = await tabs.nth(i).getAttribute("id"),
        control = await tabs.nth(i).getAttribute("aria-controls");
      check(Boolean(id && control), "tab ids " + i);
      check(
        (await page.locator("#" + control).getAttribute("aria-labelledby")) ===
          id,
        "panel label " + i,
      );
    }
    await state(0, "initial");
    await page.locator('[data-claims-open]').click();
    await state(1, 'summary');
    const claimLink = page.locator('#equipment-reclamations tbody a');
    check((await claimLink.innerText()).includes('00A7') && !(await claimLink.innerText()).includes('поиск'), 'only the ticket number is displayed');
    check((await claimLink.getAttribute('href')).endsWith('a=search&query=00A7'), 'CSV fallback never guesses a ticket id');
    const opener = page.locator('[data-assess]');
    for (const width of [1440, 1100, 390]) {
      await page.setViewportSize({ width, height: 900 });
      const cells = page.locator('#equipment-reclamations tbody td');
      check(await cells.count() === 6 && await cells.evaluateAll(items => items.every(cell => {
        const box = cell.getBoundingClientRect();
        return box.width && box.height && box.right <= innerWidth + 1 && cell.scrollWidth <= cell.clientWidth + 1;
      })), 'visible claim fields ' + width);
    }
    await opener.press('Enter');
    const modal = page.locator('dialog[open]');
    await modal.locator('[value="yes"]').check();
    const days = modal.locator('[name=delayDays]');
    await days.fill('4');
    const title = modal.locator('.shlz-modal__title');
    const originalTitle = await title.textContent();
    await title.evaluate(el => { el.textContent += '123456789012345678901234567890'; });
    await require('../Support/object_dialog_layout.cjs')(page, modal, 0);
    await title.evaluate((el, text) => { el.textContent = text; }, originalTitle);
    check(await days.inputValue() === '4', 'resizing preserves delay');
    await modal.locator('[name=note]').fill('Ожидание');
    await modal.locator('[value="no"]').check();
    check(await days.isDisabled(), 'no residual days');
    await page.keyboard.press('Escape');
    await opener.press('Enter');
    check(await days.isDisabled() && !(await modal.locator('[name=note]').inputValue()), 'cancel resets draft');
    for (const name of ['Закрыть', 'Отмена']) {
      await modal.getByRole('button', {name, exact:true}).click();
      check(await opener.evaluate(el => document.activeElement === el), name + ' restores focus');
      await opener.press('Enter');
    }
    await page.keyboard.press('Escape');
    await page.setViewportSize({ width: 1440, height: 1000 });
    await tabs.nth(1).click();
    await state(1, "click");
    await page.keyboard.press("ArrowRight");
    await state(2, "ArrowRight");
    await page.keyboard.press("ArrowLeft");
    await state(1, "ArrowLeft");
    await page.keyboard.press("Home");
    await state(0, "Home");
    await page.keyboard.press("End");
    await state(count - 1, "End");
    await page.getByRole('tab', {name:'РСКР', exact:true}).click();
    await state(4, 'RSKR');
    check((await page.locator('#object-panel-rskr').innerText()).trim() === 'Сведения из РСКР ещё не загружены.', 'RSKR empty state');
  }
  check(
    (await page.locator(".shlz-document-row").count()) > 0,
    "document rows",
  );
  await page.setViewportSize({ width: 390, height: 844 });
  check(
    await page.evaluate(
      () => document.documentElement.scrollWidth <= innerWidth + 1,
    ),
    "mobile overflow",
  );
  if (count === expectedTabs) {
    await tabs.last().scrollIntoViewIfNeeded();
    check(await tabs.last().isVisible(), "mobile last tab");
  }
  await context.close();
  const noJs = await browser.newContext({
      javaScriptEnabled: false,
      viewport: { width: 390, height: 844 },
    }),
    p = await noJs.newPage();
  await login(p);
  await p.goto(config.origin + "/pilot/objects/4512");
  check(
    (await p.getByText("Сроки и готовность", { exact: true }).count()) > 0,
    "no-js first panel source",
  );
  check(
    (await p.getByText("Начало", { exact: true }).count()) > 0,
    "no-js first panel content",
  );
  await noJs.close();
} catch (error) {
  failures.push("exception " + error.message);
} finally {
  fs.writeFileSync(config.result, JSON.stringify({ failures }));
  await browser.close();
}
