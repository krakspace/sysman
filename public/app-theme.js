(() => {
    const storageKey = 'sysman.theme';
    const root = document.documentElement;

    function readTheme() {
        try {
            const saved = localStorage.getItem(storageKey);
            if (saved === 'dark' || saved === 'light') {
                return saved;
            }
        } catch {
            return root.dataset.bsTheme || 'light';
        }

        return 'light';
    }

    function applyTheme(theme) {
        const resolved = theme === 'dark' ? 'dark' : 'light';
        root.setAttribute('data-bs-theme', resolved);
        return resolved;
    }

    function syncButtons(theme) {
        const i18n = window.__i18n || {};
        const nextTheme = theme === 'dark' ? 'light' : 'dark';
        const label = nextTheme === 'dark'
            ? (i18n.darkMode || 'Mode gelap')
            : (i18n.lightMode || 'Mode terang');

        document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
            button.setAttribute('aria-pressed', String(theme === 'dark'));
            button.setAttribute('aria-label', label);
            button.title = label;

            const moon = button.querySelector('[data-theme-icon="dark"]');
            const sun = button.querySelector('[data-theme-icon="light"]');
            if (moon) {
                moon.hidden = theme === 'dark';
                moon.classList.toggle('d-none', theme === 'dark');
            }
            if (sun) {
                sun.hidden = theme !== 'dark';
                sun.classList.toggle('d-none', theme !== 'dark');
            }
        });
    }

    const initialTheme = applyTheme(readTheme());

    document.addEventListener('DOMContentLoaded', () => {
        syncButtons(root.getAttribute('data-bs-theme') || initialTheme);
    });

    window.addEventListener('storage', (event) => {
        if (event.key === storageKey || event.key === null) syncButtons(applyTheme(readTheme()));
    });

    window.addEventListener('pageshow', (event) => {
        if (event.persisted) syncButtons(applyTheme(readTheme()));
    });

    document.addEventListener('click', (event) => {
        const button = event.target instanceof Element
            ? event.target.closest('[data-theme-toggle]')
            : null;
        if (!button) {
            return;
        }

        const current = root.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light';
        const next = current === 'dark' ? 'light' : 'dark';
        applyTheme(next);
        try {
            localStorage.setItem(storageKey, next);
        } catch {
            // Ignore storage write errors.
        }
        syncButtons(next);
    });
})();
