"""Integra los brochures oficiales (un PDF por carrera) en la web.
  - Copia cada PDF a public/api/data/banco-temas/<slug>.pdf (carpeta bloqueada; los entrega api/banco-temas.php)
  - Genera la portada en public/banco/portadas/<slug>.webp
  - Escribe src/data/brochures.json (páginas y peso de cada uno)
Uso, desde tesis-ia/ (cuando marketing entregue brochures nuevos):
  python scripts/banco-temas/brochures.py ../brochures
Requiere: pymupdf y pillow.
"""
import json
import shutil
import sys
from pathlib import Path

import fitz
from PIL import Image

# nombre del archivo recibido -> identificador usado en la web (mismos slugs de api/banco-temas.php)
ARCHIVOS = {
    "administracion-de-empresas": "administracion",
    "contabilidad": "contabilidad",
    "marketing-y-negocios-internacionales": "marketing-negocios-internacionales",
    "ingenieria-civil": "ingenieria-civil",
    "ingenieria-industrial": "ingenieria-industrial",
    "ingenieria-de-sistemas-computo": "ingenieria-sistemas",
    "ingenieria-ambiental": "ingenieria-ambiental",
    "psicologia": "psicologia",
    "medicina-humana": "medicina-humana",
    "enfermeria": "enfermeria",
    "derecho": "derecho",
    "educacion-inicial-primaria": "educacion",
    "ciencias-de-la-comunicacion": "ciencias-comunicacion",
}

origen = Path(sys.argv[1])
raiz = Path(__file__).resolve().parents[2]
pdfs = raiz / "public/api/data/banco-temas"
portadas = raiz / "public/banco/portadas"
pdfs.mkdir(parents=True, exist_ok=True)
portadas.mkdir(parents=True, exist_ok=True)

faltan = [n for n in ARCHIVOS if not (origen / f"brochure-{n}.pdf").is_file()]
if faltan:
    raise SystemExit(f"Faltan brochures en {origen}: {', '.join(faltan)}")

datos = {}
for nombre, slug in ARCHIVOS.items():
    fuente = origen / f"brochure-{nombre}.pdf"
    shutil.copyfile(fuente, pdfs / f"{slug}.pdf")
    with fitz.open(fuente) as d:
        paginas = d.page_count
        pix = d[0].get_pixmap(matrix=fitz.Matrix(480 / d[0].rect.width, 480 / d[0].rect.width), alpha=False)
    img = Image.frombytes("RGB", (pix.width, pix.height), pix.samples)
    img.save(portadas / f"{slug}.webp", "WEBP", quality=80, method=6)
    datos[slug] = {"paginas": paginas, "mb": round(fuente.stat().st_size / 1048576, 1), "ancho": img.width, "alto": img.height}
    print(f"{slug}: {paginas} páginas, {datos[slug]['mb']} MB, portada {(portadas / f'{slug}.webp').stat().st_size // 1024} KB")

(raiz / "src/data/brochures.json").write_text(json.dumps(datos, ensure_ascii=False, indent=1), encoding="utf-8")
