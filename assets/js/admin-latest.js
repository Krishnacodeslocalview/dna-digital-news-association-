const date = new Intl.DateTimeFormat('en-IN', {
  day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit',
  timeZone: 'Asia/Kolkata', timeZoneName: 'short'
});

function node(tag, className, text) {
  const el = document.createElement(tag);
  el.className = className;
  if (text) el.textContent = text;
  return el;
}

function thumbnail(item) {
  const frame = node('div', 'latest-thumb');
  frame.setAttribute('aria-hidden', 'true');
  const fallback = () => frame.replaceChildren(node('i', 'fas fa-newspaper'));
  if (!item.imageUrl) fallback();
  else {
    const image = new Image();
    image.alt = '';
    image.loading = 'lazy';
    image.addEventListener('error', fallback, {once: true});
    image.src = item.imageUrl;
    frame.append(image);
  }
  return frame;
}

// Both dashboards receive the same server-scoped list, ordered by updated_at and ID.
export function renderLatestNews(items, openPrivate) {
  const list = document.getElementById('latest-news-list');
  const seen = new Set();
  list.replaceChildren();
  for (const item of items) {
    if (seen.has(item.id)) continue;
    seen.add(item.id);
    const row = node('li', 'latest-row');
    const story = node('div', 'latest-copy');
    const title = node('h3', '', item.title);
    title.dir = 'auto';
    const draft = item.status === 'draft';
    const scheduled = item.status === 'scheduled';
    const state = draft ? 'Draft' : scheduled ? 'Scheduled' : 'Published';
    const stamp = (draft ? item.updatedAt : item.publishedAt) || item.updatedAt || item.createdAt;
    const meta = node('div', 'latest-meta');
    meta.append(node('span', '', item.author || 'DNA Newsroom'));
    if (stamp) {
      const time = node('time', '', (draft ? 'Updated ' : '') + date.format(new Date(stamp)));
      time.dateTime = stamp;
      meta.append(time);
    }
    story.append(node('span', 'latest-topic', item.category || 'Uncategorized'), title, meta);
    const published = item.status === 'published' && item.url;
    const action = node(published ? 'a' : 'button', 'latest-action', 'View Article');
    action.setAttribute('aria-label', 'View Article: ' + item.title);
    if (published) action.href = item.url;
    else {
      action.type = 'button';
      action.onclick = () => openPrivate(item);
    }
    row.append(thumbnail(item), story, node('span', 'latest-badge state-' + state, state), action);
    list.append(row);
    if (seen.size === 5) break;
  }
  if (!seen.size) list.append(node('li', 'muted', 'No articles available yet.'));
}
