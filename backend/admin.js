import { renderArticleBody } from '/article-format.mjs';
import { languageNames, populateLanguages } from '/languages.mjs';

async function api(url, { method = 'GET', data } = {}) {
  const options = { method, headers: { Accept: 'application/json' } };
  const laravel = Boolean(document.querySelector('meta[name="dna-backend"][content="laravel"]'));
  const token = laravel && document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='));
  if (token && method !== 'GET') options.headers['X-XSRF-TOKEN'] = decodeURIComponent(token.slice(11));
  if (data instanceof FormData) {
    if (method === 'PUT' && laravel) {
      options.method = 'POST';
      data.set('_method', 'PUT');
    }
    options.body = data;
  } else if (data !== undefined) {
    options.headers['Content-Type'] = 'application/json';
    options.body = JSON.stringify(data);
  }
  const response = await fetch(url, options);
  if (response.status === 204) return null;
  const result = await response.json();
  if (!response.ok) {
    if (response.status === 401 && document.getElementById('dashboard')) location.assign('/admin/login');
    throw new Error(result.error || result.message || 'This request could not be completed.');
  }
  return result;
}

function submitForm(form, handler) {
  const button = form.querySelector('button[type="submit"], button:not([type])');
  const status = form.querySelector('[role="status"]');
  form.addEventListener('submit', async event => {
    event.preventDefault();
    button.disabled = true;
    status.textContent = 'Working...';
    try {
      status.textContent = await handler(new FormData(form));
    } catch (error) {
      status.textContent = error.message;
    } finally {
      button.disabled = false;
    }
  });
}

function accountPage() {
  const signIn = document.getElementById('sign-in');
  const register = document.getElementById('register');
  const addition = signIn.querySelector('[data-login-addition]');
  const refreshAdditionButton = signIn.querySelector('[data-refresh-addition]');
  const captcha = signIn.querySelector('[data-admin-recaptcha]');
  const status = signIn.querySelector('[role="status"]');
  const button = signIn.querySelector('button[type="submit"], button:not([type])');
  const laravel = document.querySelector('meta[name="dna-backend"][content="laravel"]');
  const passwordChanged = new URLSearchParams(location.search).get('passwordChanged') === '1';
  const readyMessage = passwordChanged ? 'Password changed. Sign in with your new password.' : '';
  let widgetId;

  if (laravel && !captcha && !addition) return;

  async function refreshAddition() {
    const { question } = await api('/admin/login/challenge');
    addition.textContent = question;
    signIn.elements.addition_answer.value = '';
  }

  refreshAdditionButton?.addEventListener('click', async () => {
    if (button.disabled) return;
    button.disabled = true;
    refreshAdditionButton.disabled = true;
    try {
      await refreshAddition();
      status.textContent = '';
      signIn.elements.addition_answer.focus();
    } catch {
      status.textContent = 'Could not refresh the question. Try again.';
    } finally {
      button.disabled = false;
      refreshAdditionButton.disabled = false;
    }
  });

  if (captcha) {
    const loadError = 'reCAPTCHA could not load. Reload the page and try again.';
    const showLoadError = () => {
      window.clearTimeout(loadTimer);
      if (widgetId === undefined) status.textContent = loadError;
    };
    const loadTimer = window.setTimeout(showLoadError, 12000);

    window.dnaRenderRecaptcha = () => {
      if (widgetId !== undefined) return;
      window.clearTimeout(loadTimer);
      try {
        widgetId = window.grecaptcha.render(captcha, {
          sitekey: captcha.dataset.sitekey,
          size: captcha.clientWidth < 304 ? 'compact' : 'normal',
          callback: () => { status.textContent = ''; },
          'expired-callback': () => {
            status.textContent = 'The reCAPTCHA expired. Complete it again.';
          },
          'error-callback': () => {
            status.textContent = 'reCAPTCHA could not connect. Reload the page and try again.';
          },
        });
        button.disabled = false;
        status.textContent = readyMessage;
      } catch {
        showLoadError();
      }
    };

    const script = document.createElement('script');
    script.src = 'https://www.google.com/recaptcha/api.js?onload=dnaRenderRecaptcha&render=explicit';
    script.async = true;
    script.addEventListener('error', showLoadError, { once: true });
    document.head.append(script);
  } else {
    status.textContent = readyMessage;
  }
  submitForm(signIn, async data => {
    if (captcha && !data.get('g-recaptcha-response')) {
      throw new Error('Complete the reCAPTCHA checkbox before signing in.');
    }

    let user;
    try {
      ({ user } = await api('/api/auth/login', { method: 'POST', data: Object.fromEntries(data) }));
    } catch (error) {
      if (widgetId !== undefined) window.grecaptcha.reset(widgetId);
      if (addition) {
        signIn.elements.addition_answer.value = '';
        try {
          await refreshAddition();
        } catch {
          throw new Error(error.message + ' Reload the page for a new addition question.');
        }
      }
      throw error;
    }
    signIn.reset();
    if (user.role === 'admin') {
      location.assign('/admin');
      return 'Opening the admin dashboard...';
    }
    return 'Signed in. An administrator must grant your account dashboard access.';
  });
  if (register) submitForm(register, async data => {
    await api('/api/auth/register', { method: 'POST', data: Object.fromEntries(data) });
    register.reset();
    signIn.elements.email.value = data.get('email');
    return 'Account created. An administrator can now grant you access.';
  });
}

