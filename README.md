# José Alejandro Armenta — Sitio web

Portafolio de **José Alejandro Armenta** (fotografía, ilustración, exposiciones y
video mapping). Sitio estático construido con [Astro](https://astro.build) +
CSS propio (`src/styles/global.css`), con un **panel privado en PHP** para administrar contenido sin
recompilar.

Dominio de producción: `https://jose-alejandro-armenta-aguila.genesysarts.com`

---

## Requisitos

- **Node** `>= 22.12`
- **pnpm** `11.x` (el proyecto fuerza pnpm con `only-allow`)
- Para el panel en el hosting: **PHP 8.1+** con GD (JPEG/PNG/WebP), fileinfo,
  mbstring; exif e Imagick opcionales.

## Instalación

```sh
pnpm install
```

## Desarrollo

```sh
pnpm dev          # servidor local en localhost:4321
pnpm build        # genera el sitio estático en ./dist
pnpm preview      # sirve ./dist localmente
```

Scripts auxiliares (procesamiento de medios):

```sh
pnpm images       # optimiza imágenes originales -> public/img
pnpm videos       # optimiza videos originales -> public/videos
pnpm og           # genera fallbacks Open Graph
```

## Estructura

```text
/
├── public/                # estáticos servidos tal cual
│   ├── data/              # bitacora.json, exposiciones.json, mapping.json (contenido)
│   ├── panel/             # panel privado PHP (config.example.php, index.php, lib.php)
│   ├── img/ videos/ fonts/
│   └── brief-curriculum.pdf
├── src/
│   ├── pages/             # rutas (.astro)
│   ├── components/
│   ├── layouts/
│   └── content/blog/      # entradas de bitácora en Markdown
├── scripts/               # optimización de medios y generación del brief
└── astro.config.mjs
```

## Contenido

El contenido dinámico vive en `public/data/*.json` y lo edita el **panel privado**
en el hosting (escribe en `dist/data/*.json` en runtime). Los archivos JSON son:

- `bitacora.json` — entradas de bitácora
- `exposiciones.json` — recintos y exposiciones
- `mapping.json` — proyectos de video mapping

Si editas contenido desde el panel en producción y quieres reflejarlo aquí,
copia esos JSON de vuelta a `public/data/` y haz commit.

## Panel privado (`/panel/`)

- **No se sube la contraseña al repositorio.** Copia
  `public/panel/config.example.php` a `public/panel/config.php` y pon tus
  credenciales reales. `config.php` está en `.gitignore`.
- El panel convierte imágenes a WebP (con variantes 960/480 y `srcset`), acepta
  video MP4/WebM ya optimizado, maneja borradores, respaldos y papelera.
- Requisitos de PHP en el hosting: ver sección Requisitos.

## Despliegue

1. Compila:

   ```sh
   pnpm build
   ```

2. Empaqueta el contenido de `dist/` (sin la carpeta `dist`):

   ```powershell
   cd dist
   tar -a -c -f ../sitio-web.zip *
   ```

3. Sube el ZIP al hosting y descomprímelo en la raíz del subdominio.

El sitio es estático; PHP solo lo usa el panel. No hace falta Node en el servidor.

## Notas

- Las carpetas `.image-originals/`, `.video-originals/` y `.site-originals/`
  contienen material crudo y **no** se versionan (ver `.gitignore`).
- Los borradores (`status: "draft"`) son "no listados", no secretos: el JSON
  público los contiene y solo se ocultan del listado del sitio.
