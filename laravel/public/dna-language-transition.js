document.documentElement.classList.add('dna-language-enhanced');

let pending = false;
document.addEventListener('change', event => {
    const select = event.target;
    if (select.matches('.dna-language-picker select[name="language"]')) {
        select.form.requestSubmit();
    }
});

document.addEventListener('submit', event => {
    const form = event.target;
    if (!form.matches('.dna-language-picker')) return;
    if (pending) {
        event.preventDefault();
        return;
    }
    event.preventDefault();
    // Section pages such as About resolve to a fragment on the homepage.
    const destination = new URL(form.action);
    destination.hash = window.location.hash;
    destination.search = new URLSearchParams(new FormData(form, event.submitter)).toString();
    pending = true;
    form.setAttribute('aria-busy', 'true');
    form.closest('details')?.setAttribute('aria-busy', 'true');
    window.location.assign(destination.href);
});

function handleTransition(event) {
    // Browsers can cancel a transition during redirects or history navigation.
    event.viewTransition?.ready.catch(() => {});
}

window.addEventListener('pagereveal', handleTransition);
window.addEventListener('pageswap', event => {
    handleTransition(event);
    if (!pending) event.viewTransition?.skipTransition();
});

window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    pending = false;
    document.querySelectorAll('.dna-language-picker[aria-busy], .dna-listing-language[aria-busy]')
        .forEach(control => control.removeAttribute('aria-busy'));
});

// Enhance only public phone headers. Legacy pages already toggle their drawer inline.
function setupPhoneNavigation() {
    const masthead = document.querySelector('.dna-public-masthead .dna-news-masthead');
    const menu = masthead?.querySelector('.dna-main-nav') || document.getElementById('mobile-drawer');
    const toggle = masthead ? document.createElement('button') : document.getElementById('hamburger');
    if (!menu || !toggle) return;

    const mobile = matchMedia('(max-width: 767px)');
    const picker = masthead?.querySelector('.dna-listing-language, .dna-language-picker');
    const join = masthead?.querySelector('.dna-listing-join');
    const why = menu.querySelector('a[href$="#why"]');
    const originalWhy = why?.textContent;
    const label = toggle.getAttribute('aria-label');
    if (masthead) {
        menu.id = 'public-navigation';
        toggle.type = 'button';
        toggle.className = 'hamburger';
        toggle.innerHTML = '<span></span><span></span><span></span>';
        toggle.addEventListener('click', () => menu.classList.toggle('open'));
    }
    function sync() {
        if (!mobile.matches) return;
        const open = menu.classList.contains('open');
        toggle.setAttribute('aria-expanded', String(open));
        if (open) menu.scrollTop = 0;
    }
    function close() {
        menu.classList.remove('open');
        if (picker?.matches('details')) picker.open = false;
        sync();
    }
    function resize() {
        close();
        if (mobile.matches) {
            toggle.setAttribute('aria-controls', menu.id);
            toggle.setAttribute('aria-label', menu.getAttribute('aria-label') || 'Menu');
            if (why?.textContent.trim() === 'Why Join') why.textContent = 'Why Join DNA';
            if (masthead) {
                masthead.classList.add('has-menu');
                masthead.insertBefore(toggle, menu);
                const action = join || document.createElement('a');
                if (!join) {
                    action.className = 'btn btn-primary mobile-join';
                    action.href = '/#apply';
                    action.textContent = 'Become a Member';
                }
                menu.append(action);
                if (picker) menu.append(picker);
            }
        } else {
            toggle.removeAttribute('aria-controls');
            toggle.removeAttribute('aria-expanded');
            if (originalWhy === 'Why Join') why.textContent = originalWhy;
            if (label) toggle.setAttribute('aria-label', label);
            if (masthead) {
                masthead.classList.remove('has-menu');
                toggle.remove();
                menu.querySelector('.mobile-join')?.remove();
                if (join) masthead.append(join);
                if (picker) masthead.append(picker);
            }
        }
    }
    resize();
    mobile.addEventListener('change', resize);
    toggle.addEventListener('click', sync);
    menu.addEventListener('focusout', event => {
        if (mobile.matches && event.relatedTarget && !menu.contains(event.relatedTarget)
            && event.relatedTarget !== toggle) close();
    });
    menu.addEventListener('click', event => {
        if (mobile.matches && event.target.closest('a')) close();
    });
    document.addEventListener('click', event => {
        if (mobile.matches && !toggle.contains(event.target) && !menu.contains(event.target)) close();
    });
    document.addEventListener('keydown', event => {
        if (mobile.matches && event.key === 'Escape' && menu.classList.contains('open')) {
            close();
            toggle.focus();
        }
    });
    window.addEventListener('pageshow', () => { if (mobile.matches) close(); });
}
setupPhoneNavigation();
