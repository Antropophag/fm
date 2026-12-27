(() => {
  "use strict";
  const e = document.querySelector("[data-control-queue]");
  if (!e) return;
  const o = e.querySelector("[data-control-search]"),
    s = e.querySelector("[data-show-completed]"),
    r = "fm2-control-queue",
    n = [...e.querySelectorAll('input[type="radio"][name="ownership"]')],
    a = () => {
      try {
        sessionStorage.setItem(r, JSON.stringify({ scrollY: window.scrollY }));
      } catch {}
    };
  try {
    const e = JSON.parse(sessionStorage.getItem(r) || "null");
    e && requestAnimationFrame(() => scrollTo(0, Number(e.scrollY) || 0));
  } catch {}
  async function showLocalStatus(root) {
    const pending =
        (await globalThis.FMonitorField?.pending(Number(e.dataset.userId))) ||
        {},
      o = new Map(
        Object.entries(pending.objects || {}).map(([id, value]) => [
          id,
          Array.isArray(value.statuses) ? value.statuses : [],
        ]),
      );
    for (const e of root.querySelectorAll('[data-control-row]')) {
      const t = e.querySelector("[data-local-sync]");
      if (!t) continue;
      const s = o.get(e.dataset.objectId) || [],
        r = s.some((e) => ["conflict", "rejected"].includes(e))
          ? "blocked"
          : s.includes("retryable_error")
            ? "retryable"
            : s.includes("sending")
              ? "sending"
              : s.length
                ? "queued"
                : "synced",
        n = {
          synced: "Синхронизировано",
          queued: "Ожидает отправки",
          sending: "Отправляется",
          retryable: "Ошибка связи — можно повторить",
          blocked: "Конфликт или операция отклонена",
        }[r];
      ((t.dataset.state = r),
        t.setAttribute("aria-label", n),
        (t.querySelector(".fm2-visually-hidden").textContent = n));
    }
  }
  const p = e.querySelector("[data-control-filter-form]");
  // A server-filtered search reloads the page; retain only its one-shot input focus.
  const focusKey = `${r}:search:${e.dataset.userId}`;
  let timer,
    composing = false;
  const forgetFocus = () => {
    try {
      sessionStorage.removeItem(focusKey);
    } catch {}
  };
  const rememberFocus = () => {
    if (document.activeElement !== o) {
      forgetFocus();
      return;
    }
    try {
      sessionStorage.setItem(
        focusKey,
        JSON.stringify({
          path: new URL(p.action, location.href).pathname,
          query: o.value.trim(),
          ownership:
            p.querySelector('input[name="ownership"]:checked')?.value || "mine",
          completed: s.checked,
          start: o.selectionStart,
          end: o.selectionEnd,
          direction: o.selectionDirection,
          at: Date.now(),
        }),
      );
    } catch {}
  };
  const restoreFocus = () => {
    o.disabled = false;
    try {
      const saved = JSON.parse(sessionStorage.getItem(focusKey) || "null");
      forgetFocus();
      const params = new URL(location.href).searchParams;
      if (
        !saved ||
        saved.path !== location.pathname ||
        Date.now() - saved.at > 30000 ||
        Date.now() < saved.at ||
        saved.query !== o.value.trim() ||
        saved.query !== (params.get("query") || "").trim() ||
        saved.ownership !== (params.get("ownership") || "mine") ||
        saved.completed !== (params.get("completed") === "1")
      )
        return;
      o.focus({ preventScroll: true });
      if (Number.isInteger(saved.start) && Number.isInteger(saved.end))
        o.setSelectionRange(saved.start, saved.end, saved.direction || "none");
    } catch {}
  };
  const submit = () => {
    clearTimeout(timer);
    p.requestSubmit();
  };
  const surface = e.querySelector('.fm2-control-surface');
  const dialog = document.querySelector('[data-inspection-dialog]');
  const removal = document.querySelector('[data-personal-dialog]');
  const personalFocusKey = `${r}:personal:${e.dataset.userId}`;
  const message = e.querySelector('[data-personal-message]');
  if (message) {
    let target;
    try {
      const formId = sessionStorage.getItem(personalFocusKey);
      sessionStorage.removeItem(personalFocusKey);
      target = document.getElementById(formId)?.querySelector('.fm2-control-personal-action');
    } catch {}
    (target || message).focus();
  }
  e.addEventListener('submit', event => {
    if (!event.target.matches('[data-personal-form]')) return;
    clearTimeout(timer);
    cancelRead();
    try { sessionStorage.setItem(personalFocusKey, event.target.id); } catch {}
  });
  e.addEventListener('click', event => {
    const trigger = event.target.closest('[data-confirm-removal]');
    if (!trigger) return;
    clearTimeout(timer);
    cancelRead();
    const row = trigger.closest('[data-control-row]');
    removal.querySelector('[data-personal-address]').textContent = row.querySelector('.fm2-control-address').textContent;
    removal.querySelector('[data-personal-date]').textContent = trigger.dataset.confirmRemoval;
    removal.querySelector('[data-personal-remove]').setAttribute('form', trigger.form.id);
    removal.addEventListener('close', () => trigger.focus(), {once: true});
    removal.showModal();
  });
  removal?.querySelector('[data-personal-keep]').addEventListener('click', () => removal.close());
  let pendingRead;
  let rendered = location.pathname + location.search;
  const canRefresh = () => surface && navigator.onLine && !e.hidden &&
    !document.querySelector('[data-field-identity-alert]') && !dialog?.open && !removal?.open &&
    !dialog?.hasAttribute('data-inspection-failed') && globalThis.FMonitorField?.pending;
  function cancelRead() {
    pendingRead?.abort();
    pendingRead = null;
    surface?.removeAttribute('aria-busy');
  }
  async function refresh(url, paging) {
    cancelRead();
    const request = pendingRead = new AbortController();
    surface.setAttribute('aria-busy', 'true');
    try {
      await globalThis.FMonitorFieldLifecycle?.ready;
      if (request.signal.aborted || !canRefresh()) return;
      const response = await fetch(url, {signal:request.signal, cache:'no-store', redirect:'manual'});
      if (!response.ok || !response.headers.get('content-type')?.startsWith('text/html')) throw new Error('Queue unavailable');
      const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
      const queue = doc.querySelector('[data-control-queue]');
      const next = queue?.querySelector('.fm2-control-surface');
      const nextDialog = doc.querySelector('[data-inspection-dialog]');
      const links = root => [...root.querySelectorAll('.fm2-primary-nav a')].map(a=>a.getAttribute('href')).join('\n');
      if (!e.dataset.userId || queue?.dataset.userId !== e.dataset.userId || !next?.querySelector('[data-list-summary]') ||
          links(doc) !== links(document) || Boolean(dialog) !== Boolean(nextDialog)) throw new Error('Queue context changed');
      if (request.signal.aborted || !canRefresh()) return;
      // Read local markers before showing rows. A filter must not start another sync.
      await showLocalStatus(next);
      if (request.signal.aborted || !canRefresh()) return;
      if (dialog) {
        for (const name of ['ownership', 'query', 'completed']) {
          const selector = `input[name="${name}"]`;
          dialog.querySelector(selector).value = nextDialog.querySelector(selector).value;
        }
      }
      if (url.href !== location.href) history.pushState(null, '', url);
      rendered = location.pathname + location.search;
      surface.replaceChildren(...next.childNodes);
      surface.scrollLeft = 0;
      if (paging) {
        surface.focus({preventScroll:true});
        window.scrollTo(0, 0);
      }
    } catch {
      if (!request.signal.aborted && !e.hidden && !document.querySelector('[data-field-identity-alert]')) {
        rememberFocus();
        location.assign(url);
      }
    } finally {
      if (request === pendingRead) cancelRead();
    }
  }
  p.addEventListener('submit', event => {
    clearTimeout(timer);
    cancelRead();
    if (event.defaultPrevented) return;
    if (!canRefresh()) return rememberFocus();
    const url = new URL(p.action);
    url.search = new URLSearchParams(new FormData(p));
    event.preventDefault();
    forgetFocus();
    refresh(url, false);
  });
  p.addEventListener('input', cancelRead);
  document.addEventListener('click', event => {
    const link = event.target.closest?.('a[href]');
    if (link || event.target.closest?.('[data-inspection-action]')) cancelRead();
    if (!link || !surface?.contains(link) || !link.matches('.shlz-pagination a') || !canRefresh() ||
        event.defaultPrevented || event.button || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ||
        link.target || link.origin !== location.origin || link.pathname !== location.pathname) return;
    const url = new URL(link.href);
    const values = new FormData(p);
    if (['ownership','completed','query'].some(key => (values.get(key) || '') !== (url.searchParams.get(key) || ''))) return;
    event.preventDefault();
    refresh(url, true);
  });
  window.addEventListener('pagehide', cancelRead);
  window.addEventListener('popstate', () => {
    cancelRead();
    if (rendered !== location.pathname + location.search) location.reload();
  });
  p.addEventListener("formdata", (event) => {
    if (o.value.trim() === "") event.formData.delete(o.name);
  });
  o.addEventListener("input", () => {
    clearTimeout(timer);
    if (o.dataset.searchSuggestionsReady === "true") return;
    if (!composing) timer = setTimeout(submit, 350);
  });
  o.addEventListener("compositionstart", () => {
    composing = true;
    clearTimeout(timer);
  });
  o.addEventListener("compositionend", () => {
    composing = false;
    clearTimeout(timer);
    if (o.dataset.searchSuggestionsReady === "true") return;
    timer = setTimeout(submit, 350);
  });
  s.addEventListener("change", submit);
  n.forEach((input) => input.addEventListener("change", submit));
  e.querySelector("[data-clear-filters]")?.addEventListener("click", () => {
    clearTimeout(timer);
    o.value = "";
    s.checked = false;
    n[0].checked = true;
    submit();
  });
  restoreFocus();
  e.addEventListener("click", (event) => {
    event.target.closest('a[href*="/checklist"]') && a();
  });
  let lifecycleRun = null;
  const runLifecycle = () => {
    if (lifecycleRun) return lifecycleRun;
    lifecycleRun = (async () => {
      try {
        if (globalThis.FMonitorFieldLifecycle?.ready)
          await globalThis.FMonitorFieldLifecycle.ready;
        if (e.hidden || document.querySelector("[data-field-identity-alert]"))
          return;
        await globalThis.FMonitorField?.syncPending(Number(e.dataset.userId));
        await showLocalStatus(e);
      } catch (error) {
        const identityClosed =
          /уч[её]тная запись|войдите снова|очередь остановлена|сесс/i.test(
            String(error?.message || ""),
          );
        if (identityClosed) e.hidden = true;
      }
    })().finally(() => {
      lifecycleRun = null;
    });
    return lifecycleRun;
  };
  window.addEventListener("pageshow", () => {
    o.disabled = false;
    runLifecycle();
  });
  window.addEventListener("online", runLifecycle);
  window.addEventListener("focus", runLifecycle);
  document.addEventListener("visibilitychange", () => {
    if (document.visibilityState === "visible") runLifecycle();
  });
  runLifecycle();
})();
