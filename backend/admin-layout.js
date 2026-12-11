const shell = document.querySelector('#dashboard');
const sidebar = document.querySelector('#admin-sidebar');
const toggle = document.querySelector('#sidebar-toggle');
const scrim = document.querySelector('#sidebar-scrim');
const signOut = document.querySelector('#sign-out');
const feedback = document.querySelector('#admin-layout-status');

if (shell && sidebar && toggle && scrim) {
    const mobile = matchMedia('(max-width: 760px)');
    const compact = matchMedia('(max-width: 1050px)');
    let collapsed = compact.matches;
    let drawerOpen = false;

    function syncSidebar() {
        shell.classList.toggle('sidebar-compact', !mobile.matches && collapsed);
        shell.classList.toggle('sidebar-open', mobile.matches && drawerOpen);
        const expanded = mobile.matches ? drawerOpen : !collapsed;
        sidebar.inert = mobile.matches && !drawerOpen;
        scrim.hidden = !mobile.matches || !drawerOpen;
        toggle.setAttribute('aria-expanded', String(expanded));
    }

    function closeSidebar(restoreFocus = false) {
        drawerOpen = false;
        syncSidebar();
        if (restoreFocus) toggle.focus();
    }

    toggle.addEventListener('click', () => {
        if (mobile.matches) {
            drawerOpen = !drawerOpen;
            syncSidebar();
            if (drawerOpen) sidebar.querySelector('[aria-current]')?.focus();
        } else {
            collapsed = !collapsed;
            syncSidebar();
        }
    });
    scrim.addEventListener('click', () => closeSidebar(true));
    mobile.addEventListener('change', () => closeSidebar());
    compact.addEventListener('change', event => {
        collapsed = event.matches;
        syncSidebar();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && drawerOpen) closeSidebar(true);
    });
    syncSidebar();
}

if (signOut) {
    signOut.addEventListener('click', async () => {
        signOut.disabled = true;
        feedback.textContent = 'Signing out…';
        try {
            const token = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='));
            const response = await fetch('/api/auth/logout', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    ...(token ? { 'X-XSRF-TOKEN': decodeURIComponent(token.slice(11)) } : {}),
                },
            });
            if (!response.ok) throw new Error('Unable to sign out. Please try again.');
            location.assign('/admin/login');
        } catch (error) {
            feedback.textContent = error.message;
            signOut.disabled = false;
        }
    });
}
