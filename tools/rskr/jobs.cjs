'use strict';
const fs = require('node:fs');
const path = require('node:path');
const {tap} = require('./portal.cjs');
const {configure, fields} = require('./filters.cjs');

const guid = /^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}$/i;
const origin = 'https://rskr.repair.mos.ru';
function requireValid(value) {
  if (!value) throw Error('RSKR_JOB_INVALID');
}
function journal(root,key) {
  requireValid(['05','08','tmc'].includes(key));
  const file = path.join(root,key+'.job');
  return {
    current() {
      if (!fs.existsSync(file)) return null;
      const st = fs.lstatSync(file);
      requireValid(st.isFile() && st.nlink === 1 && st.uid === process.getuid() && !(st.mode & 0o077) && st.size < 4096);
      const entry = JSON.parse(fs.readFileSync(file,'utf8'));
      requireValid(guid.test(entry.taskId) && Number.isFinite(Date.parse(entry.time)));
      return entry;
    },
    async submit(route) {
      // Резервируем попытку до POST: при потере ответа следующий процесс не повторит задание.
      const time = new Date().toISOString();
      fs.writeFileSync(file,JSON.stringify({time}),{flag:'wx',mode:0o600,flush:true});
      const response = await route.fetch({maxRedirects:0, timeout:60000});
      requireValid(response.ok());
      const {taskId} = await response.json();
      requireValid(guid.test(taskId));
      fs.writeFileSync(file+'.new',JSON.stringify({time,taskId}),{flag:'wx',mode:0o600,flush:true});
      fs.renameSync(file+'.new',file);
      await route.fulfill({response});
    },
  };
}

function ownJob(rows, login, title, task) {
  requireValid(guid.test(task.taskId) && Array.isArray(rows) && rows.every(r=>r.UserLogin === login));
  const matches = rows.filter(r=>String(r.RemoteTaskGuid).toLowerCase() === task.taskId.toLowerCase());
  requireValid(matches.length === 1);
  const row = matches[0];
  const stamp = /(?:Z|[+-]\d\d:\d\d)$/.test(row.Date) ? row.Date : row.Date+'+03:00';
  requireValid(row.Name === title && Math.abs(Date.parse(stamp)-Date.parse(task.time)) <= 60000);
  requireValid([1,2,4].includes(row.Status));
  if (row.Status !== 4 || row.HasFile !== true) return null;
  requireValid(/^[1-9][0-9]{0,18}$/.test(String(row.Id)) && (typeof row.Id === 'string' || Number.isSafeInteger(row.Id)));
  return row.Id;
}

async function history(page, login, title, task) {
  let response, body;
  const pattern = origin+'/action/ReportHistory/list*';
  const filter = async route => {
    const request = route.request();
    const query = new URLSearchParams(request.postData()).get('complexFilter') || '';
    if (request.method() !== 'POST' || !query.includes('UserLogin') || !query.includes(login)) return route.abort();
    try {
      const result = await route.fetch({maxRedirects:0});
      requireValid(result.ok());
      const {data} = await result.json();
      const id = ownJob(data,login,title,task);
      body = request.postData();
      await route.fulfill({response:result});
      response = id;
    } catch { response = false; await route.abort().catch(()=>{}); }
  };
  await page.route(pattern,filter);
  try {
    await page.waitForFunction(()=>window.Ext?.ComponentQuery?.query('grid').some(g=>g.title==='Журнал отчетов' && g.ownerCt && g.columns?.some(c=>c.dataIndex==='UserLogin')));
    const column = await page.evaluate(()=>{
      const grid=Ext.ComponentQuery.query('grid').find(g=>g.title==='Журнал отчетов');
      grid.ownerCt.setActiveTab(grid);
      return grid.columns.find(c=>c.dataIndex==='UserLogin').id;
    });
    const input=page.locator('#'+column+' input:visible');
    await input.fill(login);
    await input.press('Enter');
    const limit = Date.now()+30000;
    while (response === undefined && Date.now()<limit) await page.waitForTimeout(500);
    requireValid(response !== undefined && response !== false && body);
    // Повторяем только фильтрованный запрос чтения, не общий журнал и не создание отчёта.
    for (let attempt=0; response === null && attempt<30; attempt++) {
      await page.waitForTimeout(60000);
      const result = await page.context().request.post(origin+'/action/ReportHistory/list', {
        data:body, headers:{'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8','X-Requested-With':'XMLHttpRequest'},
        maxRedirects:0, timeout:30000,
      });
      try {
        requireValid(result.ok());
        response = ownJob((await result.json()).data,login,title,task);
      } finally { await result.dispose(); }
    }
    requireValid(response && response !== false);
    return response;
  } finally { await page.unroute(pattern,filter); }
}

async function workbook(page, id) {
  const url = new URL('/action/ReportHistory/DownloadFile',origin);
  url.searchParams.set('historyId',String(id));
  const result = await page.context().request.get(url.href,{maxRedirects:0,timeout:120000});
  try {
    const headers = result.headers();
    requireValid(result.status() === 200 && /\.xlsx(?:"|;|$)/i.test(headers['content-disposition'] || ''));
    requireValid(!/pdf|html/i.test(headers['content-type'] || ''));
    const bytes = await result.body();
    requireValid(bytes.length <= 128*1024*1024 && bytes.subarray(0,4).equals(Buffer.from('504b0304','hex')));
    return bytes;
  } finally { await result.dispose(); }
}

function collector(root, options, login, validate) {
  let pending;
  async function submit(route) {
    if (!pending) return route.abort();
    const job = pending;
    pending = null;
    try { await job.submit(route); } catch { await route.abort(); }
  }
  async function visit(page, form) {
    const [key,,title] = form;
    const job = journal(root,key);
    const file = path.join(root,key+'.xlsx');
    const config = fields(key,options);
    if (fs.existsSync(file)) {
      requireValid(job.current());
      return validate(file,key,config);
    }
    let task = job.current();
    if (!task) {
      await configure(page,key,options);
      pending = job;
      const ack = page.waitForResponse(r=>new URL(r.url()).pathname === '/action/ReportGenerator/SaveOnServer',{timeout:65000});
      await Promise.all([ack, tap(page,'Сформировать отчет')]);
      requireValid(!pending);
      task = job.current();
      // Диалог подготовки может блокировать фильтры. Возвращаемся в панель, не создавая вторую задачу.
      await require('./portal.cjs').panel(page);
    }
    requireValid(task);
    const id = await history(page,login,title,task);
    const bytes = await workbook(page,id);
    fs.writeFileSync(file+'.new',bytes,{flag:'wx',mode:0o600,flush:true});
    await validate(file+'.new',key,config);
    fs.renameSync(file+'.new',file);
  }
  return {submit,visit};
}
module.exports = {journal, ownJob, history, workbook, collector};
