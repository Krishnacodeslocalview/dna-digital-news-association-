const toggle = document.querySelector('[data-password-visibility]');
if (toggle) {
    const password = document.getElementById(toggle.getAttribute('aria-controls'));
    toggle.hidden = false;
    toggle.addEventListener('click', () => {
        const visible = password.type === 'password';
        password.type = visible ? 'text' : 'password';
        toggle.setAttribute('aria-pressed', String(visible));
        toggle.textContent = visible ? 'Hide' : 'Show';
    });
}