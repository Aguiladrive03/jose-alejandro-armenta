from pathlib import Path
from PIL import Image

ROOT = Path(r'C:\Users\armen\Downloads\Alejandro\astro\public')
BG_IMAGES = [
    '/img/autos/autodromo/DSC_0068.webp',
    '/img/cotidiano/IMG_20250929_112444_563.webp',
    '/img/autos/autodromo/DSC_0001.webp',
    '/img/ilustracion/huehues/huehue-v3.webp',
    '/img/mapping/aurora-reyes.webp',
    '/img/autos/desfile/DSC_8575.webp',
    '/img/autos/veracruz/mus6.webp',
    '/img/cotidiano/IMG_20251113_114714_387.webp',
]
TARGET = 1200
QUALITY = 68

for rel in BG_IMAGES:
    src = ROOT / rel.lstrip('/')
    if not src.exists():
        print('MISS', rel)
        continue
    out = ROOT / 'img' / 'bg' / src.relative_to(ROOT / 'img')
    out.parent.mkdir(parents=True, exist_ok=True)
    im = Image.open(src)
    im.load()
    if im.mode != 'RGB':
        im = im.convert('RGB')
    w, h = im.size
    if w > TARGET:
        nh = round(h * (TARGET / w))
        im = im.resize((TARGET, nh), Image.LANCZOS)
    im.save(out, 'WEBP', quality=QUALITY, method=6)
    print(f'{rel}: {src.stat().st_size//1024}KB -> {out.stat().st_size//1024}KB')