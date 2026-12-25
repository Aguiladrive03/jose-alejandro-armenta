"""Genera variantes /img/ligeras/<ruta> (800px, q72) de cada webp en /img.
Solo procesa imágenes que el sitio realmente sirve con el srcset de fondo.
"""
from pathlib import Path
from PIL import Image

ROOT = Path(r'C:\Users\armen\Downloads\Alejandro\astro\public')
SRC = ROOT / 'img'
DST = ROOT / 'img' / 'ligeras'
DST.mkdir(exist_ok=True)

TARGET = 800
QUALITY = 72
ok = skip = err = 0
total_before = total_after = 0

for f in sorted(SRC.rglob('*.webp')):
    if f.is_relative_to(DST):
        continue
    rel = f.relative_to(SRC)
    out = DST / rel
    try:
        im = Image.open(f)
        im.load()
    except Exception as e:
        print('ERR open', rel, e)
        err += 1
        continue
    if im.mode != 'RGB' and im.mode != 'RGBA':
        im = im.convert('RGB')
    w, h = im.size
    out.parent.mkdir(parents=True, exist_ok=True)
    if w <= TARGET:
        # ya es pequeña: la copiamos tal cual para que el srcset no dé 404
        out.write_bytes(f.read_bytes())
        skip += 1
        continue
    nw = TARGET
    nh = round(h * (TARGET / w))
    im2 = im.resize((nw, nh), Image.LANCZOS)
    im2.save(out, 'WEBP', quality=QUALITY, method=6)
    before = f.stat().st_size
    after = out.stat().st_size
    total_before += before
    total_after += after
    print(f'{rel}: {before//1024}KB -> {after//1024}KB')
    ok += 1

print(f'\nresized: {ok} | already-small: {skip} | errors: {err}')
print(f'total: {total_before/1e6:.1f}MB -> {total_after/1e6:.1f}MB (ligeras)')