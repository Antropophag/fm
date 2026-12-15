# Исправление паспорта после PR319 — 15.12.2026

Owner сообщил о семи одинаковых «Дополнительная характеристика», отсутствии количества остановок и спросил о написании UNOM. Это продолжение исправления русского интерфейса; сохраняется поручение green GitHub CI → merge → GitLab MR → production. Root — автор bounded correction и regression; отдельный независимый reviewer. Полный local make test/verify запрещён; дополнительной gate-серии нет.

Критерии: все21 поля реально сохранённого production payload имеют осмысленные подписи, числа/boolean/date корректно отображаются. Семь полей: frequencyDoor, frequencyMain, designPeriodRaw, installationDays, equipmentRequestDate, plannedStartDate, plannedFinishDate. Значение остановок только stops: всегда отдельная строка, при отсутствии «Не указано», никакого fallback floors. Технические неизвестные ключи не создают безымянных публичных строк. UNOM: «Уникальный номер здания (UNOM)». Нет изменения данных, прав или расчётов.

Read-only inventory всех2668 snapshot payload и ручных edits:21ключ; stops в исходных payload отсутствует, explicit stops edits=0. Заголовки/типы сверены с исходным AddressRegisterWorkbook в сохранённом address-import worktree (evidence only; importer не переносится). Первичные данные остаются вне Git. Проверки — реальный Yii-render полного публичного набора полей, отсутствующее/отличающееся от floors значение stops, обоих boolean, дат/длительности и неизвестного ключа.

Проверки: RED «No anonymous rows» на исходном renderer; после исправления real-render regression PASS (включая отсутствие внешнего shlz-ui), PHP syntax, git diff --check, focus contract и Impeccable detector PASS. Просмотрен полный styled desktop/mobile render всех полей, а не только верх скриншота. Проверены stops отсутствует/null и stops8 при floors9; исходные true/false, длительность45 и даты сохраняют смысл. Данные не переписывались.

UNOM: официальные московские документы используют и UNOM, и УНОМ; для карточки выбрана расшифрованная подпись с исходным обозначением. Источники: https://www.mos.ru/upload/documents/files/2006/4404226122017.pdf (стр.21) и https://www.mos.ru/upload/documents/oiv/o_bazovom_registre_informatsii_neobkhodimoy_dlya_predostavleniya_gosudarstvennykh_uslug_v_gorode_moskve.pdf (стр.30).

Независимая финальная проверка `/root/portal_audit`: APPROVED, открытых замечаний нет. Reviewer сверил21production keys/types, source headers, real-render tests и мобильный render. Унаследованная доступная модель (sol/low отсутствует); root — автор реализации и regression.
