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
  for (const width of [320,390,768,1280]) {
    await page.setViewportSize({width,height:850});
    const response = await page.goto(queue+'?ownership=all');
    assert.equal(response.status(),200,`all objects at ${width}`);
    assert.equal(await star.getAttribute('aria-pressed'),'false');
    await navigate(star);
    assert.equal(await star.getAttribute('aria-pressed'),'true');
    await navigate(star);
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
    await navigate(page.locator('[data-personal-remove]'));
    assert.equal(await row.count(),0,'removed from mine');
    await page.goto(queue+'?ownership=all');
    assert.equal(await row.locator('.fm2-control-plan-label time').count(),1,'only colleague remains');
  }
} finally {
  await browser.close();
}
