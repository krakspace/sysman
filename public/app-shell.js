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

        function updateSidebar(open) {
            root.dataset.sidebarOpen = String(open);
            const toggleText = open ? 'Tutup sidebar' : 'Buka sidebar';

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
