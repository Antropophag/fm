(() => {
  'use strict';
  document.querySelector('[data-claims-open]')?.addEventListener('click', event => {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const tab = document.getElementById('object-tab-claims');
    if (!tab) return;
    tab.click();
    if (tab.getAttribute('aria-selected') !== 'true') return;
    event.preventDefault();
    tab.focus({preventScroll:true});
    tab.closest('.fm2-object-tabs').scrollIntoView({block:'start'});
  });
  document.querySelectorAll('[data-assess]').forEach(button => {
    const dialog = document.getElementById(button.dataset.assess);
    const form = dialog.querySelector('form');
    const refresh = () => {
      const hide = form.elements.impact.value !== 'yes';
      form.elements.delayDays.disabled = hide;
      form.querySelector('[data-delay-field]').hidden = hide;
    };
    button.addEventListener('click', () => {
      form.reset();
      refresh();
      dialog.showModal();
      dialog.querySelector('.shlz-modal__body').scrollTop = 0;
    });
    form.addEventListener('change', refresh);
    dialog.querySelectorAll('[data-cancel-delay]').forEach(control => {
      control.addEventListener('click', () => dialog.close());
    });
  });
})();

(() => {
  'use strict';
  const form = document.querySelector('[data-selection-picker]');
  if (!form) return;
  const dialog = document.querySelector('[data-installer-dialog]');
  const search = dialog?.querySelector('[data-installer-search]');
  const results = dialog?.querySelector('[data-installer-results]');
  const status = dialog?.querySelector('[data-installer-status]');
  const more = dialog?.querySelector('[data-installer-more]');
  const main = form.querySelector('[data-main-selection]');
  const modal = dialog?.querySelector('[data-modal-selection]');
  const count = dialog?.querySelector('[data-picker-count]');
  if (!dialog || !search || !results || !status || !more || !main) return;

  const selected = new Map();
  let query = '', page = 1, generation = 0, timer = null, request = null, opener = null, retryAppend = false;
  form.querySelectorAll('[data-selected-installer]').forEach(node => selected.set(String(node.dataset.tabId), {
    tabId: String(node.dataset.tabId), fullName: node.dataset.fullName || '', assignments: [],
  }));

  const chip = (item, withInput) => {
    const node = document.createElement('span');
    node.className = 'fm2-picker-chip';
    Object.assign(node.dataset, {selectedInstaller: '', tabId: String(item.tabId), fullName: item.fullName});
    const name = document.createElement('span'); name.textContent = item.fullName;
    const tab = document.createElement('small'); tab.textContent = `№ ${String(item.tabId).padStart(6, '0')}`;
    const remove = document.createElement('button'); remove.type = 'button'; remove.dataset.removeInstaller = '';
    remove.setAttribute('aria-label', `Убрать ${item.fullName}`);
    const removeIcon = document.createElement('img'); removeIcon.src = '/pilot/assets/shlz-icons/close.svg'; removeIcon.alt = ''; remove.append(removeIcon);
    remove.addEventListener('click', () => { selected.delete(String(item.tabId)); renderSelections(); renderChecks(); (withInput ? form.querySelector('[data-dialog-open]') : search)?.focus(); });
    node.append(name, tab, remove);
    if (withInput) { const input = document.createElement('input'); input.type = 'hidden'; input.name = 'installerTabIds[]'; input.value = item.tabId; node.append(input); }
    return node;
  };
  const renderSelections = () => {
    main.replaceChildren(); modal?.replaceChildren();
    if (!selected.size) { const empty = document.createElement('span'); empty.className = 'fm2-picker-selection-empty'; empty.dataset.selectionEmpty = ''; empty.textContent = 'Монтажники ещё не выбраны'; main.append(empty); }
    selected.forEach(item => { main.append(chip(item, true)); modal?.append(chip(item, false)); });
    if (count) count.textContent = `Выбрано: ${selected.size}`;
  };
  const renderChecks = () => results.querySelectorAll('[data-result-id]').forEach(node => {
    const input = node.querySelector('input[type="checkbox"]'); if (input) input.checked = selected.has(String(node.dataset.resultId));
  });
  const workPlural = new Intl.PluralRules('ru');
  const resultNode = item => {
    const id = String(item.tabId), label = document.createElement('label'), input = document.createElement('input');
    label.className = 'fm2-picker-result'; label.dataset.resultId = id;
    input.type = 'checkbox'; input.className = 'shlz-checkbox'; input.checked = selected.has(id);
    const copy = document.createElement('span'), name = document.createElement('strong'), detail = document.createElement('small');
    name.textContent = item.fullName; detail.textContent = `№ ${id.padStart(6, '0')}`;
    copy.append(name, detail);
    if (Array.isArray(item.assignments) && item.assignments.length) {
      const assignments = document.createElement('span'); assignments.className = 'fm2-picker-result-assignments';
      item.assignments.forEach(assignment => {
        const link = document.createElement('a'); link.className = 'shlz-link'; link.href = `/pilot/objects/${assignment.objectId}`;
        const registration = document.createElement('strong'); registration.textContent = assignment.registrationNumber;
        const address = document.createElement('span'); address.textContent = assignment.address;
        link.append(registration, address); assignments.append(link);
      });
      copy.append(assignments);
    }
    if (item.utilization && Number.isInteger(item.utilization.currentWorkCount)) {
      const utilization = document.createElement('small'); utilization.className = 'fm2-picker-result-utilization';
      const current = item.utilization.currentWorkCount;
      const upcoming = Array.isArray(item.utilization.upcomingAssignments) && item.utilization.upcomingAssignments.length
        ? ` · следующее: ${item.utilization.upcomingAssignments[0].registrationNumber}` : '';
      const work = {one: 'текущая работа', few: 'текущие работы'}[workPlural.select(current)] ?? 'текущих работ';
      utilization.textContent = `${current} ${work}${upcoming}`;
      copy.append(utilization);
    }
    label.append(input, copy);
    input.addEventListener('change', () => { if (input.checked) selected.set(id, {...item, tabId: id}); else selected.delete(id); renderSelections(); renderChecks(); });
    return label;
  };
  const load = async append => {
    if (query.length < 2) return;
    request?.abort(); request = new AbortController();
    const requestedQuery = query, requestedPage = page, requestedGeneration = generation;
    retryAppend = append; status.textContent = 'Ищем монтажников…'; more.hidden = true; more.disabled = true;
    try {
      const response = await fetch(`${form.dataset.searchUrl}?q=${encodeURIComponent(requestedQuery)}&page=${requestedPage}`, {credentials: 'same-origin', headers: {Accept: 'application/json'}, signal: request.signal});
      if (!response.ok) throw new Error('search_failed');
      const data = await response.json();
      if (requestedGeneration !== generation || requestedQuery !== query || requestedPage !== page) return;
      if (!append) results.replaceChildren(); data.items.forEach(item => results.append(resultNode(item)));
      status.textContent = results.children.length ? `Показано: ${results.children.length}` : 'Ничего не найдено. Проверьте запрос.';
      more.textContent = 'Показать ещё'; more.hidden = !data.hasMore; more.disabled = false;
    } catch (error) {
      if (error.name === 'AbortError') return;
      if (!append) results.replaceChildren(); status.textContent = 'Не удалось загрузить список. Проверьте связь и повторите поиск.';
      more.textContent = 'Повторить'; more.hidden = false; more.disabled = false;
    }
  };
  search.addEventListener('input', () => {
    clearTimeout(timer); request?.abort(); generation += 1; query = search.value.trim(); page = 1; more.textContent = 'Показать ещё';
    if (query.length < 2) { results.replaceChildren(); more.hidden = true; status.textContent = 'Введите минимум 2 символа'; return; }
    timer = setTimeout(() => load(false), 250);
  });
  form.querySelector('[data-dialog-open]')?.addEventListener('click', event => { opener = event.currentTarget; dialog.showModal(); renderSelections(); search.focus(); });
  dialog.querySelector('[data-dialog-close]')?.addEventListener('click', () => dialog.close());
  dialog.querySelector('[data-dialog-apply]')?.addEventListener('click', () => dialog.close());
  dialog.addEventListener('close', () => opener?.focus());
  more.addEventListener('click', () => { if (more.textContent === 'Повторить') load(retryAppend); else { page += 1; load(true); } });
  renderSelections();
})();

