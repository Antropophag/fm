# Production deployment through Make

Нужны Bash, Make, Docker Engine и Compose v2. PHP, Composer, Node и Python на
сервере не требуются. Все секреты находятся в одном regular-файле mode `0600`.

Обычная передача подготовленного environment:

```sh
git clone <corporate-git-url> fmonitor-2
cd fmonitor-2
cp /protected/handoff/.env .env
make deploy
make status
```

Deploy безопасно сужает права обычной operator-owned single-link копии `.env` до
`0600`, не меняя bytes или file identity. Значения `auto` создают private state и
backup directories для выбранного `COMPOSE_PROJECT_NAME`; `sudo`, `chmod` и
`ENV_FILE` для этого маршрута не нужны. Symlink, hardlink, foreign/nonregular env
и небезопасные существующие directories отклоняются до Docker.
Автоматическое сужение прав применяется только к `.env` в корне checkout;
внешний `ENV_FILE` сохраняет прежнее требование mode `0600` и не изменяется.

`env-init` без Docker определяет текущий Git revision и выбирает source build с
уникальным image tag. Он записывает portable `auto`, но directories не создаёт.
Оператору остаётся заполнить public hostname, owner email и требуемые внешние
credentials. Если Git недоступен, source initialization отказывает; для
air-gapped сервера используйте environment из проверенного release package.
Чистота source checkout проверяется при `make deploy`, перед сборкой image.
`check-config` остаётся read-only и требует, чтобы выбранный env уже имел mode
`0600`; автоматическое сужение прав выполняет только `deploy`.

`FMONITOR_IMAGE_MODE=build` собирает чистый checkout exact revision, `pull`
требует digest-pinned registry reference, `local` использует уже загруженный
image. Для переноса archive укажите абсолютные `FMONITOR_IMAGE_ARCHIVE` и
`FMONITOR_IMAGE_ARCHIVE_SHA256`. Ни один режим не переключается на другой молча.
`FMONITOR_APPLICATION_IMAGE_ID` может оставаться пустым только для source build
или non-archive acquisition: затем workflow проверяет и фиксирует фактический ID.
Release/archive задаёт exact application/database image IDs и обе platform.
Workflow требует одинаковую платформу images; соответствие платформе
Docker-сервера оператор проверяет до установки командой
`docker info --format '{{.OSType}}/{{.Architecture}}'` и по `release.json`:
`x86_64` соответствует `amd64`, `aarch64` — `arm64`.

Jobs выключены по умолчанию. `FMONITOR_JOBS_ENABLED=true` включает worker и
scheduler единым bundle и требует полную конфигурацию Bitrix и ERP. Это разрешает
реальные синхронизации сразу после запуска. Нужны workforce webhook
`https://host/rest/<id>/<token>/`, непустой JSON-массив department IDs и ERP
host/database/user/password.
Document webhook того же формата необязателен, но задаётся только вместе с
положительным document root ID.

Почта включается только когда все четыре поля `FMONITOR_SMTP_HOST`,
`FMONITOR_SMTP_USERNAME`, `FMONITOR_SMTP_PASSWORD` и
`FMONITOR_SMTP_FROM_ADDRESS` заполнены. Если все четыре пусты или содержат только
пробелы, scheduler не планирует новые weekly-email jobs и outbox dispatch; Bitrix
и ERP остаются включены. Уже поставленный weekly generator может сохранить новый
pending intent, но отправить его без SMTP нельзя. Частичная SMTP-конфигурация
отклоняется. После изменения этих полей выполните `make update`. Ранее поставленные
email jobs не отмечаются доставленными автоматически; включение SMTP сохраняет
штатный явный recovery.

## Что передать сисадмину

Передайте reviewed revision или release-каталог с `SHA256SUMS`, эту инструкцию,
согласованные домен/архитектуру/порт proxy и приватный `.env` отдельным защищённым
каналом. Внутренние ключи и стартовый пароль создаёт `env-init`; внешние credentials
Bitrix/ERP/SMTP выдаются владельцами этих систем.

