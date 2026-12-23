# OTIZ-SETTLEMENT-V2-001 — Расчёты, обязательства и выплаты ОТиЗ

Этот файл и delta specs change `redesign-otiz-settlements-v2` являются самодостаточным нормативным контрактом. Числовые ожидания M01–M24 задаются literal integer cents и не вычисляются тестируемым кодом.

Порядок источников: этот контракт и handoff v2; issue #257 для composition mismatch; PRODUCT/CONTEXT и pilot contracts; канонические normative inputs. HTML v3 определяет компоновку и действия, но не суммы, состояние, CSS, localStorage или demo debt.

Особые fail-closed условия: UNKNOWN norm/identity/admission остаётся UNKNOWN; draft финансово нейтрален; acceptance создаёт claim один раз; payment закрывает сохранённое обязательство и не списывает work/fund повторно; #257 запрещает acceptance/current-payment-export/payment всего объекта и требует replacement после resolution; historical read остаётся доступен.

## Public commands and state

Единственный public application owner предоставляет команды create/refresh/delete draft, save/remove deduction, save former-employee decision, accept, cancel, create replacement draft, accept replacement, mark paid и reverse payment. Каждая команда повторно проверяет `otiz.manage`, membership, operation UUID/payload fingerprint и expected revision; одинаковый replay возвращает сохранённый результат, другой payload с тем же UUID возвращает `OPERATION_CONFLICT`. Ошибка не оставляет частичных facts.

`draft` финансово нейтрален. `accepted` создаёт immutable entitlement claims и recipient obligations. Устойчивое entitlement identity определяется самим исходным правом и не меняется от выбранной отчётной даты или новой версии того же накопительного source snapshot; acceptance под блокировкой повторно сверяет сохранённый draft с активным baseline и разрешает только доказанный прирост. `cancelled` сохраняет снимок и причину; accepted с payment/dependencies не отменяется простым маршрутом. Создание, просмотр, изменение, удаление или отказ от replacement draft не меняют исходный расчёт и его claims. Только явное acceptance полноценного replacement draft в одной транзакции отменяет допустимый неоплаченный исходник и принимает replacement; неполная замена запрещена. Payment создаёт один package fact с явно введённой небудущей фактической датой; reversal с причиной деактивирует его, но не claims/accepted amounts. Нулевой obligation без payment fact не получает статус «выплачено».

Acceptance, current payment export и payment используют один owner-level допуск сохранённого snapshot. После любого incident #257 старый accepted snapshot остаётся недействующим платёжным основанием даже когда текущий producer снова сообщает `allow`; восстановить действующий export/payment может только явно принятый replacement. Draft, подготовленный до incident или смены admission source, нельзя принять по одному лишь текущему `allow`. Historical export остаётся доступным и однозначно не является платёжным реестром.

Новый денежный объём распределяется только по attribution конкретных впервые признаваемых работ, а не по накопленному вкладу за всю историю объекта. Replacement-aware builder включает полное множество прав и денег заменяемого accepted расчёта без прав соседних расчётов; полнота проверяется при preview, refresh и atomic acceptance по rights/cents, но исправленный получатель не обязан совпадать с ошибочным прежним получателем.

Обычные allocation edits сохраняют admission snapshot черновика; refresh атомарно пересобирает canonical facts и admission. Отсутствующий обязательный snapshot запрещает acceptance. Draft содержит только объекты с новыми правами и допустимым admission; preblocked/UNKNOWN объекты попадают в immutable explanatory exclusions, объекты без delta не создают нулевых денежных строк, а полностью пустой документ отклоняется.

Baseline сравнивается со значением, полученным тем же locking read frontier. Cross-actor операции обязаны сохранять эту гарантию при штатной isolation и MariaDB REPEATABLE READ. Reversal различает ошибочную отметку без перечисления и финансовое сторно: только первый audited kind разрешает последующую отмену/замену расчёта, не удаляя payment/reversal history.

Production XLSX получает сохранённые share basis points, accepted actor/time, content hash и issues/exclusions. Квып форматируется как процент, Кшах/Ксс как коэффициенты. Экономика агрегирует obligations один раз по object/calculation и отделяет object contribution от calculation remaining.

## Acceptance matrix

### Уточнение проверки PR #285 — 2026-09-27

