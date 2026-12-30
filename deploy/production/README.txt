FMonitor: установка нового корпоративного окружения

Требуются Docker Engine с Linux containers, Compose v2, Make и bash. PHP, Node.js
и Composer на host не нужны. Git нужен только для source build. Release содержит
images.tar, release.json, SHA256SUMS, Makefile и deploy/production.

До установки release выполните
`docker info --format '{{.OSType}}/{{.Architecture}}'` и сравните результат с
applicationPlatform/databasePlatform из release.json (`x86_64` соответствует
`amd64`, `aarch64` — `arm64`). Workflow проверяет одинаковую
платформу application и MariaDB images и exact IDs; соответствие серверу
оператор подтверждает до запуска.

Если сисадмин получил подготовленный `.env` вместе с source checkout, маршрут
состоит из трёх действий: clone corporate repository, copy файла в корень как
`.env`, затем `make deploy`. Обычная копия mode0644 будет безопасно сужена до0600
без изменения bytes; `auto` создаст project-scoped private state/backups под
`$HOME`. Ручные `sudo`, `chmod` и `ENV_FILE` не нужны. Небезопасный env или
существующий path отклоняется до Docker.
Автоматическая правка mode относится только к root `.env`; явно выбранный внешний
`ENV_FILE` должен заранее быть private mode0600 и workflow его не изменяет.

1. Если подготовленного `.env` нет, выполните `make env-init`. В release команда
   проверит SHA256SUMS и заполнит
   local/archive identities без Git. В source checkout она запишет текущий HEAD,
   build mode и новый уникальный tag; чистоту checkout команда проверит при
   `make deploy`. Новый `.env` имеет mode0600; повтор его не изменяет.
2. Заполните `FMONITOR_INITIAL_OWNER_EMAIL` адресом @shlz.ru. Начальный пароль
   уже создан в `FMONITOR_BOOTSTRAP_SUPERADMIN_PASSWORD`; он нужен для первого
   входа. Задайте exact hostname без scheme в
   FMONITOR_TRUSTED_REQUEST_HOST и HTTPS URL с той же authority в
   FMONITOR_PUBLIC_BASE_URL. FMONITOR_TRUSTED_REQUEST_SCHEME=https оставьте.
3. Настройте DNS/certificate и HTTPS reverse proxy на
   127.0.0.1:FMONITOR_HTTP_PORT (default8093). Передавайте исходный Host и
   X-Forwarded-Proto:https, разрешите request body не менее25MiB и не пишите
   query string activation links. MariaDB и PHP-FPM на host не публикуются.
4. Выполните `make deploy`, затем `make status`. Войдите по public URL. Создаётся
   новая БД; старые базы не импортируются.

Сеть: source build требует egress к registry/base images и источникам
apt/npm/Microsoft/PHP dependency archives. Release не требует этих источников
сборки. Jobs=true требует DNS/CA и egress к настроенным Bitrix HTTPS, ERP
endpoint/DB port и SMTP host/port.

Jobs выключены по умолчанию. Для общего worker/scheduler заполните:
- FMONITOR_BITRIX_WEBHOOK_URL: https://host/rest/<id>/<token>/
- FMONITOR_BITRIX_DEPARTMENT_IDS_JSON: непустой JSON-массив положительных ID
- необязательный document webhook того же формата только вместе с положительным
  FMONITOR_BITRIX_ORDER_DOCUMENT_ROOT_ID
- ERP host/database/user/password и HMAC key
- SMTP host/port/encryption/user/password/from address/from name
Задайте FMONITOR_JOBS_ENABLED=true и выполните `make update`. Это разрешает
реальные синхронизации и отправку почты; runtime secret files создаются
автоматически.

Отдельная отправка почты (необязательно)
---------------------------------------
Остановка заданий перед обновлением и резервным копированием

Первый переход — две отдельные поставки. Сначала поставьте поддержку JobDrain
в worker и scheduler со старым manage в согласованное окно без активных обменов.
Эта поставка ещё не защищена. Убедитесь, что все активные jobs-контейнеры
обновлены и содержат app/Jobs/JobDrain.php. Только затем поставьте manage
с обязательным ожиданием. Не объединяйте эти поставки для старой установки:
если работающий образ не поддерживает протокол, остановка будет отклонена.
Для новой установки промежуточный релиз не нужен.

Перед остановкой manage запрашивает паузу в каждом работающем jobs-контейнере
(один потребитель на контейнер, частный /dev/shm). Текущие попытки и подготовка
ОТиЗ продолжаются. После подтверждения паузы новые задания не берутся. Пока идёт
ожидание, HTTP не останавливается. Одноразовые контейнеры, ошибка проверки
или отсутствие подтверждения за 300 секунд отменяют операцию до остановки.
Дождитесь завершения обмена и повторите команду. При отмене снимается запрос;
после потери управляющего процесса пауза истекает через 360 секунд от последнего
опроса. Не запускайте параллельно ручные команды вне блокировки manage.

