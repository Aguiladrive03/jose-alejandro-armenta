"""
Regenera public/fonts/icons/material-symbols-outlined.woff2 con SOLO los
iconos usados en el sitio, manteniendo las ligaduras rlig (el HTML usa el
nombre como texto: <span class="material-symbols-outlined">arrow_forward</span>).

Uso:
    python scripts/subset-icons.py

Requiere: pip install fonttools brotli
Si añades un icono nuevo en el sitio, agrega su nombre a ICONOS abajo y vuelve a ejecutar.
"""

import sys
import tempfile
from pathlib import Path

from fontTools import subset
from fontTools.ttLib import TTFont

FUENTE_COMPLETA_URL = (
	"https://raw.githubusercontent.com/google/material-design-icons/master/"
	"variablefont/MaterialSymbolsOutlined%5BFILL%2CGRAD%2Copsz%2Cwght%5D.ttf"
)
ICONOS = [
	'add', 'arrow_back', 'arrow_back_ios', 'arrow_downward', 'arrow_forward',
	'arrow_forward_ios', 'auto_awesome', 'chat_bubble', 'check_circle', 'close',
	'code', 'expand_more', 'fullscreen', 'fullscreen_exit', 'hourglass_top', 'image',
	'local_cafe', 'mail', 'menu', 'movie', 'museum', 'newspaper', 'pan_zoom',
	'picture_as_pdf', 'play_arrow', 'play_circle', 'sell', 'view_in_ar',
]
RAIZ = Path(__file__).resolve().parent.parent


def podar_ligaduras(fuente: TTFont, nombres: list[str]) -> None:
	gsub = fuente['GSUB'].table
	reversa = {}
	for tabla in fuente['cmap'].tables:
		for codigo, glifo in tabla.cmap.items():
			reversa[glifo] = chr(codigo)

	def nombre_de(glifo: str) -> str:
		return reversa.get(glifo, '\0')

	deseados = set(nombres)
	conservadas = 0
	for registro in gsub.FeatureList.FeatureRecord:
		if registro.FeatureTag not in ('rlig', 'rclt', 'liga'):
			continue
		for idx in registro.Feature.LookupListIndex:
			for sub in gsub.LookupList.Lookup[idx].SubTable:
				real = getattr(sub, 'ExtSubTable', sub)
				if not hasattr(real, 'ligatures'):
					continue
				for primero, lista in list(real.ligatures.items()):
					filtrada = []
					for lig in lista:
						palabra = nombre_de(primero) + ''.join(nombre_de(c) for c in lig.Component)
						if palabra in deseados:
							filtrada.append(lig)
							conservadas += 1
					if filtrada:
						real.ligatures[primero] = filtrada
					else:
						del real.ligatures[primero]
	print(f"ligaduras conservadas: {conservadas} / esperadas {len(nombres)}")
	if conservadas < len(nombres):
		sys.exit("ERROR: faltaron ligaduras; revisa la lista ICONOS")


def main() -> None:
	ttf_descargada = Path(tempfile.gettempdir()) / 'opencode' / 'iconsubset' / 'MaterialSymbolsOutlined.ttf'
	if not ttf_descargada.exists():
		import urllib.request
		print("descargando fuente completa (~10 MB)…")
		urllib.request.urlretrieve(FUENTE_COMPLETA_URL, ttf_descargada)

	fuente = TTFont(str(ttf_descargada))
	podar_ligaduras(fuente, ICONOS)

	tmp_ttf = Path(tempfile.mkstemp(suffix='.ttf')[1])
	fuente.save(str(tmp_ttf))

	salida = RAIZ / 'public' / 'fonts' / 'icons' / 'material-symbols-outlined.woff2'
	args = [
		str(tmp_ttf),
		f"--text-file={RAIZ / 'scripts' / 'icons.txt'}",
		"--layout-features=*",
		"--flavor=woff2",
		f"--output-file={salida}",
	]
	subset.main(args)
	print(f"OK -> {salida} ({salida.stat().st_size:,} bytes)")


if __name__ == '__main__':
	main()
