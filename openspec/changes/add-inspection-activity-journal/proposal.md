## Why

Администратору и руководителю ФКР нужен общий журнал изменений чек-листов и фотографий ФМ2, чтобы видеть последнюю активность и историю объекта без открытия каждого чек-листа. Функциональный oracle — `../fmonitor/application/{controllers,models,views}/Activity_journal*` на legacy revision `9b570a1143b5ff74ae998c7279dc0feec5128c00`; оформление наследуется от ФМ2.

## What Changes

- Read-only список объектов, последние подходящие действия чек-листа и фото, история объекта, просмотр фото, поиск и фильтры, пагинация.
- Источник — только сохранённые факты ФМ2; уже импортированные события остаются с явным техническим происхождением. Прямого подключения к легаси и нового переноса истории нет.
- Доступ администраторам (`access.administer`) и руководителям ФКР (`management.read`), включая навигацию и защищённые фото.
- Новый read seam `MariaDbInspectionActivityJournal` и Yii-адаптер `/pilot/activity-journal`; никаких команд изменения истории.
- Не входят: планирование инспекций, изменение чек-листа, отчёты о фактических выездах, экспорт, merge и deploy. По поручению владельца поставка заканчивается draft GitHub PR и зелёным exact-source CI.

## Capabilities

### New Capabilities
- `inspection/activity-journal`: авторизованный просмотр истории чек-листов и фото ФМ2.

### Modified Capabilities
Нет.

## Impact

`app/InspectionEvidence`, Yii controller/views/assets/navigation/routes, focused PHP/HTTP/browser tests и явный CI inventory. Существующие writers, синхронизация, права редактирования и append-only история не меняются. Новые зависимости и обязательная миграция данных не планируются.
