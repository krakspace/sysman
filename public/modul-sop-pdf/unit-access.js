(() => {
  function sync(form, ownerId) {
    const fields = form.querySelector("[data-unit-fields]");
    if (!fields) return;
    if (ownerId !== undefined) fields.dataset.ownerId = ownerId;

    const isPrivate = form.querySelector("[data-private-visibility]").checked;
    form.elements.visibility.value = isPrivate ? "Private" : "Public";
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
    if (event.target.matches("[data-private-visibility]") && event.target.form) {
      sync(event.target.form);
    }
  });

  window.SopUnitAccess = { sync, restore, read };
})();
