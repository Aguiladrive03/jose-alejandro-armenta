// Lista imágenes de una carpeta bajo /public en build time.
// Reutilizada por las galerías de Mapping y Exposiciones.
import { readdirSync } from 'node:fs';
import { join } from 'node:path';
import fechas from './photo-dates.json';

export interface Imagen {
	src: string;
	nombre?: string;
	nota?: string;
}

type Fechas = Record<string, string>;

const FECHAS = fechas as Fechas;

/* Fecha de una foto desde EXIF o nombre de archivo (photo-dates.json). */
const fechaDe = (src: string): string | undefined => {
	const rel = src.replace(/^\/img\//, '');
	return FECHAS[rel] ?? FECHAS[rel.replace(/\.(webp|jpe?g|png)$/i, '')];
};

/* Orden cronológico por fecha real; sin fecha va al final, por nombre. */
const comparaFechas = (a: string, b: string): number => {
	const da = fechaDe(a);
	const db = fechaDe(b);
	if (da && db) return da === db ? a.localeCompare(b) : da < db ? -1 : 1;
	if (da) return -1;
	if (db) return 1;
	return a.localeCompare(b);
};

export function imagesIn(rel: string, keep = /\.(webp|jpe?g|png)$/i): Imagen[] {
	try {
		const files = readdirSync(join(process.cwd(), 'public', rel)).filter((f) => keep.test(f));
		/* Dedup: la misma foto puede existir como jpg/png y webp; se prioriza el webp. */
		const byBase = new Map<string, string>();
		for (const f of files) {
			const base = f.replace(/\.(webp|jpe?g|png)$/i, '');
			const prev = byBase.get(base);
			if (!prev || /\.webp$/i.test(f)) byBase.set(base, f);
		}
		return [...byBase.values()]
			.map((f) => `/${rel}/${f}`.replace(/\.JPG$/, '.jpg').replace(/\.JPEG$/, '.jpeg'))
			.sort(comparaFechas)
			.map((src) => ({ src }));
	} catch {
		return [];
	}
}