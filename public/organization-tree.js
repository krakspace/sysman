(() => {
    const root = document.querySelector('[data-org-tree]');
    if (!root) return;

    const signal = window.appPageSignal;
    const t = (key, replacements = {}) => (window.appText ? window.appText(key, replacements) : key);

    const dataUrl = root.dataset.dataUrl;
    const positionsUrlTemplate = root.dataset.positionsUrlTemplate;

    const metricsStripEl = document.querySelector('[data-org-metrics]');
    const refreshBtn = document.querySelector('[data-org-refresh]');
    const searchInput = root.querySelector('[data-org-search]');
    const searchClearBtn = root.querySelector('[data-org-search-clear]');
    const filterChips = [...root.querySelectorAll('[data-org-filter-chip]')];
    const expandAllBtn = root.querySelector('[data-org-expand-all]');
    const collapseLevelBtn = root.querySelector('[data-org-collapse-level]');
    const updatedEl = root.querySelector('[data-org-updated]');

    const loadingEl = root.querySelector('[data-org-loading]');
    const errorEl = root.querySelector('[data-org-error]');
    const errorMessageEl = root.querySelector('[data-org-error-message]');
    const retryBtn = root.querySelector('[data-org-retry]');
    const workspaceEl = root.querySelector('[data-org-workspace]');

    const outlineCountEl = root.querySelector('[data-org-outline-count]');
    const outlineRootEl = root.querySelector('[data-org-outline-root]');
    const outlineEmptyEl = root.querySelector('[data-org-outline-empty]');

    const focusBreadcrumbEl = root.querySelector('[data-org-focus-breadcrumb]');
    const focusSummaryEl = root.querySelector('[data-org-focus-summary]');
    const focusStageEl = root.querySelector('[data-org-focus-stage]');

    const detailEmptyEl = root.querySelector('[data-org-detail-empty]');
    const detailContentEl = root.querySelector('[data-org-detail-content]');
    const detailStatusEl = root.querySelector('[data-org-detail-status]');
    const detailCodeEl = root.querySelector('[data-org-detail-code]');
    const detailPrefixEl = root.querySelector('[data-org-detail-prefix]');
    const detailNameEl = root.querySelector('[data-org-detail-name]');
    const detailParentEl = root.querySelector('[data-org-detail-parent]');
    const detailCostCenterEl = root.querySelector('[data-org-detail-cost-center]');
    const detailProfitCenterEl = root.querySelector('[data-org-detail-profit-center]');
    const detailMaxEmployeeEl = root.querySelector('[data-org-detail-max-employee]');
    const detailDepthEl = root.querySelector('[data-org-detail-depth]');
    const detailCountsEl = root.querySelector('[data-org-detail-counts]');
    const detailUserCountsEl = root.querySelector('[data-org-detail-user-counts]');
    const detailFlagsEl = root.querySelector('[data-org-detail-flags]');

    const positionsCountEl = root.querySelector('[data-org-positions-count]');
    const positionsLoadingEl = root.querySelector('[data-org-positions-loading]');
    const positionsErrorEl = root.querySelector('[data-org-positions-error]');
    const positionsErrorMsgEl = root.querySelector('[data-org-positions-error-message]');
    const positionsRetryBtn = root.querySelector('[data-org-positions-retry]');
    const positionsEmptyEl = root.querySelector('[data-org-positions-empty]');
    const positionsListEl = root.querySelector('[data-org-positions-list]');

    const statEls = {
        total_units: document.querySelector('[data-org-stat="total_units"]'),
        active_units: document.querySelector('[data-org-stat="active_units"]'),
        max_depth: document.querySelector('[data-org-stat="max_depth"]'),
        total_active_users: document.querySelector('[data-org-stat="total_active_users"]'),
        asset_control_centers: document.querySelector('[data-org-stat="asset_control_centers"]'),
        ticket_control_centers: document.querySelector('[data-org-stat="ticket_control_centers"]'),
    };

    const FLAG_META = [
        { key: 'asset_control_center', label: 'Pengendali Aset', short: 'Aset', tone: 'bg-info-lt text-info' },
        { key: 'ticket_control_center', label: 'Pengendali Tiket', short: 'Tiket', tone: 'bg-purple-lt text-purple' },
        { key: 'is_finance', label: 'Keuangan', short: 'Keu', tone: 'bg-success-lt text-success' },
        { key: 'is_procurement', label: 'Pengadaan', short: 'PBJ', tone: 'bg-warning-lt text-warning' },
        { key: 'kpi_perspective', label: 'Perspektif KPI', short: 'KPI', tone: 'bg-primary-lt text-primary' },
    ];

    const state = {
        roots: [],
        nodeMap: new Map(),
        summary: null,
        fetchedAt: null,
        expandedIds: new Set(),
        selectedId: null,
        highlightedEmployeeId: null,
        childrenMode: 'subunits',
        query: '',
        filter: '',
        descUserQuery: '',
        positionsCache: new Map(),
        positionsController: null,
    };

    function el(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined && text !== null) node.textContent = String(text);
        return node;
    }

    function initials(name) {
        if (!name) return '?';
        const cleaned = name
            .replace(/^(dr\.?|drg\.?|ns\.?|prof\.?|hj\.?|h\.?)\s+/i, '')
            .trim();
        const parts = (cleaned || name).split(/\s+/).filter(Boolean);
        if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
        return (parts[0][0] + parts[1][0]).toUpperCase();
    }

    function indexNodes(nodes) {
        state.nodeMap.clear();
        const walk = (list) => {
            for (const node of list) {
                node.active_users = Array.isArray(node.active_users) ? node.active_users : [];
                node.children = Array.isArray(node.children) ? node.children : [];
                node.active_user_count = Number(node.active_user_count ?? node.active_users.length);
                node.descendant_user_count = Number(node.descendant_user_count ?? 0);
                node.total_user_count = Number(node.total_user_count ?? (node.active_user_count + node.descendant_user_count));
                state.nodeMap.set(node.id, node);
                if (node.children.length > 0) walk(node.children);
            }
        };
        walk(nodes);
    }

    function expandToDepth(maxDepth) {
        state.expandedIds.clear();
        for (const node of state.nodeMap.values()) {
            if (node.depth < maxDepth && node.children.length > 0) {
                state.expandedIds.add(node.id);
            }
        }
    }

    function expandAll() {
        for (const node of state.nodeMap.values()) {
            if (node.children.length > 0) {
                state.expandedIds.add(node.id);
            }
        }
    }

    function expandAncestors(nodeId) {
        let current = state.nodeMap.get(nodeId);
        const guard = new Set();
        while (current && current.parent_id !== null && !guard.has(current.id)) {
            guard.add(current.id);
            const parent = state.nodeMap.get(current.parent_id);
            if (!parent) break;
            state.expandedIds.add(parent.id);
            current = parent;
        }
    }

    function getAncestorPath(nodeId) {
        const path = [];
        let current = state.nodeMap.get(nodeId);
        const guard = new Set();
        while (current && !guard.has(current.id)) {
            guard.add(current.id);
            path.unshift(current);
            current = current.parent_id !== null ? state.nodeMap.get(current.parent_id) : null;
        }
        return path;
    }

    function collectDescendantUsers(node) {
        const collected = [];
        const walk = (children) => {
            for (const child of children) {
                for (const user of child.active_users) {
                    collected.push({
                        ...user,
                        organization_id: child.id,
                        organization_code: child.code,
                        organization_name: child.name,
                        organization_depth: child.depth,
                    });
                }
                if (child.children.length > 0) walk(child.children);
            }
        };
        walk(node.children);
        return collected;
    }

    function hasActiveCriteria() {
        return state.query !== '' || state.filter !== '';
    }

    function nodeMatches(node) {
        if (state.filter !== '' && !node[state.filter]) {
            return false;
        }
        if (state.query === '') {
            return true;
        }
        const needle = state.query.toLowerCase();
        const orgMatch = [node.name, node.code, node.prefix_code, node.cost_center, node.profit_center]
            .some((value) => typeof value === 'string' && value.toLowerCase().includes(needle));
        if (orgMatch) return true;

        return node.active_users.some((u) => [u.employee_name, u.employee_code, u.position_name]
            .some((value) => typeof value === 'string' && value.toLowerCase().includes(needle)));
    }

    function computeVisibility() {
        const directMatches = new Set();
        const visibleIds = new Set();
        const filtering = hasActiveCriteria();

        const walk = (node) => {
            const matchesSelf = nodeMatches(node);
            let childVisible = false;
            for (const child of node.children) {
                if (walk(child)) childVisible = true;
            }
            if (matchesSelf) directMatches.add(node.id);
            const visible = !filtering || matchesSelf || childVisible;
            if (visible) visibleIds.add(node.id);
            return visible;
        };

        for (const r of state.roots) walk(r);

        return { directMatches, visibleIds, filtering };
    }

    function updateStats() {
        const s = state.summary;
        if (!s) return;
        statEls.total_units.textContent = Number(s.total_units ?? 0).toLocaleString();
        statEls.active_units.textContent = Number(s.active_units ?? 0).toLocaleString();
        statEls.max_depth.textContent = Number(s.max_depth ?? 0).toLocaleString();
        statEls.total_active_users.textContent = Number(s.total_active_users ?? 0).toLocaleString();
        statEls.asset_control_centers.textContent = Number(s.asset_control_centers ?? 0).toLocaleString();
        statEls.ticket_control_centers.textContent = Number(s.ticket_control_centers ?? 0).toLocaleString();
        if (metricsStripEl) metricsStripEl.hidden = false;
    }

    function formatTimestamp(isoString) {
        if (!isoString) return '';
        const date = new Date(isoString);
        if (Number.isNaN(date.getTime())) return isoString;
        try {
            return new Intl.DateTimeFormat(window.__locale === 'en' ? 'en-GB' : 'id-ID', {
                day: '2-digit',
                month: 'short',
                hour: '2-digit',
                minute: '2-digit',
                timeZone: 'Asia/Jakarta',
            }).format(date) + ' WIB';
        } catch {
            return date.toLocaleString();
        }
    }

    function syncFilterChips() {
        for (const chip of filterChips) {
            const active = chip.dataset.orgFilterChip === state.filter;
            chip.classList.toggle('is-active', active);
            chip.setAttribute('aria-pressed', active ? 'true' : 'false');
        }
    }

    function createOutlineBranch(node, vis) {
        const li = el('li');
        li.setAttribute('role', 'treeitem');
        const visibleChildren = node.children.filter((child) => vis.visibleIds.has(child.id));
        const hasChildren = node.children.length > 0;
        const expanded = vis.filtering ? visibleChildren.length > 0 : state.expandedIds.has(node.id);
        if (hasChildren) {
            li.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        }
        const isSelected = state.selectedId === node.id;
        li.setAttribute('aria-selected', isSelected ? 'true' : 'false');

        const row = el('div', 'org-outline-row');
        if (hasChildren) {
            const toggle = el('button', 'org-outline-toggle', expanded ? '▾' : '▸');
            toggle.type = 'button';
            toggle.setAttribute('aria-label', expanded
                ? t('Ciutkan sub-unit :name', { name: node.name })
                : t('Buka sub-unit :name', { name: node.name }));
            toggle.addEventListener('click', (event) => {
                event.stopPropagation();
                toggleExpand(node.id);
            });
            row.append(toggle);
        } else {
            row.append(el('span', 'org-outline-spacer'));
        }

        const isMatch = vis.filtering && vis.directMatches.has(node.id);
        const isDimmed = vis.filtering && !isMatch;
        const classes = ['org-outline-btn'];
        if (isSelected) classes.push('is-selected');
        if (isMatch) classes.push('is-match');
        if (isDimmed) classes.push('is-dimmed');

        const btn = el('button', classes.join(' '));
        btn.type = 'button';
        btn.dataset.outlineNodeId = String(node.id);
        btn.title = `${node.code} · ${node.name}`;
        btn.append(el('span', 'org-outline-code org-mono', node.code || `#${node.id}`));
        btn.append(el('span', 'org-outline-name', node.name || '—'));

        const firstFlag = FLAG_META.find((f) => node[f.key] && (f.key === 'asset_control_center' || f.key === 'ticket_control_center'));
        if (firstFlag) {
            const flagEl = el('span', `org-outline-flag ${firstFlag.tone}`, t(firstFlag.short));
            flagEl.title = t(firstFlag.label);
            btn.append(flagEl);
        }

        if (node.total_user_count > 0) {
            const countPill = el('span', 'org-outline-count', String(node.total_user_count));
            countPill.title = t(':direct di unit · :total total', {
                direct: node.active_user_count,
                total: node.total_user_count,
            });
            btn.append(countPill);
        }

        btn.addEventListener('click', () => selectUnit(node.id, { scrollOutline: false, highlightEmployeeId: null }));
        row.append(btn);
        li.append(row);

        if (expanded && visibleChildren.length > 0) {
            const ul = el('ul');
            ul.setAttribute('role', 'group');
            for (const child of visibleChildren) {
                ul.append(createOutlineBranch(child, vis));
            }
            li.append(ul);
        }

        return li;
    }

    function renderOutline() {
        syncFilterChips();
        const vis = computeVisibility();
        const visibleRoots = state.roots.filter((r) => vis.visibleIds.has(r.id));

        if (visibleRoots.length === 0) {
            outlineRootEl.replaceChildren();
            outlineEmptyEl.hidden = false;
            outlineCountEl.textContent = t('0 unit');
            return;
        }

        outlineEmptyEl.hidden = true;
        const fragment = document.createDocumentFragment();
        for (const r of visibleRoots) {
            fragment.append(createOutlineBranch(r, vis));
        }
        outlineRootEl.replaceChildren(fragment);

        if (vis.filtering) {
            outlineCountEl.textContent = t(':count cocok', { count: vis.directMatches.size });
        } else {
            outlineCountEl.textContent = t(':count Unit', { count: state.nodeMap.size });
        }
        updatedEl.textContent = state.fetchedAt
            ? t('Diperbarui :time', { time: formatTimestamp(state.fetchedAt) })
            : '';
    }

    function renderFocusBreadcrumb(node) {
        focusBreadcrumbEl.replaceChildren();
        if (!node) {
            focusSummaryEl.textContent = '';
            return;
        }

        const path = getAncestorPath(node.id);
        path.forEach((step, idx) => {
            const isCurrent = idx === path.length - 1;
            if (idx > 0) {
                focusBreadcrumbEl.append(el('span', 'org-crumb-sep', '›'));
            }
            const btn = el('button', isCurrent ? 'org-crumb-btn is-current' : 'org-crumb-btn', step.name || step.code);
            btn.type = 'button';
            btn.title = `${step.code} · ${step.name}`;
            if (isCurrent) {
                btn.setAttribute('aria-current', 'location');
            } else {
                btn.addEventListener('click', () => selectUnit(step.id, { scrollOutline: true, highlightEmployeeId: null }));
            }
            focusBreadcrumbEl.append(btn);
        });

        focusSummaryEl.textContent = t(':unit di unit · :desc di turunan', {
            unit: node.active_user_count,
            desc: node.descendant_user_count,
        });
    }

    function createUserChip(user, { highlight = false, onClick = null } = {}) {
        const tag = onClick ? 'button' : 'div';
        const chip = el(tag, `org-user-chip${highlight ? ' is-highlighted-user' : ''}`);
        if (tag === 'button') chip.type = 'button';

        chip.append(el('span', 'org-avatar', initials(user.employee_name)));

        const info = el('div', 'org-user-info');
        const nameRow = el('div', 'org-user-name', user.employee_name || user.employee_code || '—');
        const roleParts = [];
        if (user.position_name) roleParts.push(user.position_name);
        if (user.employee_code) roleParts.push(user.employee_code);
        const roleRow = el('div', 'org-user-role', roleParts.join(' · ') || '—');
        info.append(nameRow, roleRow);
        chip.append(info);

        if (user.position_status) {
            const tone = String(user.position_status).toUpperCase() === 'OFFICIAL'
                ? 'bg-success-lt text-success'
                : 'bg-warning-lt text-warning';
            chip.append(el('span', `badge badge-sm ${tone} flex-shrink-0`, user.position_status));
        }

        if (onClick) chip.addEventListener('click', onClick);
        return chip;
    }

    function createChildUnitCard(child) {
        const card = el('div', 'org-child-card');

        const headBtn = el('button', 'org-child-head-btn');
        headBtn.type = 'button';
        headBtn.addEventListener('click', () => selectUnit(child.id, { scrollOutline: true, highlightEmployeeId: null }));

        const topRow = el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-1');
        const codeText = child.prefix_code ? `${child.code} · ${child.prefix_code}` : (child.code || `#${child.id}`);
        topRow.append(el('span', 'org-mono text-secondary small', codeText));

        const flagBadges = el('span', 'd-inline-flex gap-1');
        for (const flag of FLAG_META) {
            if (child[flag.key] && (flag.key === 'asset_control_center' || flag.key === 'ticket_control_center')) {
                const b = el('span', `badge badge-sm ${flag.tone}`, t(flag.short));
                b.title = t(flag.label);
                flagBadges.append(b);
            }
        }
        if (flagBadges.childNodes.length > 0) topRow.append(flagBadges);

        headBtn.append(topRow);
        headBtn.append(el('div', 'org-child-name', child.name || '—'));

        const metaParts = [];
        metaParts.push(t(':count user', { count: child.total_user_count }));
        if (child.descendant_count > 0) {
            metaParts.push(t(':direct langsung · :total total', {
                direct: child.children.length,
                total: child.descendant_count,
            }));
        }
        headBtn.append(el('div', 'org-child-meta', metaParts.join(' · ')));
        card.append(headBtn);

        // Show direct active users of this child unit (up to 4). If none direct, preview descendant users (up to 3).
        const usersWrap = el('div', 'org-child-users');
        if (child.active_users.length > 0) {
            const previewUsers = child.active_users.slice(0, 4);
            for (const user of previewUsers) {
                const btn = el('button', 'org-child-user-btn');
                btn.type = 'button';
                btn.title = `${user.employee_name} — ${user.position_name}`;
                btn.append(el('span', 'org-avatar org-avatar-sm', initials(user.employee_name)));
                const info = el('span', 'org-user-info');
                info.append(el('span', 'd-block org-user-name', user.employee_name || user.employee_code || '—'));
                info.append(el('span', 'd-block org-user-role', user.position_name || '—'));
                btn.append(info);
                btn.addEventListener('click', () => {
                    selectUnit(child.id, { scrollOutline: true, highlightEmployeeId: user.employee_id });
                });
                usersWrap.append(btn);
            }
            const remaining = child.active_users.length - previewUsers.length;
            if (remaining > 0) {
                const moreBtn = el('button', 'org-child-more-btn', t('+:count user lainnya di unit ini', { count: remaining }));
                moreBtn.type = 'button';
                moreBtn.addEventListener('click', () => selectUnit(child.id, { scrollOutline: true, highlightEmployeeId: null }));
                usersWrap.append(moreBtn);
            } else if (child.descendant_user_count > 0) {
                const descBtn = el('button', 'org-child-more-btn', t('+:count user di sub-unit bawahan', { count: child.descendant_user_count }));
                descBtn.type = 'button';
                descBtn.addEventListener('click', () => selectUnit(child.id, { scrollOutline: true, highlightEmployeeId: null }));
                usersWrap.append(descBtn);
            }
        } else if (child.descendant_user_count > 0) {
            const descPreview = collectDescendantUsers(child).slice(0, 3);
            for (const user of descPreview) {
                const btn = el('button', 'org-child-user-btn');
                btn.type = 'button';
                btn.title = `${user.employee_name} (${user.organization_name})`;
                btn.append(el('span', 'org-avatar org-avatar-sm', initials(user.employee_name)));
                const info = el('span', 'org-user-info');
                info.append(el('span', 'd-block org-user-name', user.employee_name || user.employee_code || '—'));
                info.append(el('span', 'd-block org-user-role', `${user.organization_name}${user.position_name ? ' · ' + user.position_name : ''}`));
                btn.append(info);
                btn.addEventListener('click', () => {
                    selectUnit(user.organization_id, { scrollOutline: true, highlightEmployeeId: user.employee_id });
                });
                usersWrap.append(btn);
            }
            const remaining = child.descendant_user_count - descPreview.length;
            if (remaining > 0) {
                const moreBtn = el('button', 'org-child-more-btn', t('+:count user turunan lainnya', { count: remaining }));
                moreBtn.type = 'button';
                moreBtn.addEventListener('click', () => selectUnit(child.id, { scrollOutline: true, highlightEmployeeId: null }));
                usersWrap.append(moreBtn);
            }
        } else {
            usersWrap.append(el('div', 'text-secondary small fst-italic', t('Belum ada user aktif')));
        }

        card.append(usersWrap);
        return card;
    }

    function renderDescendantUsersPanel(descUsers) {
        const wrap = el('div');

        const filterBar = el('div', 'org-desc-filter-bar');
        const input = el('input', 'form-control form-control-sm');
        input.type = 'search';
        input.placeholder = t('Saring user turunan (nama, NIK, jabatan, unit)…');
        input.value = state.descUserQuery;
        input.setAttribute('aria-label', t('Saring user turunan'));
        filterBar.append(input);
        wrap.append(filterBar);

        const listEl = el('div', 'org-desc-users-list');
        wrap.append(listEl);

        const renderRows = (term) => {
            const needle = term.trim().toLowerCase();
            const filtered = needle === ''
                ? descUsers
                : descUsers.filter((u) => [u.employee_name, u.employee_code, u.position_name, u.organization_name, u.organization_code]
                    .some((v) => typeof v === 'string' && v.toLowerCase().includes(needle)));

            listEl.replaceChildren();
            if (filtered.length === 0) {
                listEl.append(el('p', 'text-secondary small text-center py-3 mb-0', t('Tidak ada user turunan yang cocok.')));
                return;
            }

            const MAX_RENDER = 150;
            const visible = filtered.slice(0, MAX_RENDER);
            for (const user of visible) {
                const row = el('button', 'org-desc-user-row');
                row.type = 'button';
                row.title = t('Buka unit :unit', { unit: user.organization_name });

                const left = el('div', 'd-flex align-items-center gap-2 min-w-0 flex-fill');
                left.append(el('span', 'org-avatar', initials(user.employee_name)));
                const info = el('div', 'org-user-info');
                info.append(el('div', 'org-user-name', user.employee_name || user.employee_code || '—'));
                const roleParts = [];
                if (user.position_name) roleParts.push(user.position_name);
                if (user.employee_code) roleParts.push(user.employee_code);
                info.append(el('div', 'org-user-role', roleParts.join(' · ') || '—'));
                left.append(info);

                const right = el('div', 'd-flex flex-wrap align-items-center gap-1 justify-content-end');
                if (user.position_status) {
                    const tone = String(user.position_status).toUpperCase() === 'OFFICIAL'
                        ? 'bg-success-lt text-success'
                        : 'bg-warning-lt text-warning';
                    right.append(el('span', `badge badge-sm ${tone}`, user.position_status));
                }
                const unitBadge = el('span', 'badge badge-sm bg-primary-lt text-primary',
                    `${user.organization_name} · L${user.organization_depth}`);
                right.append(unitBadge);

                row.append(left, right);
                row.addEventListener('click', () => {
                    selectUnit(user.organization_id, { scrollOutline: true, highlightEmployeeId: user.employee_id });
                });
                listEl.append(row);
            }

            if (filtered.length > MAX_RENDER) {
                listEl.append(el('div', 'text-secondary small text-center py-2',
                    t('Menampilkan :shown dari :total user. Gunakan filter untuk mempersempit.', {
                        shown: MAX_RENDER,
                        total: filtered.length,
                    })));
            }
        };

        input.addEventListener('input', () => {
            state.descUserQuery = input.value;
            renderRows(input.value);
        });
        renderRows(state.descUserQuery);

        return wrap;
    }

    function renderFocusPane(node) {
        renderFocusBreadcrumb(node);
        focusStageEl.replaceChildren();

        if (!node) {
            focusStageEl.append(el('p', 'text-secondary small text-center py-5 mb-0',
                t('Pilih unit pada outline kiri untuk melihat user aktif dan turunannya.')));
            return;
        }

        const flow = el('div', 'org-focus-flow');

        // 1. Direct Parent Card
        if (node.parent_id !== null && state.nodeMap.has(node.parent_id)) {
            const parent = state.nodeMap.get(node.parent_id);
            flow.append(el('div', 'org-focus-step-label', t('Induk Langsung')));

            const parentCard = el('button', 'org-parent-card');
            parentCard.type = 'button';
            parentCard.addEventListener('click', () => selectUnit(parent.id, { scrollOutline: true, highlightEmployeeId: null }));

            const pTop = el('div', 'd-flex align-items-center justify-content-between gap-2');
            pTop.append(el('span', 'org-mono text-secondary small', parent.prefix_code ? `${parent.code} · ${parent.prefix_code}` : parent.code));
            pTop.append(el('span', 'text-secondary small', t('Level :level', { level: parent.depth })));
            parentCard.append(pTop);
            parentCard.append(el('div', 'fw-semibold mt-1', parent.name || '—'));
            parentCard.append(el('div', 'text-secondary small',
                t(':direct di unit · :total total', {
                    direct: parent.active_user_count,
                    total: parent.total_user_count,
                })));

            flow.append(parentCard);
            flow.append(el('div', 'org-connector-v'));
        }

        // 2. Focused Unit Card + Active Users directly inside this unit
        const focusCard = el('div', 'org-focus-card');
        const fTop = el('div', 'd-flex flex-wrap align-items-center justify-content-between gap-2');
        const fBadges = el('div', 'd-flex flex-wrap align-items-center gap-1');
        fBadges.append(el('span', 'badge bg-primary-lt text-primary org-mono',
            node.prefix_code ? `${node.code} · ${node.prefix_code}` : (node.code || `#${node.id}`)));
        fBadges.append(el('span', node.active ? 'badge bg-success-lt text-success' : 'badge bg-danger-lt text-danger',
            `${node.active ? t('Aktif') : t('Nonaktif')} · ${t('Level :level', { level: node.depth })}`));
        fTop.append(fBadges);
        fTop.append(el('span', 'text-secondary small',
            t(':direct langsung · :total total', {
                direct: node.children.length,
                total: node.descendant_count,
            })));
        focusCard.append(fTop);

        focusCard.append(el('h3', 'org-focus-title', node.name || '—'));

        const substats = el('div', 'org-focus-substats');
        substats.append(el('span', 'badge bg-primary-lt text-primary',
            t(':count user di unit ini', { count: node.active_user_count })));
        if (node.descendant_user_count > 0) {
            substats.append(el('span', 'badge bg-secondary-lt text-secondary',
                t(':count user di turunan', { count: node.descendant_user_count })));
        }
        focusCard.append(substats);

        const usersWrap = el('div', 'org-focus-users-wrap');
        usersWrap.append(el('div', 'org-section-label mb-2', t('User Aktif di Unit Ini')));
        if (node.active_users.length > 0) {
            const userGrid = el('div', 'org-user-grid');
            for (const user of node.active_users) {
                const isHighlighted = state.highlightedEmployeeId !== null
                    && user.employee_id === state.highlightedEmployeeId;
                userGrid.append(createUserChip(user, { highlight: isHighlighted }));
            }
            usersWrap.append(userGrid);
        } else {
            usersWrap.append(el('p', 'text-secondary small fst-italic mb-0',
                t('Belum ada user aktif langsung di unit ini.')));
        }
        focusCard.append(usersWrap);

        flow.append(focusCard);

        // 3. Descendants (Sub-units with inline users OR flat searchable list of all descendant users)
        if (node.children.length > 0 || node.descendant_user_count > 0) {
            flow.append(el('div', 'org-connector-v'));

            const descUsers = collectDescendantUsers(node);
            const descSection = el('div', 'org-desc-section');

            const descHeader = el('div', 'org-desc-header');
            descHeader.append(el('span', 'org-focus-step-label mb-0', t('Turunan & User Turunan')));

            const segGroup = el('div', 'org-seg-group');
            segGroup.setAttribute('role', 'group');
            segGroup.setAttribute('aria-label', t('Mode tampilan turunan'));

            const subBtn = el('button', `org-seg-btn${state.childrenMode === 'subunits' ? ' is-active' : ''}`,
                t('Sub-unit (:count)', { count: node.children.length }));
            subBtn.type = 'button';
            subBtn.setAttribute('aria-pressed', state.childrenMode === 'subunits' ? 'true' : 'false');
            subBtn.addEventListener('click', () => {
                state.childrenMode = 'subunits';
                renderFocusPane(node);
            });

            const usrBtn = el('button', `org-seg-btn${state.childrenMode === 'descendant-users' ? ' is-active' : ''}`,
                t('Semua User Turunan (:count)', { count: descUsers.length }));
            usrBtn.type = 'button';
            usrBtn.setAttribute('aria-pressed', state.childrenMode === 'descendant-users' ? 'true' : 'false');
            usrBtn.addEventListener('click', () => {
                state.childrenMode = 'descendant-users';
                renderFocusPane(node);
            });

            segGroup.append(subBtn, usrBtn);
            descHeader.append(segGroup);
            descSection.append(descHeader);

            if (state.childrenMode === 'subunits') {
                const grid = el('div', 'org-children-grid');
                for (const child of node.children) {
                    grid.append(createChildUnitCard(child));
                }
                descSection.append(grid);
            } else {
                descSection.append(renderDescendantUsersPanel(descUsers));
            }

            flow.append(descSection);
        }

        focusStageEl.append(flow);

        if (state.highlightedEmployeeId !== null) {
            requestAnimationFrame(() => {
                const target = focusStageEl.querySelector('.is-highlighted-user');
                target?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        }
    }

    function renderDetail(node) {
        if (!node) {
            detailEmptyEl.hidden = false;
            detailContentEl.hidden = true;
            detailStatusEl.hidden = true;
            return;
        }

        detailEmptyEl.hidden = true;
        detailContentEl.hidden = false;
        detailStatusEl.hidden = false;

        detailStatusEl.className = node.active ? 'badge bg-success-lt text-success' : 'badge bg-danger-lt text-danger';
        detailStatusEl.textContent = node.active ? t('Aktif') : t('Nonaktif');
        detailCodeEl.textContent = node.code || `#${node.id}`;
        if (node.prefix_code) {
            detailPrefixEl.textContent = node.prefix_code;
            detailPrefixEl.hidden = false;
        } else {
            detailPrefixEl.hidden = true;
        }
        detailNameEl.textContent = node.name || '—';

        detailParentEl.replaceChildren();
        if (node.parent_id !== null && state.nodeMap.has(node.parent_id)) {
            const parent = state.nodeMap.get(node.parent_id);
            const btn = el('button', 'btn btn-link btn-sm p-0 text-start align-baseline',
                `${parent.name || parent.code} (${parent.code})`);
            btn.type = 'button';
            btn.addEventListener('click', () => selectUnit(parent.id, { scrollOutline: true, highlightEmployeeId: null }));
            detailParentEl.append(btn);
        } else {
            detailParentEl.textContent = t('Puncak hierarki');
        }

        detailCostCenterEl.textContent = node.cost_center || '—';
        detailProfitCenterEl.textContent = node.profit_center || '—';
        detailMaxEmployeeEl.textContent = node.max_employee !== null ? String(node.max_employee) : '—';
        detailDepthEl.textContent = t('Level :level', { level: node.depth });
        detailCountsEl.textContent = t(':direct langsung · :total total', {
            direct: node.children.length,
            total: node.descendant_count,
        });
        detailUserCountsEl.textContent = t(':direct di unit · :total total', {
            direct: node.active_user_count,
            total: node.total_user_count,
        });

        detailFlagsEl.replaceChildren();
        let flagCount = 0;
        for (const flag of FLAG_META) {
            if (node[flag.key]) {
                detailFlagsEl.append(el('span', `badge ${flag.tone}`, t(flag.label)));
                flagCount++;
            }
        }
        if (flagCount === 0) {
            detailFlagsEl.append(el('span', 'text-secondary small', t('Tidak ada atribut khusus')));
        }
    }

    function renderPositions(payload) {
        positionsLoadingEl.hidden = true;
        positionsErrorEl.hidden = true;

        const positions = Array.isArray(payload.positions) ? payload.positions : [];
        const unmatched = Array.isArray(payload.unmatched_holders) ? payload.unmatched_holders : [];

        positionsCountEl.textContent = t(':pos jabatan · :emp pejabat', {
            pos: payload.total_positions ?? positions.length,
            emp: payload.total_holders ?? 0,
        });
        positionsCountEl.hidden = false;

        if (positions.length === 0 && unmatched.length === 0) {
            positionsEmptyEl.hidden = false;
            positionsListEl.hidden = true;
            return;
        }

        positionsEmptyEl.hidden = true;
        positionsListEl.hidden = false;
        const fragment = document.createDocumentFragment();

        for (const position of positions) {
            const card = el('div', 'org-position-card');
            const header = el('div', 'd-flex flex-wrap align-items-start justify-content-between gap-2');
            const titleWrap = el('div', 'min-w-0');
            titleWrap.append(el('div', 'fw-semibold small text-break', position.name || '—'));
            titleWrap.append(el('div', 'text-secondary small org-mono', position.code || '—'));
            header.append(titleWrap);
            if (position.level_name) {
                header.append(el('span', 'badge bg-primary-lt text-primary flex-shrink-0', position.level_name));
            }
            card.append(header);

            const holders = Array.isArray(position.holders) ? position.holders : [];
            if (holders.length > 0) {
                const ul = el('ul', 'org-holder-list');
                for (const holder of holders) {
                    const li = el('li');
                    const nameSpan = el('span', 'text-truncate');
                    nameSpan.append(el('span', 'fw-medium', holder.employee_name || holder.employee_code || '—'));
                    if (holder.employee_code && holder.employee_name) {
                        nameSpan.append(el('span', 'text-secondary', ` (${holder.employee_code})`));
                    }
                    li.append(nameSpan);
                    if (holder.position_status) {
                        const tone = String(holder.position_status).toUpperCase() === 'OFFICIAL'
                            ? 'bg-success-lt text-success'
                            : 'bg-warning-lt text-warning';
                        li.append(el('span', `badge badge-sm ${tone} flex-shrink-0`, holder.position_status));
                    }
                    ul.append(li);
                }
                card.append(ul);
            } else {
                card.append(el('div', 'text-secondary small mt-2 fst-italic', t('Belum ada pejabat aktif')));
            }

            fragment.append(card);
        }

        if (unmatched.length > 0) {
            const card = el('div', 'org-position-card');
            card.append(el('div', 'fw-semibold small mb-1', t('Pejabat aktif lainnya')));
            const ul = el('ul', 'org-holder-list');
            for (const holder of unmatched) {
                const li = el('li');
                const left = el('span', 'text-truncate');
                left.append(el('span', 'fw-medium', holder.employee_name || holder.employee_code || '—'));
                if (holder.position_name) {
                    left.append(el('span', 'text-secondary', ` — ${holder.position_name}`));
                }
                li.append(left);
                ul.append(li);
            }
            card.append(ul);
            fragment.append(card);
        }

        positionsListEl.replaceChildren(fragment);
    }

    async function loadPositions(nodeId, forceRefresh = false) {
        if (state.positionsController) {
            state.positionsController.abort();
        }
        if (!forceRefresh && state.positionsCache.has(nodeId)) {
            renderPositions(state.positionsCache.get(nodeId));
            return;
        }

        const controller = new AbortController();
        state.positionsController = controller;
        const onPageAbort = () => controller.abort();
        signal?.addEventListener('abort', onPageAbort, { once: true });

        positionsLoadingEl.hidden = false;
        positionsErrorEl.hidden = true;
        positionsEmptyEl.hidden = true;
        positionsListEl.hidden = true;
        positionsCountEl.hidden = true;

        try {
            const url = new URL(positionsUrlTemplate.replace('__ID__', String(nodeId)), location.origin);
            if (forceRefresh) url.searchParams.set('refresh', '1');

            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal: controller.signal,
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(payload.message || t('Gagal memuat daftar jabatan aktif.'));
            }
            if (state.selectedId !== nodeId) return;
            state.positionsCache.set(nodeId, payload);
            renderPositions(payload);
        } catch (error) {
            if (controller.signal.aborted) return;
            positionsLoadingEl.hidden = true;
            positionsErrorEl.hidden = false;
            positionsErrorMsgEl.textContent = error.message || t('Gagal memuat daftar jabatan aktif.');
        } finally {
            signal?.removeEventListener('abort', onPageAbort);
            if (state.positionsController === controller) {
                state.positionsController = null;
            }
        }
    }

    function toggleExpand(nodeId) {
        if (state.expandedIds.has(nodeId)) {
            state.expandedIds.delete(nodeId);
        } else {
            state.expandedIds.add(nodeId);
        }
        renderOutline();
    }

    function selectUnit(nodeId, { scrollOutline = true, highlightEmployeeId = null } = {}) {
        const node = state.nodeMap.get(nodeId) ?? null;
        if (!node) return;

        expandAncestors(nodeId);
        state.selectedId = nodeId;
        state.highlightedEmployeeId = highlightEmployeeId;
        state.descUserQuery = '';

        renderOutline();
        renderFocusPane(node);
        renderDetail(node);
        loadPositions(node.id);

        if (scrollOutline) {
            requestAnimationFrame(() => {
                const target = outlineRootEl.querySelector(`[data-outline-node-id="${nodeId}"]`);
                target?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        }
    }

    function setLoading(isLoading) {
        loadingEl.hidden = !isLoading;
        workspaceEl.hidden = isLoading;
        if (refreshBtn) {
            refreshBtn.disabled = isLoading;
            refreshBtn.classList.toggle('btn-loading', isLoading);
        }
        if (isLoading) {
            errorEl.hidden = true;
        }
    }

    async function loadTree(forceRefresh = false) {
        setLoading(true);
        try {
            const url = new URL(dataUrl, location.origin);
            if (forceRefresh) {
                url.searchParams.set('refresh', '1');
                state.positionsCache.clear();
            }

            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                cache: 'no-store',
                signal,
            });
            const payload = await response.json().catch(() => ({}));
            if (!response.ok) {
                throw new Error(payload.message || t('Gagal memuat struktur organisasi.'));
            }

            state.roots = Array.isArray(payload.roots) ? payload.roots : [];
            state.summary = payload.summary ?? null;
            state.fetchedAt = payload.fetched_at ?? null;
            indexNodes(state.roots);
            updateStats();

            if (forceRefresh || state.expandedIds.size === 0) {
                expandToDepth(3);
            }

            const initialId = (state.selectedId !== null && state.nodeMap.has(state.selectedId))
                ? state.selectedId
                : (state.roots[0]?.id ?? null);

            setLoading(false);
            if (initialId !== null) {
                selectUnit(initialId, { scrollOutline: false, highlightEmployeeId: null });
            } else {
                renderOutline();
                renderFocusPane(null);
                renderDetail(null);
            }
        } catch (error) {
            if (signal?.aborted) return;
            setLoading(false);
            workspaceEl.hidden = true;
            errorEl.hidden = false;
            errorMessageEl.textContent = error.message || t('Gagal memuat struktur organisasi.');
        }
    }

    // Event bindings
    refreshBtn?.addEventListener('click', () => loadTree(true), { signal });
    retryBtn?.addEventListener('click', () => loadTree(true), { signal });
    positionsRetryBtn?.addEventListener('click', () => {
        if (state.selectedId !== null) loadPositions(state.selectedId, true);
    }, { signal });

    let searchTimer;
    searchInput.addEventListener('input', () => {
        const value = searchInput.value.trim();
        searchClearBtn.hidden = value === '';
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => {
            state.query = value;
            renderOutline();
        }, 120);
    }, { signal });

    searchClearBtn.addEventListener('click', () => {
        searchInput.value = '';
        searchClearBtn.hidden = true;
        state.query = '';
        renderOutline();
        searchInput.focus();
    }, { signal });

    for (const chip of filterChips) {
        chip.addEventListener('click', () => {
            state.filter = chip.dataset.orgFilterChip;
            renderOutline();
        }, { signal });
    }

    expandAllBtn.addEventListener('click', () => {
        expandAll();
        renderOutline();
    }, { signal });

    collapseLevelBtn.addEventListener('click', () => {
        expandToDepth(2);
        if (state.selectedId !== null) expandAncestors(state.selectedId);
        renderOutline();
    }, { signal });

    loadTree(false);
})();
