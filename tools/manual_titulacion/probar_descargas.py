"""Prueba las direcciones de los manuales contra el servidor LOCAL: las vigentes descargan un PDF, las anteriores llevan al manual que las
reemplazó y las que nunca existieron responden 404. Entra con las cuentas de semilla_manuales.php y las variables MANUAL_* de lib.py.
Uso: python tools/manual_titulacion/probar_descargas.py"""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from lib import BASE, Sesion, sync_playwright  # noqa: E402

EGR, SIN_TRAMITE = 'marco.ejemplo@alumno.uaemex.mx', 'ruben.ejemplo@alumno.uaemex.mx'
AUX, COO, DIR = 'marisol.ejemplo@uaemex.mx', 'rocio.ejemplo@uaemex.mx', 'dario.ejemplo@uaemex.mx'
LIC, AJENO = 'licenciatura@alumno.uaemex.mx', 'prueba.coordinador.computacion@uaemex.mx'
MODS = ['tesis', 'trabajo_terminal', 'proyecto_terminal', 'articulos']
PAPELES = ['director', 'sinodal', 'coordinacion', 'apoyo_grado', 'supervision']
P = 'posgrado/manual/'
# (cuenta o None, ruta, 'pdf' | 'html' | código | 'a:<ruta de destino>')
CASOS = [(EGR, P + 'egresado/' + m, 'pdf') for m in MODS] + [(EGR, P + a + '/consolidado', 'pdf') for a in PAPELES]
CASOS += [(EGR, f'{P}{a}/{m}', f'a:{P}{a}/consolidado') for a in PAPELES for m in MODS] + [(EGR, P + 'egresado/consolidado', 'a:posgrado/manuales')]
CASOS += [(AUX, P + 'apoyo_grado/consolidado', 'pdf'), (COO, P + 'coordinacion/consolidado', 'pdf'), (DIR, P + 'director/consolidado', 'pdf')]
CASOS += [(EGR, r, 404) for r in (P + 'pasante/tesis', P + 'egresado/egel', P + 'director/egel', P + 'egresado/tesis.pdf', P + 'egresado/..%2fsecretos', 'posgrado/modalidad/egel')]
CASOS += [(c, r, 404) for c in (LIC, AJENO) for r in (P + 'egresado/tesis', P + 'director/tesis', 'posgrado/manuales')]
CASOS += [(None, r, 'a:login') for r in (P + 'egresado/tesis', P + 'director/tesis', 'posgrado/manuales')]
CASOS += [(c, r, 'html') for c in (EGR, SIN_TRAMITE, AUX) for r in ('posgrado', 'posgrado/manuales', 'posgrado/modalidad/articulos')]
# «Mis manuales»: quien ya eligió modalidad ve el suyo; quien no, la lista.
ENLACES = [(EGR, 'posgrado', P + 'egresado/tesis'), (SIN_TRAMITE, 'posgrado', 'posgrado/manuales'), (AUX, 'posgrado/gestion', P + 'apoyo_grado/consolidado'),
           (DIR, 'posgrado/firmas', P + 'director/consolidado')]

# Licenciatura: general por papel y uno por opción solo para el pasante.
T = 'titulacion/manual/'
SIN = ['aprovechamiento', 'egel', 'creditos']
CON = ['articulo', 'ensayo', 'memoria', 'aplicacion', 'autoempleo', 'residencia', 'tesina', 'tesis']
GENERALES = ['asesor', 'coasesor', 'comision_protocolos', 'coordinador_carrera', 'sinodal', 'responsable_titulacion', 'subdirector', 'servicios_escolares']
SIEMPRE = ['responsable_titulacion', 'subdirector', 'servicios_escolares']   # los que también participan sin trabajo escrito
JEF, ASE = 'prueba.jefatura.titulacion@uaemex.mx', 'prueba.asesor@uaemex.mx'
CASOS += [(LIC, T + 'pasante/' + o, 'pdf') for o in SIN + CON] + [(LIC, f'{T}{a}/consolidado', 'pdf') for a in GENERALES]
CASOS += [(LIC, f'{T}{a}/{o}', f'a:{T}{a}/consolidado') for a in GENERALES for o in CON] + [(LIC, f'{T}{a}/{o}', f'a:{T}{a}/consolidado') for a in SIEMPRE for o in SIN]
CASOS += [(LIC, T + 'pasante/consolidado', 'a:titulacion/manuales'), (JEF, T + 'responsable_titulacion/consolidado', 'pdf'), (ASE, T + 'asesor/consolidado', 'pdf')]
CASOS += [(LIC, r, 404) for r in (T + 'asesor/egel', T + 'pasante/articulos', T + 'director/tesis', T + 'pasante/tesis.pdf', T + 'pasante/..%2fsecretos')]
CASOS += [(None, r, 'a:login') for r in (T + 'pasante/tesis', T + 'asesor/tesis', 'titulacion/manuales')]
CASOS += [(LIC, r, 'html') for r in ('titulacion/licenciatura', 'titulacion/manuales', 'titulacion/licenciatura/modalidad/residencia')]
ENLACES += [(LIC, 'titulacion/licenciatura/modalidad/tesis', T + 'pasante/tesis'), (LIC, 'titulacion/manuales', T + 'pasante/residencia'), (LIC, 'titulacion/manuales', T + 'sinodal/consolidado'),
            (ASE, 'titulacion/pendientes', T + 'asesor/consolidado'), (JEF, 'titulacion/pendientes', T + 'responsable_titulacion/consolidado')]


def main():
    fallas = 0
    with sync_playwright() as p:
        ses = {}
        for c in {c for c, *_ in CASOS + ENLACES}:
            ses[c] = Sesion(p, c)
        for c, ruta, esperado in CASOS:
            r = ses[c].pg.context.request.get(BASE + ruta, max_redirects=0)
            tipo, lugar = r.headers.get('content-type', ''), r.headers.get('location', '')
            if esperado == 'pdf':
                ok = r.status == 200 and tipo.startswith('application/pdf') and r.body()[:5] == b'%PDF-'
            elif esperado == 'html':
                ok = r.status == 200 and tipo.startswith('text/html')
            elif isinstance(esperado, int):
                ok = r.status == esperado
            else:
                ok = r.status in (301, 302, 303) and lugar.split('?')[0].rstrip('/').endswith('/' + esperado[2:])
            fallas += not ok
            print('OK ' if ok else 'MAL', (c or 'sin sesión').split('@')[0], ruta, r.status, lugar)
        for c, pagina, destino in ENLACES:
            ses[c].ir(pagina)
            ok = ses[c].pg.locator(f'a[href$="/{destino}"]').count() > 0
            fallas += not ok
            print('OK ' if ok else 'MAL', c.split('@')[0], pagina, 'enlaza', destino)
    print('Fallas:', fallas, 'de', len(CASOS) + len(ENLACES))
    return 1 if fallas else 0


if __name__ == '__main__':
    sys.exit(main())
