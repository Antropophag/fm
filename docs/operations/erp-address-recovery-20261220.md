# Восстановление адресных привязок —20.12.2026

Owner поручил исправить адреса Полины Осипенко, найти аналогичные проблемы,
предотвратить повторение и убрать понятие актуальности по датам производства.
Scope: ERP-ADDRESS-RECOVERY-001. Реальная inventory:178 объектов /151 адрес,
все178 имеют exact reg/address binding в текущем legacy FM; пять пустых номеров
в доме Полины Осипенко14к1. Данные и журнал вне Git:
`~/.local/share/fmonitor-2/osipenko-diagnosis-20261220/`.

Root: контракт/тесты/операционный план. Отдельный gpt-5.6-sol low executor,
независимые planner-required gate3/final. Sensitive qualification policy;
локально только focused checks, full matrix exact-source CI. Production repair
авторизован текущим поручением; backup, reviewed operation и штатная поставка
обязательны. Никакой прямой правки app-кода в production.

Diagnosis уже воспроизведён read-only: отсутствующие houseReference, затем
order_not_qualified после локального восстановления дома. Live hashes matcher,
preparation/daily/qualifier совпали с кодом diagnosis. Известные номера сохраняются.

Owner20.12 отдельно потребовал оптимизацию памяти. Добавлены stream loadInput, metadata-only daily cache/previous input, освобождение raw catalog, equivalence/per-stage measurements. Предложение1024MiB отменено;Существующий handler768MiB не увеличиваем; целевой peak<512MiB проверяется на полном disposable runtime.


Owner добавил исправление вёрстки сличения: контраст/структура и одна вертикальная
прокрутка страницы. Отдельный bounded UI executor создал c75c69ee; root интегрировал
его fast-forward с сохранением авторства. Для независимого Gate3 исходный CSS
временно восстановлен из base в рабочей копии; готовый CSS сохранён в commit и
private ui-final.css. Review рассматривает настоящий RED новых UI checks до
возврата исправления. UI author test+CSS route объявлен в его контракте; planner
потребовал Gate3 по delivery-policy, преждевременная реализация не считается
самоодобрением, review проводится до доставки.

При root-проверке нового legacy adapter выявлены два дефекта: SQL фильтровал
неполного конкурента одинакового регномера; cap failure оставлял READ ONLY
транзакцию открытой. Новый root-owned focused regression воспроизводит оба,
Gate3 delta включает их и UI. Остальные четыре tests уже GREEN и ранее имели
approved Gate3v6 с intended RED. История сохраняется вне Git.

## Verification evidence before delivery

Production-shaped isolated database:48,030 ERP source rows /2,846 targets /811
houses. Memory-only baseline869MiB → optimized417MiB;33.84s→30.52s. Source,
target, house, dictionary and result chunk SHA-256 values all match exactly.
Existing768MiB worker limit was not raised. The original implementation also
reproduced OOM at768MiB in the isolated run; the earlier256MiB probe alone was
not evidence of the worker limit.

Interactive correction initially OOM at256MiB. Its complete public preview at
sufficient memory used396MiB; compact read now uses32MiB at64MiB limit and returns
exactly the same preview/fingerprint/event data. Private/alias membership across
chunks, execute/replay, one event and zero paid calls pass the new regression.

Isolated assignment rehearsal applied199 qualified blank-only numbers with
199 successful replays, zero nonempty-number overwrites and zero other-field
changes. All five reported objects received the expected numbers. This is
rehearsal evidence, not a claim that production has been repaired yet.

Independent test approvals: [review record](../../reviews/tests/ERP-ADDRESS-RECOVERY-001.md).
Final code/operation review, exact-source GitHub CI, normal GitHub/GitLab merges,
verified deployment backup, live shadow review and application are still pending.
Private production operator invokes the existing daily/link/invalidation owners;
it does not modify deployed application files or directly update domain tables,
and it does not call email notification methods. Its live shadow must be reviewed
before numeric assignments. Runtime code hashes, production scope, fresh backup,
publication revision and current target fingerprints are checked first.

The first final review requested a local-rematch boundary correction and explicit
operator resume/audit/review bindings. The application now reads legacy/ERP only
for daily acquisition; retained local rematch works without their credentials or
connections. A trusted catalogue-reader composition argument is not job payload.

The private operator now recovers completed commands from validated application
receipts, audit events and reservations, permits only those exact completed-state
changes, and continues remaining commands after an interrupted or lost checkpoint.
It verifies every reviewed command, reports missing/unexpected assignments, and
binds the independent live-review record to source/release/code/operator/shadow/
before-state hashes, run/revision, count, reviewer and time. Isolated tests cover
interrupt-after-commit, lost/forged progress, changed-head replay, incomplete and
unexpected batches, wrong audit identity, and invalid review records.

Live use will briefly pause the two background consumers, preserving their prior
running state. The website stays available; the operational PHP process uses the
existing PHP container with per-exec job-source settings and the same image,
native identity and private mounts. Canonical deployment still knows that writer.
Full backup verification, fresh live shadow review and restored consumers remain
required before reporting production completion.

Independent final code review is APPROVED; [complete review record](../../reviews/code/ERP-ADDRESS-RECOVERY-001.md).
The operator plan is conditionally approved, not executed. Exact CI/PR/deployment
and live-operation receipts will be retained in the private evidence directory's
`final-delivery.json`; this document preserves the pre-delivery checkpoints.
