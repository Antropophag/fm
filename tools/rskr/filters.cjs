'use strict';

// Имена и ИНН задаются оператором. В разных отчётах портал использует разные справочники.
function fields(key, options) {
  const {period, plan, contractor, search, inn} = options;
  if (!/^Договор 20\d\d$/u.test(period) || !/^\d{10}$/.test(inn) || !contractor['08'].includes(`ИНН: ${inn},`)) throw Error();
  const result = {'Подрядчик':contractor[key], 'Формат отчета':'Microsoft Excel 2007 (xlsx)'};
  if (key === '05') {
    result['Включить ПСД в смешанных договорах'] = true;
    result['Период договора'] = period;
  } else if (key === '08') {
    result['В разрезе этапов'] = true;
    result['Периоды Договоров'] = period;
    result['Краткосрочный план'] = plan;
  } else if (key !== 'tmc') throw Error();
  for (const value of [...Object.values(result),search[key]]) {
    if (value !== true && (typeof value !== 'string' || !value.trim() || /выбраны все/i.test(value))) throw Error();
  }
  return result;
}

async function getField(page, label) {
  const found = await page.evaluate(name => Ext.ComponentQuery.query('field')
    .filter(f => f.isVisible(true) && f.fieldLabel === name)
    .map(f => ({id:f.id, value:f.getRawValue()})), label);
  if (found.length !== 1) throw Error();
  return found[0];
}

async function select(page, field, label, value, search) {
  await field.locator('.x-form-trigger').first().click();
  const dialog = page.locator('.x-window:visible');
  await dialog.waitFor();
  await dialog.locator('tr.x-grid-row:visible, tr.x-grid-data-row:visible').first().waitFor();
  if (search) {
    const input = dialog.locator('input:visible').first();
    await input.fill(search);
    await input.press('Enter');
  }
  const item = dialog.getByText(value,{exact:true}).filter({visible:true});
  await item.first().waitFor();
  if (await item.count() !== 1) throw Error();
  if (label === 'Краткосрочный план') await item.click();
  else await item.locator('xpath=ancestor::tr[1]').locator('td').first().click();
  await dialog.getByText('Выбрать',{exact:true}).filter({visible:true}).click();
  await dialog.waitFor({state:'hidden'});
}

async function configure(page, key, options) {
  const expected = fields(key, options);
  for (const [label,value] of Object.entries(expected)) {
    const field = await getField(page,label);
    if (field.value === value) continue;
    if (field.value || label === 'Формат отчета') throw Error();
    const control = page.locator('#'+field.id);
    if (value === true) await control.locator('.x-form-checkbox').click();
    else await select(page,control,label,value,label === 'Подрядчик' ? options.search[key] : null);
  }
  for (const [label,value] of Object.entries(expected)) {
    if ((await getField(page,label)).value !== value) throw Error();
  }
  // Не принимать унаследованные ограничения по поставщику, адресам или видам работ.
  const extra = await page.evaluate(names => Ext.ComponentQuery.query('field').some(f =>
    f.isVisible(true) && f.fieldLabel && !names.includes(f.fieldLabel) && !!f.getRawValue()),Object.keys(expected));
  if (extra) throw Error();
}
module.exports = {fields, configure};
