/**
 * Recomprime los vídeos de /public/videos sin cambiar las URLs.
 * Guarda el original en .video-originals/ (fuera del build) y deja un H.264
 * con faststart, sin audio, 960 px de ancho y CRF 31: en el lightbox se ven
 * igual y pesan ~35 % menos que a 720p con el mismo CRF.
 *
 * Uso: node scripts/optimize-videos.mjs [--force]
 */
import { copyFile, mkdir, readdir, rename, rm, stat, readFile, writeFile } from 'node:fs/promises';
import { existsSync } from 'node:fs';
import path from 'node:path';
import { spawn } from 'node:child_process';
import ffmpeg from 'ffmpeg-static';

const ROOT = process.cwd();
const VIDEO = path.join(ROOT, 'public', 'videos');
const BACKUP = path.join(ROOT, '.video-originals', 'video');
const SETTINGS = path.join(ROOT, '.video-originals', 'settings.json');
const FORCE = process.argv.includes('--force');
const CRF = '31';
const MAX_WIDTH = 960;

/* Marca de ajustes: si cambian CRF o ancho, hay que recomprimir aunque el
   archivo actual ya sea más pequeño que el original. */
let upToDate = false;
try {
	const saved = JSON.parse(await readFile(SETTINGS, 'utf8'));
	upToDate = saved.crf === CRF && saved.maxWidth === MAX_WIDTH;
} catch {
	upToDate = false;
}

const fmt = (b) => `${(b / 1024 / 1024).toFixed(2)} MB`;
const size = async (p) => {
	try {
		return (await stat(p)).size;
	} catch {
		return 0;
	}
};

async function walk(dir, out = []) {
	for (const e of await readdir(dir, { withFileTypes: true })) {
		const p = path.join(dir, e.name);
		if (e.isDirectory()) await walk(p, out);
		else if (/\.mp4$/i.test(e.name)) out.push(p);
	}
	return out;
}

function run(args) {
	return new Promise((resolve, reject) => {
		const p = spawn(ffmpeg, args, { stdio: ['ignore', 'ignore', 'pipe'] });
		let err = '';
		p.stderr.on('data', (d) => (err += d.toString()));
		p.on('close', (code) => (code === 0 ? resolve() : reject(new Error(err.slice(-1200)))));
	});
}

const files = (await walk(VIDEO)).sort();
console.log(`Vídeos: ${files.length}`);

let before = 0;
let after = 0;

for (const file of files) {
	const rel = path.relative(VIDEO, file);
	const backup = path.join(BACKUP, rel);
	const had = existsSync(backup);
	const original = had ? backup : file;
	const originalSize = await size(original);
	before += originalSize;

	if (!had) {
		await mkdir(path.dirname(backup), { recursive: true });
		await copyFile(file, backup);
	}

	if (!FORCE && had && upToDate && (await size(file)) > 0 && (await size(file)) < originalSize) {
		console.log(`  = ${rel} (ya optimizado)`);
		after += await size(file);
		continue;
	}

	const tmp = file.replace(/\.mp4$/i, '.opt.mp4');
	console.log(`  → ${rel} (${fmt(originalSize)})`);
	await run([
		'-y',
		'-i',
		original,
		'-map_metadata',
		'-1',
		'-vf',
		`scale='min(${MAX_WIDTH},iw)':-2`,
		'-c:v',
		'libx264',
		'-profile:v',
		'high',
		'-preset',
		'slow',
		'-crf',
		CRF,
		'-pix_fmt',
		'yuv420p',
		'-movflags',
		'+faststart',
		'-an',
		tmp,
	]);
	const transcoded = await size(tmp);
	if (transcoded >= originalSize) {
		// Ya estaba más comprimido que el resultado: conserva el original.
		await rm(tmp, { force: true });
		if (had) await copyFile(original, file);
		after += originalSize;
		console.log(`    ${fmt(originalSize)} → se conserva (no mejora)`);
		continue;
	}
	await rm(file, { force: true });
	await rename(tmp, file);
	const out = await size(file);
	after += out;
	console.log(`    ${fmt(originalSize)} → ${fmt(out)}`);
}

console.log(`\nTotal: ${fmt(before)} → ${fmt(after)}`);

await mkdir(path.dirname(SETTINGS), { recursive: true });
await writeFile(SETTINGS, JSON.stringify({ crf: CRF, maxWidth: MAX_WIDTH }, null, 2) + '\n', 'utf8');
