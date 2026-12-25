/**
 * Plantillas del contenido que administra el panel (/data/*.json).
 * Las usa Astro al compilar y el navegador cuando el JSON cambió después
 * de la última compilación: un solo lugar para las dos.
 */
type Medida = { w: number; h: number; v: number[] };
export type Manifiesto = Record<string, Medida>;
export interface Foto { src: string; name?: string; nombre?: string; nota?: string; alt?: string; srcset?: string; width?: number; height?: number }
export interface Expo { title: string; date: string; desc: string; tags?: string[]; fotoKey?: string; status?: string }
export interface Recinto { id: string; name: string; short: string; address: string; exhibitions: Expo[] }
export interface Proyecto { key: string; titulo: string; meta: string; desc: string; fotos: Foto[]; videoDir?: string; video?: string; poster?: string; status?: string }
export interface Entrada { slug: string; title: string; date: string; description?: string; image?: string; imageAlt?: string; imageSrcset?: string; imageWidth?: number; imageHeight?: number; series?: string; body?: string; status?: string }

export const esc = (s: unknown) =>
	String(s ?? '').replace(/\\"/g, '"').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

const SIGLAS = /^(CDMX|MAT|INAH|UNAM|BBVA|INBAL|UNESCO|AGHET)$/;
const MENORES = /^(de|la|del|el|en|y|los|las)$/;
/** El panel guarda recintos y direcciones en mayúsculas; aquí se leen normales. */
export const titulo = (s: string) =>
	s.split(' ').map((p, i) => {
		const limpia = p.replace(/[^\p{L}]/gu, '');
		if (SIGLAS.test(limpia)) return p;
		const m = p.toLowerCase();
		return i && MENORES.test(m) ? m : m.charAt(0).toUpperCase() + m.slice(1);
	}).join(' ');
const fechaExpo = (d: string) => (d.split(' / ')[1] ?? d).toLowerCase().replace(/ — /g, ' a ').replace(/ · /g, ' y ');
export const fecha = (d: string) =>
	new Date(d + 'T00:00:00Z').toLocaleDateString('es-MX', { timeZone: 'UTC', day: 'numeric', month: 'long', year: 'numeric' });

export function img(f: Foto, alt: string, sizes: string, man?: Manifiesto) {
	const m = man?.[f.src];
	const w = f.width ?? m?.w, h = f.height ?? m?.h;
	const srcset = f.srcset ?? (m ? [...m.v.map((a) => `${encodeURI(f.src.replace('/img/', `/img/ligeras/${a}/`))} ${a}w`), `${encodeURI(f.src)} ${m.w}w`].join(', ') : '');
	return `<img src="${esc(encodeURI(decodeURI(f.src)))}"${srcset ? ` srcset="${esc(srcset)}" sizes="${sizes}"` : ''}${w ? ` width="${w}" height="${h}"` : ''} alt="${esc(alt)}" loading="lazy" decoding="async">`;
}
const prop = (f: Foto, man?: Manifiesto) => {
	const m = man?.[f.src];
	const w = f.width ?? m?.w, h = f.height ?? m?.h;
	return w && h ? (w / h).toFixed(3) : '1.4';
};
const pieza = (f: Foto, alt: string, pie: string, sizes: string, man?: Manifiesto) =>
	`<button type="button" class="pieza" style="--p:${prop(f, man)}" data-visor="${esc(f.src)}" data-pie="${esc(pie)}">${img(f, alt, sizes, man)}</button>`;

export function recintos(venues: Recinto[], fotos: Record<string, Foto[]>, man?: Manifiesto) {
	return venues.map((v) => `<section class="recinto" id="${esc(v.id)}">
<header><h2 class="grande">${esc(titulo(v.name))}</h2><p class="apagado">${esc(titulo(v.address))}</p></header>
<div>${(v.exhibitions ?? []).filter((e) => e.status !== 'draft').reverse().map((e) => {
		const f = fotos[e.fotoKey ?? e.title] ?? [];
		return `<details class="expo"${f.length ? '' : ' data-sin-fotos'}><summary>
<span class="mini">${f[0] ? img(f[0], '', '(min-width: 900px) 14rem, 30vw', man) : ''}</span>
<span class="que"><span class="media">${esc(e.title)}</span><span class="apagado">${esc(fechaExpo(e.date))}</span></span></summary>
<div class="dentro"><p class="columna">${esc(e.desc)}</p>${e.tags?.length ? `<p class="chica apagado">${esc(e.tags.map((t) => (SIGLAS.test(t) ? t : titulo(t))).join(', '))}</p>` : ''}
${f.length ? `<div class="muro">${f.map((x) => pieza(x, x.alt || `${e.title}: ${(x.name ?? '').replace(/\s+—\s+Vista/, ', vista')}`, `${e.title}. ${titulo(v.name)}`, '(min-width: 900px) 25vw, 50vw', man)).join('')}</div>` : ''}</div></details>`;
	}).join('')}</div></section>`).join('');
}

const carpeta = (p: Proyecto) => String(p.videoDir ?? '').replace(/^\/+|\/+$/g, '');
export const videoDe = (p: Proyecto) => p.video || (p.videoDir ? `/videos/${carpeta(p)}/secuencia-01.mp4` : '');
const posterDe = (p: Proyecto) => p.poster || (p.videoDir ? `/img/${carpeta(p)}/secuencia-01.webp` : '');

export function proyectos(lista: Proyecto[], extra: { src: string; poster: string; name: string }[] = [], man?: Manifiesto) {
	return lista.filter((p) => p.status !== 'draft').map((p) => {
		const v = videoDe(p);
		const dir = p.videoDir ? `/videos/${carpeta(p)}/` : '';
		const videos = [...(v ? [{ src: v, poster: posterDe(p) }] : []), ...extra.filter((c) => dir && c.src.startsWith(dir) && c.src !== v)];
		return `<section class="proyecto" id="${esc(p.key)}">
<header><h2 class="grande">${esc(p.titulo)}</h2><div><p>${esc(p.meta === p.meta.toUpperCase() ? titulo(p.meta) : p.meta.replace(/\b[A-Z]{3}\b/g, (x) => (SIGLAS.test(x) ? x : x.toLowerCase())))}</p><p class="apagado columna">${esc(p.desc)}</p></div></header>
${videos.length ? `<div class="videos">${videos.map((c, i) => `<video controls muted playsinline preload="none" poster="${esc(c.poster)}" aria-label="${esc(`Registro en video ${i + 1} de ${p.titulo}`)}"><source src="${esc(c.src)}" type="video/mp4"></video>`).join('')}</div>` : ''}
<div class="muro">${p.fotos.map((f, i) => {
			const n = f.nombre ? [f.nombre, f.nota].filter(Boolean).join('. ') : p.titulo;
			return pieza(f, f.alt || (f.nombre ? `${f.nombre}. ${p.titulo}` : `${p.titulo}: registro ${i + 1} de ${p.fotos.length}`), n, '(min-width: 900px) 34vw, 60vw', man);
		}).join('')}</div></section>`;
	}).join('');
}

const foto = (p: Entrada, man?: Manifiesto) =>
	p.image ? img({ src: p.image, srcset: p.imageSrcset, width: p.imageWidth, height: p.imageHeight }, '', '(min-width: 900px) 33vw, 100vw', man) : '';
export function entradas(posts: Entrada[], man?: Manifiesto) {
	return posts.filter((p) => p.status !== 'draft').sort((a, b) => b.date.localeCompare(a.date)).map((p) => `<li><a href="/bitacora/${esc(p.slug)}/">
<span class="mini">${foto(p, man)}</span><span class="que"><span class="media">${esc(p.title)}</span><span>${esc(p.description)}</span><span class="chica apagado">${fecha(p.date)}${p.series ? `. ${esc(p.series === 'AutoS' ? 'Autos' : p.series)}` : ''}</span></span></a></li>`).join('');
}

/** En el cuerpo, una imagen con extensión de video se vuelve un reproductor con póster derivado /img/… */
const VIDEO = /\.(mp4|webm)(?:[?#].*)?$/i;
const videoHtml = (src: string, alt: string) => {
	const tipo = /\.webm(?:[?#].*)?$/i.test(src) ? 'video/webm' : 'video/mp4';
	const poster = src.replace(/\.(mp4|webm)(?:[?#].*)?$/i, '.webp').replace(/^\/video\//, '/img/');
	return `<video controls muted playsinline preload="metadata" poster="${poster}" aria-label="${alt}"><source src="${src}" type="${tipo}"></video>`;
};

export function markdown(md = '') {
	const linea = (s: string) =>
		esc(s.replace(/ ↗\]/g, ']'))
			.replace(/!\[([^\]]*)\]\(((?:[^()]|\([^()]*\))+)\)/g, (_, alt, src) => (VIDEO.test(src) ? videoHtml(src, alt) : `<img src="${src}" alt="${alt}" loading="lazy" decoding="async">`))
			.replace(/\[([^\]]+)\]\(((?:[^()]|\([^()]*\))+)\)/g, '<a href="$2">$1</a>')
			.replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
			.replace(/\*([^*]+)\*/g, '<em>$1</em>');
	let html = '', p: string[] = [], q: string[] = [], l: string[] = [];
	const cerrar = () => {
		if (p.length) html += `<p>${p.map(linea).join('<br>')}</p>`;
		if (q.length) html += `<blockquote><p>${q.map(linea).join('<br>')}</p></blockquote>`;
		if (l.length) html += `<ul>${l.map((x) => `<li>${linea(x)}</li>`).join('')}</ul>`;
		p = []; q = []; l = [];
	};
	for (const cruda of md.replace(/\r\n/g, '\n').split('\n')) {
		const s = cruda.trimEnd();
		const cita = s.match(/^>\s?(.*)$/), item = s.match(/^[-*]\s+(.*)$/), h = s.match(/^(#{1,3})\s+(.*)$/), im = s.match(/^!\[([^\]]*)\]\(((?:[^()]|\([^()]*\))+)\)$/);
		if (cita) { if (p.length || l.length) cerrar(); q.push(cita[1]); }
		else if (item) { if (p.length || q.length) cerrar(); l.push(item[1]); }
		else if (!s.trim()) cerrar();
		else if (im) { cerrar(); const alt = esc(im[1]), src = esc(encodeURI(im[2])); html += `<p>${VIDEO.test(src) ? videoHtml(src, alt) : `<img src="${src}" alt="${alt}" loading="lazy" decoding="async">`}</p>`; }
		else if (h) { cerrar(); const n = h[1].length + 1; html += `<h${n}>${linea(h[2])}</h${n}>`; }
		else { if (q.length || l.length) cerrar(); p.push(s); }
	}
	cerrar();
	return html;
}
