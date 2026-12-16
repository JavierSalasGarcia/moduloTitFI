<?php
declare(strict_types=1);

namespace App\Modules\Consejos;

use App\Core\Audit;
use App\Core\Database;
use App\Modules\Consejos\Services\Html;
use App\Modules\Consejos\Services\Texto;

/**
 * Conducción de las sesiones. Primero el Consejo Académico (se presenta cada caso y se redacta su acuerdo y si se avala o no);
 * después, en otra reunión, el Consejo de Gobierno (se proyecta el caso con el acuerdo del Académico y se redacta el suyo, si se
 * aprueba o no el acuerdo del Académico y una nota adicional). Cada cambio se guarda al momento.
 */
final class SesionController extends ConsejosBase
{
    public function pantalla(string $id, string $consejo): void
    {
        $this->gestor();
        $r = $this->reunion($id);
        $consejo = self::consejo($consejo);
        // Los casos son los mismos para los dos Consejos; en el Académico no salen los que nacieron en el de Gobierno.
        $filas = Database::todas("SELECT a.*, s.id AS sol_id, s.oficio_ruta AS sol_oficio, s.escaneado_ruta AS sol_escaneado FROM consejos_asuntos a LEFT JOIN consejos_solicitudes s ON s.id = a.solicitud_id WHERE a.reunion_id = ?" . ($consejo === 'academico' ? " AND a.origen = 'academico'" : '') . " ORDER BY FIELD(a.grupo, 'profesor', 'alumno', 'general'), a.numero", [(int) $r['id']]);
        $adj = [];
        if ($filas) {
            foreach (Database::todas('SELECT * FROM consejos_adjuntos WHERE asunto_id IN (' . implode(',', array_fill(0, count($filas), '?')) . ") ORDER BY FIELD(tipo, 'oficio', 'anexo'), id", array_map(static fn($f) => (int) $f['id'], $filas)) as $x) {
                $vis = \App\Modules\Consejos\Services\Adjuntos::esVisible((string) $x['extension']);
                $adj[(int) $x['asunto_id']][] = ['etq' => ($x['tipo'] === 'oficio' ? 'Oficio original: ' : 'Anexo: ') . $x['descripcion'], 'url' => url('consejos/adjunto/' . $x['id']) . ($vis ? '?marco=1' : '?descargar=1'), 'vis' => $vis, 'oficio' => $x['tipo'] === 'oficio'];
            }
        }
        $asuntos = array_map(static fn(array $a) => [
            'docs' => array_merge(
                !empty($a['sol_oficio']) ? [['etq' => 'Oficio de la solicitud', 'url' => url('consejos/solicitudes/' . $a['sol_id'] . '/oficio') . '?marco=1', 'vis' => true, 'oficio' => true]] : [],
                !empty($a['sol_escaneado']) ? [['etq' => 'Oficio firmado (escaneado)', 'url' => url('consejos/solicitudes/' . $a['sol_id'] . '/escaneado') . '?marco=1', 'vis' => true, 'oficio' => true]] : [],
                $adj[(int) $a['id']] ?? []
            ),
            'id' => (int) $a['id'], 'clave' => Texto::clave($a['grupo'], (int) $a['numero']), 'grupo' => $a['grupo'], 'origen' => (string) $a['origen'],
            'observacion' => (string) $a['observacion'], 'solicitud' => (string) $a['solicitud_html'], 'antecedentes' => (string) $a['antecedentes_html'],
            'aval' => (string) $a['aval_academico'], 'acuerdoAcademico' => (string) $a['acuerdo_academico'],
            'prep' => ['avala' => (string) ($a['redac_avala'] ?? ''), 'no_avala' => (string) ($a['redac_no_avala'] ?? ''), 'condiciona' => (string) ($a['redac_condiciona'] ?? '')],
            'aprob' => (string) $a['aprob_gobierno'], 'acuerdoGobierno' => (string) $a['acuerdo_gobierno'], 'nota' => (string) $a['nota_gobierno'],
        ], $filas);
        $this->vista('sesion', ['titulo' => 'Consejo ' . ($consejo === 'gobierno' ? 'de Gobierno' : 'Académico'), 'r' => $r, 'consejo' => $consejo, 'asuntos' => $asuntos], 'app');
    }

