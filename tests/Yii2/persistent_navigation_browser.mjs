import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';

const config = JSON.parse(readFileSync(0, 'utf8'));
const {chromium} = createRequire(import.meta.url)(config.playwright);
const browser = await chromium.launch();
const objects = '/pilot/objects';
const addresses = '/pilot/address-register';
const rail = '.fm2-primary-nav';
const link = path => `${rail} a[href="${path}"]`;
const headings = {
  [objects]: 'Объекты монтажа',
  [addresses]: 'Адресный перечень',
  '/pilot/completion-register': 'ПТО и декларации',
  '/pilot/construction-control': 'Стройконтроль',
  '/pilot/activity-journal': 'Журнал инспекций',
  '/pilot/calendar': 'Календарь работ',
  '/pilot/otiz': 'Экономика объектов',
  '/pilot/installers': 'Монтажники',
  '/pilot/dashboard': 'Дашборд',
  '/pilot/admin/factory-number-reconciliation': 'Сличение заводских номеров',
  '/pilot/admin/users': 'Пользователи',
  '/pilot/admin/roles': 'Роли',
  '/pilot/admin/integrations': 'Состояние интеграций',
};

async function ready(page, path) {
  await page.waitForFunction(({path, title}) => location.pathname === path &&
    document.querySelector('#main-content h1')?.innerText.trim() === title &&
    document.title === `${title} · FMonitor 2.0`, {path, title: headings[path]});
  assert.deepEqual(await page.locator(`${rail} [aria-current="page"]`).evaluateAll(
    links => links.map(a => a.pathname)), [path]);
}

// A real click is the start, not the Playwright actionability wait. Keep only the
// timestamps across full document loads so the unmodified server is measurable.
async function benchmark(context) {
  const page = await context.newPage();
  await page.addInitScript(() => {
    const now = () => performance.timeOrigin + performance.now();
    function sample() {
      const target = sessionStorage.navTarget;
      if (!target) return;
      const item = document.querySelector(`.fm2-primary-nav a[href="${target}"]`);
      if (!sessionStorage.navReaction && item?.matches('[data-fm2-pending], [aria-current="page"]')) {
        sessionStorage.navReaction = now() - Number(sessionStorage.navStart);
      }
      if (location.pathname === target && item?.matches('[aria-current="page"]') &&
          document.querySelector('#main-content tbody tr')?.getClientRects().length &&
          document.querySelector('#main-content [role=combobox]')) {
        sessionStorage.navReady = now() - Number(sessionStorage.navStart);
        delete sessionStorage.navTarget;
      } else requestAnimationFrame(sample);
    }
    addEventListener('DOMContentLoaded', () => requestAnimationFrame(sample));
    addEventListener('click', event => {
      const item = event.target.closest('.fm2-primary-nav a');
      if (!item) return;
      delete sessionStorage.navReady;
      delete sessionStorage.navReaction;
      sessionStorage.navStart = now();
      sessionStorage.navTarget = item.pathname;
      requestAnimationFrame(sample);
    }, true);
  });
  await page.goto(objects);
  const samples = [];
  for (let round = 0; round <= 10; round++) {
    for (const path of [addresses, objects]) {
      const response = page.waitForResponse(r => new URL(r.url()).pathname === path);
      await page.locator(link(path)).click();
      const request = (await response).request();
      await page.waitForFunction(() => sessionStorage.navReady);
      const elapsed = await page.evaluate(() => ({
        reaction: Number(sessionStorage.navReaction), ready: Number(sessionStorage.navReady),
      }));
      const timing = request.timing();
      if (round) samples.push({...elapsed, ttfb: timing.responseStart - timing.requestStart});
    }
  }
  for (const metric of ['reaction', 'ttfb', 'ready']) {
    const values = samples.map(s => s[metric]).sort((a, b) => a - b);
    const percentile = p => values[Math.ceil(p * values.length) - 1].toFixed(1);
    console.log(`${metric} ms n=${values.length} p75=${percentile(.75)} p95=${percentile(.95)}`);
  }
  await page.close();
}

