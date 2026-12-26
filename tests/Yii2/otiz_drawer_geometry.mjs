import assert from 'node:assert/strict';
import {execFileSync} from 'node:child_process';
import {fileURLToPath} from 'node:url';

export async function checkDrawers(page, origin) {
  const fixture = fileURLToPath(new URL('./otiz_register_fixture.php', import.meta.url));
  await page.goto(origin + '/pilot/otiz/snapshots/402');
  const actor = await page.locator('body').getAttribute('data-authenticated-user-id');
  const register = execFileSync('php', [fixture, actor], {encoding: 'utf8'});
  const snapshot = origin + '/pilot/otiz/snapshots/402';
  const url = origin + '/pilot/otiz/objects';
  await page.route(url, route => route.fulfill({contentType: 'text/html', body: register}), {times: 1});
  for (const path of [url, snapshot]) {
    await page.goto(path);
    const trigger = page.locator(path === url ? '[data-shlz-drawer-trigger="register-drawer-7412"]' : '[data-otiz-object="7401"] [data-shlz-drawer-trigger]');
    const id = await trigger.getAttribute('data-shlz-drawer-trigger');
    const dialog = page.locator(`#${id}`);
    await dialog.evaluate(el => {
      el.querySelector('section p').textContent = 'Москва, улица Строителей, дом 15, корпус 3, подъезд 11, секция 4, ' + 'А'.repeat(55);
      el.querySelector('dd').textContent = '1 234 567 890,12 ₽';
    });
    for (const width of [1440, 1024, 768, 390, 320]) {
      await page.setViewportSize({width, height: width === 320 ? 480 : 850});
      // Let the responsive navigation finish switching modes before pressing Enter.
      await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(() => resolve()))));
      await trigger.waitFor();
      await trigger.press('Enter');
      await dialog.waitFor();
      await page.evaluate(() => document.fonts.ready);
      assert.deepEqual(await dialog.evaluate(el => {
        const body = el.querySelector('.shlz-drawer__body');
        const failures = [];
        if (!el.matches(':modal') || !el.contains(document.activeElement)) failures.push('focus');
        if (el.scrollWidth > el.clientWidth || body.scrollWidth > body.clientWidth || body.scrollHeight <= body.clientHeight && innerHeight <= 480) failures.push('scroll');
        for (const value of el.querySelectorAll('dl dd')) {
          const box = value.getBoundingClientRect();
          const label = value.previousElementSibling.getBoundingClientRect();
          const range = document.createRange();
          range.selectNodeContents(value);
          if (box.left < label.right && box.top < label.bottom || value.textContent.includes('₽') && range.getClientRects().length !== 1) failures.push(value.previousElementSibling.textContent);
        }
        return failures;
      }), [], `${id} at ${width}px`);
      if (width === 390) await dialog.locator('.shlz-drawer__close').click();
      else await page.keyboard.press('Escape');
      await dialog.waitFor({state: 'hidden'});
      assert.ok(await trigger.evaluate(el => el === document.activeElement));
    }
  }
  // Reproduce the server's open-on-error markup before the module initializes.
  const id = await page.locator('[data-otiz-object="7401"] [data-shlz-drawer-trigger]').getAttribute('data-shlz-drawer-trigger');
  await page.route(snapshot, async route => {
    const response = await route.fetch();
    const html = await response.text();
    await route.fulfill({response, body: html.replace(`<dialog id="${id}"`, `<dialog open data-otiz-open-on-error id="${id}"`)});
  }, {times: 1});
  await page.goto(snapshot);
  await page.locator('[data-otiz-open-on-error]:modal .shlz-drawer__body:focus').waitFor({timeout: 3000});
  await page.keyboard.press('Escape');
  await page.locator('[data-otiz-object="7401"] [data-shlz-drawer-trigger]:focus').waitFor({timeout: 3000});
  await page.setViewportSize({width: 1440, height: 900});
}
