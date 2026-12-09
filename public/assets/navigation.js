(() => {
    const sidebarLinks = [...document.querySelectorAll('.sidebar nav a')];
    let workspace = document.querySelector('main.workspace');
    const cache = new Map();
    const cachedPages = new Set(['overview', 'requests', 'repairs', 'appointments']);
    let pending;
    let interacted = false;

    function workspaceUrl(url) {
        return url.origin === location.origin
            && url.pathname === new URL('index.php', location.href).pathname
            && !url.hash
            && !['setup', 'register', 'calendar'].some(key => url.searchParams.has(key))
            && url.searchParams.get('page') !== 'schedule';
    }

    function remember(url, documentTitle, content) {
        if (!cachedPages.has(url.searchParams.get('page'))
            || url.searchParams.size !== 1 || content.hasAttribute('data-has-flash')) return;
        cache.set(url.href, { title: documentTitle, content: content.cloneNode(true), savedAt: Date.now() });
    }

    function showPage(url, page, focus) {
        workspace.replaceWith(page.content);
        workspace = page.content;
        document.title = page.title;
        sidebarLinks.forEach(link => {
            const selected = new URL(link.href).searchParams.get('page') === url.searchParams.get('page');
            if (selected) link.setAttribute('aria-current', 'page');
            else link.removeAttribute('aria-current');
        });
        if (focus) {
            window.scrollTo(0, 0);
            const heading = workspace.querySelector('h1');
            heading?.setAttribute('tabindex', '-1');
            heading?.focus({ preventScroll: true });
        }
    }

    async function navigate(url, updateHistory) {
        pending?.abort();
        const request = new AbortController();
        pending = request;
        interacted = false;
        workspace.querySelector('[data-navigation-status]')?.remove();
        const cached = cache.get(url.href);
        const showCached = cached && Date.now() - cached.savedAt < 30_000;
        if (showCached) {
            if (updateHistory) history.pushState(null, '', url);
            showPage(url, { ...cached, content: cached.content.cloneNode(true) }, true);
        }
        const status = document.createElement('p');
        status.dataset.navigationStatus = '';
        status.className = 'notice';
        status.setAttribute('role', 'status');
        status.textContent = showCached ? 'Refreshing…' : 'Loading…';
        workspace.prepend(status);

        try {
            const response = await fetch(url, { signal: request.signal, cache: 'no-store' });
            if (!response.ok || response.redirected) throw new Error('Page unavailable');
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (pending !== request) return;
            const content = page.querySelector('main.workspace');
            if (!content) throw new Error('Dashboard unavailable');
            remember(url, page.title, content);
            if (!showCached && updateHistory) history.pushState(null, '', url);
            if (!showCached || !interacted) showPage(url, { title: page.title, content }, !showCached);
        } catch (error) {
            if (pending === request && error.name !== 'AbortError') {
                cache.clear();
                if (updateHistory && !showCached) location.assign(url);
                else location.replace(url);
            }
        } finally {
            status.remove();
            if (pending === request) pending = undefined;
        }
    }

    const initialUrl = new URL(location.href);
    const currentLink = sidebarLinks.find(link => link.hasAttribute('aria-current'));
    const defaultView = initialUrl.search === '' && currentLink;
    remember(defaultView ? new URL(currentLink.href) : initialUrl, document.title, workspace);
    document.addEventListener('input', event => {
        if (workspace.contains(event.target)) interacted = true;
    });
    document.addEventListener('focusin', event => {
        if (workspace.contains(event.target) && !event.target.matches('h1')) interacted = true;
    });
    document.addEventListener('click', event => {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey
            || event.ctrlKey || event.shiftKey || event.altKey || link.target || link.hasAttribute('download')
            || (!workspace.contains(link) && !sidebarLinks.includes(link))) return;
        const url = new URL(link.href);
        if (!workspaceUrl(url)) return;
        event.preventDefault();
        void navigate(url, url.href !== location.href);
    });
    window.addEventListener('popstate', () => {
        const url = new URL(location.href);
        if (workspaceUrl(url)) void navigate(url, false);
        else location.reload();
    });
    window.addEventListener('pagehide', () => {
        cache.clear();
        pending?.abort();
        pending = undefined;
    });
})();
