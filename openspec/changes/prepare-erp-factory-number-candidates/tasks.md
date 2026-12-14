## Актуальный scope — 14.12.2026, продолжение runtime

Решения владельца: ежедневное заполнение **всех** пустых номеров ФКР Москвы, включая объекты без даты старта; год старта — только фильтр. Обязательны совпадающие грузоподъёмность и скорость; остановки проверяются, когда указаны в FM, этажность их не заменяет. DaData/LLM исключены полностью. Работа и выкладка на существующий dev разрешены; production fm.shlz.ru запрещён. Gate1–5, harness admission, CI/PR/review ceremony отменены как блокирующий процесс; необходимые focused checks и сохранность истории обязательны. UNKNOWN characteristics/source identity не дают права на запись.

## Runtime completion

- [x] Свежая bounded read-only выгрузка survey/orders через existing ERP transport; ошибки/неполные снимки сохраняют предыдущие результаты.
- [x] Durable daily job, coalescing, блокировка одного run/scope, повтор без дублей; rematch после FM/address changes.
- [x] Сохранённая SQL-проекция objects/source/houses с поиском, фильтрами, статусами и серверной пагинацией.
- [x] Кэш неизменных входов с корректной инвалидизацией нового заказа/версий/corrections.
- [x] Одно письмо владельцу о новых/изменившихся проблемах; ошибка доставки не откатывает факты.
- [x] Точечные регрессии, preservation checks и authenticated dev smoke.

Проверяемый dev-результат:448назначений, replay0, сохранность прежних значений и history. Источники с неизвестным evidence остаются в queue. Full local suite не запускался; отменённые проектные gates не объявлены GREEN. Подробности: docs/operations/erp-factory-number-completion-20261214.md.
