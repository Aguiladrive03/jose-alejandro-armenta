import fs from 'node:fs';
import type { APIRoute } from 'astro';

const SITE = 'https://jose-alejandro-armenta-aguila.genesysarts.com';

const esc = (s: string) =>
	s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

type EntradaBitacora = {
	slug: string;
	date: string;
	status?: string;
};

const hoy = new Date().toISOString().slice(0, 10);

/** Fecha de la última modificación de los archivos que alimentan una página. */
const modificado = (...archivos: string[]) => {
	const fechas = archivos.map((archivo) => {
		try {
			return fs.statSync(archivo).mtime.toISOString().slice(0, 10);
		} catch {
			return hoy;
		}
	});
	return fechas.sort().at(-1) ?? hoy;
};

const masReciente = (...fechas: string[]) => fechas.sort().at(-1) ?? hoy;

export const GET: APIRoute = async () => {
	// La bitácora se sirve desde public/data/bitacora.json (también la usan las páginas
	// y el panel), así que el sitemap debe leer esa misma fuente.
	const bitacora: EntradaBitacora[] = JSON.parse(fs.readFileSync('public/data/bitacora.json', 'utf8'));
	const posts = bitacora
		.filter((p) => p.status !== 'draft' && p.slug)
		.sort((a, b) => b.date.localeCompare(a.date));

	const ultimaBitacora = posts[0]?.date ?? hoy;

	const pages = [
		{ loc: '/', lastmod: modificado('src/pages/index.astro'), priority: '1.0' },
		{ loc: '/fotografia/', lastmod: modificado('src/pages/fotografia.astro'), priority: '0.9' },
		{ loc: '/ilustracion/', lastmod: modificado('src/pages/ilustracion.astro'), priority: '0.8' },
		{ loc: '/mapping/', lastmod: modificado('src/pages/mapping.astro', 'public/data/mapping.json'), priority: '0.8' },
		{ loc: '/exposiciones/', lastmod: modificado('src/pages/exposiciones.astro', 'public/data/exposiciones.json'), priority: '0.8' },
		{ loc: '/sobre-mi/', lastmod: modificado('src/pages/sobre-mi.astro'), priority: '0.7' },
		{ loc: '/cv/', lastmod: modificado('src/pages/cv.astro'), priority: '0.5' },
		{ loc: '/contacto/', lastmod: modificado('src/pages/contacto.astro'), priority: '0.6' },
		{ loc: '/bitacora/', lastmod: masReciente(ultimaBitacora, modificado('src/pages/bitacora.astro', 'public/data/bitacora.json')), priority: '0.6' },
		...posts.map((p) => ({
			loc: `/bitacora/${p.slug}/`,
			lastmod: p.date,
			priority: '0.5',
		})),
	];

	const urls = pages
		.map(
			(p) =>
				`<url><loc>${esc(SITE + p.loc)}</loc><lastmod>${esc(p.lastmod)}</lastmod><priority>${p.priority}</priority></url>`,
		)
		.join('\n\t\t');

	const xml = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n\t${urls}\n</urlset>`;

	return new Response(xml, { headers: { 'Content-Type': 'application/xml; charset=utf-8' } });
};
