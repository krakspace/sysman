(() => {
    let replayingForm = null;
    let confirming = false;

    function getTheme() {
        return document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light';
    }

    async function appConfirm(options = {}) {
        const i18n = window.__i18n || {};
        const title = options.title || i18n.confirmTitle || 'Apakah Anda yakin?';
        const text = options.text || options.detail || '';
        const confirmButtonText = options.confirmText || options.label || i18n.confirmButton || 'Konfirmasi';
        const cancelButtonText = options.cancelText || i18n.cancelButton || 'Batal';
        const variant = options.variant === 'danger' ? 'danger' : 'primary';
        const icon = options.icon || (variant === 'danger' ? 'warning' : 'question');

        if (typeof window.Swal === 'undefined') {
            return window.confirm(text ? `${title}\n\n${text}` : title);
        }

        const result = await window.Swal.fire({
            target: options.target || document.body,
            title,
            text: text || undefined,
            icon,
            showCancelButton: true,
            confirmButtonText,
            cancelButtonText,
            reverseButtons: true,
            focusCancel: variant === 'danger',
            theme: getTheme(),
            customClass: {
                confirmButton: variant === 'danger' ? 'btn btn-danger' : 'btn btn-primary',
                cancelButton: 'btn btn-secondary',
                actions: 'gap-2',
            },
            buttonsStyling: false,
        });

        return Boolean(result.isConfirmed);
    }

    window.appConfirm = appConfirm;

    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || form === replayingForm) {
            return;
        }

        const submitter = event.submitter instanceof HTMLElement ? event.submitter : null;
        const source = submitter?.dataset.confirmTitle ? submitter.dataset : form.dataset;
        if (!source.confirmTitle) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();
        if (confirming) return;

        confirming = true;
        let confirmed;
        try {
            confirmed = await appConfirm({
                title: source.confirmTitle,
                detail: source.confirmDetail || '',
                label: source.confirmLabel || '',
                cancelText: source.confirmCancel || '',
                variant: source.confirmVariant || 'primary',
                icon: source.confirmIcon || '',
                target: form.closest('dialog[open], .modal.show'),
            });
        } finally {
            confirming = false;
        }

        if (!confirmed || !form.isConnected) {
            return;
        }

        if (submitter && (submitter.form !== form || submitter.disabled)) {
            return;
        }

        replayingForm = form;
        try {
            form.requestSubmit(submitter || undefined);
        } finally {
            replayingForm = null;
        }
    }, { capture: true });
})();
