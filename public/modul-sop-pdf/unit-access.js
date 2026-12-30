(() => {
  const compareLabel = (a, b) => String(a || "").localeCompare(String(b || ""), "id", { sensitivity: "base", numeric: true });

  function enhanceSelect(select) {
    const jquery = window.jQuery;
    if (!jquery?.fn?.select2 || select.classList.contains("select2-hidden-accessible")) return;
    const sorted = [...select.options].sort((a, b) => compareLabel(a.text, b.text));
    for (const option of sorted) select.append(option);
    jquery(select).select2({
      width: "100%",
      allowClear: true,
      closeOnSelect: false,
      placeholder: select.dataset.placeholder || "",
      dropdownParent: select.closest("dialog") || document.body,
      language: window.__locale ?? "id",
      sorter: data => [...data].sort((a, b) => compareLabel(a.text, b.text)),
      templateResult: item => (item.disabled ? null : item.text)
    }).on("change.sopUnitSelect", () => {
      select.dispatchEvent(new Event("change", { bubbles: true }));
    });
  }

  function destroySelects(root) {
    const jquery = window.jQuery;
    if (!jquery?.fn?.select2) return;
    root.querySelectorAll("select[data-unit-select].select2-hidden-accessible").forEach(select => {
      jquery(select).off(".sopUnitSelect").select2("destroy");
    });
  }

  function sync(form, ownerId) {
    const fields = form.querySelector("[data-unit-fields]");
    if (!fields) return;
    if (ownerId !== undefined) fields.dataset.ownerId = ownerId;

    const visibilitySwitch = form.querySelector("[data-private-visibility]");
    if (visibilitySwitch) form.elements.visibility.value = visibilitySwitch.checked ? "Private" : "Public";
    const isPrivate = form.elements.visibility.value.toLowerCase() === "private";
    form.querySelectorAll("[data-visibility-choice]").forEach(option => {
      const selected = option.dataset.visibilityChoice === (isPrivate ? "Private" : "Public");
      option.classList.toggle("is-selected", selected);
      option.setAttribute("aria-checked", String(selected));
    });
    const privateUnits = fields.querySelector("[data-private-units]");
    privateUnits.hidden = !isPrivate;
    if (privateUnits instanceof HTMLFieldSetElement) privateUnits.disabled = !isPrivate;

    fields.querySelectorAll("[data-unit-selection]").forEach(group => {
      let hasOptions = false;
      const select = group.querySelector("select[data-unit-select]");
      if (select) {
        enhanceSelect(select);
        for (const option of select.options) {
          const isOwner = option.value === fields.dataset.ownerId;
          option.disabled = isOwner;
          if (isOwner) option.selected = false;
          else hasOptions = true;
        }
        if (window.jQuery?.fn?.select2 && select.classList.contains("select2-hidden-accessible")) {
          window.jQuery(select).trigger("change.select2");
        }
      } else {
        group.querySelectorAll("[data-unit-option]").forEach(label => {
          const box = label.querySelector("input");
          const isOwner = box.value === fields.dataset.ownerId;
          label.hidden = box.disabled = isOwner;
          if (isOwner) box.checked = false;
          else hasOptions = true;
        });
      }
      group.querySelector("[data-unit-options-empty]").hidden = hasOptions;
      const optionsList = group.querySelector("[data-unit-options-list]");
      if (optionsList) optionsList.hidden = !hasOptions;
    });
  }

  function restore(form, settings, ownerId) {
    const privateVisibility = form.querySelector("[data-private-visibility]");
    privateVisibility.checked = settings ? settings.visibility === "Private" : privateVisibility.defaultChecked;
    form.querySelectorAll("[data-unit-selection]").forEach(group => {
      const selected = settings?.[group.dataset.unitSelection];
      const select = group.querySelector("select[data-unit-select]");
      if (select) {
        for (const option of select.options) {
          option.selected = selected ? selected.includes(option.value) : option.defaultSelected;
        }
      } else {
        group.querySelectorAll('input[type="checkbox"]').forEach(box => {
          box.checked = selected ? selected.includes(box.value) : box.defaultChecked;
        });
      }
    });
    sync(form, ownerId);
  }

  function read(form) {
    const settings = { visibility: form.elements.visibility.value };
    form.querySelectorAll("[data-unit-selection]").forEach(group => {
      const select = group.querySelector("select[data-unit-select]");
      if (select) {
        settings[group.dataset.unitSelection] = [...select.selectedOptions]
          .filter(option => !option.disabled)
          .map(option => option.value);
      } else {
        settings[group.dataset.unitSelection] = [...group.querySelectorAll('input[type="checkbox"]:checked')]
          .filter(box => !box.disabled)
          .map(box => box.value);
      }
    });
    return settings;
  }

  document.addEventListener("change", event => {
    if (event.target.matches("[data-private-visibility], [data-unit-visibility]") && event.target.form) {
      sync(event.target.form);
    }
    const group = event.target.closest("[data-approval-group]");
    if (group && event.target.matches("select")) updateApprovers(group);
  });

  function updateApprovers(group) {
    const rows = [...group.querySelectorAll("[data-approval-row]")];
    const selects = rows.map(row => row.querySelector("select"));
    const selected = selects.map(select => select.value).filter(Boolean);
    rows.forEach((row, index) => {
      row.querySelector("[data-approval-row-label]").textContent = group.dataset.approvalLabel + " " + (index + 1);
      const select = selects[index];
      const duplicate = select.value && selected.filter(value => value === select.value).length > 1;
      select.setCustomValidity(duplicate ? window.appText("Approver ini sudah dipilih pada peran yang sama.") : "");
      for (const option of select.options) {
        option.disabled = option.value !== select.value && selected.includes(option.value);
      }
    });
    group.querySelector("[data-add-approval-row]").disabled = rows.length >= Number(group.dataset.approvalLimit);
  }

  document.addEventListener("click", event => {
    const choice = event.target.closest("[data-visibility-choice]");
    if (choice) {
      const form = choice.closest("form");
      const visibilitySwitch = form?.querySelector("[data-private-visibility]");
      if (!form || !visibilitySwitch || visibilitySwitch.disabled) return;
      const nextChecked = choice.dataset.visibilityChoice === "Private";
      if (visibilitySwitch.checked === nextChecked) return;
      visibilitySwitch.checked = nextChecked;
      visibilitySwitch.dispatchEvent(new Event("change", { bubbles: true }));
      return;
    }
    const button = event.target.closest("[data-add-approval-row], [data-remove-approval-row]");
    if (!button) return;
    const group = button.closest("[data-approval-group]");
    if (button.hasAttribute("data-add-approval-row")) {
      const row = group.querySelector("template").content.firstElementChild.cloneNode(true);
      group.querySelector("[data-approval-rows]").append(row);
      updateApprovers(group);
      row.querySelector("select").focus();
    } else {
      button.closest("[data-approval-row]").remove();
      updateApprovers(group);
      group.querySelector("[data-add-approval-row]").focus();
    }
  });

  function mount(root) {
    root.querySelectorAll("[data-approval-group]").forEach(updateApprovers);
    root.querySelectorAll("select[data-unit-select]").forEach(enhanceSelect);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => mount(document), { once: true });
  } else {
    mount(document);
  }
  document.addEventListener("app:page-changed", () => {
    destroySelects(document);
    mount(document);
  });

  window.SopUnitAccess = { sync, restore, read, mount, destroySelects };
})();