    /**
     * «Preparar respuestas» del Consejo Académico: todos los casos de la reunión con tres cuadros (se avala, con condición, no se avala)
     * para dejar escrita con calma, antes de la sesión, la redacción de los casos que la requieren. En la sesión basta elegir la decisión.
     */
    public function preparar(string $id): void
    {
        $this->gestor();
        $r = $this->reunion($id);
        $filas = Database::todas("SELECT id, grupo, numero, solicitud_html, antecedentes_html, aval_academico, redac_avala, redac_no_avala, redac_condiciona FROM consejos_asuntos WHERE reunion_id = ? AND origen = 'academico' ORDER BY FIELD(grupo, 'profesor', 'alumno', 'general'), numero", [(int) $r['id']]);
        $casos = array_map(static fn(array $a) => [
            'id' => (int) $a['id'], 'clave' => Texto::clave($a['grupo'], (int) $a['numero']), 'grupo' => $a['grupo'],
            'solicitud' => (string) $a['solicitud_html'], 'antecedentes' => (string) $a['antecedentes_html'],
            'prep' => ['avala' => (string) $a['redac_avala'], 'no_avala' => (string) $a['redac_no_avala'], 'condiciona' => (string) $a['redac_condiciona']],
        ], $filas);
        $this->vista('preparar', ['titulo' => 'Preparar respuestas del Consejo Académico', 'r' => $r, 'casos' => $casos, 'terminada' => !empty($r['academico_fin'])], 'app');
    }

    /** Guarda las redacciones preparadas de un caso (JSON). No modifica el acuerdo definitivo. */
    public function guardarRedacciones(string $id): void
    {
        $this->gestor();
        $a = $this->asunto($id);
        $campos = ['avala' => 'redac_avala', 'no_avala' => 'redac_no_avala', 'condiciona' => 'redac_condiciona'];
        $set = [];
        $params = [];
        foreach ($campos as $k => $col) {
            $v = trim(mb_substr(str_replace("\r", '', $this->post($k)), 0, 6000));
            $set[] = "{$col} = ?";
            $params[] = $v === '' ? null : $v;
        }
        Database::ejecutar('UPDATE consejos_asuntos SET ' . implode(', ', $set) . ' WHERE id = ?', [...$params, (int) $a['id']]);
        Audit::record('consejos::redacciones', 'correcto', Texto::clave($a['grupo'], (int) $a['numero']) . ' reunión #' . $a['reunion_id']);
        $this->json(['ok' => true, 'hora' => date('H:i:s')]);
    }

    public function iniciar(string $id, string $consejo): void
    {
        $this->gestor();
        $r = $this->reunion($id);
        $consejo = self::consejo($consejo);
        $estado = $consejo === 'gobierno' ? 'gobierno' : ($r['estado'] === 'preparacion' ? 'academico' : $r['estado']);
        Database::ejecutar('UPDATE consejos_reuniones SET estado = ? WHERE id = ?', [$estado, (int) $r['id']]);
        Audit::record('consejos::sesion', 'correcto', 'Inicia Consejo ' . $consejo . ' reunión #' . $r['id']);
        redirigir('consejos/reunion/' . $r['id'] . '/sesion/' . $consejo . ($this->post('proyectar') === '1' ? '?proyectar=1' : ''));
    }

    /**
     * Guarda el acuerdo de un caso (JSON). El Consejo cuya sesión ya terminó no se modifica sin reabrirla.
     * Si en la pantalla se editó la redacción del caso, llegan también `solicitud_html` y `antecedentes_html`: se limpian igual que en el formulario.
     */
    public function guardar(string $id): void
    {
        $this->gestor();
        $a = $this->asunto($id);
        $r = $this->reunion((string) $a['reunion_id']);
        $consejo = self::consejo($this->post('consejo'));
        if (!empty($r[$consejo . '_fin'])) {
            $this->json(['ok' => false, 'error' => 'La sesión de este Consejo ya terminó. Reábrela para corregir.'], 409);
        }
        $texto = null;
        if (isset($_POST['solicitud_html'])) {
            if (self::cerrada((int) $r['id'])) {
                $this->json(['ok' => false, 'error' => 'Esta reunión ya tiene el acta firmada y sellada: sus casos quedaron cerrados.'], 409);
            }
            $sol = Html::sinTablasNiListas(Html::limpiar((string) $_POST['solicitud_html']));
            $ant = Html::limpiar((string) ($_POST['antecedentes_html'] ?? ''));
            if (Html::texto($sol) === '') {
                $this->json(['ok' => false, 'error' => 'La solicitud del caso no puede quedar vacía.'], 422);
            }
            $texto = [$sol, $ant, trim(Html::texto($sol) . "\n" . Html::texto($ant))];
        }
        $acuerdo = mb_substr(str_replace("\r", '', $this->post('acuerdo')), 0, 6000);
        if ($consejo === 'academico') {
            $aval = in_array($this->post('decision'), ['pendiente', 'avala', 'no_avala', 'condiciona'], true) ? $this->post('decision') : 'pendiente';
            $cambio = $acuerdo !== (string) $a['acuerdo_academico'] || $aval !== $a['aval_academico'];
            Database::ejecutar('UPDATE consejos_asuntos SET aval_academico = ?, acuerdo_academico = ?, version_acuerdo = version_acuerdo + ? WHERE id = ?', [$aval, $acuerdo, $cambio ? 1 : 0, (int) $a['id']]);
        } else {
            $aprob = in_array($this->post('decision'), ['pendiente', 'aprueba', 'no_aprueba'], true) ? $this->post('decision') : 'pendiente';
            $nota = mb_substr(str_replace("\r", '', $this->post('nota')), 0, 3000);
            $cambio = $acuerdo !== (string) $a['acuerdo_gobierno'] || $aprob !== $a['aprob_gobierno'] || $nota !== (string) $a['nota_gobierno'];
            Database::ejecutar('UPDATE consejos_asuntos SET aprob_gobierno = ?, acuerdo_gobierno = ?, nota_gobierno = ?, version_acuerdo = version_acuerdo + ? WHERE id = ?', [$aprob, $acuerdo, $nota, $cambio ? 1 : 0, (int) $a['id']]);
        }
        if ($cambio) {
            Audit::record('consejos::acuerdo', 'correcto', Texto::clave($a['grupo'], (int) $a['numero']) . ' Consejo ' . $consejo . ' reunión #' . $r['id']);
        }
        if ($texto !== null && ($texto[0] !== (string) $a['solicitud_html'] || $texto[1] !== (string) $a['antecedentes_html'])) {
            Database::ejecutar('UPDATE consejos_asuntos SET solicitud_html = ?, antecedentes_html = ?, texto_busqueda = ? WHERE id = ?', [...$texto, (int) $a['id']]);
            Audit::record('consejos::asunto', 'correcto', 'Actualiza ' . Texto::clave($a['grupo'], (int) $a['numero']) . ' en la sesión del Consejo ' . $consejo . ', reunión #' . $r['id']);
        }
        $this->json(['ok' => true, 'hora' => date('H:i:s')]);
    }

