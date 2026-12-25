from pathlib import Path
from xml.sax.saxutils import escape
from reportlab.lib.pagesizes import A4
from reportlab.lib import colors
from reportlab.lib.units import mm
from reportlab.lib.styles import ParagraphStyle
from reportlab.pdfgen import canvas
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.platypus import Paragraph
from PIL import Image

ROOT = Path(__file__).resolve().parent.parent
OUT = ROOT / 'public' / 'brief-curriculum.pdf'
IMG = ROOT / 'public' / 'img'
LOGO = IMG / 'arm-logo.webp'
RETRATO = IMG / 'retrato.webp'
AUTO = IMG / 'autos' / 'autodromo' / 'DSC_0001.webp'

AMADOR = IMG / 'mapping' / 'amador-montes'
PELOTA = IMG / 'mapping' / 'museo-memoria-juego-pelota'
AMADOR_SEQ1 = AMADOR / 'secuencia-01.webp'
AMADOR_SEQ2 = AMADOR / 'secuencia-02.webp'
AMADOR_1 = AMADOR / 'IMG_20260807_121614_796.webp'
AMADOR_2 = AMADOR / 'IMG_20260807_160227_142.webp'
PELOTA_SEQ1 = PELOTA / 'secuencia-01.webp'
PELOTA_SEQ2 = PELOTA / 'secuencia-02.webp'
PELOTA_1 = PELOTA / 'IMG_20260623_185444_899.webp'
PELOTA_2 = PELOTA / 'IMG_20260624_191319_184.webp'

pdfmetrics.registerFont(TTFont('Sans', str(Path(r'C:\Windows\Fonts\calibri.ttf'))))
pdfmetrics.registerFont(TTFont('Sans-Bold', str(Path(r'C:\Windows\Fonts\calibrib.ttf'))))
pdfmetrics.registerFont(TTFont('Sans-Italic', str(Path(r'C:\Windows\Fonts\calibrii.ttf'))))
pdfmetrics.registerFont(TTFont('Serif', str(Path(r'C:\Windows\Fonts\georgia.ttf'))))
pdfmetrics.registerFont(TTFont('Serif-Bold', str(Path(r'C:\Windows\Fonts\georgiab.ttf'))))

BG = colors.HexColor('#0B0A0D')
SURFACE = colors.HexColor('#151318')
SURFACE2 = colors.HexColor('#1C1820')
LINE = colors.HexColor('#40313B')
TEXT = colors.HexColor('#E8E6E3')
MUTED = colors.HexColor('#A9A3A6')
PRIMARY = colors.HexColor('#B84A63')
SHADE = colors.Color(0.04, 0.03, 0.05, alpha=0.48)
SHADE_SOFT = colors.Color(0.04, 0.03, 0.05, alpha=0.26)

W, H = A4
M = 18 * mm
CW = W - 2 * M

c = canvas.Canvas(str(OUT), pagesize=A4)
c.setTitle('José Alejandro Armenta — Brief curricular')
c.setAuthor('José Alejandro Armenta Águila')
c.setSubject('Trayectoria 2018–2026: fotografía, ilustración, video mapping y museografía')


def rect(x, y, w, h, fill, stroke=None, lw=0.5):
    c.setFillColor(fill)
    c.rect(x, y, w, h, stroke=1 if stroke else 0, fill=1)
    if stroke:
        c.setStrokeColor(stroke)
        c.setLineWidth(lw)
        c.rect(x, y, w, h, stroke=1, fill=0)


def line(x1, y1, x2, y2, color=LINE, lw=0.6):
    c.setStrokeColor(color)
    c.setLineWidth(lw)
    c.line(x1, y1, x2, y2)


def wrap(s, font, size, maxw):
    out, cur = [], ''
    for word in s.split():
        trial = f'{cur} {word}'.strip()
        if pdfmetrics.stringWidth(trial, font, size) <= maxw or not cur:
            cur = trial
        else:
            out.append(cur)
            cur = word
    if cur:
        out.append(cur)
    return out


def text(x, y, s, font='Sans', size=9, color=TEXT, leading=None, align='left', maxw=None):
    c.setFont(font, size)
    c.setFillColor(color)
    lh = leading or size * 1.42
    if maxw is None:
        if align == 'center':
            c.drawCentredString(x, y, s)
        elif align == 'right':
            c.drawRightString(x, y, s)
        else:
            c.drawString(x, y, s)
        return y - lh
    for ln in wrap(s, font, size, maxw):
        if align == 'center':
            c.drawCentredString(x, y, ln)
        elif align == 'right':
            c.drawRightString(x, y, ln)
        else:
            c.drawString(x, y, ln)
        y -= lh
    return y


