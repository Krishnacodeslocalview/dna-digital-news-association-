import { spawn, spawnSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { createServer } from 'node:net';
import { mkdir, mkdtemp, readFile, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { setTimeout as pause } from 'node:timers/promises';

const cwd = fileURLToPath(new URL('..', import.meta.url));
const configuredSmoke = process.argv.includes('--configured-smoke');
const isolatedSmoke = process.argv.includes('--smoke');
const smoke = configuredSmoke || isolatedSmoke;
const externalAssets = configuredSmoke || process.argv.includes('--external-assets');
const fullMatrix = !smoke && !process.argv.includes('--flows-only');
const artifacts = await mkdtemp(join(tmpdir(), 'dna-browser-'));
for (const path of ['framework/views', 'framework/sessions', 'framework/cache/data', 'logs']) {
    await mkdir(join(artifacts, path), { recursive: true });
}
const server = createServer();
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
const port = server.address().port;
await new Promise(resolve => server.close(resolve));
const origin = 'http://127.0.0.1:' + port;
const php = process.env.DNA_BROWSER_PHP || 'C:/xampp82/php/php.exe';
const edge = process.env.DNA_BROWSER_EDGE || 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const password = randomBytes(20).toString('hex');
const env = {
    ...process.env, APP_ENV: 'local', DNA_BROWSER_FIXTURE: artifacts, DNA_BROWSER_URL: origin,
    DNA_BROWSER_PASSWORD: password, DNA_BROWSER_RECAPTCHA_TOKEN: smoke ? '' : password, DNA_BROWSER_KEY: 'base64:' + randomBytes(32).toString('base64'),
    ...(configuredSmoke ? { LARAVEL_STORAGE_PATH: artifacts, APP_DEBUG: 'false', LOG_CHANNEL: 'stderr',
        SESSION_DRIVER: 'file', CACHE_STORE: 'file', APP_CONFIG_CACHE: join(artifacts, 'config.php') } : {}),
};
if (!configuredSmoke) {
    const seed = spawnSync(php, ['-d', 'extension=gd', 'tests/browser-fixture.php'], { cwd, env, encoding: 'utf8' });
    if (seed.status !== 0) throw new Error('Browser fixture seed failed: ' + seed.stderr);
}
const publicDirectory = join(cwd, 'public');
const router = configuredSmoke
    ? join(cwd, 'vendor', 'laravel', 'framework', 'src', 'Illuminate', 'Foundation', 'resources', 'server.php')
    : 'tests/browser-fixture.php';
const listener = spawn(php, ['-d', 'extension=gd', '-d', 'upload_max_filesize=6M', '-d', 'post_max_size=8M',
    '-S', '127.0.0.1:' + port, '-t', publicDirectory, router],
{ cwd: configuredSmoke ? publicDirectory : cwd, env, windowsHide: true });
listener.stdout.resume();
const browser = spawn(edge, ['--headless=new', '--disable-gpu', '--no-first-run',
    '--remote-debugging-port=0', '--remote-allow-origins=*', '--user-data-dir=' + join(artifacts, 'edge'),
    ...(externalAssets ? [] : ['--host-resolver-rules=MAP * ~NOTFOUND, EXCLUDE 127.0.0.1']), 'about:blank'], { windowsHide: true });
let serverLog = '';
let serverLogRemainder = '';
const applicationErrors = [];
listener.stderr.on('data', bytes => {
    serverLog = (serverLog + bytes).slice(-32000);
    const lines = (serverLogRemainder + bytes).split(/\r?\n/);
    serverLogRemainder = lines.pop();
    for (const line of lines) {
        if (/\b(?:local|production)\.ERROR:|PHP (?:Fatal error|Warning):|SQLSTATE\[[A-Z0-9]+\]/.test(line)) {
            applicationErrors.push(...[...line.matchAll(/SQLSTATE\[([A-Z0-9]+)\](?: \[(\d+)\])?/g)]
                .map(match => match[1] + (match[2] ? '/' + match[2] : '')));
            if (!/SQLSTATE\[/.test(line)) applicationErrors.push(null);
        }
    }
});
let browserLog = '';
browser.stderr.on('data', bytes => { browserLog = (browserLog + bytes).slice(-12000); });
const report = { mode: configuredSmoke ? 'configured-read-only' : 'isolated', externalAssets, origin, browser: '', viewports: [],
    pages: [], flows: [], fonts: {}, issues: [], screenshots: [], console: [], resources: [], server: {} };
const requests = new Map();
const observedResources = new Map();
const consoleEvents = new Map();
let activePage = '/';
function safeUrl(value) {
    try {
        const url = new URL(value);
        return url.origin === origin ? url.pathname : url.origin + url.pathname;
    } catch {
        return '';
    }
}
function recordConsole(kind, details) {
    const item = { kind, page: safeUrl(origin + activePage), ...details };
    consoleEvents.set(JSON.stringify(item), item);
}
let socket;

async function until(task, label, attempts = 100) {
    for (let attempt = 0; attempt < attempts; attempt++) {
        try {
            const result = await task();
            if (result) return result;
        } catch {}
        await pause(60);
    }
    throw new Error('Timed out: ' + label);
}
function check(condition, label) {
    if (!condition) throw new Error(label);
}
async function flow(label, task) {
    try {
        await task();
        report.flows.push({ label, result: 'pass' });
    } catch (error) {
        report.flows.push({ label, result: 'fail', error: error.message });
    }
}
try {
    await until(async () => (await fetch(origin + '/contact')).ok, 'Laravel fixture server');
    const devtools = join(artifacts, 'edge', 'DevToolsActivePort');
    const browserPort = await until(async () => {
        const candidate = (await readFile(devtools, 'utf8')).split(/\r?\n/)[0];
        return /^\d+$/.test(candidate) ? candidate : false;
    }, 'Edge DevTools');
    const endpoint = 'http://127.0.0.1:' + browserPort;
    report.browser = (await (await fetch(endpoint + '/json/version')).json()).Browser;
    const targets = await (await fetch(endpoint + '/json/list')).json();
    const target = targets.find(item => item.type === 'page');
    if (!target) throw new Error('Edge exposed no browser page.');
    socket = new WebSocket(target.webSocketDebuggerUrl);
    await new Promise((resolve, reject) => {
        const timeout = setTimeout(() => reject(new Error('Timed out opening Edge DevTools WebSocket')), 6000);
        socket.addEventListener('open', () => { clearTimeout(timeout); resolve(); }, { once: true });
        socket.addEventListener('error', event => reject(new Error(event.message || event.error?.message || 'Edge DevTools WebSocket connection failed.')), { once: true });
    });
    let sequence = 0;
    const handlers = new Map();
    const documentStatuses = new Map();
    socket.addEventListener('message', event => {
        const data = JSON.parse(event.data);
        if (data.method === 'Network.responseReceived' && data.params.type === 'Document'
            && data.params.response.url.startsWith(origin)) {
            documentStatuses.set(data.params.response.url, data.params.response.status);
        }
        if (smoke && data.method === 'Network.requestWillBeSent') {
            requests.set(data.params.requestId, {
                url: safeUrl(data.params.request.url), type: data.params.type, method: data.params.request.method,
            });
        }
        if (smoke && data.method === 'Network.responseReceived') {
            const { response, type } = data.params;
            const resource = { url: safeUrl(response.url), type, status: response.status, mime: response.mimeType };
            if (resource.url) observedResources.set(JSON.stringify(resource), resource);
        }
        if (smoke && data.method === 'Network.loadingFailed') {
            const resource = { ...requests.get(data.params.requestId), type: data.params.type, error: data.params.errorText,
                canceled: Boolean(data.params.canceled) };
            if (resource.url) observedResources.set(JSON.stringify(resource), resource);
        }
        if (smoke && data.method === 'Runtime.exceptionThrown') {
            const event = data.params.exceptionDetails;
            recordConsole('uncaught', { error: event.exception?.className || event.text,
                source: safeUrl(event.url), line: event.lineNumber });
        }
        if (smoke && data.method === 'Runtime.consoleAPICalled' && ['error', 'warning', 'assert'].includes(data.params.type)) {
            const frame = data.params.stackTrace?.callFrames?.[0];
            recordConsole(data.params.type, { source: safeUrl(frame?.url), line: frame?.lineNumber });
        }
        if (smoke && data.method === 'Log.entryAdded' && ['error', 'warning'].includes(data.params.entry.level)) {
            const event = data.params.entry;
            recordConsole(event.level, { source: event.source, url: safeUrl(event.url),
                error: event.text.match(/(?:net::)?ERR_[A-Z0-9_]+/)?.[0] });
        }
        if (!handlers.has(data.id)) return;
        const [resolve, reject] = handlers.get(data.id);
        handlers.delete(data.id);
        if (data.error) reject(new Error(data.error.message));
        else resolve(data.result);
    });
    const call = (method, params = {}) => new Promise((resolve, reject) => {
        const id = ++sequence;
        const timeout = setTimeout(() => {
            handlers.delete(id);
            reject(new Error('Timed out waiting for Edge command ' + method));
        }, smoke && method === 'Page.navigate' ? 45000 : smoke && method === 'Page.captureScreenshot' ? 20000 : 8000);
        handlers.set(id, [result => { clearTimeout(timeout); resolve(result); }, error => { clearTimeout(timeout); reject(error); }]);
        socket.send(JSON.stringify({ id, method, params }));
    });
    const evaluate = async expression => {
        const result = await call('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true });
        if (result.exceptionDetails) throw new Error(result.exceptionDetails.exception?.description || result.exceptionDetails.text);
        return result.result.value;
    };
    const waitFor = (expression, label) => until(() => evaluate(expression), label);
    await call('Page.enable');
    await call('Network.enable');
    await call('DOM.enable');
    await call('CSS.enable');
    if (smoke) {
        await call('Runtime.enable');
        await call('Log.enable');
        await call('Network.setBlockedURLs', { urls: ['https://docs.google.com/forms/*'] });
    }
    await call('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] });
    console.log('Connected to ' + report.browser + ' at ' + origin + ' (' + report.mode + ')');
    async function visit(path, ready = '', requireSuccess = true) {
        activePage = path;
        const next = await call('Page.navigate', { url: origin + path });
        check(!next.errorText, 'Navigation failed: ' + path + ' ' + next.errorText);
        await waitFor('location.origin === ' + JSON.stringify(origin)
            + ' && document.readyState !== "loading"', path);
        if (ready) await waitFor(ready, path + ' content');
        const url = await evaluate('location.href.split("#")[0]');
        if (requireSuccess) check((documentStatuses.get(url) ?? 200) === 200, path + ' returned ' + documentStatuses.get(url));
        return documentStatuses.get(url) ?? null;
    }
    async function screenshot(name) {
        await evaluate('document.fonts.ready.then(() => true)');
        await pause(150);
        const { data } = await call('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false });
        const file = name + '.png';
        await writeFile(join(artifacts, file), Buffer.from(data, 'base64'));
        report.screenshots.push(file);
    }
    async function viewport(width, height) {
        await call('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: false });
    }
    async function inspect(group, name, path, width, height, language, ready) {
        await visit(path, ready);
        const snapshot = await evaluate([
            '(() => {',
            'const html = document.documentElement;',
            'const heading = document.querySelector("main h1, .dashboard-view:not([hidden]) h1, .hero h1, h1");',
            'const visible = el => el.getClientRects().length && getComputedStyle(el).visibility !== "hidden";',
            'const overflow = [...document.querySelectorAll("body *")].filter(el => {',
            'if (!visible(el) || el.closest("[inert], .news-table-wrap, .mobile-drawer:not(.open), .skip-link, .sidebar-scrim")) return false;',
            'const r = el.getBoundingClientRect(), style = getComputedStyle(el);',
            'return style.position !== "fixed" && r.width > 16 && (r.right > innerWidth + 2 || r.left < -2);',
            '}).sort((a, b) => b.getBoundingClientRect().width - a.getBoundingClientRect().width).slice(0, 6)',
            '.map(el => [el.tagName, el.id || el.className.baseVal || el.className, Math.round(el.getBoundingClientRect().width)]);',
            'return {lang: html.lang, dir: html.dir || getComputedStyle(html).direction, scroll: html.scrollWidth - innerWidth,',
            'font: heading ? getComputedStyle(heading).fontFamily : "", heading: heading?.textContent.trim(), overflow,',
            'clipped: [...document.querySelectorAll("button, .nav-links a, .dna-news-header nav a")].filter(el => visible(el) && el.clientWidth > 0 && el.scrollWidth > el.clientWidth + 3).map(el => el.textContent.trim()).filter(Boolean)};',
            '})()',
        ].join('\n'));
        report.pages.push({ group, name, width, height, language, ...snapshot });
        if (snapshot.scroll > 2) report.issues.push({ name, width, language, type: 'horizontal scroll', ...snapshot });
        if (snapshot.clipped.length) report.issues.push({ name, width, language, type: 'clipped controls', clipped: snapshot.clipped });
        if (group === 'public' && (snapshot.lang !== language || snapshot.dir !== (language === 'ur' ? 'rtl' : 'ltr'))) {
            report.issues.push({ name, width, language, type: 'locale or direction', ...snapshot });
        }
    }
    const viewports = [[1920,1080], [1366,768], [768,1024], [390,844], [360,800]];
    const languages = ['en','te','hi','ta','kn','ml','mr','bn','ur','gu'];
    const article = '/news/1/community-newsroom-opens';
    const home = '!!document.querySelector(".hero h1")';
    const publicPages = [
        ['Home','/',home], ['About','/about','location.hash === "#about"'],
        ['Board','/board','location.hash === "#team"'], ['Members','/members','!!document.querySelector("#members-body")'],
        ['Members alternate','/members2','!!document.querySelector("h1")'], ['News','/news','!!document.querySelector("main h1")'],
        ['Article',article,'!!document.querySelector(".dna-news-content")'], ['Contact','/contact','!!document.querySelector(".dna-contact-form")'],
    ];
    const adminPages = [
        ['Admin login','/admin/login','!!document.querySelector("input[name=password]")'],
        ['Dashboard','/admin','!document.querySelector("#dashboard-home")?.hidden && document.querySelector("#total-articles")?.textContent.trim() === "16"'],
        ['News management','/admin#manage-news','!document.querySelector("#manage-news")?.hidden && !!document.querySelector("#article-list tr")'],
        ['Category management','/admin/news','document.querySelector("#manage-category")?.options.length > 1'],
        ['Translation management','/admin/translations','!!document.querySelector("#queue-heading")'],
        ['Page translations','/admin/translations/pages','!!document.querySelector(".dna-page-review-list textarea")'],
        ['Admin profile','/admin/profile','!document.querySelector("#admin-profile")?.hidden && !!document.querySelector("#profile input[name=email]")?.value'],
        ['Contact inbox','/admin/contact','!!document.querySelector("#total-contact-messages")'],
    ];
    async function smokePage(group, name, path, ready) {
        const status = await visit(path, '', false);
        if (status === 200 && ready) await waitFor(ready, name);
        const actual = await evaluate('location.pathname + location.search + location.hash');
        const title = await evaluate('document.querySelector("main h1, .dashboard-view:not([hidden]) h1, .hero h1, h1")?.textContent.trim() || document.title');
        report.pages.push({ group, name, path, actual, status, title });
        console.log(name + ' → ' + status + ' ' + actual);
        return status;
    }

    if (smoke) {
        await viewport(1366, 768);
        report.viewports.push({ width: 1366, height: 768 });
        for (const [name, path, ready] of publicPages) {
            const configuredArticle = configuredSmoke && name === 'Article';
            const status = await smokePage('public', name, path, configuredArticle ? '' : ready);
            if (name === 'Home' || name === 'Article' || (configuredSmoke && name === 'News')) {
                await screenshot((configuredSmoke ? 'configured-' : 'isolated-') + name.toLowerCase());
            }
            if (name === 'Home' && status === 200) {
                const root = (await call('DOM.getDocument')).root;
                const { nodeId } = await call('DOM.querySelector', { nodeId: root.nodeId, selector: '.hero h1' });
                report.fonts.home = (await call('CSS.getPlatformFontsForNode', { nodeId })).fonts;
            }
        }
        if (isolatedSmoke) {
            for (const [name, path] of [
                ['Home alias', '/index.html'], ['Members alias', '/members.html'],
                ['Alternate members alias', '/members2.html'], ['News alias', '/news.html'],
                ['Static demo', '/demo'],
            ]) {
                await smokePage('public', name, path, '');
            }
            await flow('Local CSS, JavaScript, webfont and logo decode', async () => {
                await visit('/', home);
                const result = await evaluate('(async () => { const urls=["/style.css","/animations.js","/logo.png.png","/assets/webfonts/fa-solid-900.woff2"]; return Object.fromEntries(await Promise.all(urls.map(async url => [url, (await fetch(url)).status]))); })()');
                check(Object.values(result).every(status => status === 200), 'A first-party asset did not return HTTP 200.');
                await waitFor('document.querySelector(".logo-wrap img")?.naturalWidth > 0', 'decoded home logo');
            });
        }
        await smokePage('admin', ...adminPages[0]);
        await screenshot((configuredSmoke ? 'configured-' : 'isolated-') + 'admin-login');
    }

    if (configuredSmoke) {
        await flow('Configured site guest admin protection', async () => {
            await smokePage('admin', 'Protected dashboard as guest', '/admin', 'location.pathname === "/admin/login"');
            check(await evaluate('location.pathname === "/admin/login"'), 'Protected dashboard did not redirect.');
            check(await evaluate('fetch("/api/admin/news").then(response => response.status === 401)'), 'Guest API denied with the wrong status.');
        });
        await flow('Configured site language selector and cookie persistence on contact', async () => {
            await visit('/contact');
            await evaluate('(() => {const form=document.querySelector(".dna-language-picker"); form.elements.language.value="ur"; form.requestSubmit();})()');
            await waitFor('document.documentElement.lang === "ur" && document.documentElement.dir === "rtl"', 'Urdu contact');
            await visit('/contact', 'document.documentElement.lang === "ur"');
            await screenshot('configured-contact-urdu');
            await visit('/?language=en', home);
        });
        await flow('Configured site local styles, script and logo', async () => {
        await visit('/?language=en', home);
        const css = await evaluate('Promise.all(["/dna-news.css","/dna-locales.css"].map(url => fetch(url).then(response => response.ok && response.headers.get("Content-Type").includes("text/css"))))');
        check(css.every(Boolean), 'A Laravel stylesheet returned an unexpected status or MIME type.');
            const resources = await evaluate('(async () => Object.fromEntries(await Promise.all(["/style.css","/animations.js","/logo.png.png"].map(async url => [url,(await fetch(url)).status]))))()');
            check(Object.values(resources).every(status => status === 200), 'A local asset did not return HTTP 200.');
            await waitFor('document.querySelector(".logo-wrap img")?.naturalWidth > 0', 'decoded home logo');
        });
    } else {
    await flow('Guest redirects and unauthenticated API', async () => {
        await visit('/admin/news', 'location.pathname === "/admin/login"');
        check(await evaluate('fetch("/api/admin/news").then(r => r.status === 401)'), 'Guest API response did not return 401');
    });
    for (const [width, height] of fullMatrix ? viewports : []) {
        await viewport(width, height);
        report.viewports.push({ width, height });
        await inspect('admin', ...adminPages[0].slice(0, 2), width, height, 'en', adminPages[0][2]);
    }
    if (!fullMatrix && !smoke) await viewport(390, 844);
    await flow('Sign-in password visibility', async () => {
        const button = '[data-password-visibility]';
        await waitFor('document.querySelector("' + button + '")?.hidden === false', 'password visibility control');
        await evaluate('document.querySelector("' + button + '").click()');
        check(await evaluate('document.querySelector("#admin-password").type === "text"'), 'Password was not revealed');
        await evaluate('document.querySelector("' + button + '").click()');
        check(await evaluate('document.querySelector("#admin-password").type === "password"'), 'Password was not hidden');
    });
    await flow('Admin login and session', async () => {
        await waitFor('!!document.querySelector("[data-admin-recaptcha]") && typeof window.dnaRenderRecaptcha === "function"', 'reCAPTCHA container');
        await evaluate(`(() => {
            window.grecaptcha = {
                render(container) {
                    const response = document.createElement('textarea');
                    response.name = 'g-recaptcha-response';
                    response.hidden = true;
                    response.value = ${JSON.stringify(password)};
                    container.append(response);
                    return 0;
                },
                reset() {},
            };
            window.dnaRenderRecaptcha();
            const form = document.querySelector('#sign-in');
            form.elements.email.value = 'editor@example.test';
            form.elements.password.value = ${JSON.stringify(password)};
            form.requestSubmit();
        })()`);
        await waitFor('location.pathname === "/admin" && document.querySelector("#total-articles")?.textContent.trim() === "16"', 'authenticated dashboard');
    });
    await flow('Shared admin layout and asset content types', async () => {
        for (const path of ['/admin/news', '/admin/contact', '/admin/translations']) {
            await visit(path, '!!document.querySelector("#admin-sidebar") && !!document.querySelector(".workspace-bar")');
            const assets = await evaluate('(async () => Promise.all(["/style.css","/dna-admin.css","/dna-design.css","/admin-layout.js","/dna-news-admin.js"].map(async url => {const response=await fetch(url); return {url,status:response.status,type:response.headers.get("Content-Type")||""};})))()');
            check(assets.filter(asset => asset.url.endsWith('.css')).every(asset => asset.status === 200 && asset.type.includes('text/css')),
                'An admin stylesheet failed or returned a non-CSS content type: ' + JSON.stringify(assets));
            check(assets.filter(asset => asset.url.endsWith('.js')).every(asset => asset.status === 200 && asset.type.includes('javascript')),
                'An admin script failed or returned a non-JavaScript content type: ' + JSON.stringify(assets));
            check(await evaluate('document.body.classList.contains("dashboard-body") && getComputedStyle(document.body).backgroundColor !== "rgba(0, 0, 0, 0)"'),
                'The shared dashboard styling was not applied at ' + path);
        }
    });
    await flow('Admin sidebar opens and closes on mobile', async () => {
        await viewport(390, 844);
        await visit('/admin/contact', '!!document.querySelector("#sidebar-toggle")');
        await waitFor('document.readyState === "complete"', 'admin workspace script load');
        await evaluate('document.querySelector("#sidebar-toggle").click()');
        await waitFor('document.querySelector("#dashboard").classList.contains("sidebar-open")', 'mobile admin sidebar open');
        await evaluate('document.querySelector("#sidebar-scrim").click()');
        await waitFor('!document.querySelector("#dashboard").classList.contains("sidebar-open")', 'mobile admin sidebar close');
    });
    await flow('Article search, category filter, and pagination', async () => {
        await viewport(1366, 768);
        await visit('/admin#manage-news', 'document.querySelectorAll("#article-list tr").length === 8');
        check(await evaluate('document.querySelector("#page-status").textContent.trim() === "1–8 of 16 articles"'), 'Article page count is incorrect.');
        await evaluate('document.querySelector("#next-page").click()');
        check(await evaluate('document.querySelector("#page-status").textContent.trim() === "9–16 of 16 articles"'), 'Article pagination did not advance.');
        await evaluate('(() => {const search=document.querySelector("#article-search"); search.value="Community newsroom opens"; search.dispatchEvent(new Event("input",{bubbles:true}));})()');
        check(await evaluate('document.querySelectorAll("#article-list tr").length === 1'), 'Article search did not filter the listing.');
        await evaluate('(() => {const search=document.querySelector("#article-search"); search.value=""; search.dispatchEvent(new Event("input",{bubbles:true})); const filter=document.querySelector("#article-filter"); filter.value="draft"; filter.dispatchEvent(new Event("change",{bubbles:true}));})()');
        await waitFor('document.querySelector("#article-empty-state h2").textContent.includes("No articles match")', 'article status filter');
        await evaluate('document.querySelector("#article-empty-action").click()');
        await waitFor('document.querySelectorAll("#article-list tr").length === 8 && document.querySelector("#article-category-filter").value === ""', 'clear article filters');
    });
    for (const [width, height] of fullMatrix ? viewports : []) {
        await viewport(width, height);
        for (const [name, path, ready] of adminPages.slice(1)) {
            try {
                await inspect('admin', name, path, width, height, 'en', ready);
            } catch (error) {
                report.issues.push({ name, width, height, type: 'admin view', error: error.message });
            }
        }
        if (width === 1366) await screenshot('laptop-admin-contact-inbox');
        if (width === 390) {
            await visit('/admin#manage-news', '!document.querySelector("#manage-news")?.hidden && !!document.querySelector("#article-list tr")');
            await screenshot('mobile-admin-news-table');
            await evaluate('document.querySelector("#sidebar-toggle").click()');
            await waitFor('document.querySelector("#sidebar-toggle").getAttribute("aria-expanded") === "true"', 'mobile admin sidebar');
            await screenshot('mobile-admin-sidebar');
            await evaluate('document.querySelector("#sidebar-toggle").click()');
        }
        for (const [name, path, ready] of publicPages) {
            await inspect('public', name, path, width, height, 'en', ready);
        }
        if (width === 1920) await screenshot('desktop-contact');
        if (width === 360) {
            await visit('/members', '!!document.querySelector("#members-body")');
            await evaluate('document.querySelector(".members-table-wrap").scrollIntoView({block:"start"}); true');
            await screenshot('small-mobile-members');
        }
        console.log('Finished viewport ' + width + '×' + height);
    }
    if (isolatedSmoke) {
        for (const [name, path, ready] of adminPages.slice(1)) {
            await smokePage('admin', name, path, ready);
            if (['Dashboard', 'Category management', 'Translation management'].includes(name)) {
                await screenshot('isolated-' + name.toLowerCase().replace(/\s+/g, '-'));
            }
        }
    }
    for (const language of fullMatrix ? languages : []) {
        await viewport(390, 844);
        await visit('/?language=' + language, home);
        for (const [name, path, ready] of publicPages) {
            await inspect('public', name, path, 390, 844, language, ready);
        }
        await visit(article, '!!document.querySelector(".dna-news-content")');
        const root = (await call('DOM.getDocument')).root;
        const { nodeId } = await call('DOM.querySelector', { nodeId: root.nodeId, selector: '.dna-news-reading h1' });
        report.fonts[language] = (await call('CSS.getPlatformFontsForNode', { nodeId })).fonts;
        check(await evaluate('document.querySelector(".dna-news-reading h1").lang === ' + JSON.stringify(language)), 'Approved article locale missing for ' + language);
        if (language === 'ur' || language === 'te') await screenshot('mobile-article-' + language);
        console.log('Finished language ' + language);
        if (language === 'ta') {
            await viewport(360, 800);
            await inspect('public', 'Contact', '/contact', 360, 800, language, '!!document.querySelector(".dna-contact-form")');
            await screenshot('small-mobile-tamil-contact');
            await viewport(390, 844);
        }
        if (language === 'ur') {
            await visit('/?language=ur', home);
            await waitFor('!document.querySelector("#page-loader") || ["none", "hidden"].some(value => [getComputedStyle(document.querySelector("#page-loader")).display, getComputedStyle(document.querySelector("#page-loader")).visibility].includes(value)) || !document.querySelector("#page-loader").getClientRects().length', 'home loader');
            const point = await evaluate('(() => { const r = document.querySelector("#hamburger").getBoundingClientRect(); return {x:r.x + r.width/2,y:r.y+r.height/2}; })()');
            await call('Input.dispatchMouseEvent', { type: 'mousePressed', button: 'left', clickCount: 1, ...point });
            await call('Input.dispatchMouseEvent', { type: 'mouseReleased', button: 'left', clickCount: 1, ...point });
            await waitFor('document.querySelector("#mobile-drawer").classList.contains("open")', 'Urdu mobile menu');
            await screenshot('mobile-urdu-navigation');
        }
    }
    await flow('Language picker, persistence and localized contact validation', async () => {
        await visit('/contact');
        await evaluate('(() => {const f=document.querySelector(".dna-language-picker"); f.elements.language.value="ur"; f.requestSubmit()})()');
        await waitFor('document.documentElement.lang === "ur"', 'Urdu selector');
        await visit('/news');
        check(await evaluate('document.documentElement.lang === "ur"'), 'Locale did not persist');
        await visit('/contact');
        await evaluate('document.querySelector(".dna-contact-form").requestSubmit()');
        await waitFor('!!document.querySelector("[role=alert] li")', 'localized errors');
        check(await evaluate('/[\\u0600-\\u06ff]/.test(document.querySelector("[role=alert]").textContent)'), 'Contact errors were not Urdu');
        await screenshot('mobile-urdu-contact-validation');
    });
    await flow('Search, category filter, pagination and sharing controls', async () => {
        await visit('/news?language=en');
        await evaluate('(() => {const f=document.querySelector("form[role=search]"); f.elements.q.value="Community"; f.elements.category.value="community"; f.requestSubmit()})()');
        await waitFor('location.search.includes("category=community") && !!document.querySelector(".dna-news-card")', 'search results');
        await evaluate('[...document.querySelectorAll(".dna-news-pagination a")].find(a => a.textContent.trim()==="Next").click()');
        await waitFor('location.search.includes("page=2") && document.body.innerText.includes("Community update 16")', 'second news page');
        await visit(article);
        check(await evaluate('document.querySelector("a[href*=\\"facebook.com/sharer\\"]") && document.querySelector("a[href*=\\"wa.me\\"]") && document.querySelector("a[href^=\\"mailto:?subject\\"]") ? true : false'), 'Missing share link');
        await waitFor('document.querySelector(".dna-news-reading img")?.naturalWidth > 0', 'decoded featured article image');
    });
    await flow('Contact submission and administrator inbox', async () => {
        await visit('/contact?language=en');
        await evaluate('(() => {const f=document.querySelector(".dna-contact-form"); f.elements.name.value="Browser Reader"; f.elements.email.value="reader@example.test"; f.elements.message.value="Browser submitted inbox verification."; f.requestSubmit()})()');
        await waitFor('document.body.innerText.includes("Your message has been received")', 'contact receipt');
        await visit('/admin/contact', '!!document.querySelector("#total-contact-messages")');
        await evaluate('document.querySelector("details").open = true');
        check(await evaluate('document.body.innerText.includes("View message") && document.body.innerText.includes("Browser submitted inbox verification.")'),
            'The inbox message viewing action did not reveal its content.');
        await evaluate('(() => {const form=document.querySelector("form[role=search]"); form.elements.q.value="Browser submitted inbox verification"; form.requestSubmit()})()');
        await waitFor('location.search.includes("q=Browser") && document.querySelectorAll(".news-table tbody tr").length === 1', 'contact inbox search');
        check(await evaluate('document.querySelector("#total-contact-messages").textContent.trim() === "2"'), 'Contact inbox total count is inaccurate.');
        await evaluate('(() => {const form=document.querySelector("form[role=search]"); form.elements.q.value=""; form.elements.period.value="7"; form.requestSubmit()})()');
        await waitFor('location.search.includes("period=7") && document.querySelectorAll(".news-table tbody tr").length === 2', 'contact date filter');
        if (isolatedSmoke) await screenshot('isolated-inbox-after-submission');
    });
    await flow('Category creation and rename through management form', async () => {
        await visit('/admin/news', 'document.querySelector("#manage-category")?.options.length > 1');
        await evaluate('(() => {const f=document.querySelector("#category-form"); f.elements.name.value="Browser category"; f.requestSubmit()})()');
        await waitFor('[...document.querySelector("#manage-category").options].some(option => option.text === "Browser category")', 'category created');
        await evaluate('(() => {const select=document.querySelector("#manage-category"); select.value=[...select.options].find(option=>option.text==="Browser category").value; select.dispatchEvent(new Event("change")); const form=document.querySelector("#category-form"); form.elements.name.value="Browser category updated"; form.requestSubmit()})()');
        await waitFor('[...document.querySelector("#manage-category").options].some(option => option.text === "Browser category updated")', 'category renamed');
        await evaluate('(() => {const id=[...document.querySelector("#manage-category").options].find(option=>option.text==="Browser category updated").value; const article=document.querySelector("#manage-article"); article.value="1"; article.dispatchEvent(new Event("change")); const form=document.querySelector("#publishing-form"); form.elements.categoryId.value=id; form.requestSubmit()})()');
        await waitFor('document.querySelector("#news-feedback").textContent.includes("Publishing settings saved")', 'category assignment saved');
        await visit('/admin#manage-news', '!!document.querySelector("#article-category-filter")');
        await evaluate('(() => {const filter=document.querySelector("#article-filter"); filter.value=""; filter.dispatchEvent(new Event("change",{bubbles:true}));})()');
        await waitFor('[...document.querySelector("#article-category-filter").options].some(option=>option.text==="Browser category updated")', 'article category filter loaded');
        await evaluate('(() => {const filter=document.querySelector("#article-category-filter"); filter.value=[...filter.options].find(option=>option.text==="Browser category updated").value; filter.dispatchEvent(new Event("change",{bubbles:true}));})()');
        check(await evaluate('document.querySelectorAll("#article-list tr").length === 1 && document.querySelector("#article-list").innerText.includes("Community newsroom opens")'),
            'Article category filter did not return the assigned article.');
    });
    await flow('Article draft, edit, image preview, schedule, publish and unpublish', async () => {
        await visit('/admin#editor', '!!document.querySelector("#article")');
        await evaluate('(() => {const category=document.querySelector("#article-category-filter"); category.value=""; category.dispatchEvent(new Event("change",{bubbles:true})); const filter=document.querySelector("#article-filter"); filter.value=""; filter.dispatchEvent(new Event("change",{bubbles:true}));})()');
        const preview = await evaluate('(async () => {const canvas=document.createElement("canvas"); canvas.width=32; canvas.height=24; const context=canvas.getContext("2d"); context.fillStyle="#23566a"; context.fillRect(0,0,32,24); const blob=await new Promise(resolve=>canvas.toBlob(resolve,"image/png")); const transfer=new DataTransfer(); transfer.items.add(new File([blob],"browser-article.png",{type:"image/png"})); const input=document.querySelector("#article input[name=image]"); input.files=transfer.files; input.dispatchEvent(new Event("change",{bubbles:true})); return true;})()');
        check(preview, 'Could not create an isolated article image fixture.');
        await evaluate('(() => {const form=document.querySelector("#article"); form.elements.title.value="Browser article lifecycle fixture"; form.elements.content.value="Draft article fixture content.";})()');
        await waitFor('document.querySelector("#article-image").naturalWidth > 0', 'uploaded image preview');
        await evaluate('document.querySelector("#preview-article").click()');
        await waitFor('document.querySelector("#article-preview").open && document.querySelector("#preview-title").textContent === "Browser article lifecycle fixture"', 'article preview dialog');
        await waitFor('document.querySelector("#preview-image").naturalWidth > 0', 'article preview image');
        await evaluate('document.querySelector("#article-preview").close()');
        await evaluate('document.querySelector("#article button[value=draft]").click()');
        await waitFor('document.querySelector("#article [role=status]").textContent.includes("Draft saved")', 'article draft save');
        await visit('/admin#manage-news', 'document.querySelector("#article-list").innerText.includes("Browser article lifecycle fixture")');
        await evaluate('(() => {const row=[...document.querySelectorAll("#article-list tr")].find(row=>row.innerText.includes("Browser article lifecycle fixture")); row.querySelector(".table-actions button").click();})()');
        await waitFor('location.hash === "#editor" && document.querySelector("#article").elements.title.value === "Browser article lifecycle fixture"', 'edit article');
        await evaluate('(() => {const form=document.querySelector("#article"); form.elements.title.value="Browser article lifecycle fixture edited"; form.elements.content.value="Updated fixture content."; document.querySelector("#article button[value=draft]").click();})()');
        await waitFor('document.querySelector("#article [role=status]").textContent.includes("Draft saved")', 'article edit save');
        await visit('/admin/news', '[...document.querySelector("#manage-article").options].some(option=>option.text==="Browser article lifecycle fixture edited")');
        await evaluate('(() => {const article=document.querySelector("#manage-article"); article.value=[...article.options].find(option=>option.text==="Browser article lifecycle fixture edited").value; article.dispatchEvent(new Event("change")); const form=document.querySelector("#publishing-form"); form.elements.status.value="scheduled"; form.elements.status.dispatchEvent(new Event("change")); form.elements.publishAt.value="2028-01-01T12:00"; form.requestSubmit();})()');
        await waitFor('document.querySelector("#news-feedback").textContent.includes("Publishing settings saved")', 'article schedule save');
        await visit('/admin#manage-news', 'document.querySelector("#article-list").innerText.includes("Browser article lifecycle fixture edited")');
        await evaluate('(() => {const filter=document.querySelector("#article-filter"); filter.value="scheduled"; filter.dispatchEvent(new Event("change"));})()');
        await waitFor('document.querySelector("#article-list").innerText.includes("Scheduled")', 'scheduled article status');
        check(await evaluate('document.querySelector("#scheduled-articles").textContent.trim() === "1"'), 'Scheduled article count is inaccurate.');
        await evaluate('document.querySelector("#article-list .table-actions button:nth-child(2)").click()');
        await waitFor('document.querySelector("#scheduled-articles").textContent.trim() === "0"', 'scheduled article published');
        await evaluate('(() => {const filter=document.querySelector("#article-filter"); filter.value="published"; filter.dispatchEvent(new Event("change"));})()');
        await waitFor('document.querySelector("#article-list").innerText.includes("Browser article lifecycle fixture edited")', 'published article listing');
        await evaluate('(() => {const row=[...document.querySelectorAll("#article-list tr")].find(row=>row.innerText.includes("Browser article lifecycle fixture edited")); row.querySelector(".table-actions button:nth-child(2)").click();})()');
        await waitFor('document.querySelector("#published-articles").textContent.trim() === "16"', 'article unpublished');
        await evaluate('(() => {const filter=document.querySelector("#article-filter"); filter.value="draft"; filter.dispatchEvent(new Event("change"));})()');
        await waitFor('document.querySelector("#article-list").innerText.includes("Browser article lifecycle fixture edited")', 'unpublished article listing');
        await evaluate('window.confirm = message => message.includes("Browser article lifecycle fixture edited")');
        await evaluate('(() => {const row=[...document.querySelectorAll("#article-list tr")].find(row=>row.innerText.includes("Browser article lifecycle fixture edited")); row.querySelector(".table-actions button:nth-child(3)").click();})()');
        await waitFor('!document.querySelector("#article-list").innerText.includes("Browser article lifecycle fixture edited")', 'confirmed article deletion');
        check(await evaluate('document.querySelector("#toast").textContent.includes("Article deleted")'), 'Article deletion did not report success.');
    });
    await flow('Page translation approval remains public after rejecting a revision', async () => {
        const path = '/admin/translations/pages?page=index&language=hi';
        await visit(path, '!!document.querySelector(".dna-page-review-list textarea")');
        const bodyField = '[...document.querySelectorAll(".dna-page-review-list label")].find(label => label.querySelector("span").textContent.includes("Premier Digital Journalism Network")).querySelector("textarea")';
        await evaluate(bodyField + '.value="ब्राउज़र से स्वीकृत पाठ"; document.querySelector("button[value=approved]").click()');
        await waitFor('document.body.innerText.includes("Status: Approved")', 'page text approved');
        await visit('/?language=hi', home);
        check(await evaluate('document.body.innerText.includes("ब्राउज़र से स्वीकृत पाठ")'), 'Approved page string did not appear');
        await visit(path);
        await evaluate(bodyField + '.value="private browser draft"; document.querySelector("button[value=pending]").click()');
        await waitFor('document.body.innerText.includes("Status: Pending")', 'page correction pending');
        await evaluate('document.querySelector("button[value=rejected]").click()');
        await waitFor('document.body.innerText.includes("Status: Rejected")', 'page correction rejected');
        await visit('/', home);
        check(await evaluate('document.body.innerText.includes("ब्राउज़र से स्वीकृत पाठ") && !document.body.innerText.includes("private browser draft")'), 'Draft rejection changed published copy');
    });
    await flow('Translation approval and rejection', async () => {
        await visit('/admin/translations');
        check(await evaluate('document.querySelector("#review-count-pending").textContent.trim() === "2" && document.querySelector("#review-count-approved").textContent.trim() === "0" && document.querySelector("#review-count-rejected").textContent.trim() === "0"'),
            'Initial translation review counts are inaccurate.');
        await visit('/admin/translations/2?language=hi');
        await evaluate('document.querySelector("button[value=approved]").click()');
        await waitFor('document.body.innerText.includes("Status Approved")', 'approved translation');
        await visit('/admin/translations');
        check(await evaluate('document.querySelector("#review-count-pending").textContent.trim() === "1" && document.querySelector("#review-count-approved").textContent.trim() === "1"'),
            'Approved translation counts did not update.');
        await visit('/news/2/community-update-2?language=hi');
        check(await evaluate('document.querySelector(".dna-news-reading h1").lang === "hi"'), 'Approved translation was not public');
        await visit('/admin/translations/3?language=ur');
        await evaluate('document.querySelector("button[value=rejected]").click()');
        await waitFor('document.body.innerText.includes("Status Rejected")', 'rejected translation');
        await visit('/admin/translations');
        check(await evaluate('document.querySelector("#review-count-pending").textContent.trim() === "0" && document.querySelector("#review-count-approved").textContent.trim() === "1" && document.querySelector("#review-count-rejected").textContent.trim() === "1"'),
            'Rejected translation counts did not update.');
        await visit('/news/3/community-update-3?language=ur');
        check(await evaluate('document.querySelector(".dna-news-reading h1").lang === "en"'), 'Rejected translation became public');
    });
    await flow('Image upload and replacement via browser multipart requests', async () => {
        await visit('/admin/news');
        const result = await evaluate('(async () => {const csrf = decodeURIComponent(document.cookie.split("; ").find(x=>x.startsWith("XSRF-TOKEN=")).slice(11)); const f = document.createElement("canvas"); f.width=30; f.height=30; const c=f.getContext("2d"); const headers={"X-XSRF-TOKEN":csrf, Accept:"application/json"}; let id; const sizes=[]; for (const color of ["red","blue"]) { c.fillStyle=color; c.fillRect(0,0,30,30); const file = await new Promise(r=>f.toBlob(r,"image/png")); const fields=new FormData(); fields.set("image",file,"browser.png"); if(id) fields.set("_method","PUT"); else { fields.set("title","Browser image fixture"); fields.set("content","Browser fixture upload"); fields.set("status","published"); } const response=await fetch(id ? "/api/news/"+id : "/api/news",{method:"POST",headers,body:fields}); if(!response.ok) return {status:response.status}; const data=await response.json(); id=data.id; const bytes=await (await fetch(data.imageUrl,{cache:"no-store"})).arrayBuffer(); sizes.push([...new Uint8Array(bytes)].join(",")); } return {changed:sizes[0]!==sizes[1]}; })()');
        check(result.changed, 'Image did not change: ' + JSON.stringify(result));
    });
    await flow('Zero articles show a first-article empty state', async () => {
        await visit('/admin');
        const fixture = await evaluate('(() => {const cookie=document.cookie.split("; ").find(value=>value.startsWith("XSRF-TOKEN=")); return {token:cookie ? decodeURIComponent(cookie.slice(11)) : "", ids:[]};})()');
        check(fixture.token, 'The isolated article fixture has no CSRF token.');
        fixture.ids = await evaluate('fetch("/api/admin/news").then(response=>response.json()).then(articles=>articles.map(article=>article.id))');
        check(fixture.ids.length >= 16, 'The isolated fixture did not contain the expected articles.');
        for (const id of fixture.ids) {
            const result = await evaluate('(async () => {const response=await fetch("/api/news/"+' + JSON.stringify(id)
                + ',{method:"DELETE",headers:{Accept:"application/json","X-XSRF-TOKEN":' + JSON.stringify(fixture.token)
                + '}}); return response.status;})()');
            check(result === 204, 'Could not clear the isolated article fixture: ' + result);
        }
        await visit('/admin?empty-fixture=1#manage-news', '!!document.querySelector("#article-empty-state") && !document.querySelector("#article-empty-state").hidden');
        check(await evaluate('document.querySelector("#article-empty-title").textContent === "No articles yet" && document.querySelector("#article-empty-message").textContent.includes("Create your first article") && document.querySelector("#article-empty-action").getAttribute("href") === "#editor"'),
            'The zero-article state did not explain how to add the first article.');
        await evaluate('document.querySelector("#article-empty-action").click()');
        await waitFor('location.hash === "#editor" && !document.querySelector("#editor").hidden', 'first article editor');
    });
    await flow('Admin logout and session protection', async () => {
        await visit('/admin', 'document.querySelector("#total-articles")?.textContent.trim() === "0"');
        await evaluate('document.querySelector("#sign-out").click()');
        await waitFor('location.pathname === "/admin/login"', 'sign-in after logout');
        check(await evaluate('fetch("/api/admin/news").then(r => r.status === 401)'), 'Admin API remained accessible after sign-out');
    });
    }
} catch (error) {
    report.issues.push({ type: 'runner', error: error.stack || error.message || String(error) });
} finally {
    socket?.close();
    listener.kill();
    browser.kill();
    report.console = [...consoleEvents.values()];
    report.resources = [...observedResources.values()];
    report.server = {
        applicationErrorLines: applicationErrors.length,
        sqlStates: [...new Set(applicationErrors.filter(Boolean))],
    };
    await writeFile(join(artifacts, 'browser-report.json'), JSON.stringify(report, null, 2));
    if (!smoke && report.issues.some(issue => issue.type === 'runner')) {
        await writeFile(join(artifacts, 'server-tail.log'), serverLog);
        await writeFile(join(artifacts, 'browser-tail.log'), browserLog);
    }
    console.log(JSON.stringify({ artifacts, browser: report.browser, pages: report.pages.length, issues: report.issues.length, flows: report.flows }, null, 2));
    if (report.issues.length || report.flows.some(item => item.result === 'fail')) process.exitCode = 1;
}
