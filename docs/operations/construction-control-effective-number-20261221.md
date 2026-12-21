# Актуальный заводской номер в стройконтроле — 21.12.2026

Простыми словами: список стройконтроля и чек-лист должны показывать тот же актуальный заводской номер, по которому интеграция получает отгрузку и документы. Исходное поле может оставаться пустым после автоматического назначения.

## Контракт CONTROL-EFFECTIVE-NUMBER-001

1. Авторизованные GET списка стройконтроля и чек-листа читают заводской номер через существующий effective resolver: явное значение редакции имеет приоритет; явный null не восстанавливает старый номер; отсутствие ключа использует исходное поле.
2. Поиск, номер в строке и документация списка/чек-листа используют одно effective значение. Поиск по заменённому исходному номеру не находит объект только по этому старому полю. Ссылки документов соответствуют актуальному номеру, не прежнему.
3. Пример: исходный номер пуст, редакция содержит54598.26, полная отгрузка03.11.2026. Список показывает54598.26 и прежнюю дату отгрузки. Не меняем алгоритм получения отгрузки или её сохранённые факты.
4. Fallback исходного номера, фильтр mine/all, авторизация и повторные GET сохраняются. Чтение не изменяет исходные строки, редакции, события и оборудование. Проверить null, замену, отсутствие ключа и повторное чтение.

## Маршрут

Обычный bounded READ fix установленного поведения. Root — спецификация, регрессия и реализация по AGENTS bounded-fix rule. Owner разрешил gpt-5.6-luna/low для независимого ревью вместо недоступного sol. Планировщик определяет обязательные reviews и CI. Production diagnosis выполнена read-only; локальный полный suite запрещён. Merge/deploy не запрошены.

Изменение только чтения существующего номера: schema/migrations/backup/runtime dependencies не меняются; прав, денежных расчётов, записи/повторов команд и истории не затрагиваем. Публичный oracle — авторизованные Yii HTTP GET; существующая регрессия поиска расширяется проверками номера и документов. Логи вне Git.

## Реализация и проверки

Planner выбрал CRITICAL/full CI и Gate3/final. Фактические авторы: root — контракт/регрессия; отдельный Luna/low `/root/number_executor` — только production reader; независимый `/root/number_reviewer` — reviews, код/тест не писал. Первое Gate3 вернуло одно замечание: прямое утверждение текста номера чек-листа. Исправлено; Gate3 APPROVED на source a5f34ca04db61bc7f43f24c0d492b409db11e9d7cf0c1fbc125e5b47e11de283, [review](../../reviews/tests/control-effective-number-20261221.md). Повторные RED связаны с этим усилением и строгой привязкой source после additions review; все исторические records сохранены. Итоговый RED record1797857235688975000-b1d35d72bd584e6b9e34606d2a6a47e9, private delivery-harness records.

Изменён один reader: queue display/search и checklist access используют существующий effective SQL resolver. Только access добавляет LEFT JOIN текущих редакций; авторизация и SQL отгрузки неизменны. Локально уже прошли planner18tests, architecture guard59tests, jobs Compose и offline recovery/worker. Focused HTTP GREEN и final review проверяются на конечном candidate; полный local suite не запускается.

## Проверенный candidate

Final independent Luna review APPROVED: [record](../../reviews/code/control-effective-number-20261221.md), source465486f42af086aefa996a794645c6e2d8ac836d71bf44132160eb5ca9e6b123, package20261221T125102Z-c4e4d1829b. HTTP GREEN record1797857411745088000-6aa16b8f31a54f82b49314f4b6a0aa9e. Все10смежных focused PHP проверок прошли (private `/tmp/fm-control-number-focused/results.json`), architecture-check PASS. Browser matrix и remote CI на момент записи pending, не GREEN. После final review добавлены только его запись и этот абзац; app/test bytes сохранены. Draft PR разрешён поручением исправить; merge/deploy не выполняются. Один substantive review return (прямое утверждение текста номера); отдельное ожидание обновления exact-source binding после review-only additions сохранено в истории.
