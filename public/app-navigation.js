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
        let currentPosition = 0;
        let currentPath = location.pathname;
        let rendering = Promise.resolve();
        let pending;
        let submission;
        const pageTabs = mountPageTabs(menu, changeTab);

        history.replaceState({ ...history.state, sysmanPage: { documentId, entry: currentEntry, position: currentPosition, tabId: pageTabs?.activeId } }, '');
        history.scrollRestoration = 'manual';

        function openRequestedModal() {
            const modal = main.querySelector('[data-app-modal][data-modal-open]');
            if (modal) window.tabler?.Modal?.getOrCreateInstance(modal).show();
        }

        openRequestedModal();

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

        function recordNavigation(url, historyEntry, tabId = pageTabs?.activeId) {
            if (historyEntry === undefined) {
                historyEntry = ++nextEntry;
                currentPosition++;
                history.pushState({ sysmanPage: { documentId, entry: historyEntry, position: currentPosition, tabId } }, '', url);
            } else if (url.href !== location.href || history.state?.sysmanPage?.tabId !== tabId) {
                history.replaceState({ ...history.state, sysmanPage: { documentId, entry: historyEntry, position: history.state?.sysmanPage?.position ?? currentPosition, tabId } }, '', url);
            }
            currentPosition = history.state?.sysmanPage?.position ?? currentPosition;
            currentEntry = historyEntry;
            currentPath = url.pathname;
        }

        async function showPage(page, url, signal, historyEntry, tabChange) {
            signal.throwIfAborted();
            const nextMain = page.getElementById('app-main');
            const nextMenu = page.getElementById('sidebar-nav');
            const nextScripts = page.getElementById('app-page-scripts');
            if (!nextMain || !nextMenu || !nextScripts || page.documentElement.lang !== document.documentElement.lang ||
                nextMain.dataset.appSession !== main.dataset.appSession || nextMain.dataset.appUser !== main.dataset.appUser) {
                throw new Error('The response uses a different layout or session.');
            }

            scrollPositions.set(currentEntry, { left: window.scrollX, top: window.scrollY });
            await updateStyles(page, url, signal);
            signal.throwIfAborted();

            recordNavigation(url, historyEntry, tabChange?.id);

            const sources = [...nextMain.querySelectorAll('script'), ...nextScripts.querySelectorAll('script')];
            sources.forEach(script => script.remove());

            main.setAttribute('data-app-replacing', '');
            pageLifetime.abort();
            pageLifetime = new AbortController();
            window.appPageSignal = pageLifetime.signal;

            document.title = page.title;
            pageTabs?.show(url, tabChange);
            for (const modal of main.querySelectorAll('[data-app-modal]')) {
                const instance = window.tabler?.Modal?.getInstance(modal);
                instance?.hide();
                instance?.dispose();
            }
            main.replaceChildren(...nextMain.childNodes);
            main.removeAttribute('data-app-replacing');
            menu.querySelectorAll('.sidebar-submenu').forEach(item => window.tabler?.Collapse?.getInstance(item)?.dispose());
            menu.replaceChildren(...nextMenu.childNodes);
            pageScripts.replaceChildren(...nextScripts.childNodes);
            document.dispatchEvent(new Event('app:page-changed'));
            await runScripts(sources, url);
            openRequestedModal();
        }

        function responseUrl(response, requestedUrl) {
            const url = new URL(response.url || requestedUrl);
            if (url.origin !== location.origin) throw new Error('The response is from another site.');
            if (!url.hash) url.hash = requestedUrl.hash;
            return url;
        }

        async function renderResponse(response, url, signal, historyEntry, submitted = false, tabChange) {
            if (!response.ok || !response.headers.get('Content-Type')?.includes('text/html') ||
                response.headers.get('Content-Disposition')?.includes('attachment')) {
                throw new Error('The response is not a page.');
            }

            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const render = rendering.then(() => showPage(page, url, signal, historyEntry, tabChange));
            rendering = render.catch(() => {});
            await render;
            signal.throwIfAborted();

            const invalid = submitted && main.querySelector('input.is-invalid, select.is-invalid, textarea.is-invalid, [aria-invalid="true"]');
            if (invalid) {
                invalid.focus();
                return;
            }

            if (!tabChange?.focus && !main.contains(document.activeElement)) main.focus({ preventScroll: true });
            const anchor = url.hash && document.getElementById(decodeURIComponent(url.hash.slice(1)));
            if (anchor) {
                anchor.scrollIntoView();
                return;
            }
            const scroll = scrollPositions.get(historyEntry) ?? { left: 0, top: 0 };
            window.scrollTo({ ...scroll, behavior: 'instant' });
        }

        function changeTab(url, tabChange) {
            if (submission || main.querySelector('[aria-busy="true"]:is(form, [data-partinjau-editor])')) return;
            if (tabChange.id === pageTabs.activeId && url.href === location.href) {
                pending?.abort();
                if (tabChange.focus) pageTabs.focus(tabChange.id);
                return;
            }
            if (!main.dispatchEvent(new Event('app:before-tab-change', { cancelable: true }))) return;
            navigate(url, undefined, tabChange);
        }

        async function navigate(url, historyEntry, tabChange) {
            if (history.state?.sysmanPage?.entry === currentEntry) pageTabs?.remember();
            pending?.abort();
            const request = new AbortController();
            const { signal } = request;
            pending = request;

            try {
                const navigation = { url, signal, update: null };
                main.dispatchEvent(new CustomEvent('app:before-navigate', { detail: navigation }));
                if (navigation.update && (!tabChange || tabChange.id === pageTabs?.activeId)) {
                    const updated = await navigation.update();
                    signal.throwIfAborted();
                    if (updated) {
                        scrollPositions.set(currentEntry, { left: window.scrollX, top: window.scrollY });
                        recordNavigation(url, historyEntry, tabChange?.id);
                        pageTabs?.show(url, tabChange);
                        return;
                    }
                    if (historyEntry === undefined) return;
                }

                main.setAttribute('aria-busy', 'true');
                const response = await fetch(url, {
                    headers: { Accept: 'text/html' },
                    cache: 'no-store',
                    signal,
                });
                await renderResponse(response, responseUrl(response, url), signal, historyEntry, false, tabChange);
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

        function encodeForm(data) {
            const params = new URLSearchParams();
            const normalize = (value) => value.replace(/\r\n|\r|\n/g, '\r\n');
            for (const [name, value] of data) {
                params.append(normalize(name), normalize(typeof value === 'string' ? value : value.name));
            }
            return params;
        }

        async function submitForm(form, submitter, url, body) {
            pageTabs?.remember();
            pending?.abort();
            const request = new AbortController();
            const { signal } = request;
            pending = submission = request;
            main.removeAttribute('aria-busy');
            form.setAttribute('aria-busy', 'true');
            form.querySelector(':scope > [data-app-form-error]')?.remove();
            if (submitter) {
                submitter.disabled = true;
                submitter.classList.add('btn-loading');
            }

            let redirect;
            let error = 'Hasil penyimpanan belum dapat dikonfirmasi. Periksa hasilnya sebelum mencoba lagi.';
            try {
                // The write can finish on the server even if the user leaves before its response.
                const response = await fetch(url, {
                    method: 'POST',
                    headers: { Accept: 'text/html' },
                    body,
                    cache: 'no-store',
                });
                signal.throwIfAborted();
                const destination = responseUrl(response, url);
                if (response.ok && response.redirected) redirect = destination;
                error = {
                    401: 'Sesi berakhir. Masuk kembali untuk melanjutkan.',
                    403: 'Anda tidak memiliki akses untuk melakukan tindakan ini.',
                    404: 'Data yang diminta sudah tidak tersedia.',
                    409: 'Data berubah atau tindakan ini tidak tersedia. Periksa data sebelum mencoba lagi.',
                    419: 'Sesi berakhir. Muat ulang halaman untuk melanjutkan.',
                    422: 'Isian belum valid. Periksa form lalu coba lagi.',
                }[response.status] ?? error;
                const historyEntry = destination.href === location.href ? currentEntry : undefined;
                await renderResponse(response, destination, signal, historyEntry, true);
            } catch {
                if (signal.aborted) return;
                if (redirect) {
                    // Follow the resulting GET only. Never repeat an attempted write.
                    form.setAttribute('data-app-submitted', '');
                    location.assign(redirect.href);
                    return;
                }
                const alert = document.createElement('p');
                alert.className = 'alert alert-danger';
                alert.setAttribute('role', 'alert');
                alert.setAttribute('data-app-form-error', '');
                alert.textContent = window.appText(error);
                form.prepend(alert);
            } finally {
                if (pending === request) pending = undefined;
                submission = undefined;
                form.removeAttribute('aria-busy');
                if (submitter) {
                    submitter.disabled = false;
                    submitter.classList.remove('btn-loading');
                }
            }
        }

        window.appNavigate = (href) => {
            const url = new URL(href, location.href);
            if (url.origin !== location.origin) return;
            return navigate(url, url.href === location.href ? currentEntry : undefined);
        };

        window.addEventListener('submit', (event) => {
            const form = event.target;
            if (event.defaultPrevented || !(form instanceof HTMLFormElement) ||
                !main.contains(form) || form.hasAttribute('data-app-native')) return;

            const submitter = event.submitter;
            if (submitter?.hasAttribute('data-app-native')) return;
            const method = (submitter?.getAttribute('formmethod') ?? form.getAttribute('method') ?? 'get').toLowerCase();
            const target = submitter?.getAttribute('formtarget') ?? form.getAttribute('target');
            const enctype = submitter?.getAttribute('formenctype') ?? form.getAttribute('enctype');
            if ((method !== 'get' && method !== 'post') || (target && target.toLowerCase() !== '_self') ||
                enctype?.toLowerCase() === 'text/plain') return;

            const action = submitter?.getAttribute('formaction') ?? form.getAttribute('action');
            const url = new URL(action || location.href, document.baseURI);
            if (url.origin !== location.origin) return;

            event.preventDefault();
            if (submission) return;

            const data = new FormData(form, submitter);
            if (method === 'get') {
                if (!main.dispatchEvent(new Event('app:before-tab-change', { cancelable: true }))) return;
                url.search = encodeForm(data).toString();
                window.appNavigate(url);
                return;
            }

            submitForm(form, submitter, url, enctype?.toLowerCase() === 'multipart/form-data' ? data : encodeForm(data));
        });

        window.addEventListener('click', (event) => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const link = event.target instanceof Element && event.target.closest([
                '#app-sidebar a[href]', '.app-navbar a.navbar-brand[href]', 'a[data-app-navigate][href]',
                '#app-main table a[href]', '#app-main form a[href]', '#app-main .pagination a[href]',
                '#app-main nav[aria-label="Pagination Navigation"] a[href]',
            ].join(', '));
            if (!link || link.hasAttribute('download') || link.hasAttribute('data-app-native') ||
                (link.target && link.target.toLowerCase() !== '_self')) return;

            const url = new URL(link.href);
            if (url.origin !== location.origin || (url.hash && url.pathname === location.pathname && url.search === location.search)) return;

            event.preventDefault();
            if (submission) return;
            if (pageTabs && link.closest('#app-sidebar, .app-navbar')) {
                pageTabs.open(url);
                return;
            }
            if (url.href === location.href && currentEntry === history.state?.sysmanPage?.entry) {
                pending?.abort();
                return;
            }
            if (!main.dispatchEvent(new Event('app:before-tab-change', { cancelable: true }))) return;
            navigate(url);
        });

        window.addEventListener('popstate', (event) => {
            const entry = event.state?.sysmanPage;
            if (entry?.documentId === documentId && entry.entry !== currentEntry) {
                if (submission || !main.dispatchEvent(new Event('app:before-tab-change', { cancelable: true }))) {
                    history.go(currentPosition - entry.position);
                    return;
                }
                const tabChange = pageTabs?.has(entry.tabId) ? { id: entry.tabId } : undefined;
                navigate(new URL(location.href), entry.entry, tabChange);
                return;
            }

            pending?.abort();
            if (location.pathname !== currentPath) location.reload();
        });
    });

    function mountPageTabs(menu, changeTab) {
        const bar = document.getElementById('app-page-tabs');
        if (!bar) return null;

        const list = bar.querySelector('ul');
        const closeIcon = bar.querySelector('[data-page-tab-close-icon]').content;
        const homeUrl = new URL(menu.querySelector('a[href]').href);
        const menuTitles = new Map([...menu.querySelectorAll('a[href]')].map(link => [new URL(link.href).pathname, link.textContent.trim()]));
        const tabHomes = [...menu.querySelectorAll('a[data-app-tab-home]')].map(link => new URL(link.href));
        const storageKey = `sysman.page-tabs.${document.getElementById('app-main').dataset.appUser}`;
        const tabs = readTabs();
        let activeId;

        function tabUrl(url) {
            const home = tabHomes.find(item => url.pathname.startsWith(`${item.pathname}/`));
            if (!home) return url;

            const destination = new URL(home);
            for (const key of ['q', 'role', 'status', 'page']) {
                const value = url.searchParams.get(key);
                if (value) destination.searchParams.set(key, value);
            }
            return destination;
        }

        function readTabs() {
            try {
                const saved = JSON.parse(sessionStorage.getItem(storageKey));
                if (Array.isArray(saved)) {
                    return new Map(saved.filter(tab => typeof tab?.id === 'string' && (tab.id.startsWith('/') || tab.id.startsWith('tab:')) &&
                        typeof tab.title === 'string' && typeof tab.href === 'string' &&
                        URL.canParse(tab.href) && new URL(tab.href).origin === location.origin).map(tab => {
                            const url = new URL(tab.href);
                            const destination = tabUrl(url);
                            const id = tab.id === url.pathname ? destination.pathname : tab.id;
                            return [id, { ...tab, id, href: destination.href }];
                        }));
                }
            } catch {
                // Tabs still work for the current document when storage is unavailable.
            }
            return new Map();
        }

        function persist() {
            try {
                sessionStorage.setItem(storageKey, JSON.stringify([...tabs.values()]));
            } catch {
                // Keep the in-memory tabs active.
            }
        }

        function focus(id) {
            const link = [...list.querySelectorAll('a')].find(item => item.dataset.tabId === id);
            link?.focus({ preventScroll: true });
            link?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        }

        function render(focusId) {
            const items = [...tabs.values()].map(tab => {
                const title = tab.locale === window.__locale ? tab.title : (menuTitles.get(tab.id) ?? menuTitles.get(new URL(tab.href).pathname) ?? window.appText(tab.title));
                const item = document.createElement('li');
                const link = document.createElement('a');
                const close = document.createElement('button');
                item.className = 'app-page-tabs__item';
                link.href = tab.href;
                link.dataset.tabId = tab.id;
                link.textContent = title;
                link.title = title;
                if (tab.id === activeId) link.setAttribute('aria-current', 'page');
                item.append(link);
                if (tabs.size > 1 || new URL(tab.href).pathname !== homeUrl.pathname) {
                    close.type = 'button';
                    close.dataset.tabId = tab.id;
                    close.append(closeIcon.cloneNode(true));
                    close.setAttribute('aria-label', window.appText('Tutup tab :title', { title }));
                    item.append(close);
                }
                return item;
            });
            list.replaceChildren(...items);
            if (focusId) focus(focusId);
            else list.querySelector('[aria-current="page"]')?.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        }

        function remember() {
            const tab = tabs.get(activeId);
            const href = tabUrl(new URL(location.href)).href;
            if (tab && tab.href !== href) {
                tab.href = href;
                persist();
            }
        }

        function show(url, change = { id: activeId }) {
            const suffix = ` | ${window.appText('Sistem Management')}`;
            const title = document.title.endsWith(suffix) ? document.title.slice(0, -suffix.length) : document.title;
            const destination = tabUrl(url);
            activeId = change.id ?? destination.pathname;
            tabs.set(activeId, { id: activeId, title, href: destination.href, locale: window.__locale });
            if (change.closeId && change.closeId !== activeId) tabs.delete(change.closeId);
            persist();
            render(change.focus ? activeId : undefined);
        }

        function close(id) {
            const ids = [...tabs.keys()];
            const index = ids.indexOf(id);
            const next = tabs.get(ids[index + 1] ?? ids[index - 1]);
            if (id !== activeId) {
                tabs.delete(id);
                persist();
                render(next?.id);
            } else if (next || location.pathname !== homeUrl.pathname) {
                changeTab(next ? new URL(next.href) : homeUrl, { id: next?.id ?? homeUrl.pathname, closeId: id, focus: true });
            }
        }

        list.addEventListener('click', event => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
            const control = event.target.closest('[data-tab-id]');
            const tab = tabs.get(control?.dataset.tabId);
            if (!tab) return;
            event.preventDefault();
            if (control.matches('button')) close(tab.id);
            else changeTab(tabUrl(new URL(tab.id === activeId ? location.href : tab.href)), { id: tab.id, focus: true });
        });

        list.addEventListener('keydown', event => {
            const link = event.target.closest('a[data-tab-id]');
            if (!link) return;
            const ids = [...tabs.keys()];
            const index = ids.indexOf(link.dataset.tabId);
            let target;
            switch (event.key) {
                case 'ArrowLeft': target = ids[(index - 1 + ids.length) % ids.length]; break;
                case 'ArrowRight': target = ids[(index + 1) % ids.length]; break;
                case 'Home': target = ids[0]; break;
                case 'End': target = ids.at(-1); break;
                case 'Delete':
                    event.preventDefault();
                    close(link.dataset.tabId);
                    return;
                default: return;
            }
            event.preventDefault();
            focus(target);
        });

        const url = new URL(location.href);
        const destination = tabUrl(url);
        const restored = tabs.get(history.state?.sysmanPage?.tabId);
        const existing = restored?.href === destination.href
            ? restored
            : [...tabs.values()].find(tab => tab.href === destination.href);
        bar.hidden = false;
        show(url, { id: existing?.id ?? destination.pathname });
        window.addEventListener('pagehide', remember);

        return {
            get activeId() { return activeId; },
            focus, remember, show,
            has: id => tabs.has(id),
            open(url) {
                const current = tabs.get(activeId);
                if (current?.id.startsWith('tab:') && location.pathname === homeUrl.pathname) {
                    changeTab(tabUrl(url), { id: activeId });
                    return;
                }
                const matchingTabs = [...tabs.values()].filter(item => new URL(item.href).pathname === url.pathname);
                const tab = matchingTabs.find(item => item.id === activeId)
                    ?? matchingTabs.find(item => item.id === url.pathname)
                    ?? matchingTabs[0];
                const destination = tabUrl(tab ? new URL(tab.id === activeId ? location.href : tab.href) : url);
                changeTab(destination, { id: tab?.id ?? url.pathname });
            },
        };
    }
})();