Данные MariaDB и приложения находятся в Docker volumes; metadata и backup — по
`FMONITOR_DEPLOY_STATE_DIR` и `FMONITOR_BACKUP_ROOT`. На диске нужен запас под
образы, растущие данные/файлы, backup и временную копию для restore.

Для ротации нужен Python 3.9+ на хосте. После успешного полного update и после
проверенного nightly под блокировкой проекта отдельно сохраняются 2 последние
преддеплойные и 3 ночные копии. Ночная задача ждёт занятую блокировку до 10 минут.
Ручные, аварийные и неизвестные каталоги не удаляются. Подтверждения успеха лежат
в `FMONITOR_DEPLOY_STATE_DIR/rotation-v1`, отдельно от самих копий. Для старых
копий передайте через защищённую GitLab File variable `FM2_BACKUP_SUCCESS_FILE`
только имена каталогов из журналов **успешных** задач этого проекта, по одному
на строку. Первичная проверка читает все их данные для сверки SHA-256.

По умолчанию выполняется только dry-run. Проверьте `Would remove`, объём и остаток
в журнале каждой категории. Затем установите защищённую переменную GitLab
`FM2_BACKUP_ROTATION=apply` (не в `.env`). Первый проход каждой категории всегда
без удаления, в том числе при переходе с 3/7 на 2/3: старый просмотр не учитывается.
При `apply` следующий проход уже может удалить несколько старых копий. До перехода
оставьте место для новой копии сверх имеющихся: она создаётся до очистки.
Уберите переменную для отключения удаления. Ошибка ротации после
установки не откатывает приложение. При `Update installed; backup rotation failed`
`update` выполняет ту же публичную проверку, что и `make public-check`, под уже
взятой блокировкой. `Public HTTPS readiness OK` подтверждает доступность сайта,
но задача остаётся неуспешной из-за очистки. Повторный `make update` на той же
версии может пропустить ротацию. Вынос на другой носитель настраивается отдельно.

Для повторной проверки из корня установленного проекта укажите **имя**, не путь,
самой свежей подтверждённой копии нужной категории из журнала (`update-…` или
`nightly-…`), с тем же файлом окружения, что при установке:

```sh
bash deploy/production/manage rotation-check --env-file .env --backup "$BACKUP_NAME"
```

Команда берёт блокировку проекта, не останавливает сайт и не устанавливает версию.
Она только сверяет зарегистрированные копии и показывает план, даже при `apply`;
не импортирует историю, не создаёт подтверждения и не засчитывается как первый dry-run.
Если свежая копия ещё не зарегистрирована, проверка завершится ошибкой.

`Rotation stopped` указывает этап, категорию и имя. `receipt` — запись без каталога,
`inventory` — ошибка сверки, `current` — не подтверждена свежая копия, `apply` —
сбой при повторной сверке или удалении. Удаление не атомарно: после прерывания
могут остаться часть файлов или только запись. Не удаляйте записи и не включайте
очистку до сверки с журналами. Проверьте также внешние задания и другие проекты
с тем же хранилищем: локальная блокировка по имени Compose-проекта их не исключает.

После сверки журналов для старых отсутствующих `update` запустите вручную
`reconcile_fm2_updates` в push-пайплайне установленной защищённой `main`.
Задача доступна и после сбоя очистки. Под блокировкой она проверит SHA-256
зарегистрированных копий и перенесёт в `rotation-v1/missing` только записи
отсутствующих каталогов строго старше двух последних подтверждённых копий.
Если отсутствует одна из двух последних, есть подмена или конфликт архива,
остановитесь и расследуйте расхождение. Не подменяйте копии и подтверждения.
Содержимое резервных копий эта команда не удаляет. Она показывает план и
засчитывается как первый просмотр; проверьте `Would remove` и `Free bytes`
до следующего полного обновления с `apply`. Ночные копии не затрагиваются.

Ресурсы CPU
и RAM следует подобрать по ожидаемой нагрузке; нагрузочное подтверждение для
корпоративного сервера ещё не выполнено.

## Сеть и TLS

