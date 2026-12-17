(() => {
  const defaultValue = document.currentScript.dataset.defaultValue;
  const selector = "select[data-related-units]";

  function fromText(value) {
    const units = [...new Set(value.split(/\r?\n/).map(unit => unit.trim()).filter(Boolean))];
    if (units.length === 1 && units[0] === "1. " + defaultValue + ".") return [defaultValue];
    return units.length ? units : [defaultValue];
  }

  function selectedValues(select) {
    return Array.from(select.selectedOptions, option => option.value);
  }

  function enhance(select, onChange = () => {}) {
    const $select = window.jQuery?.fn.select2 ? window.jQuery(select) : null;
    let previous = selectedValues(select);

    const setValues = values => {
      for (const option of select.options) option.selected = values.includes(option.value);
      previous = values;
      $select?.trigger("change.select2");
    };

    const update = () => {
      let values = selectedValues(select);
      if (values.length === 0) {
        values = [defaultValue];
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
  window.sopRelatedUnits = { defaultValue, fromText, enhance, mount, destroy };
})();
