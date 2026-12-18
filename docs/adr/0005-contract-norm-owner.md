---
status: accepted
---
# Один владелец договорного норматива из адресного перечня

По решению владельца16.12.2026 норматив — отдельный факт договора, а не производная плановых дат. `InstallationProcess::ContractNormApplication::record` является единственным публичным владельцем его принятия; SQL хранится в `MariaDbContractNormStore`, чтение общей доказательной цепочки — в `MariaDbContractNormReader`. Console/import adapter только валидирует транспорт и вызывает owner; PDF, карточка и новые расчёты читают один факт и сохраняют его происхождение.

Выбрана существующая append-only `fm2_process_events` с отдельным типом `contract_norm_recorded`, версией/предшественником, request fingerprint и источником AP. Это избегает параллельной редактируемой колонки и новой схемы при сохранении истории и существующего backup; цена — необходимость проверять целостность цепочки и сериализовать изменения по делу. Старые PDF, снимки расчётов и выплаты не переписываются.

После независимого architecture review baseline получает ровно `app/InstallationProcess/ContractNormApplication.php::record`. SQL/dependency/DDL исключения не расширяются. Прикладной facade использует фабрику SQL-адаптера; новые прямые конструкции MariaDb в application-модуле не добавляются. При отсутствии/повреждении факта нет fallback к плановым датам и нет допуска нового PDF/расчёта.

Независимый sol/low architecture review16.12.2026 APPROVED ровно эту топологию и регистрацию record (evidence вне Git: hritov-templates-20261216/architecture-review-result.txt). Это не одобрение реализации, SQL или тестов; их final review обязателен.
