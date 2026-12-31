(() => {
  // Classic deferred scripts and modules can arrive in either order. Register
  // each screen once; later visits reuse its initializer, not its old DOM.
  const screens = new Map();
  let lifetime = new AbortController();
  let initial = true;
  document.addEventListener('DOMContentLoaded', () => { initial = false; }, {once: true});
  globalThis.fm2Screens = {
    get signal() { return lifetime.signal; },
    register(name, mount) {
      screens.set(name, mount);
      if (initial) mount(lifetime.signal);
    },
    leave() {
      lifetime.abort();
      lifetime = new AbortController();
    },
    mount(names) {
      for (const name of names) screens.get(name)(lifetime.signal);
    },
  };
  const root = document.documentElement;
  let collapsed = false;
  try {
    if (localStorage.getItem('fmonitor.sidebar.expanded') === 'false') {
      root.dataset.fm2Sidebar = 'collapsed';
      collapsed = true;
    }
  } catch {}

  if (!collapsed) return;
  const closeSidebar = () => {
    const state = document.querySelector('.fm2-nav-state');
    if (state instanceof HTMLDetailsElement) state.open = false;
  };
  const observer = new MutationObserver(closeSidebar);
  observer.observe(document, { childList: true, subtree: true });
  document.addEventListener('DOMContentLoaded', () => {
    closeSidebar();
    observer.disconnect();
  }, { once: true });
})();
