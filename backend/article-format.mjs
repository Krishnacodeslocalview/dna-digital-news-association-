const marker = '\u001eDNA-MARKDOWN\n';
const plainMarker = '\u001eDNA-TEXT\n';

export function unpackContent(stored) {
  return stored.startsWith(marker)
    ? { content: stored.slice(marker.length), contentFormat: 'markdown' }
    : { content: stored.startsWith(plainMarker) ? stored.slice(plainMarker.length) : stored, contentFormat: 'text' };
}

export function packContent(content, format) {
  if (format === 'markdown') return marker + content;
  return content.startsWith(marker) || content.startsWith(plainMarker) ? plainMarker + content : content;
}

const inlinePattern = /(\*\*([^*\n]+)\*\*|\*([^*\n]+)\*)/g;

export function plainArticleText(stored) {
  const { content, contentFormat } = unpackContent(stored);
  return contentFormat === 'text' ? content : content
    .replace(/^#{1,3} /gm, '').replace(inlinePattern, (_, match, bold, italic) => bold || italic);
}

export function renderArticleBody(target, content, format) {
  target.replaceChildren();
  if (format !== 'markdown') {
    target.textContent = content;
    return;
  }
  let list;
  for (const line of content.split('\n')) {
    if (!line.trim()) { list = null; continue; }
    const heading = /^(#{1,3}) (.+)$/.exec(line);
    const bullet = /^[-*] (.+)$/.exec(line);
    let node;
    if (bullet) {
      if (!list) {
        list = document.createElement('ul');
        target.append(list);
      }
      node = document.createElement('li');
      list.append(node);
    } else {
      list = null;
      node = document.createElement(heading ? 'h' + (heading[1].length + 2) : 'p');
      target.append(node);
    }
    const source = heading?.[2] || bullet?.[1] || line;
    let offset = 0;
    for (const match of source.matchAll(inlinePattern)) {
      node.append(source.slice(offset, match.index));
      const emphasis = document.createElement(match[2] ? 'strong' : 'em');
      emphasis.textContent = match[2] || match[3];
      node.append(emphasis);
      offset = match.index + match[0].length;
    }
    node.append(source.slice(offset));
  }
}