Обычная подготовка, refresh и replacement используют один набор устойчивых прав отдельных работ/документарных этапов и их доказанную атрибуцию. Изменение расчётной даты или хеша всего прогресса не доказывает смену исполнителей. Последняя операция не определяет бригаду остальных работ. Исправление исполнителей пункта меняет только этот пункт; снятие/повторное выполнение не создаёт повторного права. Сохранённые права соседнего утверждения остаются занятыми и неизменными. Прежние агрегированные основания без доказуемого разложения не превращаются в новые доступные права: совместимость должна быть доказана либо операция безопасно отклоняется, без backfill.

Контроль: фонд 10000000 коп., Ксс=10000; A/B выполнили по 10%, утверждены 1000000/1000000 без выплаты. Новый расчёт без работ не начисляет повторно; замена с другой датой сохраняет получателей. Новые 20% B дают только B=2000000. Замена может включить этот новый объём (A=1000000/B=3000000) либо оставить его следующему расчёту (A/B по 1000000), но не теряет старые права. После отдельного утверждения новых 20% замена исходника содержит только исходные 20%. Исправление отдельного пункта весом 2% с A на B даёт A=800000/B=1200000; соседний расчёт B=2000000 не меняется. Проверка через реальные источники использует действующий нормативный фонд fixture 65000000 коп. и те же доли (коэффициент масштаба 6,5), не добавляя несуществующую нормативную ставку 10000000.

Для двух объектов одного утверждения на 1500000 и 2500000 коп. строки экономики и objectContribution показывают соответственно 1500000 и 2500000; calculationRemaining отдельно равен 4000000. Refresh и acceptance замены повторно проверяют полноту после финансового допуска; исключение исходного объекта блокирует замену и сохраняет исходник целиком.

Серверный preview решения/удержания показывает до/после по затронутым объектам и получателям без изменения revision, receipts, решений и денег. Сохранение — отдельная команда с тем же контролем revision. Удержания имеют адресуемую identity: удаление в draft затрагивает ровно выбранный факт, даже если реквизиты документа пусты/совпадают. Решение уволенного отображается один раз по stable identity, сохраняет выбранное значение/причину после reload; доступно из обеих группировок. Подтверждение выплаты показывает полный неизменный scope, дату/номер и сумму расчёта и поясняет регистрацию выплаты вне FMonitor. Кнопка платёжного XLSX использует admission-проверяемый payment mode, отдельная история остаётся доступна. Книга сохраняет основания, исходные и итоговые доли и неизвестные значения; неизвестная дата/просрочка не становятся нулём.