def image_box(path, x, y, w, h):
    iw, ih = Image.open(path).size
    scale = max(w / iw, h / ih)
    nw, nh = iw * scale, ih * scale
    c.saveState()
    p = c.beginPath()
    p.rect(x, y, w, h)
    c.clipPath(p, stroke=0, fill=0)
    c.drawImage(str(path), x + (w - nw) / 2, y + (h - nh) / 2, nw, nh, mask='auto')
    c.restoreState()


def logo(x, y, height):
    iw, ih = Image.open(LOGO).size
    c.drawImage(str(LOGO), x, y, iw / ih * height, height, mask='auto')


def base_page(section, page):
    c.setFillColor(BG)
    c.rect(0, 0, W, H, stroke=0, fill=1)
    rect(M, H - M - 13 * mm, CW, 13 * mm, SURFACE)
    logo(M + 3 * mm, H - M - 11.5 * mm, 10 * mm)
    text(W - M - 3 * mm, H - M - 8 * mm, section, 'Sans-Bold', 8, PRIMARY, align='right')
    line(M, 14 * mm, W - M, 14 * mm, LINE, 0.5)
    c.setFont('Sans', 7)
    c.setFillColor(MUTED)
    c.drawString(M, 10 * mm, 'JOSÉ ALEJANDRO ARMENTA · BRIEF CURRICULAR')
    c.drawRightString(W - M, 10 * mm, f'{page:02d}')


def section_title(n, title, y):
    c.setFont('Sans-Bold', 8)
    c.setFillColor(PRIMARY)
    c.drawString(M, y, f'{n:02d}')
    c.setFont('Sans-Bold', 12)
    c.setFillColor(TEXT)
    c.drawString(M + 10 * mm, y, title.upper())
    line(M, y - 3 * mm, W - M, y - 3 * mm)
    return y - 10 * mm


def kv(label, value, y, labelw=38 * mm, size=8.8):
    c.setFont('Sans-Bold', size)
    c.setFillColor(TEXT)
    c.drawString(M, y, label.upper())
    yy = text(M + labelw, y, value, 'Sans', size, MUTED, maxw=CW - labelw)
    return yy - 4 * mm


def bullet(label, detail, y, indent=0):
    x = M + indent + 5 * mm
    c.setFillColor(PRIMARY)
    c.circle(M + indent + 1.4 * mm, y + 1 * mm, 1.1 * mm, stroke=0, fill=1)
    style = ParagraphStyle('bullet', fontName='Sans', fontSize=8.6, leading=11.5, textColor=MUTED)
    p = Paragraph(f'<font name="Sans-Bold" color="#E8E6E3">{escape(label)}</font>  {escape(detail)}', style)
    _, h = p.wrap(CW - indent - 5 * mm, 100 * mm)
    p.drawOn(c, x, y - h + 7.5)
    return y - h - 2 * mm


def dated_list(items, y, fontsize=8.4):
    for title, fecha in items:
        yy = y
        c.setFont('Sans', fontsize)
        c.setFillColor(TEXT)
        lines = wrap('· ' + title, 'Sans', fontsize, CW - 36 * mm)
        for ln in lines:
            c.drawString(M, yy, ln)
            yy -= fontsize * 1.62
        c.setFont('Sans-Bold', 7.4)
        c.setFillColor(PRIMARY)
        c.drawRightString(W - M, y, fecha)
        y = yy - 3 * mm
    return y


def photo_band(path, y, h, caption, kicker=None, shade=SHADE):
    image_box(path, M, y - h, CW, h)
    rect(M, y - h, CW, h, shade)
    if kicker:
        text(M + 5 * mm, y - 8 * mm, kicker.upper(), 'Sans-Bold', 7.5, PRIMARY)
    text(M + 5 * mm, y - h + 8 * mm, caption, 'Sans-Bold', 9.5, TEXT, maxw=CW - 10 * mm)
    return y - h - 8 * mm


