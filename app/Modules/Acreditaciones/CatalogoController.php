<?php
declare(strict_types=1);

namespace App\Modules\Acreditaciones;

use App\Core\{Audit, Auth, Controller, Database, View};

/** Catálogo de comisiones de acreditación: PDF por carrera y página del QR de cada ficha (postulación y comisión). */
final class CatalogoController extends Controller
{
    public function __construct(string $modulo)
    {
        parent::__construct($modulo);
        // Lo ve todo el profesorado; el alumnado no (Seguimiento::puedeEntrar).
        if (!Seguimiento::puedeEntrar()) {
            http_response_code(404);
            View::render('errores/404', ['titulo' => 'Página no encontrada'], 'app');
            exit;
        }
    }

    private function noExiste(): never
    {
        http_response_code(404);
        View::render('errores/404', ['titulo' => 'Página no encontrada'], 'app');
        exit;
    }

    public function index(): void
    {
        $filas = [];
        foreach (Perfiles::programas() as $p) {
            foreach (Seguimiento::perfilesDe($p['id']) as $clave) {
                $filas[] = ['programa' => $p, 'perfil' => Perfiles::uno($clave), 'hay' => (bool) Catalogo::de($clave)];
            }
        }
        $this->vista('catalogo', ['titulo' => 'Catálogo de comisiones de acreditación', 'filas' => $filas, 'anio' => Catalogo::anio()]);
    }

    public function pdf(string $id, string $clave): void
    {
        $programa = Seguimiento::programa((int) $id);
        $perfil = Perfiles::uno($clave);
        if (!$programa || !$perfil || !in_array($clave, Seguimiento::perfilesDe($programa['id']), true) || !Catalogo::de($clave)) {
            $this->noExiste();
        }
        $anio = Catalogo::anio();
        $pdf = Catalogo::pdf($programa, $perfil, $anio);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="Catalogo_acreditacion_' . $anio . '_' . $programa['siglas'] . '_' . $perfil['siglas'] . '.pdf"');
        header('X-Content-Type-Options: nosniff');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }

    /** @return array{0:array,1:int,2:string} ficha del código, año y papel de la sesión en la carrera */
    private function deCodigo(string $codigo): array
    {
        $f = Catalogo::porCodigo($codigo);
        if (!$f) {
            $this->noExiste();
        }
        return [$f, Catalogo::anio(), Seguimiento::papel($f['programa'])];
    }

    public function ficha(string $codigo): void
    {
        [$f, $anio, $papel] = $this->deCodigo($codigo);
        $prog = $f['programa'];
        $clave = $f['perfil']['clave'];
        $num = $f['criterio']['num'];
        $cerrada = Catalogo::cerrada($prog['id'], $clave, $num, $anio);
        $post = Catalogo::postulaciones($prog['id'], $clave, $num, $anio);
        $mia = null;
        foreach ($post as $s) {
            if ((int) $s['usuario_id'] === (int) Auth::id()) {
                $mia = $s;
            }
        }
        $this->vista('ficha', [
            'titulo' => $prog['siglas'] . ' ' . $num . ' · ' . $f['criterio']['nombre'], 'f' => $f, 'anio' => $anio, 'codigo' => strtoupper($codigo), 'cerrada' => $cerrada,
            'gestiona' => Seguimiento::rango($papel) >= 3, 'postulaciones' => $post, 'mia' => $mia,
            'integrantes' => Seguimiento::encargos($prog['id'], $clave, $anio)[$num] ?? [],
            'relacionadas' => $cerrada ? Catalogo::relacionadas($prog, $f['perfil'], $f['ficha'], $anio) : null,
            'participa' => Seguimiento::papel($prog, $clave, $num, $anio) !== '',
        ]);
    }