Единственный входящий endpoint — `127.0.0.1:FMONITOR_HTTP_PORT`; MariaDB и
PHP-FPM на host не публикуются. `FMONITOR_TRUSTED_REQUEST_HOST` содержит exact
hostname (и нестандартный port) без scheme; authority в
`FMONITOR_PUBLIC_BASE_URL=https://...` должна совпадать.

Source build требует egress к registry/base images и источникам
apt/npm/Microsoft/PHP dependency archives. Release installation этого egress для
сборки не требует. Jobs=true требует DNS/CA и egress к Bitrix HTTPS, ERP
endpoint/DB port и SMTP host/port.

HTTP runtime слушает только loopback. Внешний TLS proxy должен передавать
исходный `Host` и `X-Forwarded-Proto: https`, принимать body больше 21 MiB и не
записывать query string activation links. Например, Caddy передаёт запросы так:

```caddyfile
fmonitor.example.org {
    request_body { max_size 25MB }
    log { output discard }
    reverse_proxy 127.0.0.1:8093 {
        header_up Host {host}
        header_up X-Forwarded-Proto https
    }
}
```

Повседневные команды сохраняют volumes:

```sh
make logs  ENV_FILE=/absolute/private/runtime.env
make stop  ENV_FILE=/absolute/private/runtime.env
make start ENV_FILE=/absolute/private/runtime.env
```

Backup останавливает только writers выбранного project и вызывает публичный
`fmonitor2-runtime-recovery.php` из установленного image. Destination должен быть
новым абсолютным путём вне checkout:

```sh
make backup ENV_FILE=/absolute/private/runtime.env BACKUP=/absolute/private/backups/point-1
```

Update сначала получает и проверяет новый image, затем создаёт backup старого
source при остановленных writers и применяет только forward migrations. Ошибка
оставляет writers остановленными; автоматического destructive rollback нет.
Изменение jobs/integration configuration также применяется только через
`make update`; обычные `deploy`, `start`, `status` и `logs` отклоняют drift
установленного environment. Bootstrap password при update не создаёт и не
сбрасывает owner account.

```sh
make update ENV_FILE=/absolute/private/runtime.env
```

Перед source update получите чистый reviewed checkout нового commit, обновите
`FMONITOR_SOURCE_REVISION` и задайте новый, ещё не существующий runtime image tag.
Для `pull` задайте новый digest-pinned reference; для `local` заранее загрузите
проверенный image/archive и обновите exact identity fields. Mutable tag нельзя
перезаписывать как update.

Restore допустим только для другого, ещё не существующего `fm2-prod-*` project с
пустыми volumes. Он сохраняет cookie/identity keys исходного backup, использует
новые DB credentials target и отказывает до создания Docker resources при
повреждённом bundle.

Создайте отдельный target environment. Из backup `restore.env` без изменений
перенесите `FMONITOR_SESSION_INSTANCE`, cookie validation key и identity key;
source/image identity должна соответствовать bundle. Задайте новые project,
HTTP port, deployment state directory и runtime/root DB passwords. Source project
не останавливается и не изменяется; target containers/network/volumes должны
отсутствовать.

```sh
make restore ENV_FILE=/absolute/private/restore.env BACKUP=/absolute/private/backups/point-1
```

Air-gap package содержит application и MariaDB images, deployment files и
checksums, но не `.env`, данные или runtime logs:

```sh
make release ENV_FILE=/absolute/private/runtime.env OUTPUT=/absolute/private/releases/release-1
```

Команды сериализованы на project. Production workflow не предоставляет reset,
prune или `down --volumes`.

Пакет готовых образов привязан к платформе: `release.json` хранит точные ID
приложения и MariaDB, а также `applicationPlatform`/`databasePlatform`
(например, `linux/amd64` или `linux/arm64`). Перед передачей сисадмину
согласуйте архитектуру сервера. Пакет для другой архитектуры нужно собрать
на соответствующей платформе; исходный build также требует доступа к
базовым образам, apt/npm и Microsoft repository. Fallback PHP-пакетов
устраняет зависимость от доступности Composer repositories, но не заменяет
все источники сборки. Перенос готовых images исключает сборку на целевом сервере.
