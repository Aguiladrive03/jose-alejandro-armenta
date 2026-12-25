"""Genera webp master (1600px, q84) para cada jpg/png bajo /img que no tenga
webp del mismo basename. Después regenera variantes /img/ligeras (800px q72).
No toca los webp existentes ni light/bg.
"""
from pathlib import Path
from PIL import Image, ImageOps

ROOT = Path(r'C:\Users\armen\Downloads\Alejandro\astro\public\img')
SKIP = {ROOT / 'ligeras', ROOT / 'bg'}

MASTER_W = 1600
MASTER_Q = 84

exts = {'.jpg', '.jpeg', '.png'}
made = skipped = err = 0

for f in sorted(ROOT.rglob('*')):
    if f.is_dir() or f.suffix.lower() not in exts:
        continue
    if any(f.is_relative_to(s) for s in SKIP):
        continue
    base = f.with_suffix('.webp')
    if base.exists():
        skipped += 1
        continue
    try:
        im = Image.open(f)
        im = ImageOps.exif_transpose(im)
        im.load()
        if im.mode not in ('RGB', 'RGBA'):
            im = im.convert('RGB')
        w, h = im.size
        if w > MASTER_W:
            nh = round(h * (MASTER_W / w))
            im = im.resize((MASTER_W, nh), Image.LANCZOS)
        im.save(base, 'WEBP', quality=MASTER_Q, method=6, optimize=True)
        made += 1
        print(f'OK  {f.relative_to(ROOT)}: {w}x{h} -> {base.stat().st_size//1024}KB')
    except Exception as e:
        err += 1
        print('ERR', f, e)

print(f'\nmade={made} skipped(existing webp)={skipped} errors={err}')