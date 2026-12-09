(() => {
    const textTypes = new Set(['text', 'textarea', 'search', 'email', 'tel', 'url']);
    const passwordNames = new Set(['current_password', 'password', 'password_confirmation']);

    function trimFields(form) {
        let changed = false;
        for (const field of form.elements) {
            if (!textTypes.has(field.type) || !field.name || field.readOnly ||
                field.matches(':disabled') || passwordNames.has(field.name)) continue;

            const value = field.value.trim();
            if (value !== field.value) {
                field.value = value;
                changed = true;
            }
        }
        return changed;
    }

    document.addEventListener('click', event => {
        const submitter = event.target instanceof Element ? event.target.closest('button, input') : null;
        if (submitter?.type === 'submit' && submitter.form && !submitter.matches(':disabled')) {
            trimFields(submitter.form);
        }
    }, true);

    document.addEventListener('submit', event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !trimFields(form) ||
            form.noValidate || event.submitter?.formNoValidate || form.reportValidity()) return;

        event.preventDefault();
        event.stopImmediatePropagation();
    }, true);
})();
