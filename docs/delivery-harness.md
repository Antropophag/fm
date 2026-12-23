# Delivery harness — optional tools

Обычный цикл описан в [development-process.md](development-process.md).
`state`, `prepare`, role packages и review/admission CLI больше не являются
обязательными шагами. Старые `required_reviews` и gate verdicts не устанавливают
новую обязанность делегирования и не означают разрешение на merge/deploy.

## Сохранение логов по необходимости

```sh
python3 tools/delivery/harness.py run --reason correction -- php tests/example.php
python3 tools/delivery/harness.py report
```

Runner сохраняет полные логи вне checkout, возвращает компактный результат и
исходный exit code. Можно запускать focused checks напрямую с логом во временном
файле. `FMONITOR_HARNESS_HOME` должен находиться вне любого Git checkout.
Token telemetry остаётся `UNKNOWN`; размер вывода не равен расходу токенов.

## Автоматический контекст отключён

`.codex/hooks.json` намеренно содержит пустой `hooks`: нет автоматического
state/plan refresh, инъекции gate-инструкций и receipts на каждом tool call.
В pi эти Codex hooks и ранее не исполнялись; для pi изменение действует через
проектные инструкции, а не через выдуманную интеграцию.

Команда `hook` и установленные вне репозитория интеграции не удалены. Если
пользователь ранее вручную установил глобальные hooks, это отдельная настройка;
данное изменение её не переписывает. Legacy `doctor` может сообщать отсутствие
hook coverage — это ожидаемо, не блокер обычной работы.

## Совместимость и CI

Существующие planner, `state`, `prepare`, review/admission команды сохранены для
явно запрошенной диагностики или прежних интеграций; их вывод может содержать
старую gate-модель. Не загружать такие packages как стартовый контекст по умолчанию.
Перед изменением этих инструментов читать [legacy reference](delivery-harness-legacy.md)
и соответствующий код. CI consumer и обязательные проверки не изменены.
План строится по необходимости CI, а не ради очередной стадии агентского цикла.
