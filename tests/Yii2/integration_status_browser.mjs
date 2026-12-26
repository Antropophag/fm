import {createRequire} from 'node:module';
import assert from 'node:assert/strict';
const require = createRequire(import.meta.url);
let raw = '';
for await (const part of process.stdin) raw += part;
const input = JSON.parse(raw), {chromium} = require(input.playwright);
const browser = await chromium.launch({headless:true});
const base = input.url + '/pilot/admin/integrations';
const params = {documentsPage:'1', workforcePage:'2', equipmentPage:'3', jobsPage:'4'};
try {
  for (const width of [1440,768,390]) {
    const context = await browser.newContext({viewport:{width,height:900}});
    await context.addCookies(Object.entries(input.adminCookies).map(([name,value])=>({name,value,url:input.url+'/pilot'})));
    const page = await context.newPage();
    page.setDefaultTimeout(5000);
    await page.goto(base);
    await page.evaluate(()=>document.fonts.ready);
    assert.equal(await page.getByRole('tab').count(),7);
    assert.equal(await page.locator('.fm2-monitor-line .shlz-status').count(),6);
    if (width === 390) {
      const refresh = await page.getByRole('link',{name:'Обновить',exact:true}).boundingBox();
      const panel = await page.locator('.fm2-monitor').boundingBox();
      assert.ok(Math.abs(refresh.x - panel.x) < 1 && Math.abs(refresh.width - panel.width) < 1 && refresh.height >= 44, 'mobile refresh aligned with service panel');
    }
    assert.equal(await page.locator('.fm2-monitor-line .shlz-status--pink').count(),2);
    assert.equal(await page.locator('.fm2-processes .shlz-status').count(),2);
    const capture = async name => {
      if (input.artifacts) await page.screenshot({path:`${input.artifacts}/${name}-${width}.png`,fullPage:true});
    };
    await capture('integrations');
    await page.locator('#tab-osticket').click();
    assert.match(await page.locator('#panel-osticket').innerText(),/Нужен импорт CSV/);
    await page.locator('#tab-documents').click();
    for (const source of ['addresses','mail']) {
      await page.locator('#tab-'+source).click();
      const panel = page.locator('#panel-'+source);
      await panel.locator('tbody a').first().click();
      await panel.locator('.fm2-run .shlz-status').waitFor();
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'detail overflow '+source);
      await page.goto(base);
    }
    const docs = page.locator('#panel-documents');
    await docs.getByRole('combobox', {name:/На странице/}).click();
    await docs.getByRole('option', {name:'50', exact:true}).click();
    await docs.getByText('Применить').click();
    assert.equal(await docs.locator('tbody tr').count(),27);
    await docs.locator('tbody a').nth(1).click();
    await docs.getByText('Обработчик не ответил вовремя.', {exact:false}).waitFor();
    await docs.getByText('К истории запусков').click();
    assert.equal(await docs.locator('input[name=pageSize]').inputValue(),'50');
    await page.locator('#tab-documents').focus();
    await page.keyboard.press('ArrowRight');
    await page.keyboard.press('Enter');
    await page.locator('#panel-workforce').waitFor();
    for (const source of ['documents','workforce','equipment','jobs']) {
      await page.goto(base+'?'+new URLSearchParams(params));
      await page.locator('#tab-'+source).click();
      const panel = page.locator('#panel-'+source);
      await panel.waitFor();
      assert.equal(await page.getByRole('tabpanel').count(),1);
      assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'page overflow '+width+' '+source);
      assert.ok(await panel.locator('.shlz-table-wrap').evaluateAll(nodes=>nodes.every(e=>e.scrollHeight<=e.clientHeight+1)), 'no vertical table scroll');
      const pager = panel.locator('nav a[rel]').first();
      assert.equal(await panel.locator('nav a[aria-current=page]').count(),1);
      assert.equal(await panel.locator('nav a:not([rel])').count(),2);
      await pager.focus();
      assert.ok(await pager.evaluate(e=>document.activeElement===e));
      const target = new URL(await pager.getAttribute('href'),base).searchParams;
      assert.equal(target.get('tab'),source);
      for (const [key,value] of Object.entries(params)) {
        assert.equal(target.get(key),key===source+'Page'?(source==='documents'?'2':'1'):value);
      }
      if (source==='jobs') continue;
      if (source==='documents') await panel.locator('nav a:not([rel])').last().click();
      if (source==='equipment') await capture('equipment');
      const runs = panel.locator('tbody a[href*="run="]');
      await (source==='equipment'?runs.last():runs.first()).click();
      await panel.getByRole('heading',{name:'Детали запуска'}).waitFor();
      assert.equal(await panel.locator('.fm2-run .shlz-status').count(),1);
      if (source==='equipment') {
        await capture('run');
        if (width === 390) assert.ok(await panel.locator('.shlz-table-wrap').evaluate(e=>e.scrollWidth<=e.clientWidth+1), 'read run reasons without horizontal scroll');
        assert.equal(await panel.locator('tbody tr').count(),25);
        await panel.getByLabel('Следующая страница').click();
        assert.equal(await panel.locator('tbody tr').count(),2);
      }
      await panel.getByText('К истории запусков').click();
      await panel.getByRole('heading',{name:'История запусков'}).waitFor();
      if (source==='documents') assert.equal(new URL(page.url()).searchParams.get('documentsPage'),'2');
      assert.equal(await page.locator('script:not([src])').count(),0);
    }
    await context.close();
  }
  console.log('PASS integration status, tabs, histories and run pagination');
} finally { await browser.close(); }