async function navigate(page, path, action = 'click') {
  const item = page.locator(link(path));
  await item.scrollIntoViewIfNeeded();
  await item.evaluate(target => target.addEventListener('click', () => {
    const sidebar = document.querySelector('.fm2-sidebar');
    const nav = sidebar.querySelector('.fm2-primary-nav');
    const geometry = () => [sidebar.offsetWidth, nav.clientWidth, nav.scrollLeft, nav.scrollTop];
    const initial = geometry();
    const probe = window.navProbe = {initial};
    function frame() {
      const current = geometry();
      const main = document.querySelector('#main-content');
      if (nav !== document.querySelector('.fm2-primary-nav') || !sidebar.isConnected || current.some((v, i) => v !== initial[i]) ||
          !main?.offsetHeight || !main.innerText.trim()) probe.failure ??= current;
      probe.id = requestAnimationFrame(frame);
    }
    frame();
  }, {capture: true, once: true}));
  const response = page.waitForResponse(r => new URL(r.url()).pathname === path && r.request().method() === 'GET');
  const select = action === 'keyboard' ? item.press('Enter') : item[action]();
  const [result] = await Promise.all([response, select]);
  assert.equal(result.status(), 200, path);
  await ready(page, path);
  const probe = await page.evaluate(async () => {
    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    const probe = window.navProbe;
    if (probe) cancelAnimationFrame(probe.id);
    delete window.navProbe;
    return probe;
  });
  assert.ok(probe, `sidebar node must survive navigation to ${path}`);
  assert.equal(probe.failure, undefined, `${path} sidebar moved or content disappeared: ${JSON.stringify(probe)}`);
  if (action === 'keyboard') assert.ok(await page.locator('#main-content:focus-within').count(), 'focus enters the new screen');
}

async function historyAndFilters(page, path, other) {
  await page.goto(`${path}?q=REG-451&status=needs_assignment_order`);
  await page.locator('.shlz-pagination a[rel=next]').click();
  await page.waitForURL(/page=2/);
  const table = page.locator('#main-content tbody tr');
  assert.equal(await table.count(), 30, 'second page of 80 matching cases');
  const first = await table.first().innerText();
  const scroll = path === objects ? 'html' : '.fm2-register-table-scroll';
  await page.locator(scroll).evaluate(el => { el.scrollTop = 320; });
  async function checkContext() {
    const query = new URL(page.url()).searchParams;
    assert.deepEqual([query.get('q'), query.get('status'), query.get('page')], ['REG-451', 'needs_assignment_order', '2']);
    const form = page.locator(path === objects ? '.fm2-object-filters' : '.fm2-register-search');
    assert.deepEqual(await form.evaluate(el => {
      const data = new FormData(el);
      return [data.get('q'), data.get('status')];
    }), ['REG-451', 'needs_assignment_order']);
    assert.equal(await table.first().innerText(), first);
    await page.waitForFunction(selector => document.querySelector(selector)?.scrollTop === 320, scroll);
  }
  await checkContext();
  await navigate(page, other);
  const nav = await page.locator(rail).elementHandle();
  for (const [direction, target] of [['goBack', path], ['goForward', other]]) {
    await Promise.all([page.waitForResponse(r => new URL(r.url()).pathname === target), page[direction]()]);
    await ready(page, target);
    assert.ok(await nav.evaluate(el => el.isConnected), direction);
    if (target === path) await checkContext();
  }
  await navigate(page, path);
  await checkContext();
}

async function responseRace(page) {
  const latest = '/pilot/calendar';
  const before = await page.evaluate(() => history.length);
  // Hold the first real Yii body after it has been read. Network cancellation
  // alone cannot rescue a stale render that is already past this point.
  await page.evaluate(() => {
    const fetch = window.fetch;
    window.fetch = async (...args) => {
      const response = await fetch(...args);
      if (new URL(response.url).pathname === '/pilot/address-register') {
        window.fetch = fetch;
        const body = await response.text();
        response.text = () => new Promise(resolve => { window.releaseBody = () => resolve(body); });
      }
      return response;
    };
  });
  await page.locator(link(addresses)).click();
  await page.waitForFunction(() => window.releaseBody !== undefined);
  await navigate(page, latest);
  await page.evaluate(() => {
    window.releaseBody();
    return new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  });
  await ready(page, latest);
  assert.equal(await page.evaluate(() => history.length), before + 1, 'stale response must not add history');
  await page.goBack();
  await ready(page, objects);
}

