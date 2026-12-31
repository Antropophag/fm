'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const test = require('node:test');
const {ownJob,journal} = require('./jobs.cjs');
const {fields} = require('./filters.cjs');
const taskId='12345678-9000-4000-8000-0123456789ab';
const task={taskId,time:'2035-09-01T22:01:02Z'};
const row={Id:7,Name:'Example',RemoteTaskGuid:taskId,Status:4,HasFile:true,Date:'2035-09-02T01:01:02',UserLogin:'demo'};
const select=rows=>ownJob(rows,'demo','Example',task);

test('готовность только по своей задаче, форме, времени и наличию файла',()=>{
  assert.equal(select([{...row,RemoteTaskGuid:'other'},row]),7);
  for (const change of [{Status:1},{Status:2},{HasFile:false}]) assert.equal(select([{...row,...change}]),null);
  for (const change of [{Status:32},{UserLogin:'other'},{RemoteTaskGuid:'other'},{Name:'other'},{Date:'2035-09-01T20:01:02'}]) {
    assert.throws(()=>select([{...row,...change}]));
  }
  assert.throws(()=>select([row,row]));
  assert.throws(()=>select([]));
});

test('сбой после создания не вызывает повторную отправку',async t=>{
  const root=fs.mkdtempSync(path.join(os.tmpdir(),'reports-'));
  t.after(()=>fs.rmSync(root,{recursive:true}));
  let calls=0;
  const request={fetch:async()=>{calls++;throw Error()},fulfill:async()=>{}};
  const job=journal(root,'05');
  assert.equal(job.current(),null);
  await assert.rejects(job.submit(request));
  assert.throws(()=>journal(root,'05').current());
  await assert.rejects(job.submit(request));
  assert.equal(calls,1);
  await journal(root,'08').submit({...request,fetch:async()=>({ok:()=>true,json:async()=>({taskId})})});
  assert.equal(journal(root,'08').current().taskId,taskId);
});

test('подрядчик, не поставщик; проверка ИНН и формата',()=>{
  const contractor={'05':'demo','08':'example (ИНН: 0000000000, КПП:0)',tmc:'example'};
  const options={period:'Договор 2035',plan:'test',inn:'0000000000',contractor,search:contractor};
  assert.equal(fields('05',options)['Включить ПСД в смешанных договорах'],true);
  assert.equal(fields('08',options)['В разрезе этапов'],true);
  assert.deepEqual(fields('tmc',options),{'Подрядчик':'example','Формат отчета':'Microsoft Excel 2007 (xlsx)'});
  assert.throws(()=>fields('08',{...options,inn:'1111111111'}));
  assert.throws(()=>fields('99',options));
});
