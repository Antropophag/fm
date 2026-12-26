const fs = require('node:fs');

const config = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const { chromium } = require(config.playwright);
const check = (value, message) => { if (!value) throw new Error(message); };

async function checkForm(page, name) {
  await page.evaluate(() => document.fonts.ready);
  const form = page.locator('main form').filter({ has: page.locator('input:not([type=hidden]):visible') }).first();
  await form.waitFor({ timeout: 5000 });
  const errors = await form.evaluate(root => {
    const issues = [];
    if (document.documentElement.scrollWidth > innerWidth + 1) issues.push('page overflow');
    if (document.querySelectorAll('main').length !== 1 || document.querySelectorAll('main h1').length !== 1) issues.push('landmarks');
    const controls = [...root.querySelectorAll('input, button, select, textarea, a[href]')]
      .filter(el => el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden');
    for (const el of controls) {
      const box = el.getBoundingClientRect();
      const key = el.name || el.getAttribute('role') || el.tagName;
      if (box.left < -1 || box.right > innerWidth + 1 || box.width < 1 || box.height < 1) issues.push(`${key}: outside viewport`);
      if (el.matches('input:not([type=checkbox],[type=radio]),select,textarea') && !el.closest('.shlz-field__control,.shlz-select-fallback,.shlz-date-field__control')) issues.push(`${key}: missing SHLZ control`);
      if (el.matches('button[type=submit],button:not([type])') && !el.classList.contains('shlz-button')) issues.push(`${key}: submit style`);
    }
    if (!controls.length) issues.push('no visible controls');
    return issues;
  });
  check(!errors.length, `${name}: ${errors.join('; ')}`);
  for (const role of ['textbox', 'combobox', 'button']) {
    const unnamed = form.getByRole(role, { name: '', exact: true });
    check(await unnamed.count() === 0, `${name}: unnamed ${role}`);
  }
  const action = form.locator('button.shlz-button:visible').last();
  await action.scrollIntoViewIfNeeded();
  check(await action.evaluate(el => {
    const r = el.getBoundingClientRect();
    return el.contains(document.elementFromPoint(r.left + r.width / 2, r.top + r.height / 2));
  }), `${name}: action covered`);
}

async function checkStatuses(page) {
  const ratios = await page.locator('.fm2-installer-table .shlz-status').evaluateAll(nodes => {
    const rgb = color => color.match(/[\d.]+/g).map(Number);
    const over = ([r, g, b, a = 1], bg) => [r, g, b].map((c, i) => c * a + bg[i] * (1 - a));
    const luminance = channels => channels.reduce((sum, channel, i) => {
      const c = channel / 255;
      return sum + [0.2126, 0.7152, 0.0722][i] * (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
    }, 0);
    return nodes.map(node => {
      const layers = [];
      for (let el = node; el; el = el.parentElement) layers.unshift(rgb(getComputedStyle(el).backgroundColor));
      const bg = layers.reduce((base, color) => over(color, base), [255, 255, 255]);
      const fg = over(rgb(getComputedStyle(node).color), bg);
      const [dark, light] = [luminance(fg), luminance(bg)].sort((a, b) => a - b);
      return (light + 0.05) / (dark + 0.05);
    });
  });
  check(ratios.length > 0 && Math.min(...ratios) >= 4.5, `installer status contrast ${Math.min(...ratios)}`);
}

async function main() {
  const browser = await chromium.launch({ headless: true });
  try {
  const context = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  page.on('response', response => {
    if (new URL(response.url()).pathname.startsWith('/pilot/assets/') && response.status() >= 400) errors.push(response.url());
  });

  const response = await page.goto(config.origin + '/pilot/login');
  check(response.status() === 200, 'SETUP_FAILURE login route ' + response.status());

  const viewports = {};
  const screenshots = {};
  for (const [width, height] of [[320,568],[360,800],[390,844],[768,900],[800,1280],[1024,900],[1280,800],[1366,768],[1440,900],[1536,864],[1920,900]]) {
    await page.setViewportSize({ width, height });
    await page.goto(config.origin + '/pilot/login');
    await checkForm(page, `login ${width}`);
    viewports[width] = await page.evaluate(() => ({
      viewport: innerWidth,
      documentWidth: document.documentElement.scrollWidth,
      main: document.querySelectorAll('main').length,
      lastControlVisible: (() => {
        const controls = [...document.querySelectorAll('a[href],button,input,select,textarea')].filter(node => !node.disabled && !node.hidden);
        const box = controls.at(-1)?.getBoundingClientRect();
        return Boolean(box && box.bottom <= innerHeight + Math.max(document.documentElement.scrollHeight - scrollY - innerHeight, 0));
      })(),
    }));
    check(viewports[width].documentWidth <= viewports[width].viewport + 1, 'INTENDED_RED no page overflow ' + width);
    check(viewports[width].main === 1, 'one main ' + width);
    check(viewports[width].lastControlVisible, 'last control reachable ' + width);
    const path = `${config.artifacts}/shlz-before-${width}.png`;
    await page.screenshot({ path, fullPage: true });
    screenshots[width] = { path, sha256: require('node:crypto').createHash('sha256').update(fs.readFileSync(path)).digest('hex') };
  }

  check(await page.locator('main').count() === 1, 'INTENDED_RED exactly one main landmark');
  const skip = page.locator('a[href="#main-content"]');
  check(await skip.count() === 1, 'INTENDED_RED one shared skip link');
  await skip.focus();
  await page.keyboard.press('Enter');
  check(await page.evaluate(() => document.activeElement === document.querySelector('main')), 'INTENDED_RED skip link focuses main');
  await context.clearCookies();
  await context.addCookies(Object.entries(config.cookies).map(([name, value]) => ({ name, value, url: config.origin })));
  await page.emulateMedia({ reducedMotion: 'reduce' });
  for (const width of [320, 390, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: width === 320 ? 480 : 900 });
    const directory = await page.goto(config.origin + '/pilot/installers');
    check(directory.status() === 200 && page.url().endsWith('/pilot/installers'), 'authenticated directory');
    await page.locator('main .shlz-select__trigger').first().waitFor({ timeout: 5000 });
    await checkForm(page, `installers ${width}`);
    await checkStatuses(page);
    // Capture the entire filter without placing the fixed bottom bar across it.
    if (width === 320) await page.setViewportSize({ width, height: 1000 });
    await page.evaluate(() => window.scrollTo(0, 0));
    await page.screenshot({ path: `${config.artifacts}/shlz-installers-${width}.png` });
  }
  check(errors.length === 0, 'browser errors ' + errors.join('; '));
  fs.writeFileSync(config.result, JSON.stringify({ viewports, screenshots }));
  } finally {
    await browser.close();
  }
}

main().catch(error => { console.error(error.stack || error.message); process.exitCode = 1; });