def thumb_row(items, y, h=45 * mm):
    gap = 5 * mm
    n = len(items)
    tw = (CW - gap * (n - 1)) / n
    for i, (path, label) in enumerate(items):
        x = M + i * (tw + gap)
        image_box(path, x, y - h, tw, h)
        rect(x, y - h, tw, h, SHADE_SOFT)
        text(x + 3 * mm, y - h + 6 * mm, label, 'Sans-Bold', 7.2, TEXT, maxw=tw - 6 * mm)
    return y - h - 10 * mm


# ——— 01 PORTADA ———
c.setFillColor(BG)
c.rect(0, 0, W, H, stroke=0, fill=1)
rect(M, H - M - 14 * mm, CW, 14 * mm, SURFACE)
logo(M + 4 * mm, H - M - 12.5 * mm, 11 * mm)
text(W - M - 4 * mm, H - M - 9 * mm, 'TRAYECTORIA · 2018—2026', 'Sans-Bold', 8, MUTED, align='right')

img_y = H - M - 14 * mm - 108 * mm
rect(M, img_y, CW, 102 * mm, SURFACE2)
image_box(AUTO, M, img_y, CW, 102 * mm)
rect(M, img_y, CW, 102 * mm, colors.Color(0.04, 0.03, 0.05, alpha=0.45))

c.setFont('Sans-Bold', 8)
c.setFillColor(PRIMARY)
c.drawString(M + 8 * mm, img_y + 86 * mm, 'BRIEF CURRICULAR GENERAL · EDICIÓN DICIEMBRE 2026')
text(M + 8 * mm, img_y + 66 * mm, 'JOSÉ ALEJANDRO', 'Serif', 37, TEXT)
text(M + 8 * mm, img_y + 51 * mm, 'ARMENTA ÁGUILA', 'Serif', 37, TEXT)
line(M + 8 * mm, img_y + 45 * mm, M + 94 * mm, img_y + 45 * mm, PRIMARY, 1.2)
text(M + 8 * mm, img_y + 35 * mm, 'Fotografía · Ilustración · Video mapping · Museografía', 'Sans', 10.5, TEXT)

y = img_y - 12 * mm
colw = (CW - 8 * mm) / 2
for x, head, copy in [
    (M, 'EL ARRANQUE', 'Dibujo y fotografía; formación en la Facultad de Diseño, Arte y Arquitectura de la UAT.'),
    (M + colw + 8 * mm, 'EL OFICIO', '29 exposiciones, mappings y series fotográficas construidas entre Tlaxcala y México.'),
]:
    rect(x, y - 42 * mm, colw, 42 * mm, SURFACE, LINE)
    text(x + 5 * mm, y - 10 * mm, head, 'Sans-Bold', 8, PRIMARY)
    text(x + 5 * mm, y - 20 * mm, copy, 'Sans', 8.3, MUTED, maxw=colw - 10 * mm)

y -= 54 * mm
text(M + 5 * mm, y, 'San Lucas Tecopilco, Tlaxcala · +52 241 138 5627', 'Sans', 8.5, TEXT)
text(M + 5 * mm, y - 5 * mm, 'armentaguila033@gmail.com · jose-alejandro-armenta-aguila.genesysarts.com', 'Sans', 8, MUTED)

cover_band_y = 20 * mm
image_box(AMADOR_SEQ2, M, cover_band_y, CW, 48 * mm)
rect(M, cover_band_y, CW, 48 * mm, SHADE)
text(M + 5 * mm, cover_band_y + 40 * mm, 'MAPPING · AMADOR MONTES / JUEGO DE PELOTA', 'Sans-Bold', 7.5, PRIMARY)
text(M + 5 * mm, cover_band_y + 8 * mm, 'Proyección en sala y sobre arquitectura · Tlaxcala, 2026.', 'Sans-Bold', 9, TEXT)

line(M, 14 * mm, W - M, 14 * mm, LINE, 0.5)
c.setFont('Sans', 7); c.setFillColor(MUTED)
c.drawString(M, 10 * mm, 'JOSÉ ALEJANDRO ARMENTA · BRIEF CURRICULAR')
c.drawRightString(W - M, 10 * mm, '01')
c.showPage()