Без FMONITOR_JOBS_MODE или при single используется один jobs-worker. Для
разделения сначала поставьте версию с поддержкой обеих ролей. В согласованное
окно при FMONITOR_JOBS_ENABLED=true и настроенном SMTP задайте в приватном
.env FMONITOR_JOBS_MODE=split и выполните `make update`, затем `make status`.
Это изменение конфигурации с остановкой потребителей и резервным копированием.
Не задавайте FMONITOR_JOBS_WORKER_ROLE вручную и не запускайте профили напрямую.

В split должны быть здоровы jobs-scheduler, jobs-worker (non-mail, в том числе
подготовка отчётов) и jobs-mail (только outbox.dispatch). Оба обработчика
используют общую очередь. Перед восстановлением остановите исходную установку
через `make stop`, проверьте отсутствие работающих потребителей. Восстанавливайте
только в пустой проект с нужным режимом; не оставляйте два отправителя на разных
копиях очереди. Не переигрывайте автоматически письмо с неизвестным результатом SMTP.

Для возврата на один обработчик задайте single и снова выполните `make update`
и `make status`. Проверьте, что jobs-mail не работает, jobs-worker и планировщик
здоровы. Только после этого можно возвращать версию без поддержки ролей.
На web-03 после успешной поставки актуальной защищённой main используйте
ручные задания GitLab enable_fm2_mail_worker и disable_fm2_mail_worker.
Они проверяют версию, меняют только режим и запускают штатное обновление
с резервной копией. Возврат не требует исправности почтового процесса.
`make rollback` переключает версию, не заменяет изменение режима. Не очищайте
очередь, историю и аренды при переключении.

Отдельный режим версий истории стройконтроля не включается при поставке.
Для согласованного перехода с действующего индекса, временного SQL-доступа,
восстановления и отката см. deploy/production/INSPECTION-HISTORY.md.
Не меняйте FMONITOR_INSPECTION_WRITE_MODE без подготовки профилей и копии.

Индекс отображения допуска ОТиЗ по умолчанию выключен. Только для установки с
уже разрешёнными jobs задайте в приватном `.env` FMONITOR_OTIZ_DISPLAY_ENABLED=true
и FMONITOR_OTIZ_DISPLAY_KEY — отдельный случайный секрет установки (32 байта,
64 hex-символа), затем `make update`. Для отключения верните false и очистите ключ.
При restore задайте новый ключ в целевом `.env` или отключите индекс.

В GitLab на web-03 вместо ручной правки можно запустить `enable_fm2_otiz_display`
после успешной поставки актуального защищённого main. Только для оператора с
правами на production и в окно обслуживания: изменение конфигурации запускает
штатное обновление с резервным копированием и паузой в работе. Задание создаёт
ключ на хосте, сохраняет предыдущий `.env` в приватном каталоге состояния
(`before-otiz-display.*`), не включает выключенные jobs и не меняет уже заданный
ключ. Перед запуском ограничьте доступ к Runner и ручному заданию доверенными
операторами. После обновления проверьте журнал scheduler, а не только HTTP.

Scheduler запускает `php bin/yii otiz-display/prepare` отдельным процессом при
старте и через час после завершения каждой попытки. Полный проход по 25 тыс.
объектов занимал около 63 с; тайм-аут 10 минут. Scheduler и PHP-FPM используют
один ключ и один локальный каталог /home/fmonitor/.local/state/otiz-display
на томе state (создаётся scheduler с 0700, UID 10001, нужны posix, flock и rename).
В журнале scheduler: OTIZ_DISPLAY_PREPARE_OK, _FAILED (в том числе занята
блокировка) или _TIMEOUT. При сбое старый индекс не подменяется частичным;
GET не запускает сборку, непроверенные записи читаются обычным путём. После
принудительной остановки временный otiz-display-v2.idx.building уберёт следующий
запуск под исключительной блокировкой. Ручная очистка не нужна.

Как проверить работу индекса без чтения пользовательских данных:
- jobs-scheduler: OTIZ_DISPLAY_PREPARE_OK processed=246 published=229 duration_ms=580
  (пример). processed — проверено уникальных объектов, published — записано
  проверяемых результатов, duration_ms — время сборки и публикации без запуска
  процесса. Меньшее число записей допустимо, например при исторических назначениях.
  Без числового отчёта сохраняется прежний статус OK. После двух неудач подряд
  OTIZ_DISPLAY_PREPARE_STALE появляется один раз до успеха или перезапуска.
  Проверьте FAILED/TIMEOUT и время последнего OK. Если scheduler остановлен,
  предупреждения не будет: отдельно контролируйте его heartbeat и отсутствие OK.
- php: одна строка OTIZ_DISPLAY_READ на успешный непустой вызов displayAdmissions
  при настроенной проекции. requested = external + skipped + hits + misses:
  внешние решения и объекты, отсеянные до проверки истории, не считаются промахами.
  misses = missing (нет доступной записи) + unverified (не получен надёжный
  отпечаток) + changed (отпечаток отличается). index_readable=0 означает, что
  файл не удалось прочитать или проверить; это не равнозначно пустому файлу.
  Для доли попаданий разделите сумму hits на сумму hits + misses, если она ненулевая.
  verify_ms — проверка живых оснований и отпечатков; recompute_ms — загрузка
  истории и полный пересчёт промахов. total_ms включает также чтение файла,
  открытие снимка и проверку внешних решений. Это не время HTTP или браузера.

