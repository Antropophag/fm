# Подготовка автоматической связи заводских номеров — 09.12.2026

## Authorization and scope

Владелец поручил автономно расшифровать доступные параметры, рассмотреть варианты адресной обработки (включая ночную тяжёлую обработку) и подготовить план реализации. Дополнительно разрешил использовать legacy FMonitor как источник полей перечня и контрольных связей. Подготовка включает read-only исследования BI/K2/legacy, planning artifacts, independent planning review. Код, tests, production data, расписание, доступы и deployment не меняются.

Dedicated worktree: `/Users/antropophag/code/fmonitor-2-erp-factory-number-matching-plan`; base `fc84c5a047cc2a8a0643dd7b84e46eab1e0f1b82`. Navigation checkout read-only. Параллельные прежние цели сохраняются. Root authored research synthesis, proposal/design/spec/tasks/input. Sol/low `integration_seams` authored code/address research; sol/low `dictionary_sources` performed bounded connector/dictionary research; independent sol/low `planning_review` отдельно проверяет candidate.

## Deliverables

- [Исследование и варианты](erp-factory-number-research-20261209.md).
- [Подготовленный, не отправленный запрос BI](erp-factory-number-bi-export-request-20261209.md).
- [Карта существующего кода](erp-factory-number-code-seams-20261209.md).
- [Адресные решения и primary docs](erp-factory-number-address-options-20261209.md).
- [OpenSpec design](../../openspec/changes/auto-link-erp-factory-numbers/design.md), [нормативное поведение](../../openspec/changes/auto-link-erp-factory-numbers/specs/integrations/erp-factory-number-link/spec.md), [задачи](../../openspec/changes/auto-link-erp-factory-numbers/tasks.md), [planned verification input](../../openspec/changes/auto-link-erp-factory-numbers/verification-input.json).

## Exact preparation state

Harness state прочитан в worktree: active_binding отсутствовал, CI/live admission UNKNOWN. Root prepare для полного implementation planned scope вызван и завершился `SETUP_FAILURE: PROTECTED_CAPABILITY_OWNER_MISSING: app/InstallationProcess/ErpFactoryNumberCatalogSource.php`. Это честный unresolved ownership до Gate 2; policy не правилась, guard не обходился. Это initial unsplit попытка, сохранённая как история. После review план разделён на source-candidates и mutation-link; каждый получил собственный verification-input. Повторный prepare для source завершился тем же owner-missing на ErpFactoryNumberCatalogSource.php, для mutation — owner-missing на FactoryNumberLinkApplication.php. Задачи2.1 обеих поставок требуют явной регистрации capability/verifiers до Gate2. Изменение набора planned paths связано с разделением, а не обходом guard; полный union сохранён. Логи: private evidence prepare-candidates.log и prepare-link.log. Generated implementation package/plan отсутствует; gate/lane не объявлены от имени planner. Требования чувствительны к schema/history/identity, поэтому независимые test/final gates ожидаются по действующему process, но окончательный список установит успешный prepare.

Planning-only source snapshot v1: `/Users/antropophag/.local/share/fmonitor-2/erp-factory-number-research-20261209/planning-review-v1`, binary patch SHA256 `457e03e360fd19fb2e9341739867eafc809af498c73ddb65aac68b1d3d7e27f5`. Для полноты финальная версия capture/readback выполняется после review. Это пакет planning review, не подготовленный исполняемый Gate3/5 package.

## Gates and limits

- Planning artifacts созданы; OpenSpec strict/format проверяются локально.
- Formal Gate 1 acceptance, root RED/Gate2, independent Gate3, implementation/Gate4, final code Gate5 и exact-source CI НЕ выполнены.
- Live auto prerequisites UNKNOWN: authoritative UUID dictionary, order/unit lifecycle identity, program-contract mapping, freshness/completeness export.
- Эмпирическая расшифровка GUID и agreement с legacy не являются authority/precision. Полностью расшифровать source dictionary через известные доступы не удалось; подготовлен точный upstream contract.
- Никаких full local make test/verify; нет PR, merge, CI run или live rollout. Никаких внешних сообщений. Все private raw evidence вне Git.

## Next

При поручении реализации: сначала отдельный change prepare-erp-factory-number-candidates (task1 qualification/fixtures и task2 governance mapping/prepare), затем auto-link-erp-factory-numbers на квалифицированном contract, затем root RED + planner-required независимые gates. Shadow core может быть разработан на вымышленных contract fixtures, но live auto не включается до квалификации источников. Режим заполнения — только пустые, не held объекты; исправление существующих номеров — отдельное решение.

## Review corrections v2

Независимый planning review v1 дал CHANGES_REQUESTED. Исправления root:

- P0 scope contradiction — fixed: в обеих первых поставках нет новой candidate-confirmation/hold UI; identical ambiguity read-only, обычная прежняя ручная форма сохраняется. Click не считается новым evidence.
- P1 protected owner — open technical prerequisite: обе попытки prepare fail-closed, регистрация owners/verifiers task2.1; policy/core не менялись ради planning pass. Это не implementation-ready.
- P1 house/parameter authority — fixed: в source design/spec exact H1/H2 quality gates, mandatory capacity+speed, explicit-stops rule, version compatibility; added independent scenarios same text/no authority, speed conflict, missing mandatory field.
- P1 identity/writers — fixed planning: exact ASCII namespace/unit/number policy, significant leading zeros/year, source alias conflict; полный writer census и whole-scope block до runtime census attestation. Test mapping включает importer/training/current consumers. Реализация census guards pending.
- P1 breadth — fixed: два независимых changes/specs/tasks/inputs/packages; source read-only publication не разрешает mutation, отдельные reviews/CI и operator rollout.

[Общий план](erp-factory-number-action-plan-20261209.md), [источник candidates](../../openspec/changes/prepare-erp-factory-number-candidates/design.md), [writer census](erp-factory-number-writer-census-20261209.md). Formal Gate1–5 по-прежнему не пройдены; planning review не является approval test/code.

## Final planning readback

Independent planning review v2: [record](erp-factory-number-planning-review-v2-20261209.md). Все substantive v1 findings закрыты на уровне planning; единственное оставшееся замечание — stale D3 crosswalk escape hatch — исправлено точной заменой на H1/H2 only, без иных policy изменений. Reviewer допускает `APPROVED_AS_PLANNING_ROADMAP_WITH_OPEN_PREREQUISITES` после этой узкой правки/readback. Это не implementation admission: два protected owner mappings и source authority prerequisites остаются OPEN.

Final reconstructible planning source: `/Users/antropophag/.local/share/fmonitor-2/erp-factory-number-research-20261209/planning-final` (base/patch SHA в manifest.json). В нём сохранены обе версии review и исправления; final artifact additions не выдают старые verdicts за новое test/code approval.

Проверены: оба OpenSpec strict VALID; 10+9 requirement IDs покрыты planned acceptance mappings, 17+12 сценариев; local Markdown links существуют, trailing whitespace отсутствует, git diff --check чист. Тесты реализации не написаны/не запускались. Только .md/.json/.yaml planning artifacts; новые app/test/runtime changes отсутствуют. Исходные данные и код не изменены.