- E01–E06: экономика начинается с полного разрешённого каталога, включает пустые/будущие/завершённые объекты; fund считается один раз; unknown не становится нулём; canonical overlays совпадают с карточкой; годы включают все значения и «Без года»; search/sort выполняются до root pagination, KPI относятся ко всему фильтру; portfolio-year не ограничивает payment queue; каждый положительный остаток раскрывается до active accepted obligations/recipients, а несвязанный legacy total показывается отдельной проблемой.
- D01–D04: create/view/refresh/export/delete draft не меняют claims, recognized money, economics или другой draft; новый draft не продолжает брошенный; replay безопасен; refresh сохраняет или явно конфликтует с ручными решениями; удалить можно только draft и удаление имеет audit.
- C01–C05: принимаются только новые доказанные права; accepted-unpaid исключается из следующего расчёта; 85/10/5 документарные права не дублируются при correction/retraction/recomplete; attribution version идентифицирует право; полное уменьшение остаётся recognized и не возвращается будущим начислением.
- H01–H03: общие/личные удержания имеют положительную точную сумму, причину и optional document, server preview и audit; не перераспределяются; превышение, чужие identities, отрицательные/invalid значения отклоняются; после acceptance старые и новые routes не меняют удержание.
- P01–P05: уволенный с доказанным вкладом видим и по умолчанию получает; `do_not_pay` требует причину, действует во всём текущем расчёте, но перераспределяет отдельно внутри каждой исходной бригады; исходный вклад и нулевой recipient сохраняются; toggles не дрейфуют; отсутствие оставшихся recipients и конфликт personal deduction блокируют; historical workforce snapshot и live status различаются.
- A01–A07: acceptance атомарен и stale-safe; конкурирующие drafts не удваивают claims; payment использует ровно saved obligations и одну подтверждаемую UI-команду; double POST/new UUID не дублируют; payment/reversal/cancel согласованы гонками; старое unpaid доступно без нового progress/текущего года/working case; переход из object показывает object contribution и полный multi-object scope.
- R01–R04: cancellation сохраняет source snapshot/amounts; replacement атомарен и само создание replacement не освобождает claims; dependent/paid history не переписывается; reversal возвращает payable obligation, но не new volume.
- I01–I06: любое open mismatch #257 исключает весь объект и объясняется; template/incomplete/unmapped composition не разрешает финансы; corrected recognition date/attribution входит в canonical inputs без дубля; accept/export/payment direct routes fail closed; resolution требует replacement; если producer отсутствует, consumer boundary остаётся UNKNOWN и это не объявляется end-to-end GREEN.
- U01–U06: две группировки одной revision, несколько раскрытых groups и клавиатурные toggles; child sums/subtotals/grand total согласованы; search/page не меняют mutation scope; decisions/deductions доступны в обоих видах и формы восстанавливаются после ошибки; используются shell/shlz components; desktop 1440/narrow 390 не имеют body overflow/потерянных actions; единый list с filters и сохранёнными history/deep links.
- X01–X06: XLSX содержит обе оси, deductions/decisions/metadata; суммы совпадают до копейки; access/admission, text IDs и formula-injection safety; primary legacy source/hash и все 21 поля отражены в field map; полезные sheets сохранены; historical/draft/current-payment modes различимы; workbook parseable, typed, filterable, frozen and printable без macros/external links.
- S01–S04: auth/CSRF/foreign IDs/unknown source fail closed; additive versioned migration проходит fresh/upgrade/repeat и сохраняет history; SQL filtering/pagination/batched hydration без N+1/full portfolio hydration in readiness; reviews/CI привязаны к финальному exact source.

Документарные 10%/5% наследуют доказанные положительные веса вклада канонического `OTIZ-EXCEL-INPUTS-001` §§7–8; равные доли текущего состава не являются основанием. Для накопленных вкладов A=1500/B=2500, документарного G=9750000 и текущего канонического Ксс=10000 выплаты равны A=3656250/B=6093750. Прежний Ксс=5000 другого утверждения не уменьшает текущий коэффициент. Веса/источник фиксируются с самим документарным правом; отсутствие доказанного вклада блокирует его распределение. При совместном признании checklist/documentary права сохраняют свои собственные основания и относительную стоимость, не заимствуют единственный набор весов другого вида работ.

Обычная команда отмены отметки предназначена только для `erroneous_mark` с явным подтверждением отсутствия реального перечисления. Неподдержанное `financial` сторно отвергается `FINANCIAL_REVERSAL_UNSUPPORTED` без новых фактов; UI не предлагает выдуманный возврат денег. История общего реестра включает отменённые/заменённые, выплаченные и утверждённые с нулевым обязательством; после отмены ошибочной отметки действующий положительный остаток снова в ожидании. Год по умолчанию не скрывает старые обязательства; автор и причина финансовой остановки видимы рядом с остатком.

Ксс документарного права вычисляется `PremiumCalculationV2` по текущим доказанным сроку/справке/ПТО, без минимума по прошлым утверждениям. Явная замена пересчитывает по исправленным нормативным основаниям; она не копирует ошибочный старый коэффициент поверх текущего. При исправлении планового срока на дату ПТО canonical Ксс=1; для документарного G9750000 и вкладов1500/2500 получатели3656250/6093750. Старый snapshot с Ксс0,5 не переписывается. Отсутствие новых работ в HTTP create получает предметное объяснение «Новых работ для расчёта нет» и путь к старым неоплаченным обязательствам.

Перед acceptance сохранённого canonical input повторно проверяются версии именно выбранных прав, их атрибуция, нормативные основания и значимый кадровый snapshot. Изменение выбранного права до утверждения даёт `STALE_CALCULATION`, оставляет draft/claims/обязательства неизменными и требует явного refresh. После утверждения изменение относящихся к нему работ/денежных оснований запрещает текущую платёжную выгрузку и выплату с `SNAPSHOT_REPLACEMENT_REQUIRED`; historical read/export остаются доступны. Независимые новые работы, не входившие в утверждение, сами по себе прежнюю выплату не останавливают. Увольнение после утверждения также не снимает прежнее обязательство. Конфликт занятых прав сохраняет более конкретный `STALE_ENTITLEMENT_BASELINE`.

