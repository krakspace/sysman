(() => {
    let pageLifetime = new AbortController();
    window.appPageSignal = pageLifetime.signal;

    document.addEventListener('DOMContentLoaded', () => {
        const main = document.getElementById('app-main');
        const menu = document.getElementById('sidebar-nav');
        const pageScripts = document.getElementById('app-page-scripts');
        const stylesSelector = 'link[data-app-shell-style] ~ link[rel="stylesheet"]';
        const sharedScripts = new Set([...pageScripts.querySelectorAll('script[data-app-shared][src]')].map(script => script.src));
        const documentId = `${Date.now()}-${Math.random()}`;
        const scrollPositions = new Map();
        let nextEntry = 0;
        let currentEntry = nextEntry;
        let currentPath = location.pathname;
        let rendering = Promise.resolve();
        let pending;

        history.replaceState({ ...history.state, sysmanPage: { documentId, entry: currentEntry } }, '');
        history.scrollRestoration = 'manual';

        async function updateStyles(page, url, signal) {
            const previous = [...document.querySelectorAll(stylesSelector)];
            const existing = new Set(previous.map(link => link.href));
            const desired = new Set();
            const added = [];
            const loading = [];

            for (const source of page.querySelectorAll(stylesSelector)) {
                const href = new URL(source.getAttribute('href'), url).href;
                if (desired.has(href)) continue;
                desired.add(href);
                if (existing.has(href)) continue;

                const link = document.importNode(source, true);
                const media = link.media;
                link.href = href;
                link.media = 'not all';
                added.push([link, media]);
                loading.push(new Promise((resolve, reject) => {
                    link.onload = resolve;
                    link.onerror = reject;
                }));
            }

            try {
                document.head.append(...added.map(([link]) => link));
                await Promise.all(loading);
                signal.throwIfAborted();
            } catch (error) {
                added.forEach(([link]) => link.remove());
                throw error;
            }

            previous.filter(link => !desired.has(link.href)).forEach(link => link.remove());
            added.forEach(([link, media]) => { link.media = media; });
        }

        async function runScripts(sources, url) {
            const loading = [];

            for (const source of sources) {
                const src = source.hasAttribute('src') ? new URL(source.getAttribute('src'), url).href : null;
                const shared = src && source.hasAttribute('data-app-shared');
                if (shared && sharedScripts.has(src)) continue;

                const script = document.createElement('script');
                for (const { name, value } of source.attributes) script.setAttribute(name, value);

                if (src) {
                    script.src = src;
                    // Download deferred scripts together and execute them in document order.
                    script.async = false;
                    if (shared) sharedScripts.add(src);
                    loading.push(new Promise((resolve, reject) => {
                        script.onload = resolve;
                        script.onerror = () => {
                            if (shared) sharedScripts.delete(src);
                            reject(new Error('Page script could not load.'));
                        };
                    }));
                } else {
                    script.textContent = source.textContent;
                }

                pageScripts.append(script);
            }

            const results = await Promise.allSettled(loading);
            const failed = results.find(result => result.status === 'rejected');
            if (failed) throw failed.reason;
        }

        async function showPage(page, url, signal, historyEntry) {
            signal.throwIfAborted();
            const nextMain = page.getElementById('app-main');
            const nextMenu = page.getElementById('sidebar-nav');
            const nextScripts = page.getElementById('app-page-scripts');
            if (!nextMain || !nextMenu || !nextScripts ||
                nextMain.dataset.appSession !== main.dataset.appSession || nextMain.dataset.appUser !== main.dataset.appUser) {
                throw new Error('The response uses a different layout or session.');
            }

            scrollPositions.set(currentEntry, { left: window.scrollX, top: window.scrollY });
            await updateStyles(page, url, signal);
            signal.throwIfAborted();

            if (historyEntry === undefined) {
                historyEntry = ++nextEntry;
                history.pushState({ sysmanPage: { documentId, entry: historyEntry } }, '', url);
            }
            currentEntry = historyEntry;
            currentPath = url.pathname;

            const sources = [...nextMain.querySelectorAll('script'), ...nextScripts.querySelectorAll('script')];
            sources.forEach(script => script.remove());

            pageLifetime.abort();
            pageLifetime = new AbortController();
            window.appPageSignal = pageLifetime.signal;

            document.title = page.title;
            main.replaceChildren(...nextMain.childNodes);
            menu.querySelectorAll('.sidebar-submenu').forEach(item => window.tabler?.Collapse?.getInstance(item)?.dispose());
            menu.replaceChildren(...nextMenu.childNodes);
            pageScripts.replaceChildren(...nextScripts.childNodes);
            document.dispatchEvent(new Event('app:page-changed'));
            await runScripts(sources, url);
        }

        async function navigate(url, historyEntry) {
            pending?.abort();
            const request = new AbortController();
            const { signal } = request;
            pending = request;
            main.setAttribute('aria-busy', 'true');

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'text/html' },
                    cache: 'no-store',
                    redirect: 'error',
                    signal,
                });
                if (!response.ok || !response.headers.get('Content-Type')?.includes('text/html')) {
                    throw new Error('The response is not a page.');
                }
                const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                const render = rendering.then(() => showPage(page, url, signal, historyEntry));
                rendering = render.catch(() => {});
                await render;
                if (signal.aborted) return;

                if (!main.contains(document.activeElement)) main.focus({ preventScroll: true });
                const scroll = scrollPositions.get(historyEntry) ?? { left: 0, top: 0 };
                window.scrollTo({ ...scroll, behavior: 'instant' });
            } catch {
                if (signal.aborted) return;
                if (url.href === location.href) location.reload();
                else location.assign(url.href);
            } finally {
                if (pending === request) {
                    pending = undefined;
                    main.removeAttribute('aria-busy');
                }
            }
        }

        document.addEventListener('click', (event) => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const link = event.target instanceof Element && event.target.closest('#app-sidebar a[href], .app-navbar a.navbar-brand[href]');
            if (!link || link.hasAttribute('download') || (link.target && link.target !== '_self')) return;

            const url = new URL(link.href);
            if (url.origin !== location.origin || url.hash) return;

            event.preventDefault();
            if (url.href === location.href && currentEntry === history.state?.sysmanPage?.entry) {
                pending?.abort();
                return;
            }
            navigate(url);
        });

        window.addEventListener('popstate', (event) => {
            const entry = event.state?.sysmanPage;
            if (entry?.documentId === documentId && entry.entry !== currentEntry) {
                navigate(new URL(location.href), entry.entry);
                return;
            }

            pending?.abort();
            if (location.pathname !== currentPath) location.reload();
        });
    });
})();
