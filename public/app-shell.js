(() => {
    const root = document.documentElement;
    const openKey = 'sysman.sidebar.open';
    root.dataset.sidebarOpen = String(readSidebarState());
    root.dataset.sidebarReady = '';

    function readSidebarState() {
        try {
            return sessionStorage.getItem(openKey) === 'true';
        } catch {
            return root.dataset.sidebarOpen === 'true';
        }
    }

    function mountTruncatedText() {
        const Tooltip = window.tabler?.Tooltip;
        if (!Tooltip) return;

        const tooltips = new Map();
        const observer = new ResizeObserver((entries) => {
            for (const { target } of entries) {
                const trigger = target.closest('[data-truncated-text]');
                const clipped = target.scrollWidth > target.clientWidth;
                if (trigger?.matches('span, strong')) {
                    if (clipped) trigger.tabIndex = 0;
                    else trigger.removeAttribute('tabindex');
                }
                if (!clipped) tooltips.get(trigger)?.hide();
            }
        });

        const signal = window.appPageSignal;
        function mount(trigger) {
            if (!trigger.isConnected || tooltips.has(trigger)) return;
            const lifetime = new AbortController();
            const listenerOptions = { signal: lifetime.signal };
            const text = trigger.querySelector('.app-truncated-text') ?? trigger;
            const tooltip = Tooltip.getOrCreateInstance(trigger, {
                container: document.body,
                title: () => text.textContent.trim(),
                customClass: 'app-text-tooltip',
                trigger: 'manual',
                animation: false,
            });
            let popup;
            let leaveTimer;
            const cancelHide = () => clearTimeout(leaveTimer);
            const hide = () => {
                cancelHide();
                tooltip.hide();
                popup = null;
            };
            const show = () => {
                cancelHide();
                if (!popup && text.scrollWidth > text.clientWidth) tooltip.show();
            };
            const scheduleHide = () => {
                cancelHide();
                leaveTimer = setTimeout(() => {
                    if (!trigger.matches(':hover, :focus-within') && !popup?.matches(':hover')) hide();
                }, 160);
            };

            trigger.addEventListener('inserted.bs.tooltip', () => {
                popup = document.getElementById(trigger.getAttribute('aria-describedby'));
                if (!popup) return;
                // Assistive technology already receives the full text from the trigger.
                popup.setAttribute('aria-hidden', 'true');
                trigger.removeAttribute('aria-describedby');
                popup.addEventListener('pointerenter', cancelHide);
                popup.addEventListener('pointerleave', scheduleHide);
            }, listenerOptions);
            trigger.addEventListener('focusin', show, listenerOptions);
            trigger.addEventListener('focusout', scheduleHide, listenerOptions);
            trigger.addEventListener('pointerenter', show, listenerOptions);
            trigger.addEventListener('pointerleave', scheduleHide, listenerOptions);
            tooltips.set(trigger, { tooltip, hide, text, lifetime, isOpen: () => Boolean(popup) });
            observer.observe(text);
        }

        function unmount(trigger, instance) {
            observer.unobserve(instance.text);
            instance.lifetime.abort();
            instance.hide();
            instance.tooltip.dispose();
            tooltips.delete(trigger);
        }

        document.querySelectorAll('[data-truncated-text]').forEach(mount);
        const changes = new MutationObserver(records => {
            for (const [trigger, instance] of tooltips) {
                if (!trigger.isConnected) unmount(trigger, instance);
            }
            for (const record of records) {
                for (const node of record.addedNodes) {
                    if (!(node instanceof Element)) continue;
                    if (node.matches('[data-truncated-text]')) mount(node);
                    node.querySelectorAll('[data-truncated-text]').forEach(mount);
                }
            }
        });
        changes.observe(document.getElementById('app-main'), { childList: true, subtree: true });

        document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            for (const instance of tooltips.values()) {
                if (!instance.isOpen()) continue;
                event.preventDefault();
                instance.hide();
            }
        }, { capture: true, signal });
        signal?.addEventListener('abort', () => {
            changes.disconnect();
            for (const [trigger, instance] of tooltips) unmount(trigger, instance);
            observer.disconnect();
        }, { once: true });
    }

    document.addEventListener('DOMContentLoaded', () => {
        const sidebar = document.getElementById('app-sidebar');
        const toggle = document.getElementById('sidebar-toggle');
        const mobileViewport = window.matchMedia('(width < 992px)');
        const i18n = window.__i18n || {};

        function updateSidebar(open) {
            root.dataset.sidebarOpen = String(open);
            const toggleText = open ? (i18n.closeSidebar || 'Tutup sidebar') : (i18n.openSidebar || 'Buka sidebar');

            toggle.setAttribute('aria-expanded', String(open));
            toggle.setAttribute('aria-label', toggleText);
            toggle.title = toggleText;
        }

        function setSidebarOpen(open) {
            root.toggleAttribute('data-sidebar-animate', open);
            updateSidebar(open);
            try {
                sessionStorage.setItem(openKey, String(open));
            } catch {
                // The current page can still toggle the sidebar when storage is unavailable.
            }
        }

        function openSidebar() {
            setSidebarOpen(true);
            (sidebar.querySelector('[aria-current="page"]:not(.collapse:not(.show) *)')
                ?? sidebar.querySelector('#sidebar-nav a')).focus({ preventScroll: true });
        }

        function closeSidebar() {
            setSidebarOpen(false);
            toggle.focus({ preventScroll: true });
        }

        toggle.addEventListener('click', () => {
            if (root.dataset.sidebarOpen === 'true') {
                closeSidebar();
            } else {
                openSidebar();
            }
        });

        sidebar.addEventListener('click', (event) => {
            if (!mobileViewport.matches || event.defaultPrevented || event.button !== 0
                || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;

            if (event.target instanceof Element && event.target.closest('#sidebar-nav a[href]')) {
                closeSidebar();
            }
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && !event.defaultPrevented && root.dataset.sidebarOpen === 'true') {
                closeSidebar();
            }
        });

        window.addEventListener('pageshow', (event) => {
            if (event.persisted) {
                updateSidebar(readSidebarState());
            }
        });

        updateSidebar(root.dataset.sidebarOpen === 'true');
        mountTruncatedText();
    });

    document.addEventListener('app:page-changed', mountTruncatedText);
})();
