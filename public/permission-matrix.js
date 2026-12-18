(() => {
    const matrix = document.querySelector('[data-permission-matrix]');
    if (!matrix) return;

    matrix.querySelectorAll('[data-matrix-filter]').forEach((panel) => {
        const search = panel.querySelector('[data-matrix-search]');
        const input = search.querySelector('input');
        const items = panel.querySelectorAll('[data-matrix-item]');
        const groups = panel.querySelectorAll('[data-matrix-group]');
        const empty = panel.querySelector('[data-matrix-empty]');
        const results = panel.querySelector('[data-matrix-results]');
        if (items.length === 0) return;

        function filter() {
            const query = input.value.trim().toLowerCase();
            let visible = 0;
            items.forEach((item) => {
                const matches = item.dataset.matrixItem.toLowerCase().includes(query);
                item.classList.toggle('d-none', !matches);
                if (matches) {
                    visible++;
                }
            });
            groups.forEach((group) => {
                group.classList.toggle('d-none', !group.querySelector('[data-matrix-item]:not(.d-none)'));
            });
            empty.classList.toggle('d-none', visible > 0);
            results.textContent = query ? window.appText(results.dataset.matrixResults, { count: visible }) : '';
        }

        search.classList.remove('d-none');
        input.addEventListener('input', filter);
        filter();
    });

    const editor = matrix.querySelector('[data-matrix-editor]');
    if (!editor) return;
    const form = editor.querySelector('[data-matrix-form]');
    const permissions = [...form.querySelectorAll('input[name="pages[]"]')];
    const groups = [...form.querySelectorAll('[data-matrix-group]')].map((group) => ({
        count: group.querySelector('[data-matrix-group-count]'),
        permissions: [...group.querySelectorAll('input[name="pages[]"]')],
    }));
    const heading = editor.querySelector('#permissions-heading');
    const caption = editor.querySelector('caption');
    const total = editor.querySelector('[data-matrix-total]');
    const changes = form.querySelector('[data-matrix-changes]');
    const reset = form.querySelector('[data-matrix-reset]');
    const save = form.querySelector('[type="submit"]');
    const feedback = form.querySelector('[data-matrix-save-feedback]');
    const roleLinks = [...matrix.querySelectorAll('[data-matrix-role]')];
    const notice = matrix.querySelector('#matrix-role-notice');
    const noticeMessage = notice.querySelector('[data-matrix-role-message]');
    const announcement = matrix.querySelector('[data-matrix-role-announcement]');
    const matrixPath = new URL(matrix.dataset.matrixUrl).pathname;
    const pageSignal = window.appPageSignal;
    let saving = false;
    let roleRequest = null;

    function updateSummary() {
        let changed = 0;
        let selected = 0;
        groups.forEach((group) => {
            const granted = group.permissions.filter((permission) => permission.checked).length;
            group.count.textContent = `${granted}/${group.permissions.length}`;
            selected += granted;
        });
        permissions.forEach((permission) => {
            const modified = permission.checked !== permission.defaultChecked;
            permission.closest('tr').toggleAttribute('data-matrix-changed', modified);
            if (modified) {
                changed++;
            }
        });
        total.textContent = selected;
        const summary = changed ? ':count perubahan belum disimpan' : 'Belum ada perubahan';
        changes.textContent = window.appText(saving ? 'Menyimpan izin…' : summary, { count: changed });
        reset.disabled = saving || roleRequest !== null || changed === 0;
        save.disabled = saving || roleRequest !== null;
        save.classList.toggle('btn-loading', saving);
    }

    function notifyRole(message, failed = false) {
        notice.classList.toggle('alert-success', !failed);
        notice.classList.toggle('alert-danger', failed);
        const text = window.appText(message);
        noticeMessage.textContent = text;
        notice.hidden = false;
        if (notice.showPopover && !notice.matches(':popover-open')) {
            notice.showPopover();
        }
        if (document.ariaNotify) {
            document.ariaNotify(text);
        } else {
            announcement.textContent = text;
        }
    }

    function setRoleRequest(signal) {
        roleRequest = signal;
        editor.setAttribute('aria-busy', String(signal !== null));
        permissions.forEach((permission) => { permission.disabled = signal !== null; });
        updateSummary();
    }

    async function selectRole(url, signal) {
        if (saving) {
            notifyRole('Tunggu hingga penyimpanan izin selesai sebelum pindah peran.', true);
            return false;
        }

        const failure = 'Izin peran gagal dimuat. Coba lagi.';
        setRoleRequest(signal);
        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                redirect: 'error',
                signal,
            });
            signal.throwIfAborted();
            if (!response.ok) {
                notifyRole(response.status === 404 ? 'Peran ini sudah tidak tersedia.' : failure, true);
                return false;
            }

            const role = await response.json();
            signal.throwIfAborted();
            if (!Array.isArray(role?.pages) || typeof role.name !== 'string' || typeof role.update_url !== 'string') {
                notifyRole(failure, true);
                return false;
            }
            const allowed = new Set(role.pages);
            form.action = role.update_url;
            heading.textContent = role.name;
            caption.textContent = window.appText('Akses halaman untuk peran :role', { role: role.name });
            permissions.forEach((permission) => {
                const checked = allowed.has(permission.value);
                permission.defaultChecked = checked;
                permission.checked = checked;
            });
            matrix.querySelector('[data-matrix-role][aria-current="page"]')?.removeAttribute('aria-current');
            roleLinks.find((link) => link.dataset.matrixRole === role.uuid)?.setAttribute('aria-current', 'page');
            editor.querySelector('[data-matrix-validation-error]')?.remove();
            feedback.textContent = '';
            notifyRole(window.appText('Peran :role dipilih.', { role: role.name }));
            return true;
        } catch {
            if (!signal.aborted) notifyRole(failure, true);
            return false;
        } finally {
            if (roleRequest === signal) setRoleRequest(null);
        }
    }

    matrix.closest('#app-main').addEventListener('app:before-navigate', (event) => {
        const { url, signal } = event.detail;
        if (url.pathname === matrixPath && roleLinks.some((link) => link.dataset.matrixRole === url.searchParams.get('role'))) {
            event.detail.update = () => selectRole(url, signal);
        }
    }, { signal: pageSignal });

    notice.querySelector('[data-matrix-notice-close]').addEventListener('click', (event) => {
        event.preventDefault();
        const activeRole = matrix.querySelector('[data-matrix-role][aria-current="page"]');
        const focusTarget = activeRole?.getClientRects().length ? activeRole : matrix.querySelector('#matrix-role-search');
        notice.hidePopover?.();
        notice.hidden = true;
        announcement.textContent = '';
        (focusTarget ?? matrix.querySelector('[data-role-open]'))?.focus({ preventScroll: true });
    });

    function showFeedback(message, failed) {
        feedback.classList.toggle('text-danger', failed);
        feedback.classList.toggle('text-success', !failed);
        feedback.textContent = window.appText(message);
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (saving || roleRequest !== null) return;

        const payload = new FormData(form);
        const submitted = new Set(payload.getAll('pages[]'));
        const failure = 'Penyimpanan izin belum dapat dikonfirmasi. Coba lagi.';
        saving = true;
        form.setAttribute('aria-busy', 'true');
        feedback.textContent = '';
        updateSummary();

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: payload,
                redirect: 'error',
                signal: pageSignal,
            });
            if (!response.ok) {
                if (response.status === 422) {
                    const { errors } = await response.json();
                    showFeedback(Object.values(errors ?? {}).flat()[0] ?? 'Pilihan halaman tidak valid.', true);
                    return;
                }
                const error = {
                    401: 'Sesi berakhir. Masuk kembali untuk menyimpan izin.',
                    403: 'Anda tidak memiliki akses untuk mengubah izin ini.',
                    419: 'Sesi berakhir. Muat ulang halaman sebelum menyimpan lagi.',
                }[response.status] ?? failure;
                showFeedback(error, true);
                return;
            }

            const { message } = await response.json();
            if (typeof message !== 'string') {
                showFeedback(failure, true);
                return;
            }
            permissions.forEach((permission) => {
                const checked = permission.checked;
                permission.defaultChecked = submitted.has(permission.value);
                permission.checked = checked;
            });
            showFeedback(message, false);
        } catch {
            if (!pageSignal?.aborted) {
                showFeedback(failure, true);
            }
        } finally {
            saving = false;
            form.removeAttribute('aria-busy');
            updateSummary();
        }
    });

    changes.classList.remove('d-none');
    reset.classList.remove('d-none');
    form.addEventListener('change', updateSummary);
    reset.addEventListener('click', () => {
        form.reset();
        save.focus({ preventScroll: true });
        updateSummary();
    });
    updateSummary();
})();