    public function postular(string $codigo): void
    {
        [$f, $anio] = $this->deCodigo($codigo);
        $aspecto = $this->post('aspecto');
        if (!in_array($aspecto, array_merge([''], $f['criterio']['formatos']), true)) {
            $aspecto = '';
        }
        try {
            if ($this->post('accion') === 'retirar') {
                Database::ejecutar('DELETE FROM acr_postulaciones WHERE programa_id = ? AND perfil = ? AND criterio = ? AND anio = ? AND usuario_id = ? AND estado = "propuesta"', [$f['programa']['id'], $f['perfil']['clave'], $f['criterio']['num'], $anio, Auth::id()]);
                flash('exito', 'Retiraste tu postulación.');
            } else {
                Catalogo::postular($f['programa']['id'], $f['perfil']['clave'], $f['criterio']['num'], $anio, $this->post('papel'), $aspecto);
                Audit::record('acreditaciones.postular', 'correcto', $f['programa']['siglas'] . ' ' . $f['criterio']['num'] . ' ' . $anio);
                \App\Core\PorHacer::avisar((int) (\App\Modules\Metas\Services\Puestos::titular($f['programa']['siglas'])['id'] ?? 0), 'Postulación a una comisión de acreditación', $f['programa']['siglas'] . ', criterio ' . $f['criterio']['num'] . ': alguien se postuló y te toca decidir.', 'acreditaciones/c/' . strtoupper($codigo), 'acreditaciones');
                flash('exito', 'Postulación registrada. La coordinación de la carrera decide la integración de la comisión.');
            }
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('acreditaciones/c/' . strtoupper($codigo));
    }

    public function decidir(string $codigo): void
    {
        [$f, $anio, $papel] = $this->deCodigo($codigo);
        if (Seguimiento::rango($papel) < 3) {
            $this->noExiste();
        }
        $prog = $f['programa'];
        $clave = $f['perfil']['clave'];
        $num = $f['criterio']['num'];
        $accion = $this->post('accion');
        try {
            if ($accion === 'cerrar') {
                Database::ejecutar('INSERT IGNORE INTO acr_cierres (programa_id, perfil, criterio, anio, cerrada_por, cerrada_en) VALUES (?,?,?,?,?,NOW())', [$prog['id'], $clave, $num, $anio, Auth::id()]);
                flash('exito', 'Postulación cerrada. El código de la ficha ahora muestra la comisión y las relacionadas.');
            } elseif ($accion === 'reabrir') {
                Database::ejecutar('DELETE FROM acr_cierres WHERE programa_id = ? AND perfil = ? AND criterio = ? AND anio = ?', [$prog['id'], $clave, $num, $anio]);
                flash('exito', 'Postulación abierta de nuevo.');
            } else {
                $s = Database::una('SELECT * FROM acr_postulaciones WHERE id = ? AND programa_id = ? AND perfil = ? AND criterio = ? AND anio = ?', [(int) $this->post('postulacion_id'), $prog['id'], $clave, $num, $anio]);
                if (!$s) {
                    $this->noExiste();
                }
                if ($accion === 'rechazar') {
                    Database::ejecutar('UPDATE acr_postulaciones SET estado = "rechazada" WHERE id = ?', [$s['id']]);
                    \App\Core\PorHacer::avisar((int) $s['usuario_id'], 'Respuesta a tu postulación', 'La coordinación no integró tu postulación al criterio ' . $num . ' de ' . $prog['siglas'] . '.', 'acreditaciones/c/' . strtoupper($codigo), 'acreditaciones');
                    flash('exito', 'Postulación no aceptada.');
                } else {
                    $como = $accion === 'responsable' ? 'responsable' : 'colaborador';
                    Seguimiento::encargar($prog['id'], $clave, $num, $como === 'responsable' ? '' : (string) $s['aspecto'], (int) $s['usuario_id'], $como, $anio);
                    Database::ejecutar('UPDATE acr_postulaciones SET estado = "aceptada", papel = ? WHERE id = ?', [$como, $s['id']]);
                    \App\Core\PorHacer::avisar((int) $s['usuario_id'], 'Te encargaron un criterio de acreditación', $prog['siglas'] . ', criterio ' . $num . ': aceptaron tu postulación como ' . $como . '.', 'acreditaciones/c/' . strtoupper($codigo), 'acreditaciones');
                    flash('exito', 'Integrante aceptado como ' . $como . '.');
                }
            }
            Audit::record('acreditaciones.comision', 'correcto', $prog['siglas'] . ' ' . $num . ' ' . $anio . ' ' . $accion);
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirigir('acreditaciones/c/' . strtoupper($codigo));
    }
}
