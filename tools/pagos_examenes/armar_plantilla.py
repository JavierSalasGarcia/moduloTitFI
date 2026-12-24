"""Arma la plantilla de «Pagos de exámenes» a partir del formato EXEXTIT001 que usa la Subdirección Administrativa.

Uso:  python tools/pagos_examenes/armar_plantilla.py "ruta/formato extras.xlsx"

Deja en app/Modules/Herramientas/plantillas/ el libro sin renglones ni nombres (formato_extras.xlsx) y el escudo recortado
(escudo_uaem.png). El libro conserva estilos, anchos, bordes e imagen; lo que cambia en cada documento queda como marcas
{{…}} que llena App\\Modules\\Herramientas\\PagosExamenesDocs. Requiere Pillow."""
import io, re, sys, zipfile
from pathlib import Path
from PIL import Image

origen = Path(sys.argv[1])
destino = Path(__file__).resolve().parents[2] / 'app/Modules/Herramientas/plantillas'
z = zipfile.ZipFile(origen)
lee = lambda n: z.read(n).decode('utf-8')

compartidas = [''.join(re.findall(r'<t[^>]*>(.*?)</t>', si, re.S)) for si in re.findall(r'<si>(.*?)</si>', lee('xl/sharedStrings.xml'), re.S)]
hoja = lee('xl/worksheets/sheet1.xml')
antes, resto = hoja.split('<sheetData>')
datos, despues = resto.split('</sheetData>')
filas = {int(m.group(1)): m.group(0) for m in re.finditer(r'<row r="(\d+)"[^>]*?(?:/>|>.*?</row>)', datos, re.S)}
ultima = max(n for n, x in filas.items() if '<f>SUM(' in x) - 1          # renglón en blanco antes del subtotal (163)

def enlinea(x):
    return re.sub(r'(<c r="[A-Z]+\d+"[^>]*?) t="s"><v>(\d+)</v>', lambda m: m.group(1) + ' t="inlineStr"><is><t xml:space="preserve">' + compartidas[int(m.group(2))].strip() + '</t></is>', x)

def celda(x, ref, contenido):
    """Sustituye el interior de una celda (queda su estilo) por una marca."""
    patron = r'<c r="%s"( s="\d+")?[^>]*?(?:/>|>.*?</c>)' % ref
    assert re.search(patron, x, re.S), ref
    return re.sub(patron, lambda m: '<c r="%s"%s%s</c>' % (ref, m.group(1) or '', contenido), x, count=1, flags=re.S)

cabeza = ''.join(enlinea(filas[n]) for n in sorted(filas) if n <= 8)
cabeza = celda(cabeza, 'D7', ' t="inlineStr"><is><t>{{PROGRAMA}}</t></is>')
for ref, marca in (('E7', 'CENTRO'), ('F7', 'PROYECTO'), ('G7', 'FECHA'), ('H7', 'FOLIO')):
    cabeza = celda(cabeza, ref, '{{%s}}' % marca)
cabeza = cabeza.replace('{{PROGRAMA}}', '{{PROGRAMA}}')

pie = ''.join(enlinea(filas[n]) for n in sorted(filas) if n >= ultima)
nombres = ultima + 4
for ref, marca in (('B', 'ELABORO'), ('E', 'AUTORIZO'), ('H', 'COTEJO')):
    pie = celda(pie, '%s%d' % (ref, nombres), ' t="inlineStr"><is><t>{{%s}}</t></is>' % marca)
pie = re.sub(r'<f>SUM\(([FG])9:[FG]\d+\)</f><v>[^<]*</v>', r'<f>SUM(\g<1>9:\g<1>{{P0}})</f>', pie)
fusiones = re.search(r'<mergeCells.*?</mergeCells>', despues, re.S).group(0)
def mover(x):
    return re.sub(r'(r="|ref="|:)([A-H]?)(%s)(?=["":])' % '|'.join(str(ultima + k) for k in range(8)), lambda m: m.group(1) + m.group(2) + '{{P%d}}' % (int(m.group(3)) - ultima), x)
