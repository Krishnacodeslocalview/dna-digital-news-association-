const feedback = document.querySelector('#news-feedback');
const categoryForm = document.querySelector('#category-form');
const articleForm = document.querySelector('#publishing-form');
const categorySelect = document.querySelector('#manage-category');
const articleSelect = document.querySelector('#manage-article');
const articleFields = document.querySelector('#publishing-fields');
const remove = document.querySelector('#delete-category');
const csrf = document.querySelector('meta[name="csrf-token"]').content;
let categories = [];
let articles = [];

async function api(path, method = 'GET', data) {
    const response = await fetch(path, {
        method,
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: data === undefined ? undefined : JSON.stringify(data),
    });
    if (response.status === 204) return;
    const result = await response.json();
    if (!response.ok) throw new Error(Object.values(result.errors || {}).flat()[0] || result.message || 'The request failed.');
    return result;
}

function populate(select, entries, placeholder, label) {
    const selected = select.value;
    select.replaceChildren(new Option(placeholder, ''), ...entries.map(entry => new Option(entry[label], entry.id)));
    if (entries.some(entry => String(entry.id) === selected)) select.value = selected;
}

function editCategory() {
    const entry = categories.find(item => String(item.id) === categorySelect.value);
    categoryForm.elements.name.value = entry?.name ?? '';
    remove.disabled = !entry;
}

function showSchedule() {
    const scheduled = articleForm.elements.status.value === 'scheduled';
    document.querySelector('#publish-time').hidden = !scheduled;
    articleForm.elements.publishAt.required = scheduled && !articleFields.disabled;
}

function editArticle() {
    const item = articles.find(entry => String(entry.id) === articleSelect.value);
    articleFields.disabled = !item;
    articleForm.elements.categoryId.value = item?.categoryId ?? '';
    articleForm.elements.featured.checked = Boolean(item?.featured);
    articleForm.elements.status.value = item?.status ?? 'draft';
    articleForm.elements.publishAt.value = item?.status === 'scheduled'
        ? new Date(Date.parse(item.publishedAt) + 330 * 60_000).toISOString().slice(0, 16) : '';
    showSchedule();
}

async function refresh() {
    [categories, articles] = await Promise.all([api('/api/news-categories'), api('/api/admin/news')]);
    populate(categorySelect, categories, 'New category', 'name');
    populate(articleSelect, articles, 'Choose an article', 'title');
    articleSelect.disabled = articles.length === 0;
    document.querySelector('#publishing-empty').hidden = articles.length !== 0;
    populate(articleForm.elements.categoryId, categories, 'No category', 'name');
    editCategory();
    editArticle();
}

let busy = false;
async function run(work, message) {
    if (busy) return;
    busy = true;
    feedback.textContent = 'Working…';
    try {
        await work();
        feedback.textContent = message;
    } catch (error) {
        feedback.textContent = error.message;
    } finally {
        busy = false;
    }
}

categorySelect.addEventListener('change', editCategory);
articleSelect.addEventListener('change', editArticle);
articleForm.elements.status.addEventListener('change', showSchedule);

categoryForm.addEventListener('submit', event => {
    event.preventDefault();
    const id = categorySelect.value;
    run(async () => {
        await api('/api/admin/news-categories' + (id ? '/' + id : ''), id ? 'PUT' : 'POST', {
            name: categoryForm.elements.name.value,
        });
        await refresh();
    }, 'Category saved.');
});

remove.addEventListener('click', () => {
    const id = categorySelect.value;
    if (!id || !confirm('Delete this category? Its articles will become uncategorized.')) return;
    run(async () => {
        await api('/api/admin/news-categories/' + id, 'DELETE');
        await refresh();
    }, 'Category deleted.');
});

articleForm.addEventListener('submit', event => {
    event.preventDefault();
    const id = articleSelect.value;
    if (!id) return;
    const fields = articleForm.elements;
    const data = { categoryId: fields.categoryId.value || null, featured: fields.featured.checked, status: fields.status.value };
    if (data.status === 'scheduled') data.publishAt = fields.publishAt.value + ':00+05:30';
    run(async () => {
        await api('/api/news/' + id, 'PUT', data);
        await refresh();
    }, 'Publishing settings saved.');
});

run(refresh, '');
