(() => {
    const management = document.querySelector('[data-role-management]');
    if (!management || !window.tabler) return;

    const editModal = management.querySelector('#role-edit-modal');
    const editForm = editModal.querySelector('#role-edit-form');
    const editName = editForm.elements.namedItem('name');
    const editRole = editForm.elements.namedItem('editor_role');
    const editSave = editModal.querySelector('[form="role-edit-form"]');

    editModal.addEventListener('show.bs.modal', (event) => {
        const button = event.relatedTarget;
        if (!button?.hasAttribute('data-role-edit')) return;

        editForm.action = button.dataset.roleAction;
        editRole.value = button.dataset.roleId;
        editName.defaultValue = editName.value = button.dataset.roleName;
        editName.classList.remove('is-invalid');
        editName.removeAttribute('aria-invalid');
        editName.removeAttribute('aria-describedby');
        editForm.querySelector('#role-edit-name-error')?.remove();
        editSave.disabled = false;
    });
    editModal.addEventListener('shown.bs.modal', () => editName.focus());
    management.querySelectorAll('[data-role-edit]').forEach((button) => button.classList.remove('d-none'));

    const panel = management.querySelector('#role-offcanvas');
    const offcanvas = window.tabler.Offcanvas.getOrCreateInstance(panel);
    const entry = panel.querySelector('[data-role-entry]');
    const name = entry.querySelector('#role-name');
    const draft = management.querySelector('[data-role-draft]');
    const draftName = draft.elements.namedItem('name');
    const draftLabel = draft.querySelector('[data-role-draft-name]');
    const add = management.querySelector('[data-role-open]');
    let staged = false;

    add.classList.remove('d-none');
    add.addEventListener('click', () => {
        staged = false;
        name.defaultValue = name.value = draft.hidden ? '' : draftName.value;
        name.setCustomValidity('');
        offcanvas.show(add);
    });

    panel.addEventListener('shown.bs.offcanvas', () => name.focus());
    panel.addEventListener('hidden.bs.offcanvas', () => {
        if (!management.isConnected) return;
        const focusTarget = staged ? draft.querySelector('[type="submit"]') : add;
        focusTarget?.focus({ preventScroll: true });
    });

    name.addEventListener('input', () => name.setCustomValidity(''));
    entry.addEventListener('submit', (event) => {
        event.preventDefault();
        const value = name.value.trim();
        if (!value) {
            name.setCustomValidity(window.appText('Isi nama peran.'));
            name.reportValidity();
            return;
        }

        draftName.value = draftLabel.textContent = value;
        name.defaultValue = value;
        draft.querySelector('[data-role-error]')?.remove();
        draft.hidden = false;
        staged = true;
        offcanvas.hide();
    });

    draft.querySelector('[data-role-clear]').addEventListener('click', () => {
        draftName.value = draftLabel.textContent = '';
        draft.querySelector('[data-role-error]')?.remove();
        draft.hidden = true;
        add.focus({ preventScroll: true });
    });

    window.appPageSignal?.addEventListener('abort', () => {
        if (panel.matches('.show, .showing, .hiding')) {
            panel.addEventListener('hidden.bs.offcanvas', () => offcanvas.dispose(), { once: true });
            offcanvas.hide();
        } else {
            offcanvas.dispose();
        }
    }, { once: true });
})();
