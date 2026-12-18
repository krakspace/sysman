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

    async function waitForLogout(source) {
        const seconds = Number(source.logoutCountdown);
        if (!seconds || !window.Swal) return true;

        const message = (remaining) => source.logoutCountdownMessage.replace(':seconds', remaining);
        let tick;
        try {
            const result = await window.Swal.fire({
                titleText: source.logoutCountdownTitle,
                text: message(seconds),
                timer: seconds * 1000,
                timerProgressBar: true,
                showConfirmButton: false,
                showCancelButton: true,
                cancelButtonText: window.__i18n?.cancelButton || 'Batal',
                allowOutsideClick: false,
                theme: getTheme(),
                customClass: { cancelButton: 'btn btn-secondary' },
                buttonsStyling: false,
                didOpen: (popup) => {
                    const timer = popup.querySelector('.swal2-html-container');
                    timer.setAttribute('role', 'timer');
                    tick = setInterval(() => {
                        const remaining = Math.max(1, Math.ceil(window.Swal.getTimerLeft() / 1000));
                        const next = message(remaining);
                        if (timer.textContent !== next) timer.textContent = next;
                    }, 100);
                },
            });

            return result.dismiss === window.Swal.DismissReason.timer;
        } finally {
            clearInterval(tick);
        }
    }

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
            if (confirmed) confirmed = await waitForLogout(source);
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
