'use strict';
// Проверка форм без создания заданий. Не передавать реквизиты в argv или переменных окружения.
const origin = 'https://rskr.repair.mos.ru';
const forms = [
  ['05', '05. ФинБлок', '5. Анализ финансирования выполненных работ', ['Подрядчик', 'Период договора', 'Включить ПСД в смешанных договорах']],
  ['08', '01. Избранные отчеты', '08. Договоры подряда в разрезе работ', ['Подрядчик', 'Краткосрочный план', 'Периоды Договоров', 'В разрезе этапов']],
  ['tmc', '08. Учет ТМЦ', 'Анализ финансирования выполненных работ для отчета ТМЦ', ['Подрядчик']],
];

function guard(submitReport = null) {
  let phase = 'start';
  return {
    get phase() { return phase; },
    async route(route) {
      const request = route.request();
      const url = new URL(request.url());
      if (url.origin !== origin) return route.abort();
      if (submitReport && phase === 'submitted' && request.method() === 'POST' && url.pathname === '/action/ReportGenerator/SaveOnServer') {
        return submitReport(route);
      }
      if (/SaveOnServer|ReportHistory|FileUpload|Download|\.pdf$/i.test(url.pathname)) return route.abort();
      if (request.method() !== 'POST') return route.continue();
      if (url.pathname === '/Login/CheckLimitUser' && phase === 'start') {
        phase = 'checking';
        try {
          const response = await route.fetch({maxRedirects: 0});
          if (!response.ok()) throw Error();
          const data = await response.json();
          if (data.success !== true || ![false, undefined].includes(data.limitUser)) {
            phase = data.limitUser ? 'busy' : 'denied';
            return route.abort();
          }
          phase = 'checked';
          return route.fulfill({response});
        } catch { phase = 'denied'; return route.abort(); }
      }
      if (/^\/login(?:\/|$)/i.test(url.pathname)) {
        const force = new URLSearchParams(request.postData()).getAll('forceAuth');
        if (phase !== 'checked' || url.pathname !== '/Login/DirectIndex' || force.length !== 1 || force[0] !== '') return route.abort();
        phase = 'submitted';
      }
      return route.continue();
    },
  };
}

async function tap(page, label) {
  const item = page.getByText(label, {exact:true}).filter({visible:true});
  await item.first().waitFor();
  if (await item.count() !== 1) throw Error();
  await item.click();
}

async function panel(page) {
  await page.goto(origin + '/', {waitUntil:'domcontentloaded'});
  const menu = page.locator('[title="Главное меню"],[data-qtip="Главное меню"]').first();
  await menu.waitFor();
  await menu.evaluate(e => e.click());
  await tap(page, 'Личный кабинет подрядчика');
  await tap(page, 'Панель отчетов');
}

async function inspect(page, [, group, title, labels]) {
  const row = page.getByText(title, {exact:true}).filter({visible:true});
  await page.getByText(group, {exact:true}).first().waitFor();
  if (!await row.count()) await tap(page, group);
  await tap(page, title);
  await page.waitForFunction(names => names.every(name => window.Ext.ComponentQuery.query('field')
    .some(field => field.isVisible(true) && field.fieldLabel === name)), labels);
  await page.getByText('Сформировать отчет', {exact:true}).filter({visible:true}).first().waitFor();
}

async function probe(chromium, credentials, visit = async () => {}, submitReport = null, selected = forms) {
  const auth = guard(submitReport);
  let step = 'login';
  const browser = await chromium.launch({channel:'chrome',headless:true});
  try {
    const ctx = await browser.newContext({serviceWorkers:'block',acceptDownloads:false});
    ctx.setDefaultTimeout(20000);
    await ctx.route('**/*', auth.route);
    const page = await ctx.newPage();
    await page.goto(origin + '/Login/DirectIndex', {waitUntil:'domcontentloaded'});
    if (new URL(page.url()).origin !== origin) throw Error();
    await page.fill('#login', credentials[0]);
    await page.fill('#password', credentials[1]);
    await page.click('#submit_button');
    await page.waitForURL(u => u.origin === origin && u.pathname === '/');
    if (auth.phase !== 'submitted') throw Error();
    await page.getByText('Выйти',{exact:true}).first().waitFor();
    for (const form of selected) {
      step = 'panel';
      await panel(page);
      step = form[0];
      await inspect(page, form);
      await visit(page, form);
      console.log('FORM_OK', step);
    }
  } catch (error) {
    const location = error.stack?.match(/(?:portal|filters|jobs)\.cjs:\d+:\d+/)?.[0] || 'unknown';
    console.error(submitReport ? 'RSKR_COLLECT_FAILED' : 'RSKR_PREFLIGHT_FAILED', step, auth.phase, location);
    process.exitCode = 1;
  } finally { await browser.close(); }
}
module.exports = {guard, probe, tap, forms, panel};
if (require.main === module) {
  Promise.resolve().then(() => {
    const credentials = JSON.parse(require('node:fs').readFileSync(0,'utf8'));
    if (!Array.isArray(credentials) || credentials.length !== 2 || !credentials.every(x => typeof x === 'string' && x.length)) throw Error();
    return probe(require('playwright').chromium, credentials);
  }).catch(() => { console.error('RSKR_PREFLIGHT_UNAVAILABLE'); process.exitCode = 1; });
}
