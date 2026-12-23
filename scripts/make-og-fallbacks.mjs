/**
 * Genera un JPG de respaldo para cada imagen social (og:image).
 * Las redes que aún no aceptan WebP usan el JPG; el WebP se mantiene como
 * segunda opción. Idempotente: solo regenera si el WebP es más nuevo.
 *
 * Uso: node scripts/make-og-fallbacks.mjs [--force]
 */
import { readFileSync, readdirSync, existsSync, statSync } from 'node:fs';
import { join, dirname } from 'node:path';
import sharp from 'sharp';

const ROOT = process.cwd();
const PUBLIC = join(ROOT, 'public');
const FORCE = process.argv.includes('--force');

/* Portada del sitio + imágenes de las entradas de bitácora. */
const images = new Set(['/og-cover.webp']);
for (const f of readdirSync(join(ROOT, 'src', 'content', 'blog'))) {
	if (!f.endsWith('.md')) continue;
	const m = readFileSync(join(ROOT, 'src', 'content', 'blog', f), 'utf8').match(/^image:\s*"?([^"\n]+)"?/m);
	if (m) images.add(m[1].trim());
}

let made = 0;
let skipped = 0;
let bytes = 0;

for (const rel of images) {
	if (!rel.endsWith('.webp')) continue;
	const src = join(PUBLIC, rel.replace(/^\//, ''));
	const out = src.replace(/\.webp$/i, '.jpg');
	if (!existsSync(src)) {
		console.log(`  ! falta ${rel}`);
		continue;
	}
	if (!FORCE && existsSync(out) && statSync(out).mtimeMs >= statSync(src).mtimeMs) {
		skipped++;
		continue;
	}
	await sharp(src)
		.resize({ width: 1200, withoutEnlargement: true })
		.jpeg({ quality: 82, progressive: true, mozjpeg: true })
		.toFile(out);
	const size = statSync(out).size;
	bytes += size;
	made++;
	console.log(`  → ${rel.replace(/\.webp$/i, '.jpg')} (${(size / 1024).toFixed(0)} KB)`);
}

console.log(`\nGenerados: ${made} · ya existentes: ${skipped}`);
if (made) console.log(`Peso añadido: ${(bytes / 1024 / 1024).toFixed(2)} MB`);
