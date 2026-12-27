(() => {
  'use strict';
  const pageSize = 50;
  const path = '/pilot/construction-control';
  const date = value => value ? String(value).slice(0, 10).split('-').reverse().join('.') : '';

  function rowFor(item, documentItem, sourceCopy) {
    const row = document.createElement('tr');
    row.className = 'fm2-control-row';
    row.dataset.controlRow = '';
    row.dataset.objectId = String(item.objectId);
    row.dataset.completed = String(item.completed);
    row.innerHTML = `<td class="fm2-object-cell"><div class="fm2-control-identity">
      <span class="fm2-control-address"></span><span class="fm2-control-reg"></span>
      <span class="fm2-shipment-status"></span></div><div class="fm2-control-responsible"></div>
      <small data-offline-source></small></td><td data-offline-activity></td>
      <td class="fm2-control-actions fm2-shipment-cell" aria-label="Действия доступны после подключения"></td><td data-engineer></td><td class="fm2-row-action"></td>`;
    const address = row.querySelector('.fm2-control-address');
    address.textContent = item.address;
    const numbers = row.querySelector('.fm2-control-reg');
    for (const label of [item.entrance && `Подъезд ${item.entrance}`, `Рег. № ${item.registrationNumber || '—'}`,
      item.factoryNumber && item.factoryNumber !== '0' ? `Зав. № ${item.factoryNumber}` : 'Заводской номер не указан']) {
      if (!label) continue;
      const span = document.createElement('span');
      span.textContent = label;
      numbers.append(span);
    }
    const shipment = row.querySelector('.fm2-shipment-status');
    const shipped = item.fullShipmentDate || item.firstShipmentDate;
    row.firstElementChild.dataset.shipmentState = item.fullShipmentDate ? 'full' : shipped ? 'partial' : 'unknown';
    if (shipped) {
      shipment.title = `${item.fullShipmentDate ? 'Полностью' : 'Частично'} отгружен, ${date(shipped)}`;
      shipment.setAttribute('aria-label', shipment.title);
      shipment.innerHTML = '<span class="fm2-shipment-icon-stack" aria-hidden="true"><img class="fm2-shipment-icon" src="/pilot/assets/shlz-icons/delivery-box.svg" alt=""></span>';
    }
    const engineer = item.engineer || ('engineer' in item ? 'Инженер не назначен' : 'Нет сохранённых данных');
    row.querySelector('[data-engineer]').textContent = engineer;
    row.querySelector('.fm2-control-responsible').textContent = engineer;
    row.querySelector('[data-offline-activity]').textContent = item.completed ? 'Завершён · только просмотр' : date(item.activity) || 'Нет сохранённых данных';
    const source = row.querySelector('[data-offline-source]');
    if (!documentItem) {
      source.textContent = 'Для открытия чек-листа нужна сеть';
      return row;
    }
    row.dataset.offlineObject = '';
    source.textContent = sourceCopy(documentItem);
    const link = document.createElement('a');
    link.href = documentItem.checklistUrl;
    link.className = 'fm2-control-address';
    link.textContent = address.textContent;
    address.replaceWith(link);
    const rail = link.cloneNode(false);
    rail.className = 'fm2-control-checklist-rail';
    rail.setAttribute('aria-label', 'Открыть чек-лист');
    rail.innerHTML = '<img src="/pilot/assets/shlz-icons/chevron-right-duo.svg" alt="">';
    row.lastElementChild.append(rail);
    return row;
  }

  function pagination(current, pages, url, change) {
    const nav = document.createElement('nav');
    nav.className = 'shlz-pagination';
    nav.setAttribute('aria-label', 'Страницы стройконтроля');
    const list = document.createElement('ul');
    list.className = 'shlz-pagination__list';
    nav.append(list);
    const append = (page, label, rel) => {
      const li = document.createElement('li');
      const link = document.createElement(page ? 'a' : 'span');
      link.className = 'shlz-pagination__item';
      link.textContent = label;
      if (page) {
        link.href = url(page);
        if (rel) link.rel = rel;
        if (page === current) link.setAttribute('aria-current', 'page');
        link.addEventListener('click', event => {
          if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
          event.preventDefault();
          change(page);
        });
      }
      li.append(link);
      list.append(li);
    };
    if (current > 1) append(current - 1, 'Назад', 'prev');
    let last = 0;
    for (const page of new Set([1, current - 1, current, current + 1, pages])) {
      if (page < 1 || page > pages) continue;
      if (page > last + 1) append(null, '…');
      append(page, String(page));
      last = page;
    }
    if (current < pages) append(current + 1, 'Далее', 'next');
    return nav;
  }

  globalThis.FMonitorOfflineQueue = function render(shell, managed, sourceCopy, userId) {
    const form = shell.querySelector('[data-control-filter-form]');
    const {query, ownership, completed} = form.elements;
    const list = shell.querySelector('[data-offline-list]');
    const summary = shell.querySelector('[data-list-summary]');
    const empty = shell.querySelector('[data-control-empty]');
    const documents = new Map(managed.items.map(item => [Number(item.objectId), item]));
    const index = new Map((managed.registry?.rows || []).map(item => [item.objectId, item]));
    // Older prepared sets and protected substitutions must remain reachable even without an index.
    for (const [id, item] of documents) {
      const metadata = index.get(id);
      index.set(id, {...metadata, ...item, mine: item.source === 'own' || metadata?.mine === true});
    }
    const all = [...index.values()];
    const url = page => `${path}?${new URLSearchParams({ownership: ownership.value, query: query.value,
      completed: completed.checked ? '1' : '0', page})}`;
    function apply(requested = 1, mode = 'replaceState') {
      const scoped = all.filter(item => ownership.value === 'all' || item.mine);
      const ids = new Set(globalThis.FMonitorAddressSearch.ids(scoped.map(item => ({
        id: String(item.objectId), address: String(item.address || ''), entrance: String(item.entrance ?? ''),
        extra: [String(item.registrationNumber ?? ''), String(item.factoryNumber ?? '')],
      })), query.value));
      const found = scoped.filter(item => ids.has(String(item.objectId)) && (completed.checked || !item.completed));
      const pages = Math.max(1, Math.ceil(found.length / pageSize));
      const page = Math.min(pages, Math.max(1, Number.isSafeInteger(requested) ? requested : 1));
      const visible = found.slice((page - 1) * pageSize, page * pageSize);
      list.replaceChildren(...visible.map(item => rowFor(item, documents.get(Number(item.objectId)), sourceCopy)));
      summary.dataset.total = String(found.length);
      summary.textContent = `Показано ${visible.length} из ${found.length}`;
      summary.parentNode.querySelector('nav')?.remove();
      if (pages > 1) summary.after(pagination(page, pages, url, next => {
        apply(next, 'pushState');
        list.closest('.fm2-control-surface').focus({preventScroll: true});
        window.scrollTo(0, 0);
      }));
      empty.hidden = found.length > 0;
      const hidden = scoped.length && !query.value.trim() && !completed.checked && scoped.every(item => item.completed);
      empty.querySelector('strong').textContent = hidden ? 'Завершённые объекты скрыты' : 'Объекты не найдены';
      empty.querySelector('span').textContent = hidden ? 'Включите показ завершённых объектов.' :
        scoped.length ? 'Измените запрос или сбросьте фильтры.' : 'Проверьте раздел «Все» или подключитесь к сети для обновления.';
      if (mode) history[mode](null, '', url(page));
    }
    function restore() {
      const params = new URLSearchParams(location.search);
      ownership.value = params.get('ownership') === 'all' ? 'all' : 'mine';
      query.value = params.get('query') || '';
      completed.checked = params.get('completed') === '1';
      apply(Number(params.get('page')), null);
    }
    query.addEventListener('input', () => apply());
    form.addEventListener('change', event => { if (event.target !== query) apply(); });
    form.addEventListener('submit', event => { event.preventDefault(); apply(); });
    form.querySelector('[data-clear-filters]').addEventListener('click', () => {
      form.reset(); apply(); query.focus();
    });
    window.addEventListener('popstate', restore);
    // A VPN can recover without a browser online event. Never reload solely on a timer:
    // first verify that the server sees the same account, not a captive portal or login page.
    let checking = false, retry, delay = 2000;
    async function reconnect() {
      if (checking || shell.hidden || document.hidden) return;
      checking = true;
      clearTimeout(retry);
      try {
        const response = await fetch('/pilot/session-context', {
          cache: 'no-store', credentials: 'same-origin', headers: {Accept: 'application/json'},
          signal: AbortSignal.timeout(5000),
        });
        if (response.redirected || [401, 403].includes(response.status)) {
          location.replace(location.href);
          return;
        }
        if (response.ok && response.headers.get('content-type')?.includes('application/json')) {
          const session = await response.json();
          if (session.ok && !shell.hidden) {
            if (session.userId !== userId) shell.hidden = true;
            location.replace(location.href);
            return;
          }
        }
      } catch { /* The local queue remains usable. */ }
      finally { checking = false; }
      delay = Math.min(60000, delay * 2);
      retry = setTimeout(reconnect, delay);
    }
    window.addEventListener('online', reconnect);
    document.addEventListener('visibilitychange', reconnect);
    retry = setTimeout(reconnect, delay);
    restore();
  };
})();
