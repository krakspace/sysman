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
        document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
            const label = theme === 'dark' ? button.dataset.lightLabel : button.dataset.darkLabel;
            button.setAttribute('aria-pressed', String(theme === 'dark'));
            button.setAttribute('aria-label', label);
            button.title = label;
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