# ——— 02 PERFIL ———
base_page('01 / PERFIL', 2)
y = H - M - 20 * mm
y = section_title(1, 'Perfil', y)
profile = ('Artista visual y fotógrafo mexicano, egresado de la Facultad de Diseño, Arte y Arquitectura de la UAT. '
           'Trabajo entre la fotografía del automóvil, el arte digital y la tecnología: pistas, carretera, naturaleza y vida cotidiana. '
           'Desde 2018 sumo experiencia en proyectos culturales —museografía, montaje, ilustración, animación y web— y desde 2022 en video mapping, '
           'con adaptaciones totales de sala como la de Cholombianos en el Museo de Arte de Tlaxcala (MAT). '
           'En diciembre de 2026 presenté «Memoria Presente» en la Secretaría de Cultura de Tlaxcala con video mapping y montaje electrónico: '
           'Arduino en piezas móviles con sensores de movimiento, iluminación RGB y proyección.')
rect(M, y - 72 * mm, 52 * mm, 72 * mm, SURFACE2, LINE)
image_box(RETRATO, M, y - 72 * mm, 52 * mm, 72 * mm)
y2 = text(M + 60 * mm, y, profile, 'Sans', 9.6, TEXT, leading=15, maxw=CW - 60 * mm)
y = min(y - 72 * mm, y2) - 6 * mm

y = section_title(2, 'Datos esenciales', y)
for label, value in [
    ('Nacimiento', 'Ciudad de México, 2000'),
    ('Ubicación', 'San Lucas Tecopilco, Tlaxcala, México'),
    ('Formación', 'Universidad Autónoma de Tlaxcala · Facultad de Diseño, Arte y Arquitectura (egresado)'),
    ('Idiomas', 'Español nativo · Inglés 70% · Francés 20%'),
    ('Disponibilidad', 'Incorporación inmediata · Respuesta en 24–48 h'),
]:
    y = kv(label, value, y)

y = section_title(3, 'Habilidades', y - 2 * mm)
for label, detail in [
    ('Fotografía', 'composición, luz, barrido de movimiento, documental y retrato.'),
    ('Postproducción', 'edición digital y tratamiento de imagen.'),
    ('Mapping', 'proyección sobre arquitectura y objetos; adaptación de sala.'),
    ('Montaje electrónico', 'Arduino, sensores de movimiento e iluminación RGB.'),
    ('Diseño', 'identidad visual, ilustración y contenido para marcas.'),
    ('Web', 'desarrollo de sitios y plataformas para proyectos culturales.'),
]:
    y = bullet(label, detail, y)

y = photo_band(AMADOR_1, y, 46 * mm, 'Del proceso al resultado: la luz integrada a la obra.', 'AMADOR MONTES · MAT · 2026')
c.showPage()

# ——— 03 EXPERIENCIA ———
base_page('02 / EXPERIENCIA', 3)
y = H - M - 20 * mm
y = section_title(4, 'Experiencia y proyectos', y)
EXP = [
    ('Memoria Presente — Secretaría de Cultura de Tlaxcala', 'dic 2026 — feb 2027',
     'Pieza de video mapping y montaje: programé los Arduino de piezas móviles con detección de movimiento al paso del público y configuré luces RGB en una sala y un proyector en otra. Exposición colectiva de 115 obras, curaduría de Alan Peña Nezahuatl; hasta el 28 de febrero de 2027.'),
    ('Museo de la Memoria del Estado de Tlaxcala', 'sep 2022 — mar 2023',
     'Multimedia: fotografía 360°, video y documental. Curso de fotografía infantil con Lo Hecho en México A.C. y Nikon. Montaje de exposiciones temporales y eventos: Día Naranja, Noches de la Memoria, SEDIF, 6to Coloquio en Artes Visuales y “Pintar el lienzo de Tlaxcala”. Escenografía y escultura para Día de Muertos; atención al público y coordinación con dirección.'),
    ('Palacio de Cultura, La Colmena (Tlaxcala)', 'jun 2021 — nov 2022',
     'Logística del proyecto Inmensidad: recorrido en realidad aumentada. Ilustraciones y desarrollo web para Huehuepedia. Bazar de Economías Creativas (2ª edición): expo-venta y presentaciones artísticas.'),
    ('5to Coloquio Nacional y 3er Internacional de Investigación en Artes Visuales', 'ago 2022 — nov 2022',
     'Identidad gráfica del coloquio: logotipo, flyers y animaciones de transición. Mamparas, montaje audiovisual y transmisión en vivo a redes sociales.'),
    ('La Pincelada del Maestro Desiderio Hernández Xochitiotzin', 'sep 2021 — nov 2021',
     'Plataforma virtual para difusión de la vida y obra del artista tlaxcalteca. Animaciones para propuesta de realidad aumentada sobre obras de Desiderio. Retoque y reestructuración digital de obra seleccionada.'),
    ('Galería Virtual “Expresarte”', 'jun 2020 — dic 2020',
     'Desarrollo y maquetación de página web para expo-venta de material artístico.'),
    ('Arte para Todos — mural comunitario, Apetatitlán', 'ene 2020 — may 2020',
     'Recopilación logística del mural y documentación de máscaras de huehues con el artesano Pedro Reyes.'),
    ('Anhelo, Asilo Niñas de Ocotlán', 'mar 2019 — jun 2019',
     'Actividades didácticas, retrato hiperrealista y animación stop-motion: guion, personajes y cuadro por cuadro.'),
    ('Mi Historia a Través del Lápiz — talavera de San Pablo del Monte', 'oct 2018 — ene 2019',
     'Bocetaje, bodegón a lápiz y registro fotográfico sobre la talavera y sus orígenes.'),
]
for lugar, fecha, puntos in EXP:
    c.setFont('Sans-Bold', 9.2); c.setFillColor(TEXT)
    c.drawString(M, y, lugar)
    c.setFont('Sans-Bold', 7.4); c.setFillColor(PRIMARY)
    c.drawRightString(W - M, y, fecha)
    y = text(M, y - 5 * mm, puntos, 'Sans', 8.6, MUTED, leading=13.2, maxw=CW)
    line(M, y - 1 * mm, W - M, y - 1 * mm, LINE, 0.4)
    y -= 8 * mm