pie = mover(pie)
fusiones = mover(re.sub(r'ref="([A-H])(\d+):([A-H])(\d+)"', r'ref="\1\2:\3\4"', fusiones))
fusiones = re.sub(r':([A-H])(%s)"' % '|'.join(str(ultima + k) for k in range(8)), lambda m: ':' + m.group(1) + '{{P%d}}"' % (int(m.group(2)) - ultima), fusiones)

antes = re.sub(r'<dimension ref="[^"]+"/>', '<dimension ref="B3:H{{P6}}"/>', antes)
despues = despues.replace(re.search(r'<mergeCells.*?</mergeCells>', despues, re.S).group(0), fusiones)
despues = re.sub(r'<pageMargins[^>]*/>', '<pageMargins left="0.3" right="0.3" top="0.4" bottom="0.5" header="0.2" footer="0.25"/><pageSetup orientation="landscape" scale="82"{{PRIMERA}}/><headerFooter><oddFooter>&amp;R&amp;8&amp;K808080&amp;P</oddFooter></headerFooter>{{SALTOS}}', despues)
nueva = antes + '<sheetData>' + cabeza + '{{RENGLONES}}' + pie + '</sheetData>' + despues
assert '{{P1}}' in nueva and '{{ELABORO}}' in nueva and 't="s"' not in nueva, 'la plantilla quedó incompleta'

libro = lee('xl/workbook.xml')
libro = libro.replace('</sheets>', '</sheets><definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">Hoja1!$1:$8</definedName></definedNames>')
libro = re.sub(r'<mc:AlternateContent.*?</mc:AlternateContent>', '', libro, flags=re.S)   # trae la carpeta de quien lo guardó
libro = re.sub(r'<calcPr[^>]*/>', '<calcPr calcId="191029" fullCalcOnLoad="1"/>', libro)
tipos = re.sub(r'<Override PartName="/xl/calcChain.xml"[^>]*/>', '', lee('[Content_Types].xml'))
rels = re.sub(r'<Relationship Id="[^"]+" Type="[^"]+calcChain" Target="calcChain.xml"/>', '', lee('xl/_rels/workbook.xml.rels'))
dibujo = re.sub(r'<a:srcRect[^>]*/>', '', lee('xl/drawings/drawing1.xml'))
m = re.search(r'<a:srcRect l="(\d+)" t="(\d+)" r="(\d+)" b="(\d+)"/>', lee('xl/drawings/drawing1.xml'))
im = Image.open(io.BytesIO(z.read('xl/media/image1.png'))).convert('RGB')
w, h = im.size
l, t, r, b = (int(v) / 100000 for v in m.groups())
escudo = im.crop((round(w * l), round(h * t), round(w * (1 - r)), round(h * (1 - b))))
png = io.BytesIO(); escudo.save(png, 'PNG', optimize=True)
(destino / 'escudo_uaem.png').write_bytes(png.getvalue())
nucleo = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"><dc:creator>Traza FI</dc:creator><cp:lastModifiedBy>Traza FI</cp:lastModifiedBy></cp:coreProperties>'
cambios = {'xl/worksheets/sheet1.xml': nueva, 'xl/workbook.xml': libro, '[Content_Types].xml': tipos, 'xl/_rels/workbook.xml.rels': rels, 'xl/drawings/drawing1.xml': dibujo,
           'xl/sharedStrings.xml': '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" count="0" uniqueCount="0"/>', 'docProps/core.xml': nucleo}
with zipfile.ZipFile(destino / 'formato_extras.xlsx', 'w', zipfile.ZIP_DEFLATED) as s:
    for i in z.infolist():
        if i.filename == 'xl/calcChain.xml':
            continue
        if i.filename == 'xl/media/image1.png':
            s.writestr(i.filename, png.getvalue())
        else:
            s.writestr(i.filename, cambios.get(i.filename, z.read(i.filename)))
print('Plantilla lista; renglón en blanco de referencia:', ultima, '· escudo', escudo.size)
