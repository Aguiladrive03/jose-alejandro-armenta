import fs from 'node:fs';
import path from 'node:path';

const dir = 'src/content/blog';
const files = fs.readdirSync(dir).filter(f => f.endsWith('.md'));
const posts = [];
for (const file of files) {
  const raw = fs.readFileSync(path.join(dir, file), 'utf8').replace(/^\uFEFF/, '');
  const m = raw.match(/^---\r?\n([\s\S]*?)\r?\n---\r?\n?([\s\S]*)$/);
  if (!m) { console.error('NO FM', file); continue; }
  const fm = m[1];
  const body = m[2].trim();
  const get = (k) => {
    const r = fm.match(new RegExp('^' + k + ':\\s*(.+)$', 'm'));
    if (!r) return '';
    return r[1].trim().replace(/^["']|["']$/g, '');
  };
  const tagsMatch = fm.match(/^tags:\s*\[(.*?)\]/m);
  const tags = tagsMatch ? tagsMatch[1].split(',').map(s=>s.trim().replace(/^["']|["']$/g,'')).filter(Boolean) : [];
  posts.push({
    slug: file.replace(/\.md$/, ''),
    title: get('title'),
    date: get('date'),
    description: get('description'),
    image: get('image'),
    series: get('series'),
    tags,
    body,
    source: 'markdown'
  });
}
posts.sort((a,b)=> (a.date < b.date ? 1 : a.date > b.date ? -1 : 0));
fs.mkdirSync('public/data', {recursive:true});
fs.writeFileSync('public/data/bitacora.json', JSON.stringify(posts, null, 2), 'utf8');
console.log('posts', posts.length);
console.log(posts[0].slug, posts[0].date);