Удаление draft, отмена и подготовка замены имеют отдельные подтверждения с номером/scope расчёта и видимой обязательной причиной, не фиксированным hidden reason. Закрытие подтверждения не меняет фактов. Серверные команды сохраняют штатные проверки состояния/revision/прав.

Изменение фонда из подтверждённой технической характеристики не создаёт нового права по уже признанному пункту. Явная canonical replacement применяет текущий норматив ровно к принадлежащим исходнику работам; новая доказанная стоимость может быть выше или ниже старой, но поддельное уменьшение/пропуск части прав остаётся запрещено. Пример native norms: пассажирский630кг, Кшах1, Ксс1; права замены A8%/B13%. Исправление этажности9→15 даёт фонд84500000 коп. и A6760000/B10985000; исправление15→2 даёт фонд52000000 и A4160000/B6760000. Соседний утверждённый расчёт не пересчитывается, обычный новый расчёт не начисляет разницу нормы как новые работы.

### Полнота коррекции по финальному review

- Для checklist сохраняются именно канонические вклады каждого пункта из `OTIZ-EXCEL-INPUTS-001` §6, включая распределение остатка basis points в binary tab order. Реальный пункт200bp и три исполнителя7001/7002/800 дают67/67/66; при G1300000, Ксс1 обязательства435500/435500/429000 коп. Money-equal деление не заменяет эти веса. Сохранённые обязательства и HTTP XLSX совпадают.
- Preview и save удержания отвергают нулевую сумму `INVALID_MONEY` без новых фактов; отрицательная сумма также недопустима. `markPaid` принимает только точную существующую календарную дату `Y-m-d`; пустая строка, невозможный день и иные форматы дают `INVALID_PAYMENT_DATE` без записи, будущая дата остаётся `FUTURE_PAYMENT_DATE`.
- В исходном серверном HTML формы delete/cancel/replace уже находятся в закрытых подтверждениях с видимой обязательной причиной. JS может открыть/закрыть их, но не устраняет задним числом изначально активную разрушительную форму или выдуманную hidden-причину. Реестр показывает локализованные состояния и отдельно подписывает предварительные деньги draft.
- «Контроль» XLSX содержит сохранённые issues включённых объектов с их identity наряду с исключениями. Бизнес-даты XLSX являются числовыми Excel dates с правильным форматированием, а не строками с date style; default style определён, autoFilter охватывает строки данных. Исторические источники, суммы и identities не пересчитываются.

Один и тот же saved issue одного объекта выводится в «Контроль» ровно один раз, даже если передан и внутри объекта, и в общей коллекции. Одинаковый код другого объекта не теряется. Первая видимая строка основного листа содержит mode banner: «Черновик. Не основание выплаты», «Историческая выгрузка» либо «Реестр к выплате»; banner и заголовки колонок повторяются при печати/закреплены, filter начинается со строки заголовков, не с banner. Платёжный режим разрешён только для действующего положительного неоплаченного обязательства; paid/zero дают `PAYMENT_EXPORT_STATE_INVALID`, сохраняя historical read/export. Нулевое утверждение явно показывает «Суммы к выплате нет» и не предлагает невозможную отметку выплаты.

Конкурентная отмена или acceptance замены обязаны учитывать выплату другого пользователя, закоммиченную до получения объектной блокировки, даже если транзакция уже открыла REPEATABLE READ snapshot. Обе команды дают `PAID_CALCULATION`, сохраняют исходное утверждение, его права и выплату; замена остаётся draft, receipt отклонённой команды не создаётся. Это уточнение существующего M12, а не разрешение нового вида сторно.

### Ограниченная доводка U01/U02 — 2026-09-27

U01: несохранённый preview не подменяет основной сохранённый calculation, его получателей или подтверждение acceptance. При saved2000000 коп. и preview общего удержания100000 отдельный блок показывает2000000→1900000, но основной результат и подтверждение остаются2000000. Preview решения `do_not_pay` также меняет только отдельный before/after блок. Явное сохранение увеличивает revision, после него подтверждение показывает1900000; старый expectedRevision отклоняется без фактов. Accept принимает только сохранённые суммы/получателей, никогда доверенный POST-результат preview.

