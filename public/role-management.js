(() => {
    const management = document.querySelector('[data-role-management]');
    const panel = management?.querySelector('#role-offcanvas');
    if (!panel || !window.tabler?.Offcanvas) return;

    const offcanvas = window.tabler.Offcanvas.getOrCreateInstance(panel);
    const title = panel.querySelector('#role-offcanvas-title');
    const entry = panel.querySelector('[data-role-entry]');
    const name = entry.querySelector('#role-name');
    const draft = management.querySelector('[data-role-draft]');
    const draftName = draft.elements.namedItem('name');
    const draftRole = draft.elements.namedItem('editor_role');
    const draftMethod = draft.elements.namedItem('_method');
    const draftLabel = draft.querySelector('[data-role-draft-name]');
    const openButtons = management.querySelectorAll('[data-role-open]');
    const add = management.querySelector('[data-role-open]:not([data-role-id])');
    let trigger;
    let staged = false;

    openButtons.forEach((button) => {
        button.classList.remove('d-none');
        button.addEventListener('click', () => {
            trigger = button;
            staged = false;
            const roleId = button.dataset.roleId ?? '';
            title.textContent = roleId ? 'Edit Peran' : 'Tambah Peran';
            name.value = draftRole.value === roleId && !draft.hidden ? draftName.value : (button.dataset.roleName ?? '');
            name.setCustomValidity('');
            offcanvas.show(button);
        });
    });

    panel.addEventListener('shown.bs.offcanvas', () => name.focus());
    panel.addEventListener('hidden.bs.offcanvas', () => {
        if (!management.isConnected) return;
        const focusTarget = staged ? draft.querySelector('[type="submit"]') : trigger;
        focusTarget?.focus({ preventScroll: true });
    });

    name.addEventListener('input', () => name.setCustomValidity(''));
    entry.addEventListener('submit', (event) => {
        event.preventDefault();
        const value = name.value.trim();
        if (!value) {
            name.setCustomValidity('Isi nama peran.');
            name.reportValidity();
            return;
        }

        draft.setAttribute('action', trigger.dataset.roleAction);
        draftRole.value = trigger.dataset.roleId ?? '';
        draftMethod.disabled = !draftRole.value;
        draftName.value = draftLabel.textContent = value;
        draft.querySelector('[data-role-error]')?.remove();
        draft.hidden = false;
        staged = true;
        offcanvas.hide();
    });

    draft.querySelector('[data-role-clear]').addEventListener('click', () => {
        draftName.value = draftRole.value = draftLabel.textContent = '';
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
