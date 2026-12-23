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
    let previousPage = null;
    let nextPage = null;
    let loading = false;
    let polling = false;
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

    function requestInbox(pageNumber) {
        const url = new URL(root.dataset.inboxUrl);
        url.searchParams.set('page', pageNumber);
        return request(url);
    }

    async function findVisiblePage(pageNumber, direction) {
        for (; pageNumber >= 1; pageNumber += direction) {
            const data = await requestInbox(pageNumber);
            const items = data.items.filter(item => !isDismissed(item.id));
            if (items.length) return { ...data, items };
            if (direction > 0 && !data.has_more) break;
        }
        return null;
    }

    function setUnread(count) {
        badge.textContent = count > 99 ? '99+' : count;
        badge.classList.toggle('d-none', count === 0);
        toggle.setAttribute('aria-label', window.appText(count ? 'Notifikasi SOP, :count belum dibaca' : 'Notifikasi SOP', { count }));
    }

    function describe(element, item) {
        const versionLabel = window.appText(item.revision === 1 ? 'Versi 1' : 'Revisi :revision', { revision: item.revision });
        const parts = [versionLabel, window.appText(item.action)];
        if (item.actor_name) parts.push(item.actor_name);
        const description = parts.join(' · ');
        element.querySelector('[data-notification-title]').textContent = item.title;
        element.querySelector('[data-notification-description]').textContent = description;
        return item.title + '. ' + description;
    }

    function setStatus(message) {
        status.textContent = window.appText(message);
        status.classList.toggle('d-none', !message);
    }

    async function markRead(button, unread, item) {
        if (loading || markingRead) return false;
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

    function setPagination(previous, following) {
        previousPage = previous;
        nextPage = following;
        const focused = document.activeElement;
        prev.disabled = previousPage === null;
        next.disabled = nextPage === null;
        const hasNavigation = !prev.disabled || !next.disabled;
        pages.classList.toggle('d-flex', hasNavigation);
        pages.classList.toggle('d-none', !hasNavigation);
        if ((focused === prev || focused === next) && focused.disabled) {
            (hasNavigation ? (prev.disabled ? next : prev) : toggle).focus();
        }
    }

    function renderInbox(items) {
        const rows = items.map(item => {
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
                if (loading || markingRead) return;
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
                if (!list.childElementCount) {
                    setPagination(null, null);
                    setStatus('Memuat notifikasi…');
                    await loadInbox(page);
                }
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
        setStatus(items.length ? '' : 'Belum ada notifikasi SOP.');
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
                if (!toast.isConnected) return;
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
            const progress = toast.querySelector('[data-notification-progress]');
            if (item.feedback) {
                const duration = 5000;
                toast.style.setProperty('--toast-duration', `${duration}ms`);
                const closeWhenIdle = () => {
                    if (!toast.isConnected) return;
                    if (toast.matches(':hover')) {
                        toast.addEventListener('mouseleave', () => window.setTimeout(closeWhenIdle, 500), { once: true });
                    } else if (toast.contains(document.activeElement)) {
                        toast.addEventListener('focusout', () => window.setTimeout(closeWhenIdle, 1000), { once: true });
                    } else {
                        dismiss();
                    }
                };
                if (progress) {
                    progress.addEventListener('animationend', closeWhenIdle, { once: true });
                }
                window.setTimeout(() => {
                    if (!toast.isConnected) return;
                    const animName = progress ? window.getComputedStyle(progress).animationName : 'none';
                    if (animName === 'none' || !progress) {
                        closeWhenIdle();
                    } else if (!toast.matches(':hover') && !toast.contains(document.activeElement)) {
                        closeWhenIdle();
                    }
                }, duration + 300);
            } else if (progress) {
                progress.hidden = true;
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

    async function loadInbox(targetPage = 1, direction = 1) {
        if (targetPage === null || loading || markingRead) return;
        loading = true;
        list.setAttribute('aria-busy', 'true');
        try {
            const data = await findVisiblePage(targetPage, direction)
                ?? await findVisiblePage(targetPage - direction, -direction);
            const [previous, following] = data ? await Promise.all([
                findVisiblePage(data.page - 1, -1),
                data.has_more ? findVisiblePage(data.page + 1, 1) : null,
            ]) : [];
            page = data?.page ?? 1;
            if (data) setUnread(data.unread_count);
            renderInbox(data?.items ?? []);
            setPagination(previous?.page ?? null, following?.page ?? null);
        } catch {
            setStatus('Notifikasi gagal dimuat. Buka kembali menu untuk mencoba lagi.');
        } finally {
            list.removeAttribute('aria-busy');
            loading = false;
        }
    }

    async function poll() {
        if (polling || markingRead || document.hidden) return;
        polling = true;
        const sequence = readSequence;
        try {
            const data = await requestInbox(1);
            if (sequence !== readSequence) return;
            setUnread(data.unread_count);
            if (data.unread_count && !list.childElementCount && toggle.getAttribute('aria-expanded') === 'true') {
                void loadInbox();
            }
            if (data.has_new && !pendingToasts.length && !toasts.childElementCount && canShowToasts()) {
                const result = await request(root.dataset.toastsUrl, 'POST');
                pendingToasts.push(...result.items);
            }
            showPendingToasts();
        } catch {
            if (!loading && !list.childElementCount) {
                setStatus('Notifikasi gagal dimuat. Buka kembali menu untuk mencoba lagi.');
            }
        } finally {
            polling = false;
        }
    }

    document.addEventListener('sop:feedback', event => {
        if (typeof event.detail !== 'string' || !event.detail.trim()) return;
        event.preventDefault();
        pendingToasts.push({ feedback: true, title: event.detail });
        showPendingToasts();
    });
    toggle.addEventListener('shown.bs.dropdown', () => loadInbox());
    prev.addEventListener('click', () => loadInbox(previousPage, -1));
    next.addEventListener('click', () => loadInbox(nextPage));
    document.addEventListener('visibilitychange', poll);
    document.addEventListener('close', () => {
        if (pendingToasts.length) showPendingToasts();
        else poll();
    }, true);
    window.setInterval(poll, 45000);
    poll();
})();