U02: версия документарного права включает только действительно использованное основание распределения: стабильные identities получателей, веса и версии атрибуции участвующих работ. Исправление использованного вклада при неизменных документе/сумме/allow требует refresh до acceptance и replacement после acceptance; платёжный export и markPaid используют ту же existing freshness-проверку. Historical export воспроизводит сохранённые allocations. Чужой объект или неиспользованное основание не изменяют freshness этого права; #257 остаётся независимым обязательным admission. Любой отказ сохраняет прежнее обязательство и не создаёт claims/obligations/payment/receipt.

Native oracle U02: нормативный фонд65000000 коп., все85% checklist уже утверждены, HTTP-факты ПТО и декларации вместе дают документарные9750000 коп.; одно ПТО не создаёт документарного права (owner correction17.12.2026). Доказанные вклады5100/3400bp распределяют5850000/3900000; реальное исправление34% checklist A→B даёт1700/6800bp и1300000/5200000. Документ и сумма не меняются. Отдельная поздняя относительно reportDate атрибуция и чужой объект не участвуют в fingerprint выбранного документарного права.

## Historical attribution and Excel correction — 2026-12-23

- Historical participants and independent deadline indicators follow
  `OTIZ-EXCEL-INPUTS-001` §§5–9. A known Ксс does not admit a blocked allocation.
- Canonical capture saves `recognizedBeforeGrossCents`: the sum of already claimed
  gross frontiers for the observed rights omitted from this new accrual. Replacement
  excludes the replaced rights from this previous-recognition amount. It is captured
  in the same read view and retained by the saved object projection.
- XLSX column H keeps the requested template heading «Премия за монтаж, выплаченная
  ранее, руб.», but displays this saved **previously recognized gross** operand, not
  net cash. For fully paid stages it includes payments + disciplinary deductions +
  deadline deductions. Accepted unpaid obligations are also already recognized;
  the workbook metadata explicitly explains this distinction.
- `paidBeforeCents`, payment ledgers, deductions, claims and allocation arithmetic
  keep their existing meanings. Do not add current-period deductions to old cash
  to guess a historical total. An old saved result without the gross operand exports
  a blank H cell, not a fabricated zero or cash-only substitute.
- Update existing drafts through `refreshDraft`, keeping their ID and incrementing
  revision with existing decisions/deductions or an explicit conflict. Do not create
  duplicate drafts merely because sources changed. Accepted/paid snapshots remain
  immutable; export uses their saved evidence, not live recalculation.

Observable checks: net100000 and saved previous gross175000 export1750 rubles;
current-period deductions cannot replace this operand. Accepted, unpaid gross13000000
is still recognized13000000 with cash0 and is not accrued a second time. Historical
contributor7001 survives a later crew containing only7002. Missing attribution keeps
allocation blocked while a proven13-day delay remains13 / Ксс0.87.

## Допуск ранее оплаченных работ — 24.12.2026

Для `payroll_historical_reconstruction` поздняя бригада не опровергает
оплаченный вклад. Допуск проверяет состав операции, основание реконструкции,
ключ и заново вычисленную версию конкретной работы, активное принятое
начисление и совпадающую ранее учтённую сумму. Для каждого табельного номера
нужна полностью оплаченная доля на этом объекте в том же расчёте без отмены.
Одной метки, платежа на другом объекте или частичной выплаты недостаточно.
Это не подтверждает историческое назначение по конкретному пункту как факт
наблюдения и не открывает повторного начисления. Для обычных операций сохраняется
проверка распоряжения; внешние запреты не обходятся. Для текущего увольнения
при подготовке и обновлении черновика действует OTIZ-RESERVED-SHARES-20261029 R2a.

## Literal scenario oracles M01–M24

M01: fund 10000000; accepted+paid 20%=2000000; abandoned 30% draft=1000000; at 50% new draft=3000000; accepting it yields accepted=5000000, paid=2000000, payable=3000000; at 60% next gross=1000000; paying prior 3000000 yields accepted=6000000, paid=5000000, payable=1000000 and no new claim.

