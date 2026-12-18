# Формы распоряжений и договорный норматив — 16.12.2026

Поручение владельца: реализовать письмо Хритова16.12 10:21 с двумя DOCX и общим приложением XLSX. Окончательные решения: N — отдельное значение договора из АП; день начала входит; 13.08+50→01.10. Без N новый PDF и новый расчёт запрещены. Карточка и финансовые потребители используют тот же источник. Импорт N не изменяет старые документы/расчёты/выплаты. Merge/deploy/live import/письма не разрешались.

Контракт: [ASSIGNMENT-ORDER-DOCUMENT-TEMPLATES-001](../../specs/ASSIGNMENT-ORDER-DOCUMENT-TEMPLATES-001.md). OpenSpec: update-assignment-order-templates. Worktree fmonitor-2-hritov-assignment-templates, base614e42fd54ed65be905e2070c2414b5e5b376882. Root — спецификации, все тесты/fixtures и интеграция; отдельные gpt-5.6-sol/low executors — norm/templates и их исправления. Независимые sol/low reviewers — Gate3 и ADR0005. Root application-код не писал.

Источники, manifests, полные логи, snapshots и reviewer results вне Git: `~/.local/share/fmonitor-2/hritov-templates-20261216/`. Первичные файлы не публикуются. Gate3 APPROVED на source52ff228e после трёх возвратов за полнотой наблюдений форм; см. reviews/tests/ASSIGNMENT-ORDER-DOCUMENT-TEMPLATES-001.md. Дополнительные root regression witnesses после интеграции подлежат независимому delta review. ADR0005 отдельно APPROVED для регистрации ровно одного публичного record; SQL/DDL/dependency exceptions не добавлены.

Локальная проверка:47 выбранных planner focused commands.44 GREEN на первом проходе; browser fixture не имел нового обязательного AP значения, добавлен явный synthetic N; isolated browser recheck GREEN. Recovery forward update фактически PASS/exit0, но harness пометил UNKNOWN из-за временных probe files параллельного architecture test; isolated exact-source recheck GREEN. Compose smoke INTERRUPTED внешним лимитом420секунд до появления образа/сервисов; первичный результат сохранён, локальным GREEN не считается. Этот smoke остаётся обязательным в полном exact-source GitHub CI. Полный local make test/verify не запускался.

Root проверил11 страниц трёх PDF-примеров. Первое изображение выявило обрезанный правый край таблицы; исправлены ширины, перенос заголовка5 и ненумерованный хвост6.2.3. Повторный visual PASS: все13колонок видимы, initial/change по3страницы,20монтажников по5страниц, повторные заголовки и подписи после строк. Evidence: previews-fixed и visual-review.json. Architecture8rules и HTTP qualification PASS; baseline добавляет только independently reviewed seam.

Оставшаяся поставка: независимый current-source test-delta/final review, draft PR и полный exact-source CI. Эти pending gates не считаются APPROVED/GREEN. Точное состояние читать harness.py state; будущие итоги — в prepared package/review records и remote PR/CI, не выводить их из этого pre-review текста.

Ввод данных описан в [contract-norm-import](contract-norm-import.md). Это нормализованный JSON adapter для AP, а не угадывание колонок ещё не поступившего живого Excel. Реальные нормативы не загружены и стенды не изменены.

## Интеграция после PR315 — 18.12.2026

Owner поручил последовательную интеграцию315→321 и затем подтвердил: убрать вычисление норматива из договорных/плановых дат и использовать отдельное нормативное значение. Ветка уже реализует этот источник; интеграция сохраняет его без fallback по датам. Конфликты resolved: paired PTO+declaration permission из main вместе с explicit ContractNormFixture; offline cache asset и новый shell hash; сохранена история целей.

Production read-only проверка: объект2736 показывает50дней как разность04.06.2026–23.07.2026 включительно; в legacy snapshot нет отдельного N, событийcontract_norm_recorded пока0. Числа из дат автоматически не переносятся в нормативы. Рабочие нормативы заполняются через публичный owner из AP или ручной формы, старые PDF/snapshots/выплаты не пересчитываются.

Focused GREEN после интеграции: contract_norm owner/replay/authority; общие потребители карточки/ОТиЗ и immutable history; public template flow missing norm/accepted predecessor; native PDF/HTML forms в Linux; paired documentary rights flow; приглашённый/pending_password инженер и opening authorization; production HTTP cutover. Project gate-серия и ожидание длительного CI отменены владельцем в текущей сессии, новый CI асинхронно. Production-поставка идёт после восстановления backup и успешной поставки315.
