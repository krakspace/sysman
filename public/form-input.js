(() => {
    const textTypes = new Set(['text', 'textarea', 'search', 'email', 'tel', 'url']);
    const passwordNames = new Set(['current_password', 'password', 'password_confirmation']);
    const protectedForm = 'form[data-protect-unsaved]';
    let nativeSubmission;

    function formChanged(form) {
        if (form.hidden || form.closest('.modal:not(.show), .offcanvas:not(.show):not(.showing)')) return false;
        if (form.hasAttribute('data-app-submitted') || form.getAttribute('aria-busy') === 'true') return false;
        if (form.hasAttribute('data-unsaved-staged')) return true;

        return Array.from(form.elements).some(field => {
            if (!field.name || field.matches(':disabled') || ['hidden', 'button', 'reset', 'submit'].includes(field.type)) return false;
            if (field.type === 'checkbox' || field.type === 'radio') return field.checked !== field.defaultChecked;
            if (field.type === 'file') return field.files.length > 0;
            if (field instanceof HTMLSelectElement) {
                const options = [...field.options];
                const defaults = options.filter(option => option.defaultSelected);
                const selected = field.multiple ? defaults : [defaults.at(-1) ?? options.find(option => !option.disabled)];
                return options.some(option => option.selected !== selected.includes(option));
            }
            return field.value !== field.defaultValue;
        });
    }

    const changedForms = scope => [...scope.querySelectorAll(protectedForm)].filter(formChanged);
    const confirmDiscard = () => window.confirm(window.appText('Buang perubahan yang belum disimpan?'));

    document.addEventListener('DOMContentLoaded', () => {
        document.getElementById('app-main')?.addEventListener('app:before-tab-change', event => {
            if (changedForms(event.currentTarget).length && !confirmDiscard()) event.preventDefault();
        });
    });

    for (const kind of ['modal', 'offcanvas']) {
        document.addEventListener(`hide.bs.${kind}`, event => {
            if (event.target.closest('[data-app-replacing]')) return;
            if (event.target.querySelector('form[aria-busy="true"]')) {
                event.preventDefault();
                return;
            }
            const changed = changedForms(event.target);
            if (changed.length && !confirmDiscard()) event.preventDefault();
            else changed.forEach(form => form.reset());
        });
    }

    window.addEventListener('beforeunload', event => {
        if (nativeSubmission || !changedForms(document).length) return;
        event.preventDefault();
        event.returnValue = true;
    });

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

    window.addEventListener('submit', event => {
        queueMicrotask(() => {
            if (!event.defaultPrevented) nativeSubmission = event.target;
        });
    });
    window.addEventListener('pageshow', () => { nativeSubmission = undefined; });
})();
