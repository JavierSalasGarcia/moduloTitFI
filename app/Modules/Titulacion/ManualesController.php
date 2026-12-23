<?php
declare(strict_types=1);

namespace App\Modules\Titulacion;

use App\Core\Audit;
use App\Modules\Titulacion\Services\Manuales;

/**
 * Manuales en PDF de Titulación de licenciatura: la lista y la descarga de cada PDF.
 * No hace falta haber iniciado un trámite; al alumnado se le exige el requisito de semestre (TitulacionAccess::veOpciones).
 */
final class ManualesController extends TitulacionBase
{
    /** Uno por opción para el pasante y uno general por cada otro papel. */
    public function index(): void
    {
        $this->privado();
        $this->exigirOpciones();
        $this->vista('manuales', [
            'titulo' => 'Manuales de titulación',
            'modalidades' => Catalogo::modalidades(),
        ]);
    }

    /**
     * GET /titulacion/manual/{actor}/{opcion}: el PDF como descarga. Los papeles con manual general usan «consolidado»; las
     * direcciones anteriores por papel y opción llevan al manual que las reemplazó.
     */
    public function descargar(string $actor, string $opcion): void
    {
        if ($actor === 'pasante') {
            $this->exigirOpciones();
        }
        $reemplazo = Manuales::reemplazo($actor, $opcion);
        if ($reemplazo !== null) {
            redirigir($reemplazo);
        }
        $ruta = Manuales::archivo($actor, $opcion);   // valida actor y opción contra las listas blancas
        if ($ruta === null) {
            $this->noEncontrado();
        }
        Audit::record('titulacion::manual', 'correcto', $actor . '/' . $opcion);
        self::enviarPdf($ruta, Manuales::nombreArchivo($actor, $opcion));
    }

    private function exigirOpciones(): void
    {
        if (!TitulacionAccess::veOpciones()) {
            $this->prohibido('Manuales antes de ' . TitulacionAccess::SEMESTRE_MINIMO . '.º semestre');
        }
    }

    /** Envía un PDF como adjunto, sin caché, con nombre legible (UTF-8) y respaldo ASCII. */
    public static function enviarPdf(string $ruta, string $nombre): never
    {
        $ascii = preg_replace('/[^A-Za-z0-9._ ()-]+/', '_', strtr($nombre, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', 'ü' => 'u'])) ?: 'manual.pdf';
        header('Cache-Control: no-store, private, max-age=0');
        header('Pragma: no-cache');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
        exit;
    }
}
