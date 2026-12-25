import { readdir, stat } from 'node:fs/promises';
import path from 'node:path';
import sharp from 'sharp';

const root = 'D:/Alejandro/astro/public/img';
const files = [];
async function walk(dir) {
  for (const e of await readdir(dir, { withFileTypes: true })) {
    const p = path.join(dir, e.name);
    if (e.isDirectory()) {
      if (e.name === 'ligeras') continue;
      await walk(p);
    } else if (/\.(webp|jpe?g|png)$/i.test(e.name)) files.push(p);
  }
}
await walk(root);

const rows = [];
for (const f of files) {
  const [m, st] = await Promise.all([sharp(f).metadata(), stat(f)]);
  const light = path.join(path.dirname(f), '..', 'ligeras', path.relative(root, f));
  let lw = null;
  try { lw = (await sharp(light).metadata()).width; } catch {}
  rows.push({ f, w: m.width, h: m.height, kb: st.size / 1024, light: light.replace(/\\/g, '/'), lw });
}

const sum = (a) => a.reduce((x, y) => x + y, 0);
console.log('count', rows.length);
console.log('total MB', (sum(rows.map(r => r.kb)) / 1024).toFixed(1));
console.log('no light', rows.filter(r => r.lw == null).length);
console.log('light widths', JSON.stringify(rows.reduce((a, r) => { if (r.lw) a[r.lw] = (a[r.lw] || 0) + 1; return a; }, {})));
console.log('masters >1MB', rows.filter(r => r.kb > 1024).length, 'max', Math.max(...rows.map(r => r.kb)).toFixed(0), 'KB');
console.log('widths', JSON.stringify(rows.reduce((a, r) => { const k = r.w >= 1600 ? '>=1600' : r.w >= 1200 ? '1200-1599' : r.w >= 800 ? '800-1199' : '<800'; a[k] = (a[k] || 0) + 1; return a; }, {})));
console.log('oversize px (>1600)', rows.filter(r => Math.max(r.w, r.h) > 1600).length);
console.log('largest:');
rows.sort((a, b) => b.kb - a.kb).slice(0, 15).forEach(r => console.log(r.kb.toFixed(0).padStart(5), `${r.w}x${r.h}`.padEnd(11), r.f.replace('D:/Alejandro/astro/public', '')));
