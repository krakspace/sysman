(() => {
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
      group.querySelectorAll("[data-unit-option]").forEach(label => {
        const box = label.querySelector("input");
        const isOwner = box.value === fields.dataset.ownerId;
        label.hidden = box.disabled = isOwner;
        if (isOwner) box.checked = false;
        else hasOptions = true;
      });
      group.querySelector("[data-unit-options-empty]").hidden = hasOptions;
    });
  }

  function restore(form, settings, ownerId) {
    const privateVisibility = form.querySelector("[data-private-visibility]");
    privateVisibility.checked = settings ? settings.visibility === "Private" : privateVisibility.defaultChecked;
    form.querySelectorAll("[data-unit-selection]").forEach(group => {
      const selected = settings?.[group.dataset.unitSelection];
      group.querySelectorAll('input[type="checkbox"]').forEach(box => {
        box.checked = selected ? selected.includes(box.value) : box.defaultChecked;
      });
    });
    sync(form, ownerId);
  }

  function read(form) {
    const settings = { visibility: form.elements.visibility.value };
    form.querySelectorAll("[data-unit-selection]").forEach(group => {
      settings[group.dataset.unitSelection] = [...group.querySelectorAll('input[type="checkbox"]:checked')]
        .filter(box => !box.disabled)
        .map(box => box.value);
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
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", () => mount(document), { once: true });
  } else {
    mount(document);
  }
  document.addEventListener("app:page-changed", () => mount(document));

  window.SopUnitAccess = { sync, restore, read, mount };
})();
