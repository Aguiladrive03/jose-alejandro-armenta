/**
 * Optimiza el archivo fotográfico de /public/img sin cambiar las URLs públicas.
 *
 * - Guarda una copia intacta de cada master en .image-originals/ (fuera del build).
 * - Reescribe el master en su ruta original: máx. 2000 px de lado largo, WebP q78,
 *   metadatos fuera. Las páginas siguen apuntando a la misma ruta.
 * - Genera variantes ligeras reales en /img/ligeras/480 y /img/ligeras/960.
 * - Escribe src/data/image-manifest.json con el ancho/alto real de cada master,
 *   para que <SmartImage> emita srcset y width/height correctos.
 *
 * Uso: node scripts/optimize-images.mjs [--force]
 * Es incremental: si ya hay copia de seguridad y entrada en el manifiesto, no
 * vuelve a codificar (salvo --force).
 */
import { copyFile, mkdir, readdir, rm, writeFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import sharp from 'sharp';

const ROOT = process.cwd();
const IMG = path.join(ROOT, 'public', 'img');
const LIGHT = path.join(IMG, 'ligeras');
const BACKUP = path.join(ROOT, '.image-originals', 'img');
const MANIFEST = path.join(ROOT, 'src', 'data', 'image-manifest.json');
const WIDTHS = [480, 960];
const MAX_EDGE = 2000;
const FORCE = process.argv.includes('--force');

const relPosix = (p) => path.relative(IMG, p).split(path.sep).join('/');
const fmt = (b) => `${(b / 1024 / 1024).toFixed(1)} MB`;

async function walk(dir, out = []) {
	for (const e of await readdir(dir, { withFileTypes: true })) {
		const p = path.join(dir, e.name);
		if (e.isDirectory()) {
			if (e.name === 'ligeras') continue;
			await walk(p, out);
		} else if (/\.(webp|jpe?g|png)$/i.test(e.name)) {
			out.push(p);
		}
	}
	return out;
}

async function size(p) {
	try {
		const { stat } = await import('node:fs/promises');
		return (await stat(p)).size;
	} catch {
		return 0;
	}
}

/* En Windows (Defender/OneDrive) un archivo recién copiado puede quedar
   bloqueado unos instantes; reintentamos la escritura. */
async function writeWithRetry(p, data, tries = 8) {
	for (let i = 0; i < tries; i++) {
		try {
			await writeFile(p, data);
			return;
		} catch (err) {
			if (i === tries - 1) throw err;
			await new Promise((r) => setTimeout(r, 300 * (i + 1)));
		}
	}
}

// Manifiesto previo (para el modo incremental).
let previous = {};
try {
	previous = JSON.parse(readFileSync(MANIFEST, 'utf8'));
} catch {}

// Limpia el árbol antiguo /img/ligeras/<categoría> (variantes de 800 px), dejando
// intactas las carpetas numéricas nuevas.
async function cleanLegacy(dir) {
	if (!existsSync(dir)) return;
	for (const e of await readdir(dir, { withFileTypes: true })) {
		const p = path.join(dir, e.name);
		if (e.isDirectory()) {
			if (/^\d+$/.test(e.name)) continue;
			await cleanLegacy(p);
			const rest = await readdir(p);
			if (!rest.length) await rm(p, { recursive: true, force: true });
		} else {
			await rm(p, { force: true });
		}
	}
}
await cleanLegacy(LIGHT);

const masters = (await walk(IMG)).sort();
console.log(`Masters: ${masters.length}`);

let before = 0;
let after = 0;
let encoded = 0;
const manifest = {};

await mkdir(path.dirname(MANIFEST), { recursive: true });
const saveManifest = () => writeFile(MANIFEST, JSON.stringify(manifest) + '\n', 'utf8');

try {
	for (const file of masters) {
	const rel = relPosix(file);
	const key = `/img/${rel}`;
	const backup = path.join(BACKUP, rel);
	const hadBackup = existsSync(backup);

	// Ya optimizado en una pasada anterior.
	if (!FORCE && hadBackup && previous[key] && existsSync(file)) {
		manifest[key] = previous[key];
		before += await size(backup);
		after += await size(file);
		continue;
	}

	// Copia intacta ANTES de leer/codificar. A partir de aquí siempre leemos
	// de la copia y escribimos en el archivo público: en Windows libvips puede
	// mantener abierto el archivo de origen y bloquear la escritura.
	if (!hadBackup) {
		await mkdir(path.dirname(backup), { recursive: true });
		await copyFile(file, backup);
	}
	const original = backup;
	before += await size(original);

	const meta = await sharp(original).metadata();
	const isLandscape = (meta.width ?? 0) >= (meta.height ?? 0);
	const buf = await sharp(original)
		.rotate()
		.resize({
			width: isLandscape ? MAX_EDGE : undefined,
			height: isLandscape ? undefined : MAX_EDGE,
			fit: 'inside',
			withoutEnlargement: true,
		})
		.webp({ quality: 78, effort: 5, smartSubsample: true })
		.toBuffer();

	await writeWithRetry(file, buf);

	const outMeta = await sharp(buf).metadata();
	const w = outMeta.width ?? meta.width ?? 0;
	const h = outMeta.height ?? meta.height ?? 0;
	after += buf.byteLength;

	const versions = [];
	for (const target of WIDTHS) {
		if (w <= target * 1.05) continue;
		const dest = path.join(LIGHT, String(target), rel);
		await mkdir(path.dirname(dest), { recursive: true });
		await sharp(buf)
			.resize({ width: target, withoutEnlargement: true })
			.webp({ quality: 72, effort: 4, smartSubsample: true })
			.toFile(dest);
		versions.push(target);
	}

	manifest[key] = { w, h, v: versions };
	encoded++;
	if (encoded % 25 === 0) {
		await saveManifest();
		console.log(`  ${encoded} codificadas · ${rel}`);
	}
	}
} finally {
	// Guarda lo hecho incluso si una imagen falla: la siguiente pasada continúa.
	await saveManifest();
}

let lightBytes = 0;
let lightCount = 0;
for (const w of WIDTHS) {
	const dir = path.join(LIGHT, String(w));
	if (!existsSync(dir)) continue;
	for (const f of await walk(dir)) {
		lightBytes += await size(f);
		lightCount++;
	}
}

console.log(`\nMasters: ${fmt(before)} → ${fmt(after)} (${encoded} codificadas ahora)`);
console.log(`Variantes ${WIDTHS.join('/')} px: ${lightCount} archivos · ${fmt(lightBytes)}`);
console.log(`Manifiesto: ${Object.keys(manifest).length} imágenes → src/data/image-manifest.json`);
