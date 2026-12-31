// Only entry points of the authenticated menu can participate. The server
// remains responsible for authorization, markup, form tokens and assets.
const menu = '.fm2-primary-nav a.fm2-nav-item[href]';
const modules = new Set([
  'address-register.js', 'object-queue.js', 'inspection-schedule.js', 'search-suggestions.js',
  'calendar.js', 'users.js', 'otiz.js', 'factory-number-reconciliation.js',
  'field-offline-preparation.js', 'control-queue.js',
]);
const libraries = new Set(['field-offline-sync.js', 'field-offline-photo.js', 'field-offline.js']);
const shared = new Set(['sidebar-bootstrap.js', 'navigation.js', 'field-offline-store.js',
  'field-offline-lifecycle.js', 'preopening.js', 'template-offer.js']);
const assets = new Map();
const links = doc => [...doc.querySelectorAll(menu)];
const signature = doc => links(doc).map(link => link.getAttribute('href')).join('\n');
const scripts = doc => [...doc.querySelectorAll('script[src]')];
const nameOf = url => new URL(url).pathname.split('/').pop();
const scrollArea = '.fm2-register-table-scroll, .shlz-table-wrap, [data-shlz-calendar-grid]';

function checkAsset(url) {
  const parsed = new URL(url);
  if (parsed.origin !== location.origin || !/^\/pilot\/assets\/[a-z0-9-]+\.(js|css)$/.test(parsed.pathname)
      || !/^\?v=[a-f0-9]{12}$/.test(parsed.search)) throw Error('Unexpected asset');
  const name = nameOf(url);
  if (assets.has(name) && assets.get(name) !== url) throw Error('Asset version changed');
  return name;
}

async function prepare(next, signal) {
  const names = [], loads = [];
  signal.throwIfAborted();
  for (const script of scripts(next)) {
    const src = script.src;
    const name = checkAsset(src);
    if (shared.has(name)) continue;
    if (modules.has(name)) names.push(name);
    else if (!libraries.has(name)) throw Error('Unsupported script');
    // Import only known local files. Never execute script nodes from the response.
    if (!assets.has(name)) loads.push(import(src).then(() => assets.set(name, src)));
  }
  const styles = new Set();
  for (const style of next.querySelectorAll('link[rel="stylesheet"]')) {
    const href = style.href;
    checkAsset(href);
    styles.add(href);
    if ([...document.querySelectorAll('link[rel="stylesheet"]')].some(item => item.href === href && item.sheet)) continue;
    const link = document.createElement('link');
    link.rel = 'stylesheet';
    link.media = 'not all';
    link.href = href;
    loads.push(new Promise((resolve, reject) => {
      link.onload = resolve;
      link.onerror = reject;
      signal.addEventListener('abort', () => { link.remove(); reject(signal.reason); }, {once: true});
    }));
    document.head.append(link);
  }
  await Promise.all(loads);
  return {names, styles};
}

