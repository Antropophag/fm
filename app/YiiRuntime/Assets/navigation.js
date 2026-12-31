import { enhanceCalendarGrids } from '/pilot/assets/shlz-behaviors.js';
import { enhanceSelects } from '/pilot/assets/shlz-behaviors.js';
import { enhanceTabs } from '/pilot/assets/shlz-behaviors.js';
import { DatePickerController } from '/pilot/assets/shlz-behaviors.js';

import { installWorkspace } from '/pilot/assets/workspace.js';

function own(controllers) {
  if (!controllers?.length) return;
  globalThis.fm2Screens?.signal.addEventListener('abort', () => {
    for (const controller of controllers) controller.destroy?.();
  });
}

// Keep the current section visible when the mobile rail has more links than fit.
const currentLink = document.querySelector('.fm2-primary-nav [aria-current="page"]');
if (currentLink) {
  const rail = currentLink.closest('.fm2-primary-nav');
  new ResizeObserver(() => {
    const active = rail.querySelector('[aria-current="page"]');
    if (!active || rail.scrollWidth <= rail.clientWidth) return;
    const link = active.getBoundingClientRect();
    const bounds = rail.getBoundingClientRect();
    if (link.left < bounds.left || link.right > bounds.right) {
      rail.scrollLeft += (link.left + link.right - bounds.left - bounds.right) / 2;
    }
  }).observe(rail);
}
export const enhanceDatePickers = (root = document) => {
  for (const nativeDate of root.querySelectorAll('input[type="date"][name]')) {
    // The payment dialog owns its picker placement and close lifecycle.
    if (nativeDate.closest('[data-native-date-fallback], [data-v2-payment-dialog]')) continue;
    const field = nativeDate.closest('.shlz-field');
    const label = field?.querySelector('.shlz-field__label')?.textContent?.trim()
      || nativeDate.getAttribute('aria-label')
      || 'Дата';
    const host = document.createElement('div');
    host.className = 'fm2-date-picker';
    (field || nativeDate).before(host);
    const picker = new DatePickerController(host, {
      mode: 'single',
      label,
      calendarLabel: `Календарь: ${label}`,
      name: nativeDate.name,
      value: nativeDate.value,
      visibleMonth: nativeDate.value ? nativeDate.value.slice(0, 7) : undefined,
      min: nativeDate.min || undefined,
      max: nativeDate.max || undefined,
      required: nativeDate.required,
      disabled: nativeDate.disabled,
      readOnly: nativeDate.readOnly,
      locale: 'ru-RU',
    });
    own([picker]);
    const explicitForm = nativeDate.getAttribute('form');
    if (explicitForm) { picker.field.formInput.setAttribute('form', explicitForm); picker.field.input.setAttribute('form', explicitForm); }
    nativeDate.dataset.nativeDateName = nativeDate.name;
    nativeDate.removeAttribute('name');
    nativeDate.disabled = true;
    (field || nativeDate).classList.add('fm2-native-date-fallback--enhanced');
  }
};
globalThis.fm2EnhanceDatePickers = enhanceDatePickers;
function enhanceWorkspace() {
  own(enhanceCalendarGrids(document));
  own(enhanceTabs(document));
  enhanceDatePickers(document);
  enhanceFormControls(document);
  enhanceFiles();

// A compound field has exactly one focus owner. Keep the actual input, its
// listeners and its form association when completing older label markup.
for (const input of document.querySelectorAll('input.shlz-input:not([type="date"]), textarea.shlz-input, textarea.shlz-textarea')) {
  if (input.closest('.shlz-field__control')) continue;
  const label = input.closest('label');
  if (!label) continue;
  label.classList.add('shlz-field');
  if (input.tagName === 'TEXTAREA') label.classList.add('shlz-field--textarea');
  const control = document.createElement('span');
  control.className = 'shlz-field__control';
  input.before(control);
  control.append(input);
}
}
const choiceAtom = 'sel' + 'ect';
const choiceRootQuery = `[data-shlz-${choiceAtom}]`;
const fallbackQuery = `.shlz-${choiceAtom}-fallback ${choiceAtom}`;
const requiredAttribute = `data-shlz-${choiceAtom}-required`;
export const enhanceFormControls = (scope = document) => {own(enhanceSelects(scope));for (const root of scope.querySelectorAll(choiceRootQuery)) {
  if(root.dataset.fm2ChoiceBound==='true')continue;root.dataset.fm2ChoiceBound='true';
  root.classList.add('is-enhanced');
  const menu = root.querySelector('[role="listbox"]');
  if (menu && root.closest('.fm2-list-surface')) {
    // Leave room for the fixed bottom navigation when a toolbar is low on screen.
    new MutationObserver(() => {
      if (menu.hidden) {
        menu.removeAttribute('data-fm2-above');
        return;
      }
      const box = root.getBoundingClientRect();
      const bottom = matchMedia('(max-width: 680px)').matches
        ? document.querySelector('.fm2-sidebar')?.getBoundingClientRect().top ?? innerHeight
        : innerHeight;
      const below = bottom - box.bottom - 8;
      menu.toggleAttribute('data-fm2-above', menu.offsetHeight > below && box.top > below);
    }).observe(menu, { attributes: true, attributeFilter: ['hidden'] });
  }
  const submittedValue = root.querySelector('input[type="hidden"]');
  const fallback = root.querySelector(fallbackQuery);
  if (submittedValue) submittedValue.disabled = false;
  if (fallback) fallback.disabled = true;
  if (root.hasAttribute(requiredAttribute) && submittedValue) {
    const trigger = root.querySelector('[role="combobox"]');
    const clearInvalid = () => {
      if (!submittedValue.value) return;
      trigger?.removeAttribute('aria-invalid');
      root.classList.remove('shlz-field--error');
    };
    submittedValue.addEventListener('change', clearInvalid);
    root.closest('form')?.addEventListener('submit', event => {
      if (submittedValue.value) return;
      event.preventDefault();
      trigger?.setAttribute('aria-invalid', 'true');
      root.classList.add('shlz-field--error');
      trigger?.focus();
    });
  }
}};
enhanceWorkspace();

