import { getCollection } from 'astro:content';
import type { APIRoute } from 'astro';

const SITE = 'https://jose-alejandro-armenta-aguila.genesysarts.com';

const esc = (s: string) =>
	s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

export const GET: APIRoute = async () => {
	const posts = (await getCollection('blog')).sort((a, b) => b.data.date.valueOf() - a.data.date.valueOf());
	const today = new Date().toISOString().slice(0, 10);

	const pages = [
		{ loc: '/', lastmod: today, priority: '1.0' },
		{ loc: '/fotografia/', lastmod: today, priority: '0.9' },
		{ loc: '/ilustracion/', lastmod: today, priority: '0.8' },
		{ loc: '/mapping/', lastmod: today, priority: '0.8' },
		{ loc: '/exposiciones/', lastmod: today, priority: '0.8' },
		{ loc: '/sobre-mi/', lastmod: today, priority: '0.7' },
		{ loc: '/cv/', lastmod: today, priority: '0.5' },
		{ loc: '/contacto/', lastmod: today, priority: '0.6' },
		{ loc: '/bitacora/', lastmod: today, priority: '0.6' },
		...posts.map((p) => ({
			loc: `/bitacora/${p.id}/`,
			lastmod: new Date(p.data.date).toISOString().slice(0, 10),
			priority: '0.5',
		})),
	];

	const urls = pages
		.map(
			(p) =>
				`<url><loc>${esc(SITE + p.loc)}</loc><lastmod>${p.lastmod}</lastmod><priority>${p.priority}</priority></url>`,
		)
		.join('\n\t\t');

	const xml = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n\t${urls}\n</urlset>`;

	return new Response(xml, { headers: { 'Content-Type': 'application/xml; charset=utf-8' } });
};