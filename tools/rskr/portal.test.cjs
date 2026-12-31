'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const {guard} = require('./portal.cjs');
function route(path, response, body='forceAuth=') {
  return {
    request: () => ({url:()=>new URL(path,'https://rskr.repair.mos.ru').href,method:()=> 'POST',postData:()=>body}),
    abort:()=> 'blocked', continue:()=> 'allowed', fulfill:()=> 'checked',
    fetch: async options => {
      assert.equal(options.maxRedirects,0);
      return {ok:()=>true,json:async()=>response};
    },
  };
}
const check = '/Login/CheckLimitUser';
const submit = '/Login/DirectIndex';
test('лимит, отказ и неизвестный ответ не разрешают вход',async()=>{
  for(const reply of [{success:true,limitUser:true},{success:false},{success:true,limitUser:'false'},null]) {
    const auth=guard();
    assert.equal(await auth.route(route(check,reply)),'blocked');
    assert.equal(await auth.route(route(submit)),'blocked');
    assert.equal(await auth.route(route(check,{success:true})),'blocked');
  }
});
test('одна проверка и один вход без принудительного завершения сессии',async()=>{
  const auth=guard();
  assert.equal(await auth.route(route(submit)),'blocked');
  assert.equal(await auth.route(route(check,{success:true})),'checked');
  for(const body of ['','forceAuth=true','forceAuth=&forceAuth=1']) assert.equal(await auth.route(route(submit,null,body)),'blocked');
  assert.equal(await auth.route(route(submit)),'allowed');
  assert.equal(await auth.route(route(submit)),'blocked');
});
test('проверка форм не создаёт отчёты и не открывает чужие ресурсы',async()=>{
  for(const path of ['https://other.invalid/Login/CheckLimitUser','/action/ReportGenerator/SaveOnServer','/action/ReportHistory/list','/action/FileUpload/Download']) {
    assert.equal(await guard().route(route(path)),'blocked');
  }
});
