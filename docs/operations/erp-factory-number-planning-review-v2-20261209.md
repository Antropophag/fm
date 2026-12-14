# Независимое planning review v2 — ERP factory-number roadmap

Дата: 2026-12-09.

## Review basis and limits

Повторно проверен frozen planning v2 двух changes:

- `prepare-erp-factory-number-candidates` — read-only source qualification, candidate publication и diagnostics;
- `auto-link-erp-factory-numbers` — отдельный consumer квалифицированных публикаций, blank-only mutation, общий writer ownership и downstream lineage;
- связанные research, BI export request, address options, code seams, writer census, action plan и planning delivery record.

Reviewed base: `fc84c5a047cc2a8a0643dd7b84e46eab1e0f1b82`. Reconstructible snapshot: `/Users/antropophag/.local/share/fmonitor-2/erp-factory-number-research-20261209/planning-review-v2`, binary patch SHA-256 `83d05cc589bf40110b168488745cab69e959912bcde49d341c65dd43716b4f4a`.

Reviewer не создавал planning candidate. Это planning review согласованности roadmap, а не implementation admission. Оно не является Gate 3/test approval, Gate 5/code approval, RED/GREEN evidence, CI result, PR/rollout authorization или утверждением production readiness. App/code не реализован.

## Disposition всех findings v1

### V1 P0: candidate confirmation против deferred product decision — fixed

Обе первые поставки теперь явно исключают новую candidate-confirmation/hold UI и выбор между одинаковыми лифтами. Ambiguity остаётся read-only diagnostics; click не считается evidence. Существующая защищённая ручная форма сохраняется как отдельное поведение. Proposal, design, spec, tasks и action plan согласованы по этой границе.

### V1 P1: protected capability owners — open prerequisite, корректно отражён

После разделения root отдельно попытался подготовить оба inputs. Source package fail-closed остановлен на `PROTECTED_CAPABILITY_OWNER_MISSING: app/InstallationProcess/ErpFactoryNumberCatalogSource.php`; mutation package — на `PROTECTED_CAPABILITY_OWNER_MISSING: app/InstallationProcess/FactoryNumberLinkApplication.php`. Policy не ослаблялась, paths не удалялись ради обхода, generated packages/plans отсутствуют, lane/reviews/CI не объявлены.

Tasks 2.1 обеих поставок требуют явной регистрации capability owners, public verifiers и consumer frontier до Gate 2. Это правильный planning disposition, но технический blocker остаётся OPEN. Успешный будущий prepare обязан выполняться на actual source/base после review policy delta; до него ни одна поставка не implementation-ready.

### V1 P1: house/parameter write authority — fixed, кроме одного stale противоречия ниже

Policy-v1 задаёт machine-checkable H1/H2, freshness/version compatibility, mandatory capacity+speed, explicit-stops condition и запрет capacity-only fallback. Добавлены independently derived scenarios для одинакового текста без house authority, speed conflict и отсутствующего обязательного поля. Эмпирические GUID correlations и legacy agreement по-прежнему не повышены до authority/precision.

### V1 P1: canonical identity и writer inventory — fixed на уровне planning

Identity определена как source namespace + equipment unit UUID и exact ASCII `[0-9]+\.[0-9]{2}` с удалением только документированного правого U+0020 padding. Leading zeros/year значимы; Unicode/alias/unit conflicts fail closed. Writer census охватывает UI, training recalculation, immutable imports/backfills, compatibility paths, restore и внешние UNKNOWN. Mutation spec блокирует весь contour до versioned runtime writer attestation и повторно блокирует после deployment/config delta. Planned paths/tests теперь включают обнаруженные adjacent writers и race/restore/census scenarios.

Это approval плана guards, не доказательство их реализации или полноты runtime attestation.

### V1 P1: слишком широкий единый slice — fixed

Source candidate publication и mutation/link delivery имеют отдельные proposals, specs, designs, tasks и verification inputs. Первая поставка не изменяет factory values, reservations действующих bindings, manual ownership или downstream identity. Вторая зависит только от квалифицированной неистёкшей publication и выполняет повторную проверку перед записью. Reviews, CI и rollout описаны отдельно. Action plan передаёт эту последовательность пользователю без смешения planning, implementation и production enablement.

## Current v2 finding

### P1 — stale D3 допускает третий house authority, запрещённый policy-v1

В `prepare-erp-factory-number-candidates/design.md` D3 всё ещё называет verified house как qualified GAR/FIAS identity **или явно подтверждённый crosswalk UNOM↔house**. Ниже тот же design в policy-v1 утверждает, что допустимы ровно H1/H2 и «вручную придуманный crosswalk» не разрешает auto; spec также требует только H1/H2.

Crosswalk без отдельного нормативного класса не имеет заданных issuer/provenance, cardinality, actuality, conflict и revocation gates. Поэтому первая формулировка остаётся escape hatch вокруг исправленного machine authority contract.

**Required correction:** удалить из D3 альтернативу UNOM↔house и оставить H1/H2 единственными authority classes. Если crosswalk понадобится в будущем, добавить новый versioned evidence class отдельным reviewed change с machine-checkable issuer, exact cardinality, version/expiry и conflict scenarios; не расширять policy-v1 prose-only исключением.

## Roadmap assessment and explicit prerequisites

После указанной узкой коррекции planning package согласован и пригоден как implementation roadmap с явными prerequisites. Он не готов к Gate 2 или coding handoff, пока не выполнены как минимум:

1. authoritative dictionary, survey→order→unit identity, lifecycle/program scope и export completeness/freshness contracts;
2. квалификация выбранного H1/H2 resolver и privacy/budget/freshness условий;
3. protected owner/verifier registration для каждого change и успешный новый `harness.py prepare` на exact source;
4. root RED package и planner-selected independent reviews;
5. для mutation change — завершённая source delivery/publication contract и versioned runtime writer/reservation census attestation.

Shadow interfaces на вымышленных contract fixtures не закрывают эти prerequisites и не разрешают live qualified publication или auto-write. UNKNOWN остаётся UNKNOWN.

## Verdict

`CHANGES_REQUESTED` — одна узкая planning correction: удалить D3 crosswalk escape hatch.

Все substantive v1 findings иначе получили согласованное planning disposition. После этой текстовой коррекции roadmap можно считать `APPROVED_AS_PLANNING_ROADMAP_WITH_OPEN_PREREQUISITES`; это по-прежнему не implementation-ready verdict и не Gate 3/Gate 5/CI approval. Повторный широкий planning review не нужен, если delta ограничен точным удалением противоречащей D3 фразы и final snapshot/readback подтверждает отсутствие иных изменений.