Команды:
  make status                 readiness и enabled jobs health
  make logs                   журналы выбранного project
  make stop / make start      lifecycle без удаления volumes
  make backup                 private согласованная копия DB и state
  make nightly-backup         согласованная копия с проверкой и допуском на 24 ч
  make update                 backup, forward migrations, проверка кандидата
  make resume-update          сверка и возобновление прерванного перехода
  make restore BACKUP=/abs/... restore только в новый пустой project

Гибридная топология подключается отдельно, не при штатном обновлении.
Перед включением прочитайте deploy/production/HYBRID.md. Нужны отдельное
расписание GitLab, проверенная копия и подтверждение совместимости ревизий.

Для другого config path добавляйте ENV_FILE=/absolute/private/runtime.env.
`.env` и backup содержат секреты: не помещайте их в Git, release или общие логи.

Update:
- source build: получите чистый reviewed checkout нового commit и выполните
  `make update`; exact Git HEAD и новый уникальный runtime image tag выбираются
  автоматически, исходный `.env` не переписывается;
- pull: задайте новый digest-pinned image reference;
- local/archive: загрузите проверенный candidate и обновите exact image
  ID/platform/archive fields.
После изменения jobs/integration config также используйте `make update`.
Изменение bootstrap password не сбрасывает пароль существующего owner.

При включённых jobs deploy/update до запуска worker и scheduler выполняет
ограниченную проверку ERP и первую синхронизацию кадрового Bitrix. Синхронизация
документов Bitrix выполняется только при настроенной паре webhook/root. Результаты
выводятся как `INTEGRATION_CHECK ... OK|FAILED|SKIPPED`; любая обязательная
ошибка завершает команду ненулевым кодом. Проверка не запускает SMTP, scheduler,
outbox или legacy import. Пустой каталог объектов не отменяет read-only проверку
соединения с ERP.

Restore:
1. Создайте отдельный target `.env` из backup `restore.env`.
2. Сохраните exact FMONITOR_SESSION_INSTANCE, FMONITOR_YII_COOKIE_VALIDATION_KEY,
   FMONITOR_YII_IDENTITY_KEY и bundle source/image identity.
3. Задайте новый fm2-prod-* project, свободный HTTP port, новый deployment state
   directory и новые runtime/root DB passwords. Если target публикуется через
   другой hostname/URL, trusted host и public URL должны точно соответствовать
   запланированному reverse proxy; при прежней внешней authority менять их только
   из-за нового локального port не требуется.
4. Выполните `make restore BACKUP=/absolute/private/backup`.
Target containers/network/volumes должны отсутствовать. Source project остаётся
запущенным и не изменяется; in-place restore не поддерживается.

Source build сначала использует Composer, затем закреплённые архивы с SHA256.
Если недоступны также base images/apt/npm/Microsoft/archive endpoints, соберите
release на подходящей платформе и перенесите готовые images.

Передача: release с SHA256SUMS, согласованные архитектура/домен/порт proxy; `.env`
отдельно по защищённому каналу. Данные лежат в Docker volumes; metadata/backup —
в FMONITOR_DEPLOY_STATE_DIR/FMONITOR_BACKUP_ROOT. Нужен свободный диск под images,
данные, предыдущую и новую копии и временную копию restore. Расписание и вынос
на отдельный носитель настраивает сисадмин.

В режиме FM2_BACKUP_ROTATION=apply после первого предварительного просмотра
для каждого типа последняя проверенная ночная и преддеплойная копии остаются
в исходном виде. В backups/compressed/ дополнительно сохраняются до двух прошлых
ночных и одной прошлой преддеплойной копии в ZIP64. До удаления исходника архив
читается полностью и проверяется по SHA-256. Нужен запас под временный архив
(размер исходника + 2% + 2 ГиБ). Сжатие не шифрует секреты. При сбое проверки
оригинал не удаляется. Без apply файлы не удаляются. Ручные и незарегистрированные
копии не затрагиваются. Для восстановления архива создайте отдельный приватный
каталог (0700) и выполните под владельцем архива:
  python3 deploy/production/rotate.py --unpack /absolute/path/<имя>.zip /absolute/private fm2-prod-fm
Последний аргумент — исходный Compose project. После проверки в /absolute/private/<имя>
будет обычная копия. Далее используйте штатную процедуру restore для исходной версии.
Для публичной проверки допускаются три попытки при ошибке DNS или таймауте;
ответы HTTP и ошибки сертификата не повторяются этим механизмом.
Если более старая копия отсутствует, при применении ротации её запись переносится
в rotation-v1/missing с предупреждением. Потеря актуальной копии останавливает
ротацию. Перед миграциями проверяются манифест и контрольные суммы новой копии;
если проверка не прошла, обновление останавливается, запись остаётся выключенной.
