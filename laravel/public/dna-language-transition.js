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