y = section_title(5, 'Proyectos destacados', y - 2 * mm)
for label, detail in [
    ('Cholombianos · MAT', 'Adaptación integral de una sala para video mapping: proyección del interior de un bocho en sus cuatro paredes.'),
    ('Genesis Arts Studio', 'Cofundador. Diseño de identidad, sitios web y contenido para marcas y artistas.'),
    ('Video mapping “D@D@”', 'Constancia de acreditación · 21 h · Archivo Histórico de Tlaxcala / Museo de la Memoria (oct 2022).'),
    ('Huehuepedia / Inmensidad', 'Ilustración, desarrollo web y logística de recorrido en realidad aumentada en La Colmena.'),
]:
    y = bullet(label, detail, y)
c.showPage()

# ——— 04 EXPOSICIONES MAT ———
base_page('03 / MUSEOGRAFÍA', 4)
y = H - M - 20 * mm
y = section_title(6, 'Exposiciones · MAT y Secretaría de Cultura', y)
y = text(M, y, '13 exposiciones en el Museo de Arte de Tlaxcala + 1 en la Secretaría de Cultura de Tlaxcala', 'Sans', 8.8, MUTED, maxw=CW) - 3 * mm
MAT = [
    ('Federico Silva, lucha y fraternidad. El triunfo de la rebeldía', 'MAY—AGO 2023'),
    ('Sembrador de Nubes — Desiderio Hernández Xochitiotzin · video mapping en fachada', 'OCT 2023—ENE 2024'),
    ('Fuera de Lugar — Rodrigo Ímaz', 'ENE—MAR 2024'),
    ('Pensar es Ahora Vol. 2', 'MAR 2024'),
    ('Ojos con los que sueña el color — Antonio Delmar', 'JUL—SEP 2024'),
    ('Sinfonía de Color — Taller Nacional de Tapiz, ENPEG “La Esmeralda”', 'AGO—DIC 2024 · MAR 2025'),
    ('Conoides — Jesús Mayagoitia', 'MAR 2025'),
    ('Tesauro: seis términos de la pintura del siglo XX — Colección BBVA', 'ABR—JUN 2025'),
    ('Sensacional de Diseño Mexicano', 'JUL—SEP 2025'),
    ('El tiempo no es nada, el presente lo es todo. Tlaxcala 500 años', 'OCT 2025—ENE 2026'),
    ('Cholombianos', 'FEB—ABR 2026'),
    ('Crear Imparable', 'MAR—MAY 2026'),
    ('Amador Montes: Dibujos, Gráfica, Escultura, Pintura y Experiencia Inmersiva', 'AGO—NOV 2026'),
]
y = dated_list(MAT, y, 8.4)
y -= 5 * mm
rect(M, y - 2 * mm, CW, 9 * mm, SURFACE, LINE)
c.setFont('Sans-Bold', 9.2); c.setFillColor(TEXT)
c.drawString(M + 3 * mm, y, 'Secretaría de Cultura de Tlaxcala · 01 exposición')
y = dated_list([
    ('Memoria Presente · video mapping y montaje electrónico', 'DIC 2026—FEB 2027'),
], y - 12 * mm, 8.4) - 3 * mm
y = photo_band(AMADOR_SEQ2, y, 62 * mm, 'Amador Montes: experiencia inmersiva en el MAT, agosto—noviembre 2026.', 'MAPPING EN SALA')
c.showPage()

