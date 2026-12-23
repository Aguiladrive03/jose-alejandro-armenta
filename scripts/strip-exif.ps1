# Limpia metadatos EXIF de las imágenes sin borrarlas.
# Requiere ImageMagick instalado (comando `magick`).
#
# Uso:
#   ./scripts/strip-exif.ps1                # procesa public/img (re-codifica en su lugar)
#   ./scripts/strip-exif.ps1 -Path "ruta"   # procesa otra carpeta
#   ./scripts/strip-exif.ps1 -Backup        # guarda una copia original en /tmp antes de limpiar
#
# Nota: `-strip` re-codifica los JPEG (calidad 94) y elimina EXIF e ICC. Si tus fotos usan
# un perfil de color distinto a sRGB, quítalo para no alterar tonos. La opción más segura
# es quitar los metadatos al exportar desde tu editor (Lightroom/PS: "sin metadatos"),
# y usar este script solo como limpieza puntual.

param(
	[Parameter(Mandatory = $false)]
	[string]$Path = (Join-Path $PSScriptRoot '..\public\img'),
	[switch]$Backup
)

$ErrorActionPreference = 'Stop'
$magick = Get-Command magick -ErrorAction SilentlyContinue
if (-not $magick) { throw 'ImageMagick ("magick") no está instalado.' }

$resolved = (Resolve-Path -LiteralPath $Path).Path
$files = Get-ChildItem -LiteralPath $resolved -Recurse -File -Include *.jpg,*.jpeg
if ($files.Count -eq 0) { Write-Host 'No se encontraron JPEG en la carpeta.'; exit }

if ($Backup) {
	$tmp = Join-Path $env:TEMP ('arm-exif-backup-' + [guid]::NewGuid().ToString('N'))
	New-Item -ItemType Directory -Path $tmp | Out-Null
	Copy-Item -LiteralPath $resolved -Destination $tmp -Recurse -Force
	Write-Host "Copia de respaldo en: $tmp"
}

$processed = 0
foreach ($f in $files) {
	& $magick $f.FullName -strip -quality 94 $f.FullName
	if ($LASTEXITCODE -eq 0) { $processed++ } else { Write-Warning "Falló: $($f.FullName)" }
}
Write-Host "Listo: $processed de $($files.Count) imágenes limpias."