<?php
declare(strict_types=1);

namespace App\Modules\Reuniones\Services;

use App\Core\App;

final class HostingerMailer implements MailerInterface
{
    public function enviar(string $destinatario, string $asunto, string $texto, string $html = ''): bool
    {
        return $this->enviarCompleto([$destinatario], $asunto, $texto, $html);
    }

    /**
     * Envío con varios destinatarios, copia (cc) y adjuntos.
     * @param string[] $para
     * @param string[] $cc
     * @param array<int,array{nombre:string,contenido:string,tipo?:string}> $adjuntos contenido binario (se codifica en base64 aquí)
     */
    public function enviarCompleto(array $para, string $asunto, string $texto, string $html = '', array $adjuntos = [], array $cc = []): bool
    {
        $token = (string) App::config('correo.api_token', '');
        $remitente = (string) App::config('correo.remitente', '');
        $nombre = (string) App::config('correo.nombre_remitente', 'Traza FI');
        $valido = static fn(array $l): array => array_values(array_filter($l, static fn($c) => filter_var($c, FILTER_VALIDATE_EMAIL)));
        $para = $valido($para);
        $cc = array_values(array_diff($valido($cc), $para));
        if (!function_exists('curl_init') || $token === '' || !$para || $remitente === '') return false;

        $mailboxId = $this->mailboxId($token, $remitente);
        if ($mailboxId === null) return false;

        $payload = [
            'to' => $para, 'displayName' => $nombre, 'subject' => $asunto,
            'text' => $texto, 'html' => $html !== '' ? $html : nl2br(htmlspecialchars($texto, ENT_QUOTES, 'UTF-8')),
        ];
        if ($cc) $payload['cc'] = $cc;
        foreach ($adjuntos as $a) {
            $payload['attachments'][] = ['filename' => $a['nombre'], 'content' => base64_encode($a['contenido']), 'contentType' => $a['tipo'] ?? 'application/octet-stream', 'encoding' => 'base64'];
        }
        $ch = curl_init('https://api.mail.hostinger.com/api/v1/mailboxes/' . rawurlencode($mailboxId) . '/send');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 40, CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_HTTPHEADER => ["Authorization: Bearer {$token}", 'Content-Type: application/json']]);
        $response = curl_exec($ch);
        if ($response === false) { curl_close($ch); return false; }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $ok = in_array($status, [200, 204], true);
        if ($ok) \App\Core\CorreoAviso::contar(count($para) + count($cc));
        return $ok;
    }

    /** @var array<string,string> buzón ya consultado en esta petición */
    private static array $buzones = [];

    private function mailboxId(string $token, string $remitente): ?string
    {
        if (isset(self::$buzones[$remitente])) return self::$buzones[$remitente];
        $ch = curl_init('https://api.mail.hostinger.com/api/v1/me');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => ["Authorization: Bearer {$token}", 'Content-Type: application/json']]);
        $response = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($status !== 200 || !$response) return null;
        foreach ((array) (json_decode($response, true)['data']['mailboxes'] ?? []) as $mailbox) {
            if (strcasecmp((string) ($mailbox['address'] ?? ''), $remitente) === 0) return self::$buzones[$remitente] = (string) ($mailbox['resourceId'] ?? '');
        }
        return null;
    }
}
