// @ts-check
import { defineConfig } from 'astro/config';
import tailwindcss from '@tailwindcss/vite';

// https://astro.build/config
export default defineConfig({
	// La página "Recorrido" repetía el resto del sitio; su dirección sigue sirviendo.
	redirects: { '/recorrido': '/' },
	prefetch: {
		// El cambio entre secciones descarga la página siguiente ANTES del clic
		// (estrategia "hover" en escritorio: al pasar el cursor por un enlace interno).
		prefetchAll: true,
		defaultStrategy: 'hover',
	},
	vite: {
		plugins: [tailwindcss()],
		build: {
			// Externaliza scripts/estilos pequeÃ±os para permitir una CSP estricta
			// (sin '<unsafe-inline>' en script-src).
			assetsInlineLimit: 0,
		},
	},
});