M02: two drafts claim identical 1000000 entitlement concurrently; exactly one accepts and exactly one claim/obligation exists. M03: gross 2000000 at Kss 9000 yields deadline 200000 and payable 1800000; next gross 1000000 yields 100000/900000; total recognized gross 3000000, reductions 300000, obligations 2700000 regardless of payment. M04: pool 1200000 weights 60/40 with personal deduction A=100000 yields A=620000, B=480000. M05: dismissed B still receives 1200000 of pool 3000000. M06: `do_not_pay B` yields A=3000000/B=0 then reversing yields 1800000/1200000 without drift.

M07: G=10000000; deadline reduction=1000000; common discipline=900000; original weights A/B/C=50/30/20; B=`do_not_pay`; personal A deduction=300000. Pool after common reductions is 8100000. A/C before personal deduction are 5785714/2314286; final A/B/C are 5485714/0/2314286; payable total=7800000; total reductions=2200000. The same cents MUST appear in both groupings, persistence and XLSX.

M08: sole recipient and pool=1000000. Default pays 1000000. `do_not_pay` leaves explicitly undistributed 1000000 and blocks acceptance; returning to `pay` restores eligibility. M09: B has personal deduction=100000. `do_not_pay B` MUST fail before mutation with the prior decision, amounts, deduction and revision byte-equivalent; changing common deduction revalidates personal bounds.

M10: positive recognized gross=1000000 and proven reduction=1000000 produce payable=0. Acceptance records the entitlement and reduction, creates no fake payment, and the 1000000 never returns as new volume. This does not authorize an empty calculation without new volume.

M11: object A plan 2026/fund=10000000 with several calculations/recipients; B plan 2036/fund=20000000 without work; C has no year and unknown fund. All years returns three objects, known fund=30000000 and explicit incompleteness; 2036 returns only B with zero/absent fact-based accrual/payment; adding 2045 immediately adds the facet; 2026 shows A's complete financial history even when paid in another calendar year; page/grouping never changes fund.

M12: accepted unpaid=1000000. Cancellation with reason releases entitlement for a new calculation but preserves the original snapshot; creating a replacement draft alone changes nothing; accepting replacement atomically cancels old and creates new, with full rollback on injected failure; replacement refuses if old was paid. M13: accepted=1000000 and paid=1000000; reversal yields paid=0/payable=1000000/accepted=1000000 with original and reversing ledger facts; new calculation without work is empty; repeat reversal is replay/rejection and never produces negative paid.

M14: mismatch reported 24.09; template 25.09; original dated 26.09 and accepted/applied 28.09. Until application the whole object is excluded. Linked work dated 24–25 recognizes on 26.09; linked 27.09 remains 27.09; earlier unlinked work/recipients remain unchanged. A post-resolution calculation as of 26.09 includes only effective rights through 26.09 and old snapshots remain immutable. M15: an accepted unpaid calculation predates a new mismatch. Payment/current export fail server-side; resolving mismatch still requires replacement and does not revive old snapshot; direct requests/reportDate/year cannot bypass; an already registered payment is not automatically reversed.

M16: 10000 cents across equal stable identities `001`,`002`,`003` yields 3334/3333/3333; sort/view/page cannot change the residual recipient and equal names with distinct identities do not merge. M17: object 014903 has separate accepted calculations A=6000000 paid and B=1500000 unpaid; queue/economy exposes only B; paying/reversing B moves only paid/payable, never claims. M18: active obligations 600000 and 900000 both appear; paying one leaves the other; object filter cannot partially pay a multi-object calculation. M19: no new volume does not hide old B. M20: history URL and list filters return the same calculation IDs; no archived business state; zero obligation without payment is not paid.

M21: exact legacy 17+4 headers and source semantics in `docs/otiz/legacy-export-field-map.md` are verified against sibling commit/hash. M22: independent reader observes expected sheets/types/leading zeroes and two-object/one-installer totals with each object fund once. M23: draft is visibly non-payment; saved values do not drift after object edits; historical export is not current payment; #257 blocks current payment export and resolution does not revive it. M24: missing hours/workforce dates stay unknown, deductions/decisions reconcile to M07 exactly, and no positive payable amount lacks reproducible recipients/active basis.
