import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';

const config = JSON.parse(readFileSync(0,'utf8'));
const {chromium} = createRequire(import.meta.url)(config.playwright);
const browser = await chromium.launch();
try {
  const page = await browser.newPage({baseURL:config.origin});
  page.setDefaultTimeout(8000);
  await page.context().addCookies(Object.entries(config.cookies).map(([name,value]) => ({name,value,url:config.origin})));
  const queue = '/pilot/construction-control';
  const row = page.locator('[data-control-row][data-object-id="451201"]');
  const star = row.locator('[data-personal-form] button');
  const navigate = async button => Promise.all([page.waitForNavigation(),button.click()]);
  const toggle = async (button, pressed) => {
    const documentBefore = await page.evaluate(() => performance.timeOrigin);
    const [response] = await Promise.all([
      page.waitForResponse(r => r.url().endsWith('/personal') && r.request().method() === 'POST'),
      button.click(),
    ]);
    await row.locator(`[data-personal-form] [aria-pressed="${pressed}"]`).waitFor();
    assert.equal(await page.evaluate(() => performance.timeOrigin),documentBefore,'document retained');
    assert.equal(response.status(),200,'one response, no redirect or rebuilding the queue');
    assert.equal(await page.locator('[data-personal-message]:visible').count(),0,'no success banner');
  };
  for (const width of [320,390,768,1280]) {
    await page.setViewportSize({width,height:850});
    const response = await page.goto(queue+'?ownership=all');
    assert.equal(response.status(),200,`all objects at ${width}`);
    assert.equal(await star.getAttribute('aria-pressed'),'false');
    if (width === 390) {
      await row.locator('[name=expectedVersion]').evaluate(input => {input.value = '999';});
      const [conflict] = await Promise.all([page.waitForResponse(r => r.url().endsWith('/personal')),star.click()]);
      assert.equal(conflict.status(),409);
      await page.locator('[data-personal-message]').waitFor({state:'visible'});
      assert.equal(await star.getAttribute('aria-pressed'),'false','no false success after stale write');
    }
    const prepared = total => page.waitForResponse(async response =>
      new URL(response.url()).pathname.endsWith('/offline-manifest') &&
      response.ok() && (await response.json()).total === total);
    if (width === 1280) {
      await page.locator('[data-offline-summary][data-state="ready"]').waitFor();
      const before = await page.evaluate(() => performance.timeOrigin);
      await Promise.all([prepared(1), toggle(star, true)]);
      await page.locator('input[type=radio][name=ownership][value=mine]').check({force:true});
      await page.waitForURL(url => url.searchParams.get('ownership') !== 'all');
      await page.locator('[data-offline-summary][data-state="ready"]').waitFor();
      assert.equal(await page.evaluate(() => performance.timeOrigin), before);
      await page.goto(queue+'?ownership=all');
      await page.locator('[data-offline-summary][data-state="ready"]').waitFor();
      await Promise.all([prepared(0), toggle(star, false)]);
    } else {
      await toggle(star, true);
      await toggle(star, false);
    }
    assert.equal(await star.getAttribute('aria-pressed'),'false');
    await row.locator('[data-inspection-action="create"]').click();
    const picker = page.locator('[data-inspection-dialog] .shlz-date-field__input');
    await picker.fill('17.06.2099');
    await picker.press('Tab');
    await navigate(page.locator('[data-inspection-submit]'));
    await page.goto(queue);
    assert.equal(await star.getAttribute('aria-pressed'),'true','planning adds to mine');
    assert.equal(await row.locator('.fm2-control-plan-label time').count(),2,'both visits on one object');
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),true,`no page overflow at ${width}`);
    const shots = process.env.FMONITOR_PERSONAL_SCREENSHOTS;
    if (shots) await page.screenshot({path:`${shots}/queue-${width}.png`,fullPage:true});
    await star.press('Enter');
    const dialog = page.locator('[data-personal-dialog]');
    await dialog.waitFor({state:'visible'});
    assert.match(await dialog.innerText(),/17\.06\.2099/);
    assert.ok((await dialog.boundingBox()).width <= width);
    if (shots) await page.screenshot({path:`${shots}/confirm-${width}.png`});
    await page.locator('[data-personal-keep]').click();
    assert.ok(await star.evaluate(el => document.activeElement === el));
    await star.click();
    await page.locator('[data-personal-remove]').click();
    await row.waitFor({state:'detached'});
    assert.equal(await page.locator('[data-control-empty]').isVisible(),true);
    assert.equal(await page.locator('[data-list-summary]').textContent(),'Показано 0 из 0');
    assert.equal(await row.count(),0,'removed from mine');
    await page.goto(queue+'?ownership=all');
    assert.equal(await row.locator('.fm2-control-plan-label time').count(),1,'only colleague remains');
  }
} finally {
  await browser.close();
}
