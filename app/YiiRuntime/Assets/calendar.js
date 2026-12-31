import {enhanceCalendarGrids} from '/pilot/assets/shlz-behaviors.js';

function mountCalendar(signal) {
let page = document.querySelector('[data-calendar-page]');
if (page) {
  let pending = null;
  let viewportWidth = innerWidth;
  addEventListener('resize', () => {
    if (viewportWidth === innerWidth) return;
    viewportWidth = innerWidth;
    revealDay(page.querySelector('[data-calendar-date][aria-pressed="true"]'));
  }, {signal});
  signal?.addEventListener('abort', () => pending?.abort());

  function revealDay(day) {
    if (!day) return;
    const grid = day.closest('[data-shlz-calendar-grid]');
    const left = grid.querySelector('thead th').getBoundingClientRect().right;
    const right = grid.getBoundingClientRect().right;
    const box = day.getBoundingClientRect();
    if (innerWidth <= 680) {
      grid.scrollLeft += day.closest('th').getBoundingClientRect().left - left;
    } else if (box.left < left + 4 || box.right > right - 4) {
      grid.scrollLeft += (box.left + box.right - left - right) / 2;
    }
  }

  async function load(url, push = true) {
    pending?.abort();
    const controller = new AbortController();
    pending = controller;
    const target = new URL(url, location.href);
    target.searchParams.set('format', 'fragment');
    try {
      const response = await fetch(target, {headers: {Accept: 'text/html'}, signal: controller.signal, credentials: 'same-origin'});
      if (!response.ok) throw new Error(String(response.status));
      const next = new DOMParser().parseFromString(await response.text(), 'text/html').querySelector('[data-calendar-page]');
      if (!next) throw new Error('fragment');
      if (controller.signal.aborted) return;
      const restoreFocus = page.contains(document.activeElement);
      page.replaceWith(next);
      page = next;
      enhanceCalendarGrids(next);
      if (push) {
        target.searchParams.delete('format');
        history.pushState(null, '', target.pathname + target.search);
      }
      bind(next);
      if (restoreFocus) next.querySelector('[data-calendar-date][aria-pressed="true"]')?.focus({preventScroll: true});
    } catch (error) {
      if (error.name === 'AbortError') return;
      target.searchParams.delete('format');
      location.assign(target.pathname + target.search);
    }
  }

  function bind(root) {
    const grid = root.querySelector('[data-shlz-calendar-grid]');
    revealDay(root.querySelector('[data-calendar-date][aria-pressed="true"]'));
    grid.addEventListener('focusin', event => {
      if (event.target.matches('[data-calendar-date]:focus-visible')) revealDay(event.target);
    });
    grid.addEventListener('submit', event => {
      const button = event.submitter;
      if (!button?.matches('[data-calendar-date]')) return;
      event.preventDefault();
      const target = new URL(event.target.action, location.href);
      target.searchParams.set(button.name, button.value);
      load(target);
    });
    root.querySelectorAll('a[data-calendar-window]').forEach(link => link.addEventListener('click', event => {
      if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
      event.preventDefault();
      if (link.getAttribute('aria-disabled') !== 'true') load(link.href);
    }));
  }
  bind(page);
  addEventListener('popstate', () => load(location.href, false), {signal});
}
}
if (globalThis.fm2Screens) fm2Screens.register('calendar.js', mountCalendar);
else mountCalendar();
