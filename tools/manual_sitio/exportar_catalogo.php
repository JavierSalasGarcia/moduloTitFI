<?php
/**
 * Catálogo del menú por rol para los manuales en PDF (docs/MANUAL.md). Se ejecuta en el servidor con el bootstrap cargado:
 *   python tools/subir/subir.py php tools/manual_sitio/exportar_catalogo.php > (lo guarda tools/manual_sitio/generar.py)
 * Sale de los manifiestos de los módulos y de InterfaceUi: grupo del menú, título, ruta, descripción y si la entrada
 * depende de una condición de la persona (cargo, programa, concesión). No lee ni devuelve datos de personas.
 */
$consulta = [];
foreach (\App\Core\ModuleManager::descubrir() as $m) {
    foreach ($m['consulta'] ?? [] as $c) {
        $consulta[(string) $c['ruta']] = trim((string) $c['descripcion']);
    }
}
$salida = ['generado' => date('Y-m-d H:i'), 'grupos' => [], 'roles' => []];
foreach (\App\Core\InterfaceUi::GRUPOS as $nombre => $g) {
    $salida['grupos'][$nombre] = ['etiqueta' => (string) ($g['etiqueta'] ?? $nombre), 'frase' => (string) ($g['frase'] ?? '')];
}
foreach (\App\Core\Roles::TODOS as $rol) {
    $_SESSION['usuario'] = ['id' => 0, 'rol' => $rol, 'email' => '', 'nombre' => '', 'roles_extra' => [], 'programas_profesor' => []];
    $secciones = [];
    foreach (\App\Core\ModuleManager::descubrir() as $m) {
        if (in_array($m['clave'], ['auth'], true)) continue;
        foreach ($m['menu'] as $item) {
            if (!in_array($rol, $item['roles'], true)) continue;
            $item['clave'] = $m['clave'];
            $item['condicional'] = !empty($item['condicion']);
            $item['modulo'] = (string) ($m['nombre'] ?? \App\Core\InterfaceUi::NAMES[$m['clave']] ?? ucfirst((string) $m['clave']));
            $secciones[$item['seccion']]['orden'] = min($secciones[$item['seccion']]['orden'] ?? 999, $item['orden']);
            $secciones[$item['seccion']]['items'][] = $item;
        }
    }
    $menu = [];
    foreach (\App\Core\InterfaceUi::menu($secciones) as $grupo => $g) {
        foreach ($g['items'] as $i) {
            $ruta = (string) $i['ruta'];
            $menu[] = ['grupo' => $grupo, 'titulo' => (string) $i['titulo'], 'ruta' => $ruta, 'clave' => (string) ($i['clave'] ?? ''),
                'modulo' => (string) ($i['modulo'] ?? ''), 'condicional' => !empty($i['condicional']),
                'descripcion' => trim((string) ($consulta[explode('#', $ruta)[0]] ?? $i['descripcion'] ?? '')),
                'centro' => $i['centro'] ?? null, 'rutas_centro' => $i['rutas_centro'] ?? []];
        }
    }
    $salida['roles'][$rol] = $menu;
}
unset($_SESSION['usuario']);
return $salida;
