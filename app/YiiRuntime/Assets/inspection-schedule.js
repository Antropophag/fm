import { DatePickerController } from "/pilot/assets/shlz-behaviors.js";

function mountInspection(signal) {
  const dialog = document.querySelector("[data-inspection-dialog]");
  if (!dialog) return;
  signal?.addEventListener('abort', () => picker?.destroy());
  const form = dialog.querySelector("[data-inspection-form]"),
    dateHost = form.querySelector("[data-inspection-date-picker]"),
    picker = dateHost
      ? new DatePickerController(dateHost, {
      mode: "single",
      label: "Дата инспекции",
      calendarLabel: "Календарь даты инспекции",
      name: "inspectionDate",
      value: dateHost.dataset.value,
      visibleMonth: dateHost.dataset.value?.slice(0, 7),
      required: true,
      locale: "ru-RU",
        })
      : null,
    date = picker?.field.formInput || form.querySelector("[name=inspectionDate]"),
    visibleDate = picker?.field.input || form.querySelector('.shlz-date-field__input') || date,
    dateContainer = dateHost || date?.closest("[data-native-date-fallback]"),
    action = form.querySelector("[name=action]"),
    plan = form.querySelector("[name=planId]"),
    version = form.querySelector("[name=expectedVersion]"),
    request = form.querySelector("[name=requestId]"),
    title = dialog.querySelector("[data-inspection-title]"),
    submit = dialog.querySelector("[data-inspection-submit]"),
    cancel = dialog.querySelector("[data-inspection-cancel]");
  const hint = dialog.querySelector('[data-inspection-hint]');
  const scheduleHint = hint.textContent;
  let trigger = null,
    lastAction = "";
  const labels = {
    create: ["Запланировать инспекцию", "Запланировать"],
    reschedule: ["Перенести инспекцию", "Перенести"],
    cancel: ["Отменить инспекцию", "Отменить"],
  };
  const showDate = (shown) => {
    hint.textContent = shown ? scheduleHint : 'Подтвердите отмену запланированной инспекции.';
    if (dateContainer) dateContainer.hidden = !shown;
    if (picker) picker.setDisabled(!shown);
    else if (date) date.disabled = !shown;
  };
  const focusDate = () => visibleDate.focus({ preventScroll: true });
  const open = (button) => {
    const command = button.dataset.inspectionAction || "create";
    trigger = button;
    form.action =
      "/pilot/construction-control/objects/" +
      button.dataset.inspectionObjectId +
      "/inspection-plan";
    action.value = command;
    plan.value = button.dataset.planId || "";
    version.value = button.dataset.planVersion || "0";
    if (lastAction !== command || date.value === "") {
      const value = button.dataset.inspectionDate || "";
      if (picker) picker.field.setValue(value);
      else date.value = value;
    }
    lastAction = command;
    request.value = crypto.randomUUID();
    showDate(command !== "cancel");
    title.textContent = labels[command][0];
    submit.textContent = labels[command][1];
    cancel.hidden = command !== "reschedule";
    dialog.showModal();
    (command === "cancel" ? submit : visibleDate).focus({ preventScroll: true });
    requestAnimationFrame(() =>
      (command === "cancel" ? submit : visibleDate).focus({ preventScroll: true }),
    );
  };
  function activateInspection(event) {
    const button = event.target.closest?.('[data-inspection-action]');
    if (!button || button.disabled || event.defaultPrevented) return;
    if (event.type === 'keydown' && !['Enter', ' '].includes(event.key)) return;
    event.preventDefault();
    open(button);
  }
  document.addEventListener('click', activateInspection, {signal});
  document.addEventListener('keydown', activateInspection, {signal});
  document.addEventListener("click", (event) => {
    const button = event.target.closest?.("[data-inspection-schedule]");
    if (!button || button.disabled) return;
    trigger = button;
    form.action =
      "/pilot/objects/" + button.dataset.objectId + "/inspection-schedule";
    dialog.showModal();
    focusDate();
  }, {signal});
  const close = () => {
    dialog.close();
    trigger?.focus();
  };
  dialog
    .querySelectorAll("[data-inspection-close]")
    .forEach((button) => button.addEventListener("click", close));
  cancel?.addEventListener("click", () => {
    action.value = "cancel";
    showDate(false);
    title.textContent = labels.cancel[0];
    submit.textContent = labels.cancel[1];
    cancel.hidden = true;
    request.value = crypto.randomUUID();
    submit.focus({ preventScroll: true });
  });
  dialog.addEventListener("cancel", (event) => {
    event.preventDefault();
    close();
  });
  dialog.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && !event.defaultPrevented && !dialog.querySelector('.shlz-date-field__trigger[aria-expanded="true"]')) {
      event.preventDefault();
      close();
    }
  });
  if (dialog.hasAttribute("data-inspection-failed")) {
    lastAction = action.value;
    showDate(action.value !== "cancel");
    title.textContent = labels[action.value]?.[0] || labels.create[0];
    submit.textContent = labels[action.value]?.[1] || labels.create[1];
    cancel.hidden = action.value !== "reschedule";
    dialog.showModal();
    queueMicrotask(() =>
      (action.value === "cancel" ? submit : visibleDate).focus(),
    );
  }
  form.addEventListener("submit", () => {
    submit.disabled = true;
  });
  form.addEventListener("keydown", (event) => {
    if (event.key === "Enter" && event.target === visibleDate && !submit.disabled) {
      event.preventDefault();
      form.requestSubmit(submit);
    }
  });
}
if (globalThis.fm2Screens) fm2Screens.register('inspection-schedule.js', mountInspection);
else mountInspection();
