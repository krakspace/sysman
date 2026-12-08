(() => {
    const root = document.documentElement;
    const narrowViewport = window.matchMedia('(width < 992px)');
    const openKey = 'sysman.sidebar.open';
    let desktopOpen = readPreference(openKey) !== 'false';
    let mobileOpen = false;

    applySidebarState();
    root.dataset.sidebarReady = '';

    function applySidebarState() {
        const isMobile = narrowViewport.matches;
        const open = isMobile ? mobileOpen : desktopOpen;
        root.dataset.sidebarOpen = String(open);

        if (!isMobile && !open) {
            root.dataset.bsSidebar = 'folded-hover';
        } else {
            delete root.dataset.bsSidebar;
        }

        return open;
    }

    function readPreference(key) {
        try {
            return localStorage.getItem(key);
        } catch {
            return null;
        }
    }

    function savePreference(key, value) {
        try {
            localStorage.setItem(key, value);
        } catch {
            return;
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        const sidebar = document.getElementById('app-sidebar');
        const toggle = document.getElementById('sidebar-toggle');
        const backdrop = document.querySelector('.sidebar-backdrop');
        const main = document.getElementById('app-main');

        function updateSidebar() {
            const open = applySidebarState();
            const toggleText = narrowViewport.matches
                ? (open ? 'Tutup sidebar' : 'Buka sidebar')
                : (open ? 'Ciutkan sidebar' : 'Perluas sidebar');

            toggle.setAttribute('aria-expanded', String(open));
            toggle.setAttribute('aria-label', toggleText);
            toggle.title = toggleText;
            main.inert = narrowViewport.matches && open;
        }

        function closeMobileSidebar() {
            mobileOpen = false;
            updateSidebar();
            toggle.focus();
        }

        toggle.addEventListener('click', () => {
            if (narrowViewport.matches) {
                mobileOpen = !mobileOpen;
                updateSidebar();

                if (mobileOpen) {
                    const activeLink = sidebar.querySelector('[aria-current="page"]');
                    (activeLink ?? sidebar.querySelector('#sidebar-nav a')).focus();
                }

                return;
            }

            desktopOpen = !desktopOpen;
            savePreference(openKey, String(desktopOpen));
            updateSidebar();
        });

        backdrop.addEventListener('click', closeMobileSidebar);

        document.addEventListener('app:page-changed', () => {
            mobileOpen = false;
            updateSidebar();
        });

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && narrowViewport.matches && mobileOpen) {
                closeMobileSidebar();
            }
        });

        narrowViewport.addEventListener('change', () => {
            const focusWasInSidebar = sidebar.contains(document.activeElement);
            mobileOpen = false;
            updateSidebar();

            if (focusWasInSidebar && root.dataset.sidebarOpen === 'false') {
                toggle.focus();
            }
        });

        updateSidebar();
    });
})();