    /** Asienta la terminación de la sesión (fecha y hora). */
    public function terminar(string $id, string $consejo): void
    {
        $this->gestor();
        $r = $this->reunion($id);
        $consejo = self::consejo($consejo);
        $hora = $this->post('hora');
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) {
            flash('error', 'Escribe la hora de terminación (HH:MM).');
            redirigir('consejos/reunion/' . $r['id'] . '/sesion/' . $consejo);
        }
        $fecha = $this->post('fecha');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || date('Y-m-d', strtotime($fecha)) !== $fecha) {
            $fecha = (string) ($r[$consejo . '_fecha'] ?: date('Y-m-d'));
        }
        $estado = $consejo === 'gobierno' ? 'cerrada' : $r['estado'];
        Database::ejecutar("UPDATE consejos_reuniones SET {$consejo}_fin = ?, estado = ? WHERE id = ?", [$fecha . ' ' . $hora . ':00', $estado, (int) $r['id']]);
        Audit::record('consejos::sesion', 'correcto', 'Termina Consejo ' . $consejo . ' reunión #' . $r['id']);
        self::reflejarTitulacion((int) $r['id']);
        flash('exito', 'Sesión del Consejo ' . ($consejo === 'gobierno' ? 'de Gobierno' : 'Académico') . ' terminada a las ' . $hora . ' horas.');
        redirigir('consejos/reunion/' . $r['id']);
    }

    public function reabrir(string $id, string $consejo): void
    {
        $this->gestor();
        $r = $this->reunion($id);
        $consejo = self::consejo($consejo);
        if ($consejo === 'academico' && !empty($r['gobierno_fin'])) {
            flash('error', 'No se puede reabrir el Consejo Académico: el de Gobierno ya terminó. Reabre primero ese.');
            redirigir('consejos/reunion/' . $r['id']);
        }
        $estado = $consejo === 'gobierno' ? 'gobierno' : $r['estado'];
        Database::ejecutar("UPDATE consejos_reuniones SET {$consejo}_fin = NULL, estado = ? WHERE id = ?", [$estado, (int) $r['id']]);
        Audit::record('consejos::sesion', 'correcto', 'Reabre Consejo ' . $consejo . ' reunión #' . $r['id']);
        self::reflejarTitulacion((int) $r['id']);
        flash('exito', 'Sesión reabierta: ya se pueden corregir los acuerdos.');
        redirigir('consejos/reunion/' . $r['id'] . '/sesion/' . $consejo);
    }

    /** Los casos que vienen de un trámite de titulación (coasesoría) reflejan el acuerdo en ese trámite. */
    private static function reflejarTitulacion(int $reunionId): void
    {
        if (class_exists(\App\Modules\Titulacion\Services\Coasesoria::class)) {
            \App\Modules\Titulacion\Services\Coasesoria::desdeReunion($reunionId);
        }
    }

    private static function consejo(string $c): string
    {
        return $c === 'gobierno' ? 'gobierno' : 'academico';
    }
}
