import fs from 'node:fs';
import path from 'node:path';

function imagesIn(rel, keep = /\.(webp|jpe?g|png)$/i) {
  try {
    const files = fs.readdirSync(path.join(process.cwd(), 'public', rel)).filter((f) => keep.test(f));
    const byBase = new Map();
    for (const f of files) {
      const base = f.replace(/\.(webp|jpe?g|png)$/i, '');
      const prev = byBase.get(base);
      if (!prev || /\.webp$/i.test(f)) byBase.set(base, f);
    }
    return [...byBase.values()]
      .map((f) => `/${rel}/${f}`.replace(/\.JPG$/, '.jpg').replace(/\.JPEG$/, '.jpeg'))
      .sort()
      .map((src) => ({ src }));
  } catch {
    return [];
  }
}

const src = fs.readFileSync('src/pages/exposiciones.astro', 'utf8');
const fm = src.match(/^---\r?\n([\s\S]*?)\r?\n---/)[1];

const startFotos = fm.indexOf('const fotos:');
const startVenues = fm.indexOf('const venues = [');
const startVenueShows = fm.indexOf('const venueShows');
if (startFotos < 0 || startVenues < 0 || startVenueShows < 0) {
  console.error('parse failed', { startFotos, startVenues, startVenueShows });
  process.exit(1);
}

const fotosChunk = fm.slice(startFotos, startVenues);
const eq = fotosChunk.indexOf('=');
const objStart = fotosChunk.indexOf('{', eq);
const objEnd = fotosChunk.lastIndexOf('};');
const fotosLiteral = fotosChunk.slice(objStart, objEnd + 1);

const venuesChunk = fm.slice(startVenues, startVenueShows);
const arrStart = venuesChunk.indexOf('[');
const arrEnd = venuesChunk.lastIndexOf('];');
const venuesLiteral = venuesChunk.slice(arrStart, arrEnd + 1);

const fotosDe = (dir, base = 'Montaje') =>
  imagesIn(`img/expos/${dir}`).map((i, n) => ({ src: i.src, name: `${base} — Vista ${String(n + 1).padStart(2, '0')}` }));

const fotos = eval('(' + fotosLiteral + ')');
const venues = eval('(' + venuesLiteral + ')');

fs.mkdirSync('public/data', { recursive: true });
fs.writeFileSync('public/data/exposiciones.json', JSON.stringify({ fotos, venues }, null, 2), 'utf8');
console.log('venues', venues.length);
console.log('expos', venues.reduce((a, v) => a + v.exhibitions.length, 0));
console.log('fotoKeys', Object.keys(fotos).length);