(() => {
  'use strict';
  const form = document.querySelector('[data-original-upload-form]');
  if (!form) return;
  const field = name => form.elements.namedItem(name), fields = form.querySelector('[data-original-fields]');
  const button = form.querySelector('[data-original-submit]'), status = form.querySelector('[data-original-status]'), progress = form.querySelector('[data-original-progress]'), fileInput = field('original');
  const fileDrop = form.querySelector('[data-file-drop]'), fileName = form.querySelector('[data-file-name]');
  if (!button || !status || !fileInput) return;
  let busy = false;
  const renew = () => { if (!busy && field('requestId')) field('requestId').value = crypto.randomUUID(); };
  const readinessMessages = JSON.parse(form.dataset.readinessMessages || '{}');
  const messages = {
    ...readinessMessages,
    future_document_date: 'Дата распоряжения не может быть в будущем.', invalid_appendix_start_date: 'Укажите дату начала работ из приложения к подписанному распоряжению.', appendix_start_date_conflict: 'Дата начала работ отличается от сохранённой. Обновите форму и проверьте оригинал.', replacement_metadata_changed: 'Реквизиты подписанного документа изменились. Для изменений создайте новое распоряжение.', replacement_metadata_unavailable: 'Реквизиты сохранённой редакции недоступны. Без них заменить скан нельзя.', composition_not_confirmed: 'Подтвердите соответствие оригинала выбранному составу.', invalid_command: 'Проверьте обязательные поля.', not_pdf: 'Выберите PDF-файл подписанного оригинала.', invalid_pdf: 'Не удалось прочитать PDF. Выберите корректный файл.', unsafe_pdf: 'PDF содержит недопустимое активное содержимое. Выберите другой файл.', stale_revision: 'Скан уже заменён. Обновите форму перед новой загрузкой.', authorization_denied: 'Недостаточно полномочий для загрузки и открытия работ.', ACCESS_DENIED: 'Недостаточно полномочий для загрузки и открытия работ.', CSRF_INVALID: 'Срок действия формы истёк. Откройте её заново.', REQUEST_TOO_LARGE: 'Размер PDF не должен превышать 20 МиБ.'};
  const metadata = file => ({csrfToken: field('csrfToken').value, requestId: field('requestId').value, mode: field('mode').value,
    appendixStartDate: field('appendixStartDate').value, externalDocumentNumber: field('externalDocumentNumber').value,
    rootOriginalId: field('rootOriginalId').value || null, targetRevisionId: field('targetRevisionId').value || null,
    expectedCurrentRevisionId: field('expectedCurrentRevisionId').value || null, correctionReason: field('correctionReason').value || null,
    originalFilename: file.name});
  const encode = value => { const bytes = new TextEncoder().encode(JSON.stringify(value)); let binary = ''; for (const byte of bytes) binary += String.fromCharCode(byte); return btoa(binary); };
  const disable = value => { if (fields) fields.disabled = value; button.disabled = value; };
  const upload = (file, data, onProgress) => new Promise((resolve, reject) => {
    const request = new XMLHttpRequest();
    request.open('POST', form.action);
    request.responseType = 'json';
    request.withCredentials = true;
    request.setRequestHeader('Content-Type', 'application/pdf');
    request.setRequestHeader('X-CSRF-Token', data.csrfToken);
    request.setRequestHeader('X-FMonitor-Original', encode(data));
    request.upload.addEventListener('progress', event => onProgress(event));
    request.upload.addEventListener('load', () => onProgress({lengthComputable: true, loaded: file.size, total: file.size, complete: true}));
    request.addEventListener('load', () => resolve({status: request.status, value: request.response}));
    request.addEventListener('error', () => reject(new Error('network')));
    request.addEventListener('timeout', () => reject(new Error('timeout')));
    request.addEventListener('abort', () => reject(new Error('abort')));
    request.send(file);
  });
  disable(false);
  fileInput.addEventListener('change', () => { const file = fileInput.files[0]; fileDrop?.classList.toggle('fm2-file-drop--selected', Boolean(file)); if (fileName) fileName.textContent = file ? file.name : 'PDF, не более 20 МиБ'; });
  form.addEventListener('input', renew); form.addEventListener('change', renew);
  form.addEventListener('submit', async event => {
    event.preventDefault(); if (busy || !form.reportValidity()) return;
    const file = fileInput.files[0];
    if (!file) { status.textContent = 'Выберите один PDF-файл.'; return; }
    if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) { status.textContent = messages.not_pdf; return; }
    if (file.size > 20 * 1024 * 1024) { status.textContent = messages.REQUEST_TOO_LARGE; return; }
    const data = metadata(file); busy = true; disable(true); status.textContent = 'Передаём оригинал…'; if (progress) { progress.hidden = false; progress.removeAttribute('value'); } let changedIntent = false, response = null;
    try {
      const received = await upload(file, data, event => { if (event.lengthComputable && event.total > 0) { const percent = Math.min(100, Math.round(event.loaded / event.total * 100)); if (progress) progress.value = percent; status.textContent = event.complete || percent === 100 ? 'Файл передан. Сервер проверяет оригинал…' : `Передаём оригинал: ${percent}%`; } });
      response = {status: received.status}; const value = received.value, accepted = response.status === 201 && value.status === 'accepted', replayed = response.status === 200 && value.status === 'replayed';
      const receipt = value.requestId === data.requestId && value.reasonCode === null && value.retryable === false && typeof value.rootOriginalId === 'string' && typeof value.currentRevisionId === 'string' && Number.isInteger(value.revisionNumber) && value.revisionNumber > 0;
      if ((accepted || replayed) && receipt) { location.assign(form.dataset.returnUrl); return; }
      changedIntent = response.status >= 400 && response.status < 500;
      const pending = response.status === 503 && value.status === 'pending' && value.requestId === data.requestId;
      const openingReasons = {
        control_engineer_not_eligible: 'Закреплённый инженер недоступен или больше не имеет роли инженера строительного контроля. Проверьте его статус и закрепление.',
        control_engineer_required: 'Не подтверждён инженер строительного контроля. Проверьте закрепление инженера.',
        installer_not_employed: 'Не подтверждено трудоустройство монтажника. Проверьте состав и кадровые данные.',
        target_not_current: 'Состав распоряжения уже изменён. Вернитесь в карточку и проверьте актуальное распоряжение.',
        authorization_denied: 'Недостаточно полномочий для открытия работ.'
      };
      if (pending) {
        const readiness = readinessMessages[value.reasonCode];
        const reason = readiness ? readiness + ' Повторите загрузку с тем же файлом и данными.'
          : openingReasons[value.reasonCode] || 'Временно не удалось завершить открытие. Не меняйте файл и данные: повторите загрузку с тем же запросом.';
        status.textContent = 'Оригинал сохранён, работы не открыты. ' + reason;
      } else {
        status.textContent = changedIntent ? (messages[value.reasonCode || value.error] || 'Не удалось сохранить оригинал. Проверьте форму и повторите загрузку.') : 'Не удалось подтвердить сохранение. Повторите загрузку с тем же файлом и данными.';
      }
    } catch {
      changedIntent = Boolean(response && response.status >= 400 && response.status < 500);
      status.textContent = changedIntent ? 'Не удалось сохранить оригинал. Проверьте форму и повторите загрузку.' : 'Результат загрузки неизвестен. Не меняйте файл и данные: повторите с тем же запросом.';
    }
    finally { busy = false; disable(false); if (progress) progress.hidden = true; if (changedIntent) renew(); }
  });
})();
const detailsDialog=document.querySelector('[data-object-details-dialog]');
const detailsTrigger=document.querySelector('[data-object-details-edit]');
if(detailsDialog&&detailsTrigger){
  const detailsForm=detailsDialog.getElementsByTagName('form')[0]||null;
  const persistedValues=new Map();
  if(detailsForm){
    const baseline=JSON.parse(detailsForm.dataset.objectDetailsBaseline||'{}');
    for(const[name,value]of Object.entries(baseline))persistedValues.set(name,[String(value??'')]);
    detailsForm.addEventListener('formdata',event=>{
      for(const[name,values]of persistedValues){
        const current=event.formData.getAll(name);
        if(current.length===values.length&&current.every((value,index)=>value===values[index]))event.formData.delete(name);
      }
    });
  }
  const reset=()=>{
    if(!detailsForm)return;
    for(const[name,values]of persistedValues){
      for(const control of detailsForm.elements)if(control.name===name)control.value=values[0];
      const submitted=[...detailsForm.getElementsByTagName('input')].find(input=>input.type==='hidden'&&input.name===name);
      const root=submitted?.parentElement||null;
      if(!root)continue;
      const buttons=[...root.getElementsByTagName('button')];
      const options=buttons.filter(button=>button.getAttribute('role')==='option'),selected=options.find(option=>option.dataset.value===values[0]);
      for(const option of options)option.setAttribute('aria-selected',String(option===selected));
      const trigger=buttons.find(button=>button.getAttribute('role')==='combobox')||null;
      trigger?.classList.toggle('shlz-select__trigger--selected',Boolean(values[0]));
      const valueNode=trigger?.firstElementChild;
      if(valueNode&&selected)valueNode.textContent=selected.textContent.trim();
    }
  };
  const close=()=>{reset();detailsDialog.close();};
  detailsForm?.addEventListener('submit',event=>{
    // Constructing FormData runs the same unchanged-field filter as the actual POST.
    const patch=new FormData(detailsForm);
    for(const name of persistedValues.keys())if(patch.has(name))return;
    event.preventDefault();
    close();
  });
  detailsTrigger.addEventListener('click',()=>{
    detailsDialog.showModal();
    detailsDialog.querySelector('.shlz-modal__body').scrollTop = 0;
  });
  detailsDialog.querySelector('[data-object-details-close]')?.addEventListener('click',close);
  detailsDialog.querySelector('[data-object-details-cancel]')?.addEventListener('click',close);
  detailsDialog.addEventListener('click',event=>{if(event.target===detailsDialog)close();});
  detailsDialog.addEventListener('cancel',event=>{event.preventDefault();close();});
  if(detailsDialog.hasAttribute('data-object-details-invalid')){detailsDialog.showModal();detailsDialog.querySelector('[aria-invalid="true"]')?.focus();}
}

