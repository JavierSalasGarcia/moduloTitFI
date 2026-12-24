<?php
declare(strict_types=1);

namespace App\Modules\Titulacion;

use App\Core\Audit;
use App\Core\Auth;
use App\Core\View;
use App\Modules\Titulacion\Services\ReglasExamen;
use RuntimeException;

/**
 * «Periodo y modalidad de exámenes»: página de configuración de Titulación (licenciatura) y de Obtención de grado (posgrado). La ven y
 * la cambian la Subdirección Académica y el área de cada nivel. docs/EXAMENES_PERIODO_Y_MODALIDAD.md.
 */
class ExamenesController extends TitulacionBase
{
    protected const NIVEL = 'licenciatura';
    protected const RUTA = 'titulacion/configuracion/examenes';

    protected function entrar(): void
    {
        $this->privado();
        if (!ReglasExamen::puede(static::NIVEL)) {
            $this->prohibido('Periodo y modalidad de exámenes');
        }
    }

    public function index(): void
    {
        $this->entrar();
        $examenes = [];
        foreach (ReglasExamen::EXAMENES as $k => $nombre) {
            $examenes[$k] = ['nombre' => $nombre, 'general' => ReglasExamen::general(static::NIVEL, $k), 'fundamento' => ReglasExamen::fundamento(static::NIVEL, $k),
                'abierto' => ReglasExamen::abierto(static::NIVEL, $k), 'texto' => ReglasExamen::textoPeriodo(static::NIVEL, $k)] + ReglasExamen::periodo(static::NIVEL, $k);
        }
        View::render('titulacion:examenes', ['titulo' => 'Periodo y modalidad de exámenes', 'moduloActivo' => $this->modulo, 'nivel' => static::NIVEL, 'ruta' => static::RUTA,
            'examenes' => $examenes, 'tramites' => ReglasExamen::tramites(static::NIVEL), 'autorizaciones' => ReglasExamen::autorizaciones(static::NIVEL),
            'vocales' => static::NIVEL === 'posgrado' ? ReglasExamen::vocales() : null]);
    }

    /** Periodo y «en línea para todos» de cada examen. Un campo que no se envía conserva su valor. */
    public function guardar(): void
    {
        $this->entrar();
        $pdo = \App\Core\Database::pdo();
        $pdo->beginTransaction();
        try {
            $res = [];
            foreach (ReglasExamen::EXAMENES as $k => $nombre) {
                $p = ReglasExamen::periodo(static::NIVEL, $k);
                $desde = $this->post($k . '_desde', $p['desde']);
                $hasta = $this->post($k . '_hasta', $p['hasta']);
                ReglasExamen::guardarPeriodo(static::NIVEL, $k, $desde, $hasta);
                $linea = $this->post($k . '_en_linea', ReglasExamen::general(static::NIVEL, $k) ? '1' : '0') === '1';
                ReglasExamen::guardarGeneral(static::NIVEL, $k, $linea);
                $res[] = $nombre . ': ' . ($desde === '' ? 'todo el año' : $desde . ' a ' . $hasta) . ($linea ? ', en línea para todos' : '');
            }
            $pdo->commit();
        } catch (RuntimeException $e) {
            $pdo->rollBack();
            flash('error', $e->getMessage());
            redirigir(static::RUTA);
        }
        Audit::record('examenes::configuracion', 'correcto', ReglasExamen::NIVELES[static::NIVEL] . ' · ' . implode('; ', $res));
        flash('exito', 'Guardado. Aplica a las solicitudes que se envíen desde ahora.');
        redirigir(static::RUTA);
    }

    public function autorizar(): void
    {
        $this->entrar();
        $examen = $this->post('examen');
        try {
            $t = ReglasExamen::autorizar(static::NIVEL, $this->post('folio'), $examen, $this->post('motivo'), Auth::id());
        } catch (RuntimeException $e) {
            flash('error', $e->getMessage());
            redirigir(static::RUTA . '#en-linea');
        }
        $nombre = mb_strtolower(ReglasExamen::EXAMENES[$examen]);
        $this->anotar((int) $t['id'], 'Se habilitó la opción en línea para el ' . $nombre . '.');
        Audit::record('examenes::en_linea', 'correcto', static::NIVEL . ' · ' . $t['folio'] . ' · ' . $examen);
        $this->avisar((int) $t['id'], 'Tu ' . $nombre . ' puede ser en línea', 'Se habilitó la opción «En línea» para el ' . $nombre . ' de tu trámite ' . $t['folio'] . '. Elígela al capturar la fecha y la hora, e indica la plataforma de la reunión.');
        flash('exito', 'Habilitado: ' . $t['nombre'] . ' ya puede elegir «En línea» en su ' . $nombre . '. Se le avisó.');
        redirigir(static::RUTA . '#en-linea');
    }

    public function retirar(string $id): void
    {
        $this->entrar();
        $a = ctype_digit($id) ? ReglasExamen::retirar(static::NIVEL, (int) $id, Auth::id()) : null;
        if ($a === null) {
            $this->noEncontrado();
        }
        $this->anotar((int) $a['tramite_id'], ($a['vocal_correo'] !== null ? 'Se retiró la autorización de ' . $a['vocal_nombre'] . ' para participar a distancia en el ' : 'Se retiró la opción en línea del ') . mb_strtolower(ReglasExamen::EXAMENES[$a['examen']]) . '.');
        Audit::record('examenes::en_linea', 'retirado', static::NIVEL . ' · trámite ' . (int) $a['tramite_id'] . ' · ' . $a['examen']);
        flash('exito', $a['vocal_correo'] !== null ? 'Se retiró la autorización del vocal a distancia. Si las invitaciones ya se emitieron, emítelas otra vez.' : 'Se retiró la opción en línea. Si la solicitud ya se había enviado en línea, no cambia.');
        redirigir(static::RUTA . '#en-linea');
    }

    protected function anotar(int $tramiteId, string $texto): void
    {
        TitulacionRepository::evento($tramiteId, Auth::id(), 'configuracion', $texto);
    }

    protected function avisar(int $tramiteId, string $asunto, string $texto): void
    {
        $t = TitulacionRepository::obtener($tramiteId);
        $para = strtolower(trim((string) ($t['alumno_email'] ?? '')));
        if ($t && filter_var($para, FILTER_VALIDATE_EMAIL)) {
            Services\Correo::enviar($para, (string) ($t['alumno_nombre'] ?? ''), $asunto, $texto, 'Abrir mi trámite', Services\Correo::enlace('titulacion/licenciatura/tramite/' . $tramiteId), 'examen_en_linea', $tramiteId);
        }
    }
}