function dashboardPage() {
  const byId = id => document.getElementById(id);
  const shell = byId('dashboard');
  const sidebar = byId('admin-sidebar');
  const toggle = byId('sidebar-toggle');
  const scrim = byId('sidebar-scrim');
  const mobile = matchMedia('(max-width: 760px)');
  const compact = matchMedia('(max-width: 1050px)');
  let collapsed = compact.matches;
  let drawerOpen = false;
  let editing = null;
  let format = 'markdown';
  let rows = [];
  let adminName = '';
  let page = 1;
  let loaded = false;
  let loadError = '';
  let toastTimer;
  let previewUrl;
  const perPage = 8;
  const date = new Intl.DateTimeFormat('en-IN', { dateStyle: 'medium', timeZone: 'Asia/Kolkata' });
  const article = byId('article');
  const profile = byId('profile');
  const search = byId('article-search');
  const filter = byId('article-filter');
  const categoryFilter = byId('article-category-filter');
  const sort = byId('article-sort');
  const toast = byId('toast');
  const editorLanguage = byId('editor-language');
  const review = byId('translation-review');
  const reviewTitle = byId('review-title');
  const reviewContent = byId('review-content');
  const feedback = byId('translation-feedback');
  const saveTranslation = byId('save-translation');
  let translationSnapshot = '';
  const previewTranslations = new Map();
  let cachedLanguages;
  let reviewVersion = 0;
  let reviewContext;
  populateLanguages(editorLanguage, 'Choose a language');

  function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text !== undefined) node.textContent = text;
    if (className) node.className = className;
    return node;
  }

  function notify(message, error = false) {
    toast.textContent = message;
    toast.classList.toggle('toast-error', error);
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => { toast.textContent = ''; }, error ? 8500 : 4800);
  }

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
  compact.addEventListener('change', event => { collapsed = event.matches; syncSidebar(); });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && drawerOpen) closeSidebar(true);
  });
  syncSidebar();

  function navigate() {
    const requested = location.hash.slice(1);
    const views = document.querySelectorAll('.dashboard-view');
    const name = [...views].some(view => view.id === requested) || ['published', 'drafts'].includes(requested)
      ? requested : 'dashboard-home';
    const target = ['published', 'drafts'].includes(name) ? 'manage-news' : name;
    for (const view of views) view.hidden = view.id !== target;
    for (const link of sidebar.querySelectorAll('.sidebar-nav a')) {
      if (link.hash === '#' + name) link.setAttribute('aria-current', 'page');
      else link.removeAttribute('aria-current');
    }
    if (target === 'manage-news') {
      filter.value = name === 'published' ? 'published' : name === 'drafts' ? 'draft' : '';
      byId('news-heading').textContent = name === 'published' ? 'Published Articles' : name === 'drafts' ? 'Draft Articles' : 'Manage News';
      page = 1;
      renderTable();
    }
    const wasOpen = drawerOpen;
    closeSidebar();
    if (wasOpen) {
      const heading = byId(target).querySelector('h1');
      heading.tabIndex = -1;
      heading.focus();
    }
  }
  window.addEventListener('hashchange', navigate);
  sidebar.querySelectorAll('.sidebar-nav a').forEach(link => link.addEventListener('click', () => {
    if (location.hash === link.hash) navigate();
  }));
  document.querySelectorAll('a[href="#editor"]').forEach(link => link.addEventListener('click', () => {
    if (!editing && !article.elements.title.value && !article.elements.content.value) return;
    if (window.confirm('Start a new article and clear the current editor?')) openEditor(null);
  }));

  function setImage(node, url) {
    node.hidden = !url;
    if (url) node.src = url;
    else node.removeAttribute('src');
  }

  function updateImage() {
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    const file = article.elements.image.files[0];
    previewUrl = file ? URL.createObjectURL(file) : '';
    const url = previewUrl || (!article.elements.removeImage.checked ? editing?.imageUrl : '');
    setImage(byId('article-image'), url);
  }

  function openEditor(row) {
    editing = row;
    format = row?.contentFormat || (row ? 'text' : 'markdown');
    article.reset();
    article.elements.title.value = row?.title ?? '';
    article.elements.content.value = row?.content ?? '';
    byId('editor-heading').textContent = row ? 'Edit Article' : 'Add New Article';
    byId('article-author').textContent = row?.author || adminName || 'Current administrator';
    byId('article-state').textContent = row?.status === 'published' ? 'Currently published'
      : row?.status === 'scheduled' ? 'Scheduled for publication' : 'Draft';
    article.querySelector('[role="status"]').textContent = '';
    updateImage();
    updateCachedLanguages();
  }

  async function updateCachedLanguages() {
    const row = editing;
    const status = byId('saved-translations');
    cachedLanguages = undefined;
    status.textContent = row ? 'Loading saved translations…' : 'Save a draft to keep reviewed translations.';
    if (!row) return;
    try {
      const languages = await api('/api/admin/news/' + row.id + '/translations');
      if (editing !== row) return;
      cachedLanguages = new Set(languages);
      status.textContent = languages.length ? 'Saved translations: ' + languages.map(code => languageNames[code] || code).join(', ')
        : 'No saved translations yet.';
    } catch (error) {
      if (editing === row) status.textContent = error.message;
    }
  }

  byId('review-translation').addEventListener('click', () => {
    const language = editorLanguage.value;
    if (!article.reportValidity()) return;
    if (!language) {
      editorLanguage.focus();
      notify('Choose a translation language.', true);
      return;
    }
    const title = article.elements.title.value.trim();
    const content = article.elements.content.value.trim();
    const snapshot = JSON.stringify([title, content, format]);
    if (snapshot !== translationSnapshot) {
      translationSnapshot = snapshot;
      previewTranslations.clear();
    }
    const saved = editing && editing.title === title && editing.content === content && editing.contentFormat === format;
    const articleId = saved ? editing.id : null;
    const revision = saved ? editing.revision : undefined;
    const version = ++reviewVersion;
    reviewContext = { language, articleId, revision };
    byId('review-original-title').textContent = title;
    renderArticleBody(byId('review-original-content'), content, format);
    byId('review-target-heading').textContent = languageNames[language] + ' translation';
    reviewTitle.value = '';
    reviewContent.value = '';
    reviewTitle.lang = reviewContent.lang = language;
    reviewTitle.dir = reviewContent.dir = language === 'ur' ? 'rtl' : 'auto';
    reviewTitle.readOnly = reviewContent.readOnly = true;
    saveTranslation.disabled = true;
    feedback.textContent = 'Preparing translation…';
    review.showModal();

    // Saved reviews take precedence over a transient editor preview of the same text.
    const cacheKey = saved ? [articleId, revision, language].join(':') : language;
    if (!previewTranslations.has(cacheKey)) {
      const url = saved ? '/api/admin/news/' + articleId + '/translate' : '/api/admin/translation-preview';
      const data = saved ? { language, revision } : { language, title, content, contentFormat: format };
      const transient = saved && cachedLanguages && !cachedLanguages.has(language) ? previewTranslations.get(language) : undefined;
      const pending = transient || api(url, { method: 'POST', data });
      previewTranslations.set(cacheKey, pending);
      pending.catch(() => {
        if (previewTranslations.get(cacheKey) === pending) previewTranslations.delete(cacheKey);
      });
    }
    previewTranslations.get(cacheKey).then(result => {
      if (version !== reviewVersion || !review.open) return;
      reviewTitle.value = result.title;
      reviewContent.value = result.content;
      reviewTitle.readOnly = reviewContent.readOnly = !saved;
      saveTranslation.disabled = !saved;
      feedback.textContent = saved ? 'Review the translation and save any corrections.'
        : 'Preview only. Save the original as a draft before saving a translation.';
      if (saved) updateCachedLanguages();
    }).catch(error => {
      if (version === reviewVersion && review.open) {
        reviewTitle.readOnly = reviewContent.readOnly = !saved;
        saveTranslation.disabled = !saved;
        feedback.textContent = error.message + (saved ? ' You can enter and save a translation manually.' : '');
      }
    });
  });

  saveTranslation.addEventListener('click', () => runAction(saveTranslation, async () => {
    const { articleId, language, revision } = reviewContext;
    try {
      const result = await api('/api/admin/news/' + articleId + '/translations/' + language, {
        method: 'PUT', data: { revision, title: reviewTitle.value, content: reviewContent.value }
      });
      if (reviewContext.articleId === articleId && reviewContext.language === language) {
        previewTranslations.set([articleId, revision, language].join(':'), Promise.resolve(result));
        feedback.textContent = 'Translation saved. The original article is unchanged.';
      }
      await updateCachedLanguages();
      return 'Translation saved.';
    } catch (error) {
      if (reviewContext.articleId === articleId && reviewContext.language === language) feedback.textContent = error.message;
      throw error;
    }
  }));

  function dateLabel(value) {
    return value ? date.format(new Date(value)) : '—';
  }

  async function runAction(button, action) {
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
      const message = await action();
      if (message) notify(message);
    } catch (error) {
      notify(error.message, true);
    } finally {
      button.disabled = false;
      button.removeAttribute('aria-busy');
    }
  }

  function actionButton(label, action, className = '') {
    const button = element('button', label, 'table-action ' + className);
    button.type = 'button';
    button.addEventListener('click', () => runAction(button, action));
    return button;
  }

  function editArticle(item) {
    openEditor(item);
    history.pushState(null, '', '#editor');
    navigate();
    article.elements.title.focus();
  }

  function renderSummary(list, items, dateField, empty) {
    list.replaceChildren();
    if (!items.length) list.append(element('li', empty, 'muted'));
    for (const item of items.slice(0, 5)) {
      const row = element('li');
      const link = element('a', item.title);
      link.href = '#editor';
      link.addEventListener('click', event => { event.preventDefault(); editArticle(item); });
      row.append(link, element('span', dateLabel(item[dateField]), 'muted'));
      list.append(row);
    }
  }

  function renderDashboard() {
    byId('article-metrics').setAttribute('aria-busy', String(!loaded && !loadError));
    if (!loaded) {
      if (loadError) for (const id of ['recent-activity', 'recent-published']) {
        byId(id).replaceChildren(element('li', 'Could not load articles.', 'muted'));
      }
      return;
    }
    const published = rows.filter(item => item.status === 'published');
    const drafts = rows.filter(item => item.status === 'draft');
    const scheduled = rows.filter(item => item.status === 'scheduled');
    byId('total-articles').textContent = rows.length;
    byId('published-articles').textContent = published.length;
    byId('draft-articles').textContent = drafts.length;
    byId('scheduled-articles').textContent = scheduled.length;
    const weekAgo = Date.now() - 7 * 86400000;
    byId('updated-articles').textContent = rows.filter(item => Date.parse(item.updatedAt) >= weekAgo).length;
    renderSummary(byId('recent-activity'), rows, 'updatedAt', 'No article activity yet.');
    renderSummary(byId('recent-published'), published.toSorted((a, b) => Date.parse(b.publishedAt) - Date.parse(a.publishedAt)),
      'publishedAt', 'No published articles yet.');
  }

  function renderTable() {
    const status = byId('table-status');
    const body = byId('article-list');
    body.replaceChildren();
    const query = search.value.trim().toLowerCase();
    const filtered = rows.filter(item => (!filter.value || item.status === filter.value)
      && (!categoryFilter.value || String(item.categoryId ?? '') === categoryFilter.value)
      && (item.title.toLowerCase().includes(query) || item.author.toLowerCase().includes(query)))
      .sort((a, b) => (sort.value === 'oldest' ? 1 : -1)
        * (Date.parse(a.publishedAt || a.createdAt) - Date.parse(b.publishedAt || b.createdAt) || a.id - b.id));
    const pages = Math.max(1, Math.ceil(filtered.length / perPage));
    page = Math.max(1, Math.min(page, pages));
    const first = (page - 1) * perPage;
    for (const item of filtered.slice(first, first + perPage)) {
      const row = element('tr');
      const identity = element('th');
      identity.scope = 'row';
      const headline = element('div', undefined, 'table-headline');
      const thumbnail = element('span', undefined, 'table-thumbnail');
      if (item.imageUrl) {
        const photo = element('img');
        photo.src = item.imageUrl;
        photo.alt = '';
        photo.loading = 'lazy';
        thumbnail.append(photo);
      } else {
        const icon = element('i', undefined, 'fas fa-image');
        icon.setAttribute('aria-hidden', 'true');
        thumbnail.append(icon);
      }
      headline.append(thumbnail, element('span', item.title));
      identity.append(headline);
      const author = element('td', item.author);
      author.dataset.label = 'Author';
      const published = element('td', dateLabel(item.publishedAt));
      published.dataset.label = 'Published';
      const badge = element('td');
      badge.append(element('span', item.status[0].toUpperCase() + item.status.slice(1), 'article-badge ' + item.status));
      const actions = element('td');
      const buttons = element('div', undefined, 'table-actions');
      const edit = actionButton('Edit', () => editArticle(item));
      const publish = actionButton(item.status === 'published' ? 'Unpublish' : item.status === 'scheduled' ? 'Publish now' : 'Publish', async () => {
        const status = item.status === 'published' ? 'draft' : 'published';
        const result = await api('/api/news/' + item.id, { method: 'PUT', data: { status } });
        if (editing?.id === item.id) {
          editing = result;
          byId('article-state').textContent = status === 'published' ? 'Currently published'
            : result.status === 'scheduled' ? 'Scheduled for publication' : 'Draft';
        }
        await loadArticles();
        return status === 'published' ? 'Article published.' : 'Article unpublished.';
      });
      const remove = actionButton('Delete', async () => {
        if (!window.confirm('Delete “' + item.title + '”? This action cannot be undone.')) return;
        await api('/api/news/' + item.id, { method: 'DELETE' });
        if (editing?.id === item.id) openEditor(null);
        await loadArticles();
        return 'Article deleted.';
      }, 'danger-action');
      buttons.append(edit, publish, remove);
      actions.append(buttons);
      row.append(identity, author, published, badge, actions);
      body.append(row);
    }
    status.classList.toggle('skeleton', !loaded && !loadError);
    status.textContent = loadError || (!loaded ? 'Loading articles…' : '');
    const emptyState = byId('article-empty-state');
    const emptyTitle = byId('article-empty-title');
    const emptyMessage = byId('article-empty-message');
    const emptyIcon = byId('article-empty-icon');
    const emptyAction = byId('article-empty-action');
    const noResults = loaded && !loadError && filtered.length === 0;
    emptyState.hidden = !noResults;
    if (noResults && rows.length) {
      emptyIcon.className = 'fas fa-search';
      emptyTitle.textContent = 'No articles match your search and filters';
      emptyMessage.textContent = 'Try a different search or filter, or clear the current filters.';
      emptyAction.href = '#manage-news';
      emptyAction.textContent = 'Clear filters';
    } else if (noResults) {
      emptyIcon.className = 'fas fa-newspaper';
      emptyTitle.textContent = 'No articles yet';
      emptyMessage.textContent = 'Create your first article to get started.';
      emptyAction.href = '#editor';
      emptyAction.textContent = 'Create first article';
    }
    byId('news-table-wrap').hidden = !filtered.length;
    byId('pagination').hidden = !filtered.length;
    byId('page-status').textContent = filtered.length ? (first + 1) + '–' + Math.min(first + perPage, filtered.length) + ' of ' + filtered.length + ' articles' : '';
    byId('previous-page').disabled = page === 1;
    byId('next-page').disabled = page === pages;
  }

  async function loadArticles() {
    try {
      rows = await api('/api/admin/news');
      loaded = true;
      loadError = '';
    } catch (error) {
      loadError = error.message;
      notify(loadError, true);
    }
    renderDashboard();
    renderTable();
  }

  async function loadCategories() {
    try {
      const categories = await api('/api/news-categories');
      categoryFilter.replaceChildren(new Option('All categories', ''), ...categories.map(category => new Option(category.name, category.id)));
    } catch (error) {
      notify('Categories could not be loaded: ' + error.message, true);
    }
  }

  search.addEventListener('input', () => { page = 1; renderTable(); });
  sort.addEventListener('change', () => { page = 1; renderTable(); });
  categoryFilter.addEventListener('change', () => { page = 1; renderTable(); });
  byId('article-empty-action').addEventListener('click', event => {
    if (!rows.length) return;
    event.preventDefault();
    search.value = '';
    filter.value = '';
    categoryFilter.value = '';
    sort.value = 'newest';
    page = 1;
    history.replaceState(null, '', '#manage-news');
    navigate();
    renderTable();
  });
  filter.addEventListener('change', () => {
    const view = { published: 'published', draft: 'drafts' }[filter.value] || 'manage-news';
    history.replaceState(null, '', '#' + view);
    navigate();
  });
  byId('previous-page').addEventListener('click', () => { page--; renderTable(); });
  byId('next-page').addEventListener('click', () => { page++; renderTable(); });

  async function loadUsers() {
    const list = byId('user-list');
    try {
      const { users, currentUserId } = await api('/api/admin/users');
      list.replaceChildren();
      for (const user of users) {
        const row = element('article', undefined, 'admin-record');
        const info = element('div');
        info.append(element('h3', user.name), element('span', user.email + ' · ' + (user.role === 'admin' ? 'Administrator' : 'User')));
        row.append(info);
        if (user.id !== currentUserId) {
          row.append(actionButton(user.role === 'admin' ? 'Revoke access' : 'Grant access', async () => {
            const role = user.role === 'admin' ? 'user' : 'admin';
            if (role === 'user' && !window.confirm('Revoke administrator access for ' + user.name + '?')) return;
            await api('/api/admin/users/' + user.id + '/role', { method: 'PUT', data: { role } });
            await loadUsers();
            return role === 'admin' ? 'Administrator access granted.' : 'Administrator access revoked.';
          }));
        }
        list.append(row);
      }
    } catch (error) {
      list.replaceChildren(element('p', error.message, 'admin-status'));
    }
  }

  function showProfile(result) {
    adminName = result.name;
    profile.elements.name.value = result.name;
    if (result.email) profile.elements.email.value = result.email;
    profile.elements.description.value = result.description;
    setImage(byId('profile-photo'), result.photoUrl);
    if (!editing) byId('article-author').textContent = adminName;
  }

  function handleForm(form, handler) {
    form.addEventListener('submit', async event => {
      event.preventDefault();
      if (form.getAttribute('aria-busy') === 'true') return;
      const status = form.querySelector('[role="status"]');
      const button = event.submitter || form.querySelector('button[type="submit"], button:not([type])');
      form.setAttribute('aria-busy', 'true');
      status.textContent = 'Saving…';
      await runAction(button, async () => {
        try {
          const message = await handler(new FormData(form), button);
          status.textContent = message;
          return message;
        } catch (error) {
          status.textContent = error.message;
          throw error;
        }
      });
      form.removeAttribute('aria-busy');
    });
  }

  handleForm(profile, async data => {
    if (!data.get('image')?.size) data.delete('image');
    data.delete('email');
    const result = await api('/api/admin/profile', { method: 'PUT', data });
    const email = profile.elements.email.value;
    profile.reset();
    showProfile({ ...result, email });
    return 'Profile saved.';
  });

  handleForm(article, async (data, button) => {
    if (!data.get('image')?.size) data.delete('image');
    data.set('status', button.value);
    data.set('contentFormat', format);
    const id = editing?.id;
    const result = await api(id ? '/api/news/' + id : '/api/news', { method: id ? 'PUT' : 'POST', data });
    if (editing?.id === id) openEditor(result);
    await loadArticles();
    return result.status === 'published' ? 'Article published.' : 'Draft saved.';
  });

  handleForm(byId('password'), async data => {
    if (data.get('newPassword') !== data.get('confirmation')) throw new Error('The new passwords do not match.');
    data.delete('confirmation');
    await api('/api/admin/password', { method: 'PUT', data: Object.fromEntries(data) });
    location.assign('/admin/login?passwordChanged=1');
    return 'Password changed.';
  });

  for (const name of ['image', 'removeImage']) {
    article.elements[name].addEventListener('change', () => {
      if (name === 'image' && article.elements.image.files.length) article.elements.removeImage.checked = false;
      if (name === 'removeImage' && article.elements.removeImage.checked) article.elements.image.value = '';
      updateImage();
    });
  }
  document.querySelector('.format-toolbar').addEventListener('click', event => {
    const button = event.target.closest('[data-format]');
    if (!button) return;
    const field = article.elements.content;
    const { selectionStart: start, selectionEnd: end } = field;
    const type = button.dataset.format;
    const block = ['heading', 'list'].includes(type);
    const from = block && start ? field.value.lastIndexOf('\n', start - 1) + 1 : start;
    const toLine = field.value.indexOf('\n', end);
    const to = block ? (toLine < 0 ? field.value.length : toLine) : end;
    const value = field.value.slice(from, to);
    const wrapping = type === 'bold' ? '**' : '*';
    const result = block ? value.split('\n').map(line => (type === 'heading' ? '## ' : '- ') + line).join('\n')
      : wrapping + (value || 'text') + wrapping;
    field.setRangeText(result, from, to, 'select');
    format = 'markdown';
    field.focus();
    if (!block && !value) field.setSelectionRange(from + wrapping.length, from + wrapping.length + 4);
  });

  byId('preview-article').addEventListener('click', () => {
    if (!article.reportValidity()) return;
    byId('preview-title').textContent = article.elements.title.value;
    byId('preview-author').textContent = byId('article-author').textContent;
    setImage(byId('preview-image'), byId('article-image').hidden ? '' : byId('article-image').src);
    renderArticleBody(byId('preview-content'), article.elements.content.value, format);
    byId('article-preview').showModal();
  });

  const signOut = byId('sign-out');
  signOut.addEventListener('click', () => runAction(signOut, async () => {
    await api('/api/auth/logout', { method: 'POST' });
    location.assign('/admin/login');
  }));

  openEditor(null);
  navigate();
  loadArticles();
  loadCategories();
  loadUsers();
  api('/api/admin/profile').then(showProfile).catch(error => notify(error.message, true));
}

if (document.getElementById('account')) accountPage();
if (document.getElementById('dashboard')) dashboardPage();
