function mountSuggestions(signal) {
  "use strict";
  const selectors = [
    'form[action="/pilot/objects"] input[type="search"][name="q"]',
    'form[action="/pilot/construction-control"] input[type="search"][name="query"]',
    'form[action="/pilot/address-register"] input[type="search"][name="q"]',
    'form[action="/pilot/completion-register"] input[type="search"][name="q"]',
    'form[action="/pilot/installers"] input[type="search"][name="q"]',
    'form[action="/pilot/otiz/objects"] input[type="search"][name="q"]',
    '.fm2-otiz-v2-query input[type="search"][name="q"]',
  ];
  const inputs = [...document.querySelectorAll(selectors.join(","))];
  let sequence = 0;
  for (const input of inputs) enhance(input);

  function enhance(input) {
    const form = input.form;
    if (!form || input.dataset.searchSuggestionsReady === "true") return;
    input.dataset.searchSuggestions = "";
    input.dataset.searchSuggestionsReady = "true";
    input.autocomplete = "off";
    const id = `fm2-search-suggestions-${++sequence}`;
    input.setAttribute("role", "combobox");
    input.setAttribute("aria-autocomplete", "list");
    input.setAttribute("aria-controls", id);
    input.setAttribute("aria-expanded", "false");
    const popup = document.createElement("div");
    popup.id = id;
    popup.className = "fm2-search-suggestions";
    popup.setAttribute("role", "listbox");
    popup.hidden = true;
    const status = document.createElement("div");
    status.className = "fm2-search-suggestions__status";
    status.setAttribute("role", "status");
    status.setAttribute("aria-live", "polite");
    popup.append(status);
    document.body.prepend(popup);
    let timer = 0;
    let controller = null;
    let generation = 0;
    let active = -1;
    let options = [];
    let composing = false;

    const position = () => {
      const box = input.getBoundingClientRect();
      const width = Math.min(Math.max(box.width, 260), innerWidth - 16);
      popup.style.left = `${Math.max(8, Math.min(box.left, innerWidth - width - 8))}px`;
      popup.style.top = `${Math.min(innerHeight - 8, box.bottom + 6)}px`;
      popup.style.width = `${width}px`;
    };
    const invalidate = () => {
      generation++;
      clearTimeout(timer);
      controller?.abort();
      controller = null;
    };
    const close = () => {
      invalidate();
      popup.hidden = true;
      input.setAttribute("aria-expanded", "false");
      input.removeAttribute("aria-activedescendant");
      active = -1;
      options = [];
    };
    const setActive = (index) => {
      if (!options.length) return;
      active = (index + options.length) % options.length;
      options.forEach((option, i) => option.setAttribute("aria-selected", i === active ? "true" : "false"));
      input.setAttribute("aria-activedescendant", options[active].id);
      options[active].scrollIntoView({ block: "nearest" });
    };
    const choose = (option) => {
      input.value = option.dataset.value || "";
      input.dispatchEvent(new Event("input", { bubbles: true }));
      close();
      input.focus();
    };
    const render = (items, message = "") => {
      popup.replaceChildren(status);
      status.textContent = message;
      options = [];
      active = -1;
      input.removeAttribute("aria-activedescendant");
      for (const [index, item] of items.entries()) {
        const option = document.createElement("button");
        option.type = "button";
        option.tabIndex = -1;
        option.id = `${id}-option-${index}`;
        option.className = "fm2-search-suggestions__option";
        option.setAttribute("role", "option");
        option.setAttribute("aria-selected", "false");
        option.dataset.value = String(item.value ?? "");
        option.textContent = String(item.label ?? "");
        option.addEventListener("pointerdown", (event) => event.preventDefault());
        option.addEventListener("click", () => choose(option));
        popup.append(option);
        options.push(option);
      }
      position();
      popup.hidden = false;
      input.setAttribute("aria-expanded", "true");
      input.focus({ preventScroll: true });
    };
    const load = async () => {
      const query = input.value.trim();
      if ([...query].length < 2) return close();
      invalidate();
      const current = generation;
      controller = new AbortController();
      const data = new FormData(form);
      data.set(input.name, query);
      data.set("page", "1");
      const url = new URL(form.action || location.href, location.href);
      url.search = new URLSearchParams(data).toString();
      if (url.origin !== location.origin) return close();
      try {
        const response = await fetch(url, { headers: { "X-FMonitor-Search": "1" }, cache: "no-store", signal: controller.signal });
        if (current !== generation) return;
        if (!response.ok) throw new Error("suggestions unavailable");
        const payload = await response.json();
        if (current !== generation) return;
        const items = Array.isArray(payload.suggestions) ? payload.suggestions.slice(0, 10) : [];
        render(items, items.length ? "" : "Совпадений не найдено");
      } catch (error) {
        if (error?.name !== "AbortError" && current === generation) render([], "Подсказки временно недоступны");
      }
    };
    input.addEventListener("input", () => {
      invalidate();
      popup.hidden = true;
      input.setAttribute("aria-expanded", "false");
      input.removeAttribute("aria-activedescendant");
      options = [];
      active = -1;
      if (composing) return;
      if ([...input.value.trim()].length < 2) return close();
      timer = setTimeout(load, 220);
    });
    input.addEventListener("compositionstart", () => { composing = true; invalidate(); });
    input.addEventListener("compositionend", () => {
      composing = false;
      input.dispatchEvent(new Event("input", { bubbles: true }));
    });
    input.addEventListener("keydown", (event) => {
      if (event.key === "ArrowDown" && !popup.hidden && options.length) { event.preventDefault(); setActive(active + 1); }
      else if (event.key === "ArrowUp" && !popup.hidden && options.length) { event.preventDefault(); setActive(active < 0 ? options.length - 1 : active - 1); }
      else if (event.key === "Enter" && active >= 0) { event.preventDefault(); choose(options[active]); }
      else if (event.key === "Escape") { event.preventDefault(); close(); }
      else if (event.key === "Tab") close();
    });
    form.addEventListener("change", (event) => { if (event.target !== input) close(); });
    form.addEventListener("submit", close);
    input.addEventListener("blur", () => setTimeout(() => { if (!popup.contains(document.activeElement)) close(); }, 0));
    addEventListener("resize", () => { if (!popup.hidden) position(); }, {signal});
    addEventListener("scroll", () => { if (!popup.hidden) position(); }, {capture: true, signal});
    addEventListener("pagehide", close, { once: true, signal });
    signal?.addEventListener('abort', () => { close(); popup.remove(); });
  }
}
if (globalThis.fm2Screens) fm2Screens.register('search-suggestions.js', mountSuggestions);
else mountSuggestions();