export function installWorkspace(enhance, clearPending) {
  const screens = globalThis.fm2Screens;
  const user = document.body.dataset.authenticatedUserId;
  const routes = new Set(links(document).filter(a => a.origin === location.origin && a.pathname.startsWith('/pilot/')).map(a => a.pathname));
  if (!screens || !user || !routes.has(location.pathname) || !document.querySelector('.fm2-workspace')) return;
  for (const script of scripts(document)) assets.set(nameOf(script.src), script.src);
  const visits = new Map();
  let path = location.pathname;
  let request, dirty = false;
  const cancel = () => {
    request?.abort();
    request = null;
    clearPending();
  };
  const ordinary = () => dirty || !navigator.onLine || document.readyState !== 'complete' ||
    document.querySelector('dialog[open], [data-field-identity-alert], .fm2-shell[hidden], form[data-in-flight="1"], form [aria-busy="true"]');

  function remember() {
    const area = document.querySelector(scrollArea);
    const position = {x: scrollX, y: scrollY, left: area?.scrollLeft, top: area?.scrollTop};
    visits.set(path, {href: location.href, position});
    history.replaceState({...history.state, fm2Position: position}, '', location.href);
  }

  async function visit(url, position, pop) {
    request?.abort();
    const controller = request = new AbortController();
    const {signal} = controller;
    const timeout = setTimeout(() => controller.abort(new DOMException('Timeout', 'TimeoutError')), 15000);
    try {
      const response = await fetch(url, {signal, cache: 'no-store', redirect: 'manual', credentials: 'same-origin'});
      if (!response.ok || !response.headers.get('content-type')?.startsWith('text/html')) throw Error('Not a page');
      const next = new DOMParser().parseFromString(await response.text(), 'text/html');
      const workspace = next.querySelector('.fm2-shell > .fm2-workspace');
      const active = next.querySelector(`${menu}[aria-current="page"]`);
      if (!workspace?.querySelector('#main-content') || next.body.dataset.authenticatedUserId !== user ||
          signature(next) !== signature(document) || active?.pathname !== url.pathname ||
          next.querySelector('.fm2-sidebar-user-copy')?.textContent !== document.querySelector('.fm2-sidebar-user-copy')?.textContent)
        throw Error('Page context changed');
      const {names, styles} = await prepare(next, signal);
      signal.throwIfAborted();
      if (ordinary()) throw Error('Context changed');
      const logout = document.querySelector('.fm2-logout-form input[type="hidden"]');
      const token = next.querySelector('.fm2-logout-form input[type="hidden"]');
      if (!token || token.name !== logout?.name) throw Error('Session context changed');
      logout.value = token.value;
      if (!pop) {
        remember();
        history.pushState({fm2Position: position}, '', url);
      }
      path = url.pathname;
      screens.leave();
      for (const link of document.querySelectorAll('link[rel="stylesheet"]')) {
        if (styles.has(link.href)) link.removeAttribute('media');
        else link.remove();
      }
      workspace.querySelectorAll('script[src]').forEach(script => script.remove());
      document.querySelector('body > [data-inspection-dialog]')?.remove();
      const dialog = next.querySelector('body > [data-inspection-dialog]');
      if (dialog) document.body.append(dialog);
      document.querySelector('.fm2-shell').className = workspace.parentElement.className;
      document.querySelector('.fm2-workspace').replaceWith(workspace);
      document.title = next.title;
      for (const link of links(document)) {
        if (link.pathname === path) link.setAttribute('aria-current', 'page');
        else link.removeAttribute('aria-current');
      }
      enhance();
      screens.mount(names);
      workspace.querySelector('#main-content').focus({preventScroll: true});
      window.scrollTo(position?.x ?? 0, position?.y ?? 0);
      if (position) document.querySelector(scrollArea)?.scrollTo(position.left ?? 0, position.top ?? 0);
    } catch (error) {
      if (request !== controller) return;
      controller.abort();
      if (pop || location.href === url.href) location.reload();
      else location.assign(url);
    } finally {
      clearTimeout(timeout);
      if (request === controller) {
        request = null;
        clearPending();
      }
    }
  }

  window.addEventListener('click', event => {
    if (event.defaultPrevented || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest?.(menu);
    if (!link || link.origin !== location.origin || link.target || link.hasAttribute('download') ||
        link.hash || !routes.has(link.pathname) || ordinary()) {
      if (event.target.closest?.('a[href]')) cancel();
      return;
    }
    event.preventDefault();
    if (link.pathname === path && location.pathname === path) return cancel();
    const saved = visits.get(link.pathname);
    visit(new URL(saved?.href ?? link.href), saved?.position, false);
  });
  window.addEventListener('popstate', event => {
    cancel();
    if (location.pathname === path) return;
    event.stopImmediatePropagation();
    if (!routes.has(location.pathname) || ordinary()) return location.reload();
    visit(new URL(location.href), event.state?.fm2Position, true);
  }, true);
  window.addEventListener('pagehide', cancel);
  window.addEventListener('keydown', event => {
    if (event.key === 'Escape' && location.pathname === path) cancel();
  });
  document.addEventListener('input', event => {
    if (event.target.form?.method === 'post' && !event.target.closest('dialog')) dirty = true;
    if (location.pathname === path) cancel();
  });
  document.addEventListener('submit', cancel, true);
}
