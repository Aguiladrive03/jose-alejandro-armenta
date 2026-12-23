# Despliegue

El sitio se publica en **LiteSpeed/Apache**, así que la configuración real de
servidor vive en `public/.htaccess` y viaja dentro de `dist/`.

## `_headers`

`deploy/_headers` es una copia de las mismas cabeceras para hosts que leen ese
archivo (Netlify, Cloudflare Pages). **No está en `public/` a propósito**: en
LiteSpeed no se usa y quedaría visible como `/_headers`.

Si algún día mudas el sitio a Netlify o Cloudflare Pages:

1. Copia `deploy/_headers` a `public/_headers`.
2. Vuelve a compilar con `pnpm build`.
3. Sube `dist/`.
