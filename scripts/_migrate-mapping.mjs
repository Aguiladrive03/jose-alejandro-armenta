import fs from 'node:fs';
import path from 'node:path';

function imagesIn(rel, keep = /\.(webp|jpe?g|png)$/i) {
  try {
    const files = fs.readdirSync(path.join(process.cwd(), 'public', rel)).filter((f) => keep.test(f));
    const byBase = new Map();
    for (const f of files) {
      const base = f.replace(/\.(webp|jpe?g|png)$/i, '');
      const prev = byBase.get(base);
      if (!prev || /\.webp$/i.test(f)) byBase.set(base, f);
    }
    return [...byBase.values()]
      .map((f) => `/${rel}/${f}`.replace(/\.JPG$/, '.jpg').replace(/\.JPEG$/, '.jpeg'))
      .sort()
      .map((src) => ({ src }));
  } catch {
    return [];
  }
}

const cinta = [
  { src: '/videos/mapping/amador-montes/secuencia-01.mp4', poster: '/img/mapping/amador-montes/secuencia-01.webp', name: 'Amador Montes · 01' },
  { src: '/videos/mapping/amador-montes/secuencia-02.mp4', poster: '/img/mapping/amador-montes/secuencia-02.webp', name: 'Amador Montes · 02' },
  { src: '/videos/mapping/museo-memoria-juego-pelota/secuencia-01.mp4', poster: '/img/mapping/museo-memoria-juego-pelota/secuencia-01.webp', name: 'Juego de pelota · 01' },
  { src: '/videos/mapping/museo-memoria-juego-pelota/secuencia-02.mp4', poster: '/img/mapping/museo-memoria-juego-pelota/secuencia-02.webp', name: 'Juego de pelota · 02' },
];

const proyectos = [
  {
    key: 'proyecto-individual-mat',
    num: '00',
    titulo: 'Proyecto individual',
    meta: 'MAT · PRÓXIMA EXPOSICIÓN',
    desc: 'Trabajo en curso para una próxima exposición individual en el Museo de Arte de Tlaxcala. Animación, luz y máscaras en proceso: del encuadre inicial al ajuste final.',
    fotos: [
      { src: '/img/mapping/proyecto-individual-mat/animacion-01.webp', nombre: 'Composición en curso', nota: 'Mesa de trabajo · animación cuadro por cuadro' },
      { src: '/img/mapping/proyecto-individual-mat/animacion-02.webp', nombre: 'Primer encuadre', nota: 'Prueba de imagen · próxima exposición en el MAT' },
      { src: '/img/mapping/proyecto-individual-mat/animacion-03.webp', nombre: 'Luces y rayos', nota: 'Composición 6400 × 720 · CC Light Rays' },
      { src: '/img/mapping/proyecto-individual-mat/animacion-04.webp', nombre: 'Keylight y capas', nota: 'Ajuste de iluminación y seguimiento' },
      { src: '/img/mapping/proyecto-individual-mat/animacion-05.webp', nombre: 'Máscaras', nota: 'Máscaras 2–4 · ajustes finales' },
    ],
  },
  {
    key: 'amador-montes',
    num: '01',
    titulo: 'Amador Montes',
    meta: 'MAT · AGO — NOV 2026',
    desc: 'Video mapping para la experiencia inmersiva de la exposición "Amador Montes, Dibujos, Gráfica, Escultura, Pintura y Experiencia Inmersiva": en el MAT hasta el 22 de noviembre de 2026.',
    fotos: imagesIn('img/mapping/amador-montes', /^(?!secuencia-).*\.webp$/i),
    videoDir: 'mapping/amador-montes',
  },
  {
    key: 'museo-memoria-juego-pelota',
    num: '02',
    titulo: 'Juego de pelota',
    meta: 'Museo de la Memoria · JUN 2026',
    desc: 'Registro fotográfico y fílmico de la proyección sobre el juego de pelota.',
    fotos: imagesIn('img/mapping/museo-memoria-juego-pelota', /^(?!secuencia-).*\.webp$/i),
    videoDir: 'mapping/museo-memoria-juego-pelota',
  },
  {
    key: 'museo-memoria-textil',
    num: '03',
    titulo: 'Exposición textil',
    meta: 'Museo de la Memoria · JUN 2026',
    desc: 'Registro fotográfico de la proyección en la muestra de textiles.',
    fotos: imagesIn('img/mapping/museo-memoria-textil', /\.webp$/i),
  },
  {
    key: '500-anos-museo-memoria',
    num: '04',
    titulo: '500 años',
    meta: 'Museo de la Memoria · OCT 2025',
    desc: 'Registro fotográfico de la proyección conmemorativa.',
    fotos: imagesIn('img/mapping/500-anos-museo-memoria', /\.webp$/i),
  },
  {
    key: 'mujeres-artistas-2023',
    num: '05',
    titulo: 'Mujeres artistas',
    meta: 'Fachada del Museo de Arte de Tlaxcala · 2023',
    desc: 'Retratos de mujeres artistas proyectados en la fachada del MAT: el rostro y la arquitectura en una sola imagen.',
    fotos: [
      { src: '/img/mapping/aurora-reyes.webp', nombre: 'Aurora Reyes', nota: 'Mujeres artistas · fachada MAT · 2023' },
      { src: '/img/mapping/carmen-mondragon.webp', nombre: 'Carmen Mondragón', nota: 'Mujeres artistas · fachada MAT · 2023' },
      { src: '/img/mapping/celia-calderon.webp', nombre: 'Celia Calderón', nota: 'Mujeres artistas · fachada MAT · 2023' },
      { src: '/img/mapping/cordelia-sierra.webp', nombre: 'Cordelia Sierra', nota: 'Mujeres artistas · fachada MAT · 2023' },
      { src: '/img/mapping/lilia-carrillo.webp', nombre: 'Lilia Carrillo', nota: 'Mujeres artistas · fachada MAT · 2023' },
      { src: '/img/mapping/maria-izquierdo.webp', nombre: 'María Izquierdo', nota: 'Mujeres artistas · fachada MAT · 2023' },
    ],
  },
];

fs.mkdirSync('public/data', { recursive: true });
fs.writeFileSync('public/data/mapping.json', JSON.stringify({ cinta, proyectos }, null, 2), 'utf8');
console.log('proyectos', proyectos.length);
console.log(proyectos.map((p) => p.key + ':' + p.fotos.length).join(' '));
