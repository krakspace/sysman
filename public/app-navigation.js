(() => {
    let pageLifetime = new AbortController();
    window.appPageSignal = pageLifetime.signal;

    if (!window.navigation || !window.NavigateEvent?.prototype.intercept) return;

    document.addEventListener('DOMContentLoaded', () => {
        const main = document.getElementById('app-main');
        const menu = document.getElementById('sidebar-nav');
        const pageScripts = document.getElementById('app-page-scripts');
        const stylesSelector = 'link[data-app-shell-style] ~ link[rel="stylesheet"]';
        const sharedScripts = new Set([...pageScripts.querySelectorAll('script[data-app-shared][src]')].map(script => script.src));
        let rendering = Promise.resolve();
        let pending;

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

        async function showPage(page, url, signal) {
            signal.throwIfAborted();
            const nextMain = page.getElementById('app-main');
            const nextMenu = page.getElementById('sidebar-nav');
            const nextScripts = page.getElementById('app-page-scripts');
            if (!nextMain || !nextMenu || !nextScripts ||
                nextMain.dataset.appSession !== main.dataset.appSession || nextMain.dataset.appUser !== main.dataset.appUser) {
                throw new Error('The response uses a different layout or session.');
            }

            await updateStyles(page, url, signal);
            signal.throwIfAborted();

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

        window.navigation.addEventListener('navigate', (event) => {
            const { destination, navigationType, signal } = event;
            if (!event.canIntercept || event.hashChange || event.downloadRequest !== null || event.formData || navigationType === 'reload') return;

            const sidebarLink = event.sourceElement?.closest('#app-sidebar a[href], .app-navbar a.navbar-brand[href]');
            if (navigationType === 'traverse' ? !destination.sameDocument : !sidebarLink) return;

            const url = new URL(destination.url);
            if (url.origin !== location.origin) return;

            event.intercept({
                focusReset: 'manual',
                async handler() {
                    pending = signal;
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
                        const render = rendering.then(() => showPage(page, url, signal));
                        rendering = render.catch(() => {});
                        await render;
                        if (!signal.aborted && !main.contains(document.activeElement)) {
                            main.focus({ preventScroll: true });
                        }
                    } catch {
                        if (!signal.aborted) location.reload();
                    } finally {
                        if (pending === signal) main.removeAttribute('aria-busy');
                    }
                },
            });
        });
    });
})();
