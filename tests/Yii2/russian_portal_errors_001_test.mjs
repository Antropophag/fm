// RUSSIAN-PORTAL-COPY-001: browser errors and saved transport messages stay out of public copy.
import vm from 'node:vm';
import fs from 'node:fs';
import assert from 'node:assert/strict';
const context = { structuredClone };
vm.runInNewContext(fs.readFileSync(new URL('../../app/YiiRuntime/Assets/field-offline-store.js', import.meta.url), 'utf8'), context);
const message = context.FMonitorFieldStore.publicMessage;
for (const value of ['Failed to fetch', 'QuotaExceededError', 'Actor fence is required', 'Фото: The source image could not be decoded']) {
  assert.equal(message(value), 'Не удалось выполнить действие. Повторите попытку.');
}
for (const value of ['Данные сохранены на устройстве', 'Выберите один PDF-файл.', 'Учётная запись изменилась; операция остановлена']) {
  assert.equal(message(value), value);
}
assert.equal(message(''), '');
assert.equal(message(undefined), '');
assert.equal(message('Unknown error', 'Повторите загрузку фотографии.'), 'Повторите загрузку фотографии.');
console.log('PASS: Russian public errors, native English failures, saved messages and empty states');
