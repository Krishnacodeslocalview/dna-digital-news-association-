import { siteLanguage } from '/site-language.mjs';

const labels = [...document.querySelectorAll('[data-ui-label]')].map(node => [node, node.textContent]);
const bundles = new Map();
let generation = 0;

async function render() {
    const version = ++generation;
    const language = siteLanguage();
    const notice = document.querySelector('#site-language-status');
    for (const [node, original] of labels) node.textContent = original;

    for (const link of document.querySelectorAll('a[data-article-link]')) {
        const url = new URL(link.href);
        if (language && language !== 'en') url.searchParams.set('language', language);
        else url.searchParams.delete('language');
        link.href = url.pathname + url.search;
    }

    if (notice) notice.textContent = '';
    if (!language || language === 'en') return;

    try {
        if (!bundles.has(language)) {
            const query = new URLSearchParams({ page: 'public-interface', language });
            bundles.set(language, fetch('/api/site-translations?' + query, { headers: { Accept: 'application/json' } })
                .then(response => {
                    if (!response.ok) throw new Error('Translation unavailable');
                    return response.json();
                })
                .catch(error => {
                    bundles.delete(language);
                    throw error;
                }));
        }
        const bundle = await bundles.get(language);
        if (version !== generation) return;
        for (const [node, original] of labels) {
            if (typeof bundle[original.trim()] === 'string') node.textContent = bundle[original.trim()];
        }
    } catch {
        if (version === generation && notice) {
            notice.textContent = 'Some interface text is shown in English.';
        }
    }
}

document.addEventListener('dna-language-change', render);
render();
