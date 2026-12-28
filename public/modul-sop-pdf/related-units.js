(() => {
  const defaultValue = document.currentScript.dataset.defaultValue;
  const selector = "select[data-related-units]";

  function fromText(value) {
    const units = [...new Set(String(value || "").split(/\r?\n/).map(unit => unit.trim()).filter(Boolean))];
    if (units.length === 1 && units[0] === "1. " + defaultValue + ".") return [defaultValue];
    return units.length ? units : [defaultValue];
  }

  function selectedValues(select) {
    return Array.from(select.selectedOptions, option => option.value);
  }

  function addOptions(select, names) {
    if (!select || !Array.isArray(names) || names.length === 0) return;
    const existing = new Set([...select.options].map(option => option.value));
    let added = false;
    for (const raw of names) {
      const name = typeof raw === "string" ? raw.trim() : "";
      if (!name || existing.has(name)) continue;
      existing.add(name);
      select.add(new Option(name, name, false, false));
      added = true;
    }
    if (added && window.jQuery?.fn.select2 && select.classList.contains("select2-hidden-accessible")) {
      window.jQuery(select).trigger("change.select2");
    }
  }

  function enhance(select, onChange = () => {}, options = {}) {
    const $select = window.jQuery?.fn.select2 ? window.jQuery(select) : null;
    let previous = selectedValues(select);
    let fallbackValue = typeof options.fallbackValue === "string" && options.fallbackValue.trim()
      ? options.fallbackValue.trim()
      : (select.dataset.ownUnit || defaultValue);

    const setValues = values => {
      const normalized = values.length ? values : [fallbackValue || defaultValue];
      addOptions(select, normalized);
      for (const option of select.options) option.selected = normalized.includes(option.value);
      previous = normalized;
      $select?.trigger("change.select2");
    };

    const setFallback = nextFallback => {
      fallbackValue = typeof nextFallback === "string" && nextFallback.trim()
        ? nextFallback.trim()
        : defaultValue;
      select.dataset.ownUnit = fallbackValue;
    };

    const update = () => {
      let values = selectedValues(select);
      if (values.length === 0) {
        values = [fallbackValue || defaultValue];
      } else if (values.length > 1 && values.includes(defaultValue)) {
        values = previous.includes(defaultValue) ? values.filter(value => value !== defaultValue) : [defaultValue];
      }

      setValues(values);
      onChange(values.join("\n"));
    };

    if ($select) {
      $select.select2({
        width: "100%",
        closeOnSelect: false,
        dropdownParent: select.closest("dialog") || document.body,
        language: window.__locale ?? "id"
      }).on("change.sopRelatedUnits", update);
    } else {
      select.addEventListener("change", update);
    }

    setValues.setFallback = setFallback;
    return setValues;
  }

  function mount(container) {
    for (const select of container.querySelectorAll(selector)) enhance(select);
  }

  function destroy(container) {
    for (const select of container.querySelectorAll(selector + ".select2-hidden-accessible")) {
      window.jQuery(select).off(".sopRelatedUnits").select2("destroy");
    }
  }

  mount(document);
  window.appPageSignal?.addEventListener("abort", () => destroy(document), { once: true });
  window.sopRelatedUnits = { defaultValue, fromText, addOptions, enhance, mount, destroy };
})();