# ——— 05 EXPOSICIONES RESTO + SERIES ———
base_page('03 / MUSEOGRAFÍA', 5)
y = H - M - 20 * mm
y = section_title(7, 'Exposiciones · otros recintos', y)
OTROS = [
    ('Museo de la Memoria · 04 exposiciones', [
        ('Pintar el Lienzo de Tlaxcala', 'DIC 2022—MAR 2023'),
        ('México en una Imagen', 'ENE 2024 · ENE 2025'),
        ('Cruce de Saberes: Talavera de San Pablo del Monte', 'FEB—ABR 2025'),
        ('Ciudad y Memoria', 'OCT 2025'),
    ]),
    ('Pinacoteca del Estado · 08 exposiciones', [
        ('Arte y Resistencia — Colectivo de Fernando Llanos', 'MAR—ABR 2023'),
        ('Cada quien con su Toledo', 'JUN—AGO 2023'),
        ('Universo Interior — Nahum B. Zenil', 'NOV 2023—MAR 2024'),
        ('El Origen del Mal — Valerio Gámez', 'JUN 2024'),
        ('Caldo Tlalpeño — Colectivo Hojarasca', 'NOV 2024—ENE 2025'),
        ('Romper el Agua: Artistas en Atltzayanca', 'MAR—JUL 2025'),
        ('Del barrio, lógicas maricas', 'JUL—SEP 2025'),
        ('Retrospectiva 1966–2026: Teódulo Rómulo, 60 aniversario · MAT y Pinacoteca', 'ABR—JUL 2026'),
    ]),
    ('Casa Tlaxcala (Ciudad de México) · 03 exposiciones', [
        ('Hermenegildo Sosa', '2023—2024'),
        ('La Ciudad de Tlaxcala en Imágenes', 'ENE—FEB 2025'),
        ('Talavera, cruce de saberes', 'ABR 2025'),
    ]),
]
for recinto, items in OTROS:
    rect(M, y - 2 * mm, CW, 9 * mm, SURFACE, LINE)
    c.setFont('Sans-Bold', 9.2); c.setFillColor(TEXT)
    c.drawString(M + 3 * mm, y, recinto)
    y = dated_list(items, y - 12 * mm, 8.2) - 3 * mm

y = section_title(8, 'Series fotográficas', y - 2 * mm)
for label, detail in [
    ('Desfile 15 de Septiembre', '2023 · velocidad, celebración y luz de temporada.'),
    ('Autódromo', '2023—2024 · el auto como motivo y la pista como método.'),
    ('Veracruz — El Fox', '2024 · carretera, pista y vapor en el paisaje.'),
    ('Vida cotidiana', '2025 · lo que pasa cuando nadie posa.'),
]:
    y = kv(label, detail, y, labelw=52 * mm)

y = photo_band(PELOTA_1, y, 38 * mm, 'Museo de la Memoria: la proyección sobre el juego de pelota.', 'VIDEO MAPPING · 2026')
c.showPage()

# ——— 06 MAPPING AMADOR MONTES ———
base_page('04 / VIDEO MAPPING', 6)
y = H - M - 20 * mm
y = section_title(9, 'Video mapping · Amador Montes', y)
y = photo_band(AMADOR_SEQ2, y, 96 * mm,
               'La proyección abraza la pintura: no la tapa, no compite con ella.',
               'AMADOR MONTES · EXPERIENCIA INMERSIVA · MAT · 2026')

y = section_title(10, 'Proceso', y - 4 * mm)
y = text(M, y,
         'Del 4 al 17 de agosto de 2026 ajusté proyección, color y encuadre hasta que la luz se sintió parte de la obra. '
         'La sala se integró a 64 obras del artista oaxaqueño en una experiencia inmersiva presentada en el Museo de Arte de Tlaxcala.',
         'Sans', 9.6, TEXT, leading=15, maxw=CW) - 5 * mm