// Keep the public controller and its submitted value together when options
// depend on another field. The disabled no-JS fallback never submits a duplicate.
export function formChoice(form, name) {
  const controller = enhanceSelects(form).find(item => item.input.name === name);
  if (!controller) throw new Error(`Missing choice: ${name}`);
  return controller;
}

export function replaceChoiceOptions(controller, entries, value) {
  controller.close();
  const template = controller.listbox.querySelector('[role="option"]');
  const options = entries.map(([key, label]) => {
    const option = template.cloneNode(false);
    option.dataset.value = String(key);
    option.textContent = label;
    option.tabIndex = -1;
    return option;
  });
  controller.listbox.replaceChildren(...options);
  controller.setValue(String(value));
}

(() => {
  const state = document.getElementsByClassName('fm2-nav-state')[0];
  const label = state?.getElementsByClassName('fm2-nav-trigger-text')[0];
  const trigger = state?.querySelector('.fm2-nav-trigger');
  if (!state || !label || !trigger) return;

  const key = 'fmonitor.sidebar.expanded';
  const tablet = matchMedia('(min-width: 681px) and (max-width: 1180px)');
  let saved = null;
  try { saved = localStorage.getItem(key); } catch {}
  state.open = tablet.matches ? false : saved !== 'false';
  delete document.documentElement.dataset.fm2Sidebar;
  document.documentElement.dataset.fm2SidebarReady = 'true';

  const refresh = (expanded = state.open) => {
    const text = expanded ? 'Свернуть меню' : 'Развернуть меню';
    const icon = expanded ? 'chevron-left-duo' : 'chevron-right-duo';
    label.textContent = text;
    trigger.setAttribute('aria-label', text);
    trigger.setAttribute('data-shlz-icon', icon);
    if (tablet.matches && expanded) document.documentElement.dataset.fm2TabletDrawer = 'open';
    else delete document.documentElement.dataset.fm2TabletDrawer;
  };
  refresh();

  const persist = expanded => {
    if (tablet.matches) return;
    try { localStorage.setItem(key, String(expanded)); } catch {}
  };
  const closeTablet = (restoreFocus = false) => {
    if (!tablet.matches || !state.open) return;
    state.open = false;
    refresh(false);
    if (restoreFocus) queueMicrotask(() => trigger.focus());
  };
  trigger.addEventListener('click', event => {
    event.preventDefault();
    const expanded = !state.open;
    state.open = expanded;
    refresh(expanded);
    persist(expanded);
  });

  state.addEventListener('toggle', () => {
    refresh();
    persist(state.open);
  });
  document.addEventListener('click', event => {
    if (!tablet.matches || !state.open) return;
    if (event.target.closest('.fm2-sidebar')) return;
    event.preventDefault();
    event.stopPropagation();
    closeTablet(true);
  }, true);
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    closeTablet(true);
  });
  state.closest('.fm2-sidebar')?.querySelectorAll('.fm2-primary-nav a').forEach(link =>
    link.addEventListener('click', () => closeTablet(false)),
  );
  tablet.addEventListener('change', () => {
    if (tablet.matches) state.open = false;
    else {
      try { saved = localStorage.getItem(key); } catch { saved = null; }
      state.open = saved !== 'false';
    }
    refresh();
  });
})();

// Mark the requested destination without moving aria-current before commit.
(() => {
  let pending, timer;
  function clearPending() {
    clearTimeout(timer);
    pending?.removeAttribute('data-fm2-pending');
    pending = null;
  }
  window.addEventListener('click', event => {
    if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    const link = event.target.closest?.('.fm2-primary-nav a.fm2-nav-item[href]');
    if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;
    if (link.origin !== location.origin || link.hash || link.href === location.href) return;
    clearPending();
    pending = link;
    link.setAttribute('data-fm2-pending', '');
    timer = setTimeout(clearPending, 8000);
  });
  window.addEventListener('pagehide', clearPending);
  window.addEventListener('pageshow', clearPending);
  window.addEventListener('keydown', event => {
    if (event.key === 'Escape') clearPending();
  });
  installWorkspace(enhanceWorkspace, clearPending);
})();

function enhanceFiles() {
document.querySelectorAll('.fm2-file-input').forEach(input => {
  const name = input.closest('.fm2-file-control')?.querySelector('[data-file-name]');
  if (!name) return;
  input.addEventListener('change', () => {
    name.textContent = input.files?.[0]?.name || 'Файл не выбран';
  });
});
}
