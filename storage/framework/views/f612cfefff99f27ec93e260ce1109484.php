<script>
(function () {
    function initialiseBusinessSidebar() {
        const sidebar = document.getElementById('ws-sidebar-navigation');
        if (!sidebar || sidebar.dataset.bsnReady === 'true') return;
        sidebar.dataset.bsnReady = 'true';

        const body = document.body;
        const mobile = window.matchMedia('(max-width: 1050px)');
        const search = sidebar.querySelector('#ws-sidebar-search');
        const clearSearch = sidebar.querySelector('[data-sidebar-search-clear]');
        const searchToggle = sidebar.querySelector('[data-sidebar-search-toggle]');
        const empty = sidebar.querySelector('#ws-search-empty');
        const panel = sidebar.querySelector('.bsn-scroll');
        const dashboard = sidebar.querySelector('[data-sidebar-link="dashboard"]');
        const groups = Array.from(sidebar.querySelectorAll('[data-ws-module]'));
        const menus = Array.from(sidebar.querySelectorAll('details[data-ws-menu]'));
        const details = groups.concat(menus);
        const controls = Array.from(document.querySelectorAll('[data-ws-sidebar-toggle], [data-business-sidebar-collapse]'));
        const closeButton = sidebar.querySelector('[data-admin-sidebar-close]');
        const key = sidebar.dataset.sidebarKey;
        const branchKey = key + ':branch:' + sidebar.dataset.sidebarBranch;
        let searchSnapshot = null;
        let returnFocus = null;
        let inertElements = [];
        let scrollTimer;
        let layoutFrame;
        let overlay = document.querySelector('[data-ws-sidebar-overlay]');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.setAttribute('data-ws-sidebar-overlay', '');
        }
        overlay.setAttribute('data-business-sidebar-overlay', '');
        overlay.setAttribute('aria-hidden', 'true');
        body.appendChild(overlay);

        const read = (storage, name) => {
            try { return window[storage].getItem(name); } catch (_) { return null; }
        };
        const write = (storage, name, value) => {
            try { window[storage].setItem(name, value); } catch (_) { /* Optional display preferences. */ }
        };
        const normalise = value => String(value || '').normalize('NFKC').toLocaleLowerCase().trim().replace(/\s+/g, ' ');
        const isSearching = () => normalise(search.value) !== '';
        const isCollapsed = () => body.classList.contains('bsn-collapsed');
        const isOpen = () => body.classList.contains('ws-sidebar-open');
        const summaryOf = detail => detail.querySelector(':scope > summary');
        const syncDetails = () => details.forEach(detail => summaryOf(detail).setAttribute('aria-expanded', String(detail.open)));
        const menuKey = menu => menu.closest('[data-ws-module]').dataset.sidebarModule + '/' + menu.dataset.sidebarMenu;

        function saveGroups() {
            if (isSearching()) return;
            write('localStorage', branchKey + ':groups', JSON.stringify({
                module: groups.find(group => group.open)?.dataset.sidebarModule || null,
                menus: menus.filter(menu => menu.open).map(menuKey)
            }));
        }
        let savedGroups = null;
        try { savedGroups = JSON.parse(read('localStorage', branchKey + ':groups') || 'null'); } catch (_) { /* Invalid old preferences are ignored. */ }
        const activeGroup = groups.find(group => group.dataset.sidebarCurrent === 'true');
        if (activeGroup) {
            groups.forEach(group => { group.open = group === activeGroup; });
            menus.forEach(menu => { menu.open = menu.dataset.sidebarCurrent === 'true'; });
        } else if (savedGroups && typeof savedGroups === 'object') {
            groups.forEach(group => { group.open = group.dataset.sidebarModule === savedGroups.module; });
            const openedMenus = Array.isArray(savedGroups.menus) ? savedGroups.menus : [];
            menus.forEach(menu => { menu.open = openedMenus.includes(menuKey(menu)); });
        }
        syncDetails();
        details.forEach(detail => detail.addEventListener('toggle', () => {
            summaryOf(detail).setAttribute('aria-expanded', String(detail.open));
        }));

        function syncControls() {
            controls.forEach(control => {
                const expanded = mobile.matches ? isOpen() : !isCollapsed();
                const label = mobile.matches
                    ? (isOpen() ? sidebar.dataset.sidebarCloseLabel : sidebar.dataset.sidebarOpenLabel)
                    : (isCollapsed() ? sidebar.dataset.sidebarExpandLabel : sidebar.dataset.sidebarCollapseLabel);
                control.setAttribute('aria-controls', sidebar.id);
                control.setAttribute('aria-expanded', String(expanded));
                control.setAttribute('aria-label', label);
                control.setAttribute('title', label);
            });
        }
        function revealActive() {
            if (!panel || (!mobile.matches && isCollapsed()) || isSearching()) return;
            const active = sidebar.querySelector('[aria-current="page"]');
            if (!active || !active.getClientRects().length) return;
            const bounds = panel.getBoundingClientRect();
            const current = active.getBoundingClientRect();
            if (current.top < bounds.top + 12) panel.scrollTop -= bounds.top + 12 - current.top;
            else if (current.bottom > bounds.bottom - 12) panel.scrollTop += current.bottom - bounds.bottom + 12;
        }
        function setCollapsed(collapsed, persist = true) {
            if (collapsed && isSearching()) { search.value = ''; filterMenus(); }
            body.classList.toggle('bsn-collapsed', collapsed);
            if (persist) write('localStorage', key + ':collapsed', collapsed ? '1' : '0');
            syncControls();
            scheduleLayout();
            if (!collapsed) requestAnimationFrame(revealActive);
        }
        setCollapsed(read('localStorage', key + ':collapsed') === '1', false);

        function lockBackground() {
            if (inertElements.length) return;
            let current = sidebar;
            while (current && current !== body) {
                const parent = current.parentElement;
                if (!parent) break;
                Array.from(parent.children).forEach(sibling => {
                    if (sibling === current || sibling === overlay || !(sibling instanceof HTMLElement) || ['SCRIPT','STYLE','LINK'].includes(sibling.tagName)) return;
                    inertElements.push([sibling, sibling.inert]);
                    sibling.inert = true;
                });
                current = parent;
            }
        }
        function unlockBackground() {
            inertElements.forEach(([element, previous]) => { element.inert = previous; });
            inertElements = [];
        }
        function syncDrawerAccessibility() {
            const closedMobile = mobile.matches && !isOpen();
            sidebar.inert = closedMobile;
            if (closedMobile) sidebar.setAttribute('aria-hidden', 'true');
            else sidebar.removeAttribute('aria-hidden');
            if (mobile.matches && isOpen()) {
                sidebar.setAttribute('role', 'dialog');
                sidebar.setAttribute('aria-modal', 'true');
            } else {
                sidebar.removeAttribute('role');
                sidebar.removeAttribute('aria-modal');
            }
        }
        function setDrawer(open, trigger = null, restoreFocus = true) {
            open = open && mobile.matches;
            if (open) {
                if (!isOpen()) returnFocus = trigger || document.activeElement;
                body.classList.add('ws-sidebar-open');
                syncDrawerAccessibility();
                lockBackground();
                closeButton?.focus({ preventScroll: true });
                requestAnimationFrame(revealActive);
            } else {
                unlockBackground();
                if (isOpen() && restoreFocus && returnFocus instanceof HTMLElement && returnFocus.isConnected) returnFocus.focus({ preventScroll: true });
                body.classList.remove('ws-sidebar-open');
                syncDrawerAccessibility();
            }
            syncControls();
        }
        controls.forEach(control => control.addEventListener('click', event => {
            event.preventDefault();
            if (mobile.matches) setDrawer(!isOpen(), control);
            else setCollapsed(!isCollapsed());
        }));
        closeButton?.addEventListener('click', () => setDrawer(false));
        overlay.addEventListener('click', () => setDrawer(false));
        sidebar.querySelectorAll('a[href]').forEach(link => link.addEventListener('click', () => {
            if (mobile.matches && isOpen()) setDrawer(false);
        }));

        groups.forEach(group => summaryOf(group).addEventListener('click', event => {
            event.preventDefault();
            const fromRail = !mobile.matches && isCollapsed();
            if (fromRail) setCollapsed(false);
            const opening = fromRail || !group.open;
            if (opening && !isSearching()) groups.forEach(other => { if (other !== group) other.open = false; });
            group.open = opening;
            syncDetails();
            saveGroups();
        }));
        menus.forEach(menu => summaryOf(menu).addEventListener('click', event => {
            event.preventDefault();
            const opening = !menu.open;
            if (opening && !isSearching()) {
                const group = menu.closest('[data-ws-module]');
                group.querySelectorAll('details[data-ws-menu]').forEach(other => { if (other !== menu) other.open = false; });
            }
            menu.open = opening;
            syncDetails();
            saveGroups();
        }));

        function filterMenus() {
            const query = normalise(search.value);
            clearSearch.hidden = !query;
            if (!query) {
                sidebar.querySelectorAll('[data-sidebar-module],[data-sidebar-menu],[data-sidebar-child]').forEach(item => { item.hidden = false; });
                dashboard.hidden = false;
                empty.hidden = true;
                if (searchSnapshot) {
                    searchSnapshot.forEach((opened, detail) => { detail.open = opened; });
                    searchSnapshot = null;
                }
                syncDetails();
                return;
            }
            if (!searchSnapshot) searchSnapshot = new Map(details.map(detail => [detail, detail.open]));
            const words = query.split(' ');
            const matches = value => words.every(word => normalise(value).includes(word));
            let found = matches(dashboard.dataset.sidebarSearch);
            dashboard.hidden = !found;
            groups.forEach(group => {
                const moduleText = group.dataset.sidebarSearch;
                const moduleMatch = matches(moduleText);
                let moduleFound = false;
                const content = group.querySelector(':scope > .bsn-module-content');
                Array.from(content.children).forEach(menu => {
                    const menuText = moduleText + ' ' + menu.dataset.sidebarSearch;
                    const menuMatch = moduleMatch || matches(menuText);
                    if (menu.matches('details')) {
                        let menuFound = false;
                        menu.querySelectorAll('[data-sidebar-child]').forEach(child => {
                            const match = menuMatch || matches(menuText + ' ' + child.dataset.sidebarSearch);
                            child.hidden = !match;
                            menuFound = menuFound || match;
                        });
                        menu.hidden = !menuFound;
                        menu.open = menuFound;
                        moduleFound = moduleFound || menuFound;
                    } else {
                        menu.hidden = !menuMatch;
                        moduleFound = moduleFound || menuMatch;
                    }
                });
                group.hidden = !moduleFound;
                group.open = moduleFound;
                found = found || moduleFound;
            });
            empty.hidden = found;
            syncDetails();
        }
        search.addEventListener('input', filterMenus);
        clearSearch.addEventListener('click', () => {
            search.value = '';
            filterMenus();
            search.focus({ preventScroll: true });
        });
        searchToggle.addEventListener('click', () => {
            setCollapsed(false);
            search.focus({ preventScroll: true });
        });
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') {
                if ((sidebar.contains(document.activeElement) || (mobile.matches && isOpen())) && isSearching()) {
                    event.preventDefault();
                    search.value = '';
                    filterMenus();
                    search.focus({ preventScroll: true });
                } else if (mobile.matches && isOpen()) {
                    event.preventDefault();
                    setDrawer(false);
                }
            }
            if (event.key !== 'Tab' || !mobile.matches || !isOpen()) return;
            const focusable = Array.from(sidebar.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),summary,[tabindex="0"]'))
                .filter(element => element.getClientRects().length && getComputedStyle(element).visibility !== 'hidden' && !element.closest('[hidden]'));
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (!first) return;
            if (event.shiftKey && (document.activeElement === first || !sidebar.contains(document.activeElement))) {
                event.preventDefault(); last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !sidebar.contains(document.activeElement))) {
                event.preventDefault(); first.focus();
            }
        });

        function measureLayout() {
            layoutFrame = null;
            const header = document.querySelector('.saas-admin-header') || document.querySelector('.site-header');
            const headerHeight = header ? Math.ceil(header.getBoundingClientRect().height) : 0;
            body.style.setProperty('--business-sidebar-top', headerHeight + 'px');
            if (!mobile.matches) {
                const actualTop = Math.max(headerHeight, sidebar.getBoundingClientRect().top, 0);
                body.style.setProperty('--business-sidebar-height', Math.max(0, window.innerHeight - actualTop) + 'px');
            } else {
                body.style.removeProperty('--business-sidebar-height');
            }
        }
        function scheduleLayout() {
            if (!layoutFrame) layoutFrame = requestAnimationFrame(measureLayout);
        }
        mobile.addEventListener('change', () => {
            setDrawer(false, null, false);
            scheduleLayout();
            requestAnimationFrame(revealActive);
        });
        window.addEventListener('resize', scheduleLayout, { passive: true });
        window.addEventListener('load', scheduleLayout, { once: true });
        window.addEventListener('scroll', scheduleLayout, { passive: true });
        const header = document.querySelector('.saas-admin-header') || document.querySelector('.site-header');
        if ('ResizeObserver' in window) {
            const layoutObserver = new ResizeObserver(scheduleLayout);
            if (header) layoutObserver.observe(header);
            if (sidebar.parentElement) layoutObserver.observe(sidebar.parentElement);
        }
        if (document.fonts?.ready) document.fonts.ready.then(scheduleLayout);
        panel.addEventListener('scroll', () => {
            if (isSearching()) return;
            window.clearTimeout(scrollTimer);
            scrollTimer = window.setTimeout(() => write('sessionStorage', branchKey + ':scroll', String(Math.round(panel.scrollTop))), 100);
        }, { passive: true });
        setDrawer(false, null, false);
        measureLayout();
        const savedScroll = Number(read('sessionStorage', branchKey + ':scroll'));
        if (Number.isFinite(savedScroll)) panel.scrollTop = Math.max(0, savedScroll);
        requestAnimationFrame(revealActive);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initialiseBusinessSidebar, { once: true });
    else initialiseBusinessSidebar();
})();
</script>
<?php /**PATH C:\laragon\www\saas-backend\resources\views\public\business\admin\partials\sidebar-script.blade.php ENDPATH**/ ?>