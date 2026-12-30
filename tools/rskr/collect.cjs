'use strict';
// Один общий комплект книг на запуск. Секреты поступают только через stdin.
const fs = require('node:fs');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const {probe,forms} = require('./portal.cjs');
const {collector} = require('./jobs.cjs');
const {fields} = require('./filters.cjs');

async function run() {
  const [python,root] = process.argv.slice(2);
  const credentials = JSON.parse(fs.readFileSync(0,'utf8'));
  if (!Array.isArray(credentials) || credentials.length !== 2 || !credentials.every(x=>typeof x==='string' && x.trim())) throw Error();
  const options = JSON.parse(fs.readFileSync(path.join(root,'parameters.json'),'utf8'));
  for (const [key] of forms) fields(key,options);
  const jobs = collector(root,options,credentials[0],(file,key)=>{
    const result = spawnSync(python,['-B',path.join(__dirname,'collect.py'),'--check',root,key,file],
      {stdio:'ignore',timeout:120000});
    if (result.status !== 0) throw Error();
  });
  await probe(require('playwright').chromium,credentials,jobs.visit,jobs.submit);
}
run().catch(()=>{console.error('RSKR_COLLECT_UNAVAILABLE');process.exitCode=1;});
