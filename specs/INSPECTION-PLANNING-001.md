# INSPECTION-PLANNING-001

Версия 0.1, 2026-09-24. Issue #14.

## Простыми словами

Инженер стройконтроля или Руководитель ФКР планирует дату выезда по доступному объекту. По контракту `personal-control-objects` каждый инженер может планировать свой выезд независимо от коллег; перенос и отмена не требуют причины. Yii-интерфейс, календарь и очередь доставляются зависимой issue #255.

## 1. Актор и публичный seam

Актор — активный пользователь с exact capability `inspection.schedule`. На своём объекте действует прежнее право планирования. На чужом объекте активному инженеру с ролью `construction_control_engineer` дополнительно нужны `construction_control.read` и видимость объекта в очереди. Создание плана добавляет такой объект в личный список в той же транзакции. В текущем пилоте только exact активные роли `manager` и canonical `fkr_operator`, одновременно имеющие exact `objects.read`, получают planning scope всех eligible объектов. Eligible объект находится в active state `working`, `needs_assignment_change`, `needs_assignment_order` или `assignment_order_prepared` и имеет однозначное current native control-engineer assignment; выезд для открытия ещё не открытого объекта является инспекцией и планируется тем же seam. Наличие строки assignment order не является prerequisite для импортированного активного объекта. Публичный seam — единый application owner команд create/reschedule/cancel и чтения плана по объекту и владельцу. Capability, read permission и актуальный object scope повторно проверяются непосредственно перед записью.

Команда принимает object identity, opaque request identity, expected version и для create/reschedule strict дату `YYYY-MM-DD`, не раньше server today `Europe/Moscow`. Владелец персонального плана определяется сервером по инженеру из сессии. Руководитель или оператор ФКР без роли инженера планирует для закреплённого инженера. Автор события хранится отдельно.

## 2. Состояние и история

На пару объект–инженер приходится не более одного current plan с датой today/future. Create, reschedule и cancel атомарно добавляют immutable events с actor/server time; reschedule сохраняет old/new date, cancel не требует причины. Идентичный replay возвращает исходный результат без event; reuse request identity для другого intent отклоняется. Конкурирующие записи для одного владельца дают одного победителя, stale action не пишет facts.

Смена инженера не меняет план. Прошедший план перестаёт быть current только как read-time классификация и не создаёт outcome, missed status, checklist/progress/evidence fact. После него допустим новый будущий план.

## 3. Canonical current-plan read

Чтение редактируемого плана возвращает по объекту и владельцу либо отсутствие current plan, либо exact plan identity, current date и version. После reschedule возвращается только новая дата; после cancel и после завершения календарного дня возвращается отсутствие current plan. Чтение не выполняет DML и не создаёт outcome. Issue #255 обязана использовать этот seam, а не интерпретировать event tables самостоятельно.

Календарь, карточка и очередь показывают все доступные актуальные планы с именами инженеров и датами из общей проекции событий, без отменённых планов и технических дат. Инженер меняет только собственный план. Retired `rapid-pilot` не является production target.

## 4. Rejections и fail-closed

Отсутствующая capability, объект вне current scope, stale version/request conflict, malformed/past date и несовместимая schema отклоняются без partial writes или disclosure. Runtime command/read paths не создают и не ремонтируют schema.

## 5. Acceptance matrix

- **A1:** два инженера могут независимо планировать на одном доступном объекте; exact `manager`/`fkr_operator` с `inspection.schedule` + `objects.read` — для любого eligible объекта global pilot scope; смена инженера сохраняет identity/date.
- **A2:** create/reschedule/cancel без причины сохраняют append-only actor/time history; replay/concurrency детерминированы.
- **A3:** current-plan read и existing Yii calendar compatibility adapter детерминированно отражают create/reschedule/cancel/past-date без DML или stale storage dates.
- **A4:** past plan не становится фактом результата/нарушения и не меняет checklist, progress или evidence.
- **A5:** canonical additive migration сохраняет ids/history, fail closed на нескольких future/current legacy rows и исключает runtime DDL.

## 6. Non-goals

Не входят Yii routes/views/assets, кнопки/dialog, calendar/queue presentation, today-priority/pagination (issue #255), контроль исполнения, результат или пропуск выезда, причины, персональный календарь инженера, cadence/уведомления, inspection evidence/checklist/progress writers, #45, merge и deployment.