try {
  const context = await browser.newContext({baseURL: config.origin, viewport: {width: 1440, height: 980}});
  context.setDefaultTimeout(6000);
  await context.addCookies(Object.entries(config.cookies).map(([name, value]) => ({name, value, url: config.origin})));
  if (config.benchmark) await benchmark(context);
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', error => errors.push(error.message));
  await page.goto(objects);
  await ready(page, objects);
  const routes = await page.locator(`${rail} a`).evaluateAll(links => links.map(a => a.pathname));
  assert.deepEqual(routes.sort(), [...Object.keys(headings), '/help/'].sort());
  await navigate(page, addresses, 'keyboard');
  await navigate(page, objects);
  await responseRace(page);
  await historyAndFilters(page, objects, addresses);
  await historyAndFilters(page, addresses, objects);

  await page.goto(objects);
  const internal = Object.keys(headings).slice(1).concat(objects);
  for (const path of [...internal, ...internal]) await navigate(page, path);
  const mobile = await browser.newPage({
    viewport: {width: 390, height: 844}, isMobile: true, hasTouch: true,
    baseURL: config.origin, storageState: await context.storageState(),
  });
  mobile.setDefaultTimeout(6000);
  mobile.on('pageerror', error => errors.push(error.message));
  await mobile.goto(objects);
  await ready(mobile, objects);
  await mobile.locator(rail).evaluate(async nav => {
    await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
    nav.scrollLeft = nav.scrollWidth;
  });
  assert.ok(await mobile.locator(rail).evaluate(nav => nav.scrollLeft > 0), 'mobile rail overflows');
  for (const path of Object.keys(headings).reverse()) await navigate(mobile, path, 'tap');

  // A changed grant list must discard the shell, not splice new rows into
  // the old user's menu. Keep the real Yii response for the native retry.
  const changed = await context.newPage();
  await changed.goto(objects);
  await changed.route(`**${addresses}`, async route => {
    const response = await route.fetch();
    const body = await response.text();
    const revoked = body.replace('href="/pilot/admin/roles"', 'href="/pilot/admin/revoked"');
    assert.notEqual(body, revoked);
    await route.fulfill({response, body: revoked});
  }, {times: 1});
  const retry = changed.waitForRequest(r => r.isNavigationRequest() && new URL(r.url()).pathname === addresses);
  await changed.locator(link(addresses)).click();
  await retry;
  await ready(changed, addresses);
  const download = changed.waitForEvent('download');
  await changed.locator('[data-register-export]').click();
  assert.equal((await download).suggestedFilename(), 'address-register.xlsx');
  await changed.close();

  // A dirty POST form may have a beforeunload guard. Never bypass it.
  const editing = await context.newPage();
  await editing.goto(objects);
  await editing.evaluate(() => {
    const form = document.createElement('form');
    form.method = 'post';
    const input = document.createElement('input');
    form.append(input);
    document.querySelector('#main-content').append(form);
    input.value = 'draft';
    input.dispatchEvent(new Event('input', {bubbles: true}));
    window.onbeforeunload = event => { event.preventDefault(); event.returnValue = true; };
  });
  const warning = editing.waitForEvent('dialog');
  const leave = editing.locator(link(addresses)).click();
  const dialog = await warning;
  assert.equal(dialog.type(), 'beforeunload');
  await dialog.dismiss();
  await leave;
  assert.equal(new URL(editing.url()).pathname, objects);
  await editing.close();

  // Help is served outside Yii. Only the browser's normal document request belongs to this fixture.
  const [help] = await Promise.all([
    page.waitForRequest(r => new URL(r.url()).pathname === '/help/'),
    page.locator(link('/help/')).click(),
  ]);
  assert.ok(help.isNavigationRequest(), 'help must not be fetched as a workspace');
  const native = await browser.newPage({
    baseURL: config.origin, storageState: await context.storageState(), javaScriptEnabled: false,
  });
  await native.goto(objects);
  await native.locator(link(addresses)).click();
  await native.waitForURL(config.origin + addresses);
  assert.equal(await native.locator('#main-content h1').innerText(), headings[addresses]);

  await mobile.context().clearCookies();
  await mobile.locator(link(addresses)).tap();
  await mobile.waitForURL('**/pilot/login');
  assert.equal(await mobile.locator(rail).count(), 0, 'expired session leaves no authenticated menu');
  assert.deepEqual(errors, []);
} finally {
  await browser.close();
}
