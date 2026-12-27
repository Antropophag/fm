# BITRIX-ORDER-DOCUMENT-LINKS-001 — ссылки технической документации заказа

## Scope

Только read-only legacy-контракт ссылок Битрикс в native owner. Не входят #12/#30/#40/#66, integration/recovery redesign, object identity, `rapid-pilot` и shared verification/harness.

## Legacy evidence

- `../fmonitor/application/controllers/Integration.php::create_public_link_folders`: direct children, `disk.folder.getExternalLink`, folder `ID/NAME`.
- `expandFolderName`: форма диапазона `A.F-B.F`.
- `../fmonitor/application/controllers/Tables.php`: folder name сопоставляется с `fm_maintable.zavnumber`.
- `showcell.php`: ссылка отображается в строке объекта.

Legacy — только evidence; runtime dependency отсутствует.

## A1 — Delivery

Bounded adapter SHALL читать direct child folders настроенного root через `disk.folder.getchildren` и получать новые URL через `disk.folder.getExternalLink`, объединённые официальным `batch` не более чем по 50 подзапросов. Проверенная текущая ссылка SHALL переиспользоваться для неизменившегося exact `sourceFolderId` и имени; новая либо переименованная папка SHALL запросить актуальную ссылку. Delivery SHALL поддерживать не менее 25 000 direct children. Configuration, transport, API, JSON/schema, pagination и limits SHALL fail closed без partial list. URL SHALL быть HTTPS, без credentials и принадлежать exact configured Bitrix origin либо exact официальному host `bitrix24public.com`, фактически возвращаемому portal для external links. Secrets/raw upstream body MUST NOT возвращаться или сохраняться. Содержимое документов MUST NOT загружаться или проксироваться.

Оператор SHALL задавать кадровый и document webhook отдельными private `.env` ключами `FMONITOR_BITRIX_WEBHOOK_URL` и `FMONITOR_BITRIX_ORDER_DOCUMENT_WEBHOOK_URL`. Host staging SHALL объединить их в один атомарный private config с разными `baseUrl` и `documentBaseUrl`; document delivery MUST читать origin/user/token только из `documentBaseUrl` и MUST NOT fallback на кадровые credentials. Отсутствующий, malformed либо credential-identical document webhook SHALL fail closed до Bitrix request. Existing workforce temporary token cleanup MUST сохраняться.

## A2 — Mapping

Единственный ключ SHALL быть nullable string `fm_maintable.zavnumber`; `regnumber`, object id и иные identity MUST NOT быть fallback. Обычное folder name сохраняется exact. `A.F-B.F` с одинаковой дробной частью раскрывается включительно; другое дефисное имя отклоняет refresh.

## A3 — Safe refresh

Единственный public application owner SHALL приводить текущую проекцию к полному проверенному списку в одной транзакции. По паре `source_folder_id` и `order_number` пакетно добавляются новые строки, меняются только отличающиеся имена и URL, удаляются только исчезнувшие пары. При совпадении каталогов, в том числе при ином порядке строк, запись не выполняется. Exact duplicates схлопываются. Complete empty list очищает projection. Любая failure MUST оставить предыдущую projection неизменной. Runs, snapshots, replay IDs и audit framework не требуются.

## A4 — Import/read/card

Forward migration SHALL добавить nullable binary-exact `zavnumber` в managed mirror и одну links table с необходимыми unique/index constraints. Existing legacy snapshot/import SHALL переносить `zavnumber` byte-exact. Read owner SHALL выбирать distinct links exact по order number. Несколько объектов одного заказа получают одинаковые ссылки; соседние номера не смешиваются.

Секция SHALL отображаться в существующей object card после `objects.read`. Для одного номера заказа SHALL существовать не более одной effective ссылки; неоднозначность SHALL fail soft без выбора произвольной ссылки. В construction-control queue available effective ссылка SHALL отображаться отдельной круглой primary `shlz-ui/folder-file-open` action рядом с inspection action; missing/empty/unavailable status SHALL отображаться disabled action без URL. Checklist заводской номер SHALL находиться в правой колонке hero над процентом монтажа и быть прямой ссылкой на effective документацию; при отсутствии ссылки номер остаётся обычным текстом. Ссылочный номер SHALL сохранять brand-blue без подчёркивания в default state, получать подчёркивание при pointer hover и сохранять заметный keyboard focus; нессылочный номер SHALL оставаться чёрным. Отсутствие или недоступность ссылки MUST NOT ломать queue, checklist или карточку. Queue presentation в этом абзаце superseded owner decision 2026-09-25; safe exact mapping и ambiguity behavior не меняются.

## A5 — Console

Yii2 console command SHALL выполнить один delivery и вызвать public application owner. Command MUST NOT писать SQL напрямую и SHALL вернуть только безопасный `published` или safe failure result.

## A6 — Hourly schedule

Existing native Jobs scheduler SHALL ставить один sync job на каждый часовой slot `HH:30` в `Europe/Moscow`. Повтор того же slot MUST NOT создавать duplicate; после простоя SHALL ставиться только последний наступивший slot без backlog. Existing worker SHALL вызвать ту же console/application composition без прямой записи projection и без нового scheduler/worker framework.

## Verification

Focused tests покрывают parser/delivery, transactional replacement/failure preservation, schema/import, exact read, card authorization/states, console delegation и hourly scheduling. Полный suite выполняется только exact-source GitHub CI.