const completionWarning = 'Результат сохранения не подтверждён. Проверьте актуальные документы перед повторной отправкой.';
const activeCompletionForms = new WeakSet();
const completionLocation = new URL(window.location.href);
if (completionLocation.searchParams.get('completionRefresh') === '1') {
  completionLocation.searchParams.delete('completionRefresh');
  window.history.replaceState(null, '', completionLocation);
}
const unlockCompletionForm = form => {
  activeCompletionForms.delete(form);
  for (const button of form.querySelectorAll('button[type="submit"], input[type="submit"]')) button.disabled = false;
};
const showUnknownCompletionResult = form => {
  let message = form.querySelector('[data-completion-unknown]');
  if (!message) {
    message = document.createElement('p');
    message.className = 'fm2-completion-error';
    message.dataset.completionUnknown = '';
    message.setAttribute('role', 'alert');
    form.prepend(message);
  }
  message.textContent = completionWarning;
  unlockCompletionForm(form);
};
document.addEventListener('submit', async event => {
  const form = event.target.closest?.('form[data-completion-form]');
  if (!form) return;
  event.preventDefault();
  if (activeCompletionForms.has(form)) return;
  activeCompletionForms.add(form);
  for (const button of form.querySelectorAll('button[type="submit"], input[type="submit"]')) button.disabled = true;
  try {
    const body = new URLSearchParams();
    for (const [name, value] of new FormData(form)) if (typeof value === 'string') body.append(name, value);
    const response = await fetch(form.getAttribute('action'), {
      method: 'POST', body, credentials: 'same-origin',
      headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'}, redirect: 'follow',
    });
    if (response.redirected && response.ok) {
      const destination = new URL(response.url, window.location.href);
      destination.hash = 'completion';
      const sameDocument = destination.origin === window.location.origin
        && destination.pathname === window.location.pathname
        && destination.search === window.location.search;
      if (sameDocument) destination.searchParams.set('completionRefresh', '1');
      window.location.assign(destination.href);
      return;
    }
    const type = response.headers.get('content-type') || '';
    if (![409, 422].includes(response.status) || !type.toLowerCase().includes('text/html')) {
      showUnknownCompletionResult(form); return;
    }
    const parsed = new DOMParser().parseFromString(await response.text(), 'text/html');
    const replacement = parsed.querySelector('#completion');
    const current = document.querySelector('#completion');
    if (!replacement || !current) { showUnknownCompletionResult(form); return; }
    current.replaceWith(replacement);
    globalThis.fm2EnhanceDatePickers?.(replacement);
    const panel = replacement.closest('[role="tabpanel"]');
    const tab = panel?.id ? document.querySelector(`[aria-controls="${CSS.escape(panel.id)}"]`) : null;
    if (panel && tab) {
      for (const sibling of panel.parentElement.querySelectorAll(':scope > [role="tabpanel"]')) sibling.hidden = sibling !== panel;
      for (const candidate of tab.parentElement.querySelectorAll('[role="tab"]')) {
        candidate.setAttribute('aria-selected', candidate === tab ? 'true' : 'false');
        candidate.tabIndex = candidate === tab ? 0 : -1;
      }
    }
    const target = replacement.querySelector('[data-completion-focus="true"]');
    target?.scrollIntoView({block: 'center'});
    target?.focus({preventScroll: true});
  } catch {
    showUnknownCompletionResult(form);
  }
});

(() => {
  const comment = document.querySelector('details#object-comment');
  if (!comment) return;
  const reveal = () => { if (location.hash === '#object-comment') comment.open = true; };
  reveal();
  addEventListener('hashchange', reveal);
})();
