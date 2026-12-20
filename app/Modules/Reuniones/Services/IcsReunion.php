<?php
declare(strict_types=1);

namespace App\Modules\Reuniones\Services;

final class IcsReunion
{
    /**
     * Enlace que abre en Outlook (web o Teams, cuenta institucional) un evento nuevo ya lleno con el asunto, el horario
     * confirmado, la descripción y el enlace a la reunión en Traza FI. No toca la cuenta de nadie: la persona revisa y guarda.
     * $ruta es relativa al sitio (p. ej. «reuniones/12» o el enlace de invitación del externo).
     */
    public static function enlaceOutlook(array $r, string $ruta): string
    {
        $inicio = date('Y-m-d\TH:i:sP', strtotime($r['fecha_confirmada'] . ' ' . $r['hora_confirmada_inicio']));
        $fin = date('Y-m-d\TH:i:sP', strtotime($r['fecha_confirmada'] . ' ' . $r['hora_confirmada_fin']));
        $sitio = rtrim((string) \App\Core\App::config('app.url_publica', 'https://fingenieria.mx'), '/');
        $cuerpo = trim((string) ($r['descripcion'] ?? ''));
        $cuerpo = ($cuerpo !== '' ? $cuerpo . "\n\n" : '') . 'Reunión en Traza FI: ' . $sitio . '/' . ltrim($ruta, '/');
        return 'https://outlook.office.com/calendar/0/deeplink/compose?' . http_build_query([
            'path' => '/calendar/action/compose', 'rru' => 'addevent',
            'subject' => (string) $r['asunto'], 'startdt' => $inicio, 'enddt' => $fin, 'body' => $cuerpo,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function contenido(array $r): string
    {
        $inicio = gmdate('Ymd\THis\Z', strtotime($r['fecha_confirmada'] . ' ' . $r['hora_confirmada_inicio']));
        $fin = gmdate('Ymd\THis\Z', strtotime($r['fecha_confirmada'] . ' ' . $r['hora_confirmada_fin']));
        $esc = static fn (string $v): string => str_replace(["\\", ';', ',', "\n"], ["\\\\", '\\;', '\\,', '\\n'], $v);
        return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//PlataformaFI//Reuniones//ES\r\nBEGIN:VEVENT\r\nUID:reunion-{$r['id']}@plataforma-fi\r\nDTSTAMP:" . gmdate('Ymd\THis\Z') . "\r\nDTSTART:{$inicio}\r\nDTEND:{$fin}\r\nSUMMARY:" . $esc($r['asunto']) . "\r\nDESCRIPTION:" . $esc((string) ($r['descripcion'] ?? '')) . "\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
    }
}
