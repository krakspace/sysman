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
    });
})();
