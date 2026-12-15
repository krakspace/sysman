(() => {
    const root = document.querySelector('[data-sop-notifications]');
    if (!root) return;

    const toggle = root.querySelector('[data-notification-toggle]');
    const badge = root.querySelector('[data-notification-badge]');
    const status = root.querySelector('[data-notification-status]');
    const list = root.querySelector('[data-notification-list]');
    const pages = root.querySelector('[data-notification-pages]');
    const prev = root.querySelector('[data-notification-prev]');
    const next = root.querySelector('[data-notification-next]');
    const toasts = root.querySelector('[data-notification-toasts]');
    const announcement = root.querySelector('[data-notification-announcement]');
    const itemTemplate = root.querySelector('[data-notification-item]');
    const toastTemplate = root.querySelector('[data-notification-toast]');
    const dismissedKey = `sysman.sop-notifications.dismissed.${root.dataset.recipientId}.`;
    const dismissed = new Set();
    let page = 1;
    let loading = false;
    let markingRead = false;
    let readSequence = 0;
    let pendingToasts = [];

    function isDismissed(id) {
        if (dismissed.has(id)) return true;
        try {
            return localStorage.getItem(dismissedKey + id) === '1';
        } catch {
            return false;
        }
    }

    async function request(url, method = 'GET') {
        const response = await fetch(url, {
            method,
            cache: 'no-store',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': root.dataset.csrfToken },
        });
        if (!response.ok) throw new Error();
        return response.json();
    }

    function setUnread(count) {
        badge.textContent = count > 99 ? '99+' : count;
        badge.classList.toggle('d-none', count === 0);
        toggle.setAttribute('aria-label', window.appText(count ? 'Notifikasi SOP, :count belum dibaca' : 'Notifikasi SOP', { count }));
    }

    function describe(element, item) {
        const versionLabel = window.appText(item.revision === 1 ? 'Versi 1' : 'Revisi :revision', { revision: item.revision });
        const description = versionLabel + ' · ' + window.appText(item.action);
        element.querySelector('[data-notification-title]').textContent = item.title;
        element.querySelector('[data-notification-description]').textContent = description;
        return item.title + '. ' + description;
    }

    function setStatus(message) {
        status.textContent = window.appText(message);
        status.classList.toggle('d-none', !message);
    }

    async function markRead(button, unread, item) {
        if (markingRead) return false;
        const hadFocus = document.activeElement === button;
        markingRead = button.disabled = true;
        readSequence++;
        try {
            const data = await request(item.read_url, 'PATCH');
            setUnread(data.unread_count);
            if (hadFocus && (document.activeElement === button || document.activeElement === document.body)) {
                const enabled = [...list.querySelectorAll('[data-notification-read]:not(.d-none):not(:disabled)')];
                (enabled[0] ?? toggle).focus();
            }
            unread.classList.add('d-none');
            button.classList.add('d-none');
            item.read = true;
            setStatus('');
            return true;
        } catch {
            setStatus('Status baca gagal disimpan. Coba lagi.');
            return false;
        } finally {
            markingRead = button.disabled = false;
        }
    }

    function updateEmptyStatus() {
        const emptyMessage = page > 1 || !next.disabled
            ? 'Tidak ada notifikasi pada halaman ini.'
            : 'Belum ada notifikasi SOP.';
        setStatus(list.childElementCount ? '' : emptyMessage);
    }

    function renderInbox(data) {
        const rows = data.items.filter(item => !isDismissed(item.id)).map(item => {
            const row = itemTemplate.content.firstElementChild.cloneNode(true);
            describe(row, item);
            row.querySelector('[data-notification-date]').textContent = item.date;
            const unread = row.querySelector('[data-notification-unread]');
            const mark = row.querySelector('[data-notification-read]');
            const close = row.querySelector('[data-notification-close]');
            const link = row.querySelector('[data-notification-document]');
            unread.classList.toggle('d-none', item.read);
            mark.classList.toggle('d-none', item.read);
            mark.setAttribute('aria-label', window.appText('Tandai sudah dibaca: :title', { title: item.title }));
            mark.addEventListener('click', () => markRead(mark, unread, item));
            close.setAttribute('aria-label', window.appText('Tutup notifikasi: :title', { title: item.title }));
            close.addEventListener('click', async () => {
                if (!item.read && !(await markRead(mark, unread, item))) return;
                dismissed.add(item.id);
                try {
                    localStorage.setItem(dismissedKey + item.id, '1');
                } catch {
                    // The current inbox still keeps the item out of view.
                }
                if (document.activeElement === close) {
                    const nearby = row.nextElementSibling ?? row.previousElementSibling;
                    (nearby?.querySelector('[data-notification-close]') ?? toggle).focus();
                }
                row.remove();
                updateEmptyStatus();
            });
            link.href = item.document_url;
            link.addEventListener('click', event => {
                if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                window.tabler?.Dropdown?.getInstance(toggle)?.hide();
                if (window.appNavigate) {
                    event.preventDefault();
                    window.appNavigate(link.href);
                }
            });
            return row;
        });
        list.replaceChildren(...rows);
        page = data.page;
        prev.disabled = page <= 1;
        next.disabled = !data.has_more;
        pages.classList.toggle('d-flex', page > 1 || data.has_more);
        pages.classList.toggle('d-none', page <= 1 && !data.has_more);
        updateEmptyStatus();
    }

    function canShowToasts() {
        return !document.hidden && !document.querySelector('dialog[open]');
    }

    function showPendingToasts() {
        if (!pendingToasts.length || !canShowToasts()) return;
        const priorFocus = document.activeElement;
        const messages = pendingToasts.map(item => {
            const toast = toastTemplate.content.firstElementChild.cloneNode(true);
            let message;
            if (item.feedback) {
                message = item.title;
                toast.classList.add('sop-feedback-toast');
                toast.querySelector('[data-notification-title]').textContent = message;
                toast.querySelector('[data-notification-description]').hidden = true;
            } else {
                message = describe(toast, item);
            }
            const dismiss = () => {
                const hadFocus = toast.contains(document.activeElement);
                toast.remove();
                if (!toasts.childElementCount) {
                    toasts.hidePopover?.();
                    toasts.hidden = true;
                }
                if (hadFocus) {
                    const fallback = priorFocus?.isConnected && priorFocus !== document.body ? priorFocus : toggle;
                    (toasts.querySelector('[data-notification-dismiss]') ?? fallback).focus();
                }
            };
            toast.querySelector('[data-notification-dismiss]').addEventListener('click', dismiss);
            if (item.feedback) {
                const closeWhenIdle = () => {
                    if (!toast.isConnected) return;
                    if (toast.contains(document.activeElement)) {
                        toast.addEventListener('focusout', () => window.setTimeout(closeWhenIdle, 1000), { once: true });
                    } else {
                        dismiss();
                    }
                };
                window.setTimeout(closeWhenIdle, 6500);
            }
            toasts.append(toast);
            return message;
        });
        pendingToasts = [];
        const wasHidden = toasts.hidden;
        toasts.hidden = false;
        if (wasHidden) toasts.showPopover?.();
        if (typeof document.ariaNotify === 'function') document.ariaNotify(messages.join(' '));
        else announcement.textContent = messages.join(' ');
    }

    async function loadInbox(targetPage = page, poll = false) {
        if (loading || markingRead || document.hidden) return;
        loading = true;
        const sequence = readSequence;
        try {
            const url = new URL(root.dataset.inboxUrl);
            url.searchParams.set('page', targetPage);
            const data = await request(url);
            if (sequence !== readSequence) return;
            setUnread(data.unread_count);
            if (!poll || !list.childElementCount || toggle.getAttribute('aria-expanded') !== 'true') {
                renderInbox(data);
            }
            if (poll && data.has_new && !pendingToasts.length && !toasts.childElementCount && canShowToasts()) {
                const result = await request(root.dataset.toastsUrl, 'POST');
                pendingToasts.push(...result.items);
            }
            showPendingToasts();
        } catch {
            setStatus('Notifikasi gagal dimuat. Buka kembali menu untuk mencoba lagi.');
        } finally {
            loading = false;
        }
    }

    const poll = () => loadInbox(page, true);
    document.addEventListener('sop:feedback', event => {
        if (typeof event.detail !== 'string' || !event.detail.trim()) return;
        event.preventDefault();
        pendingToasts.push({ feedback: true, title: event.detail });
        showPendingToasts();
    });
    toggle.addEventListener('shown.bs.dropdown', () => loadInbox(1));
    prev.addEventListener('click', () => loadInbox(page - 1));
    next.addEventListener('click', () => loadInbox(page + 1));
    document.addEventListener('visibilitychange', poll);
    document.addEventListener('close', () => {
        if (pendingToasts.length) showPendingToasts();
        else poll();
    }, true);
    window.setInterval(poll, 45000);
    poll();
})();