y = thumb_row([
    (AMADOR_1, 'Calibración · 07 AGO 2026'),
    (AMADOR_2, 'Registro de sala · 07 AGO 2026'),
    (AMADOR_SEQ1, 'Secuencia 01 · 2026'),
], y, 52 * mm)

y = section_title(11, 'Lo que me llevo', y - 2 * mm)
y = text(M, y,
         'Cada exposición pide su propia luz. En Cholombianos adapté una sala completa desde cero; aquí el reto fue dialogar '
         'con la pintura de otro artista sin cubrirla. Ver la sala encendida en la inauguración y a la gente rodeando la proyección '
         'es la mejor parte del oficio.',
         'Serif', 10.5, TEXT, leading=16, maxw=CW)
c.showPage()

# ——— 07 MAPPING JUEGO DE PELOTA ———
base_page('04 / VIDEO MAPPING', 7)
y = H - M - 20 * mm
y = section_title(12, 'Video mapping · Juego de pelota', y)
y = photo_band(PELOTA_SEQ1, y, 96 * mm,
               'Una superficie histórica convertida en imagen en movimiento.',
               'MUSEO DE LA MEMORIA · JUEGO DE PELOTA · 2026')

y = section_title(13, 'Registro', y - 4 * mm)
y = text(M, y,
         'Proyección sobre el juego de pelota en el Museo de la Memoria. Registro fotográfico y fílmico de una pieza donde la arquitectura, '
         'la historia y la luz se cruzan para transformar un espacio en una experiencia.',
         'Sans', 9.6, TEXT, leading=15, maxw=CW) - 5 * mm
y = thumb_row([
    (PELOTA_1, 'Registro · 23 JUN 2026'),
    (PELOTA_2, 'Registro · 24 JUN 2026'),
    (PELOTA_SEQ2, 'Secuencia 02 · 2026'),
], y, 52 * mm)

y = section_title(14, 'Ficha', y - 2 * mm)
for label, detail in [
    ('Recinto', 'Museo de la Memoria del Estado de Tlaxcala.'),
    ('Proyecto', 'Proyección sobre el juego de pelota · 2026.'),
    ('Técnica', 'Video mapping, registro fotográfico y fílmico.'),
    ('Intención', 'Que el lugar cuente su historia con luz, sin perder su escala.'),
]:
    y = kv(label, detail, y)
c.showPage()

# ——— 08 CONTACTO ———
base_page('05 / CONTACTO', 8)
y = H - M - 20 * mm
y = section_title(15, 'Contacto y seguimiento', y)
for label, detail in [
    ('Correo', 'armentaguila033@gmail.com'),
    ('Teléfono', '+52 241 138 5627'),
    ('Portafolio', 'jose-alejandro-armenta-aguila.genesysarts.com'),
    ('Redes', 'Instagram · LinkedIn · Facebook'),
    ('Estado', 'Agenda abierta · Respuesta en 24–48 h · Sesiones desde $1,500 MXN'),
    ('Referencias', 'Académicas y profesionales disponibles a solicitud.'),
]:
    y = kv(label, detail, y, size=9.2)

y = section_title(16, 'Formación y cursos', y - 3 * mm)
for label, detail in [
    ('UAT', 'Facultad de Diseño, Arte y Arquitectura · egresado.'),
    ('Cecyte 25', 'Plantel Tecopilco · certificado de educación media superior.'),
    ('D@D@', 'Video mapping · 21 h · Archivo Histórico de Tlaxcala / Museo de la Memoria.'),
    ('Otros', 'Programación y arte · creación de redes sociales · mantenimiento de cómputo.'),
]:
    y = bullet(label, detail, y)

band_y = y - 70 * mm
image_box(AMADOR_SEQ1, M, band_y, CW, 70 * mm)
rect(M, band_y, CW, 70 * mm, SHADE)
logo(M + 5 * mm, band_y + 8 * mm, 11 * mm)
text(W - M - 5 * mm, band_y + 48 * mm, 'JOSÉ ALEJANDRO ARMENTA ÁGUILA · 2026', 'Sans-Bold', 9, TEXT, align='right')
text(W - M - 5 * mm, band_y + 38 * mm, 'El auto como lienzo · Tlaxcala, México', 'Sans', 8, MUTED, align='right')
text(W - M - 5 * mm, band_y + 16 * mm, 'jose-alejandro-armenta-aguila.genesysarts.com', 'Sans-Bold', 8.5, TEXT, align='right')
c.showPage()

c.save()
print('saved', OUT)
