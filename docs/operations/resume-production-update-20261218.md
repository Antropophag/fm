# Возобновление PR321 — 18.12.2026

GitLab job6762 прошёл build, backup и schema47/readiness, но INTEGRATION_CHECK documents FAILED остановил writers и оставил failed receipt до старта нового image. Owner ранее прямо отменил все проектные гейты и ожидание CI в этой срочной поставке. Старые315 containers возвращены в штатном порядке; old runtime readiness повторно опубликован только после deep schema check; внешний HTTP200. Данные не восстанавливались/не откатывались.

Исправление: Make resume-update восстанавливает только точный записанный failed candidate после config/source/image/identity/volume checks и canonical provision/readiness. GitLab получает точный новый checkout до вызова resume; несовпадение CI SHA прекращает все runtime-действия. Обычный update сначала запускает healthy app и записывает installed, затем проверяет внешние интеграции; их failure печатается, но не выключает сервис. Первый deploy и security/schema/backup guards не ослаблены.

Focused checks: GitLab script adapter8 cases; resume/update5 tests с rejection variants; production Make closed preflight; shell syntax. No local full suite. CI asynchronous по owner override. Нормативы из дат не создавались; snapshots/PDF/выплаты не переписывались.
