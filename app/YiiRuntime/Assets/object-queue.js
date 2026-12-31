// Keep the live search controls and dialog. Only the server determines the rows.
function mountQueue(signal = new AbortController().signal) {
const directory = location.pathname === '/pilot/installers';
const address = location.pathname === '/pilot/address-register';
const hasSummary = directory || location.pathname === '/pilot/completion-register';
const formSelector = address ? '.fm2-register-search' : hasSummary ? 'form.fm2-user-toolbar' : '.fm2-object-filters';
const resultSelector = address ? '.fm2-register-table-scroll, .fm2-register-empty' : '.shlz-table-wrap, .fm2-queue-empty, .shlz-table__empty';
const surfaceSelector = address ? '[data-register]' : '.fm2-list-surface';
const totalSelector = address ? '.fm2-register-count' : '.fm2-page-header .fm2-result-count';
const replaceable = address ? `${resultSelector}, .fm2-register-applied, .fm2-register-footer` : `${resultSelector}, .shlz-pagination`;
const form = document.querySelector(formSelector);
if (form && !new URL(location.href).searchParams.has('chart')) {
  const surface = form.closest(surfaceSelector);
  const total = document.querySelector(totalSelector);
  const dialog = document.querySelector('[data-inspection-dialog]');
  let pending;
  let rendered = location.pathname + location.search;
  const navigation = doc => [...doc.querySelectorAll('.fm2-primary-nav a')].map(a => a.getAttribute('href')).join('\n');
  total.setAttribute('role', 'status');

  function cancel() {
    pending?.abort();
    pending = null;
    surface.removeAttribute('aria-busy');
  }

  function filtersMatch(url) {
    const values = new FormData(form);
    return [...values].every(([key, value]) => value === (url.searchParams.get(key) || ''));
  }

  async function refreshResults(url, paging) {
    cancel();
    const request = pending = new AbortController();
    surface.setAttribute('aria-busy', 'true');
    try {
      const response = await fetch(url, { signal: request.signal, cache: 'no-store', redirect: 'manual' });
      if (!response.ok || !response.headers.get('content-type')?.startsWith('text/html')) throw new Error('Not a queue');
      const next = new DOMParser().parseFromString(await response.text(), 'text/html');
      if (request.signal.aborted || dialog?.open || !filtersMatch(url)) return;
      const nextSurface = next.querySelector(surfaceSelector);
      const nextTotal = next.querySelector(totalSelector);
      const nextForm = nextSurface?.querySelector(formSelector);
      const summary = next.querySelector('.fm2-directory-summary');
      const user = document.body.dataset.authenticatedUserId;
      if (!user || next.body.dataset.authenticatedUserId !== user || !nextTotal ||
          !nextForm || nextForm.getAttribute('action') !== form.getAttribute('action') || (hasSummary && !summary) || (directory && !nextSurface.hasAttribute('data-filtered-count')) ||
          navigation(next) !== navigation(document) ||
          Boolean(next.querySelector('[data-inspection-dialog]')) !== Boolean(dialog)) {
        throw new Error('Page context changed');
      }
      if (address) {
        const preferences = root => JSON.parse(root.querySelector('[data-register-state]').textContent);
        if (preferences(surface).revision !== preferences(nextSurface).revision) throw new Error('Columns changed');
      }
      const results = [...nextSurface.children].filter(el => el.matches(replaceable));
      if (!results.some(el => el.matches(resultSelector))) throw new Error('Missing results');
      if (url.href !== location.href) history.pushState(null, '', url);
      rendered = location.pathname + location.search;
      if (hasSummary) document.querySelector('.fm2-directory-summary').replaceWith(summary);
      if (address) {
        const reset = '[data-register-filter-dialog] a';
        surface.querySelector(reset).href = nextSurface.querySelector(reset).getAttribute('href');
      } else if (directory) {
        surface.dataset.filteredCount = nextSurface.dataset.filteredCount;
        const exportLink = form.querySelector('[data-assignment-export]');
        const nextExport = nextForm.querySelector('[data-assignment-export]');
        if (nextExport && exportLink) exportLink.href = nextExport.getAttribute('href');
        else if (nextExport) form.querySelector('.fm2-installer-actions button').after(nextExport);
        else exportLink?.remove();
        const reset = 'a[href="/pilot/installers"]';
        const nextReset = nextForm.querySelector(reset);
        if (!nextReset) form.querySelector(reset)?.remove();
        else if (!form.querySelector(reset)) form.querySelector('.fm2-directory-actions').append(nextReset);
      } else {
        document.querySelector('.fm2-inspection-notice')?.remove();
      }
      total.textContent = nextTotal.textContent;
      const old = [...surface.children].filter(el => el.matches(replaceable));
      old[0].before(...results);
      old.forEach(el => el.remove());
      if (paging) {
        const target = surface.querySelector(resultSelector);
        target.tabIndex = 0;
        target.focus({preventScroll:true});
        window.scrollTo(0, 0);
      }
    } catch {
      if (!request.signal.aborted) location.assign(url);
    } finally {
      if (pending === request) cancel();
    }
  }

  form.addEventListener('submit', event => {
    if (event.defaultPrevented || !navigator.onLine || dialog?.open) return;
    const url = new URL(form.action);
    url.search = new URLSearchParams(new FormData(form));
    event.preventDefault();
    refreshResults(url, false);
  });
  surface.addEventListener('click', event => {
    const link = event.target.closest('.shlz-pagination a[href]');
    if (!link || event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey ||
        link.target || link.origin !== location.origin || link.pathname !== location.pathname || !navigator.onLine || dialog?.open) return;
    const url = new URL(link.href);
    if (!filtersMatch(url)) return;
    event.preventDefault();
    refreshResults(url, true);
  });
  form.addEventListener('input', cancel);
  form.addEventListener('change', cancel);
  document.addEventListener('click', event => {
    if (!event.defaultPrevented && event.target.closest?.('a[href], [data-inspection-schedule], [data-register-open], [data-register-filter-open]')) cancel();
  }, {signal});
  signal.addEventListener('abort', cancel);
  window.addEventListener('pagehide', cancel, {signal});
  // Revalidate prior filters and permissions instead of keeping protected snapshots.
  window.addEventListener('popstate', () => {
    cancel();
    if (location.pathname + location.search !== rendered) location.reload();
  }, {signal});
}
}
if (globalThis.fm2Screens) fm2Screens.register('object-queue.js', mountQueue);
else mountQueue();
