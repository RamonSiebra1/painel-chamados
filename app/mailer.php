<?php
declare(strict_types=1);

/**
 * Envio de e-mail sem dependências externas.
 * - driver 'log'  : grava o e-mail em storage/logs/mail.log (testes)
 * - driver 'smtp' : envia via SMTP autenticado (ex.: smtp.hostinger.com:465 SSL)
 * - driver 'mail' : usa a função mail() do PHP
 */
final class Mailer
{
    /** Mensagem do último erro de envio (usada pela fila) */
    public static string $ultimoErro = '';

    /** @param string[] $destinatarios */
    public static function enviar(array $destinatarios, string $assunto, string $html): bool
    {
        $destinatarios = array_values(array_unique(array_filter(array_map('trim', $destinatarios), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
        if (!$destinatarios) {
            return true;
        }
        $m = cfg('mail', []);
        $driver = $m['driver'] ?? 'log';
        try {
            if ($driver === 'smtp') {
                self::smtp($m, $destinatarios, $assunto, $html);
            } elseif ($driver === 'mail') {
                $headers = self::cabecalhos($m, $assunto, false);
                foreach ($destinatarios as $d) {
                    mail($d, self::assunto($assunto), chunk_split(base64_encode($html)), $headers);
                }
            } else {
                preg_match_all('/href="([^"]+)"/', $html, $links);
                app_log('mail.log', "PARA: " . implode(', ', $destinatarios) . "\nASSUNTO: $assunto\n"
                    . html_entity_decode(strip_tags(str_replace(['<br>', '</p>', '</tr>'], "\n", $html)), ENT_QUOTES, 'UTF-8')
                    . ($links[1] ? "\nLINKS: " . implode(' ', array_map(fn($l) => html_entity_decode($l, ENT_QUOTES, 'UTF-8'), $links[1])) : '')
                    . "\n" . str_repeat('-', 60));
            }
            self::$ultimoErro = '';
            return true;
        } catch (Throwable $e) {
            self::$ultimoErro = $e->getMessage();
            app_log('mail-erros.log', $e->getMessage());
            return false;
        }
    }

    private static function assunto(string $s): string
    {
        return '=?UTF-8?B?' . base64_encode($s) . '?=';
    }

    private static function cabecalhos(array $m, string $assunto, bool $completo): string
    {
        $from = $m['from_email'] ?? 'no-reply@localhost';
        $nome = $m['from_name'] ?? cfg('app_name');
        $dominio = substr(strrchr($from, '@') ?: '@localhost', 1);
        $h = [];
        if ($completo) {
            $h[] = 'Date: ' . date('r');
            $h[] = 'To: ' . self::assunto($nome) . ' <' . $from . '>';
            $h[] = 'Subject: ' . self::assunto($assunto);
        }
        $h[] = 'From: ' . self::assunto($nome) . ' <' . $from . '>';
        $h[] = 'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $dominio . '>';
        $h[] = 'MIME-Version: 1.0';
        $h[] = 'Content-Type: text/html; charset=UTF-8';
        $h[] = 'Content-Transfer-Encoding: base64';
        return implode("\r\n", $h);
    }

    private static function smtp(array $m, array $dest, string $assunto, string $html): void
    {
        $host = $m['host'];
        $port = (int)$m['port'];
        $enc = $m['encryption'] ?? 'ssl';
        $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]]);
        $remote = ($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $fp = @stream_socket_client($remote, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            throw new RuntimeException("SMTP: não conectou em $remote ($errstr)");
        }
        stream_set_timeout($fp, 20);
        $ler = function () use ($fp): string {
            $resp = '';
            while (($linha = fgets($fp, 1024)) !== false) {
                $resp .= $linha;
                if (isset($linha[3]) && $linha[3] === ' ') {
                    break;
                }
            }
            return $resp;
        };
        $cmd = function (string $c, array $ok) use ($fp, $ler): string {
            if ($c !== '') {
                fwrite($fp, $c . "\r\n");
            }
            $r = $ler();
            $code = (int)substr($r, 0, 3);
            if (!in_array($code, $ok, true)) {
                $mostrar = str_starts_with($c, 'AUTH') || strlen($c) > 60 ? '[comando oculto]' : $c;
                throw new RuntimeException("SMTP: resposta inesperada para $mostrar: " . trim($r));
            }
            return $r;
        };
        $ehlo = gethostname() ?: 'localhost';
        $cmd('', [220]);
        $cmd('EHLO ' . $ehlo, [250]);
        if ($enc === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('SMTP: falha no STARTTLS');
            }
            $cmd('EHLO ' . $ehlo, [250]);
        }
        $cmd('AUTH LOGIN', [334]);
        $cmd(base64_encode((string)$m['username']), [334]);
        $cmd(base64_encode((string)$m['password']), [235]);
        $cmd('MAIL FROM:<' . $m['from_email'] . '>', [250]);
        foreach ($dest as $d) {
            $cmd('RCPT TO:<' . $d . '>', [250, 251]);
        }
        $cmd('DATA', [354]);
        $corpo = chunk_split(base64_encode($html), 76, "\r\n");
        $msg = self::cabecalhos($m, $assunto, true) . "\r\n\r\n" . $corpo;
        $cmd($msg . "\r\n.", [250]);
        $cmd('QUIT', [221]);
        fclose($fp);
    }

    /** Modelo HTML padrão dos avisos */
    public static function modelo(string $titulo, string $conteudoHtml, ?string $link = null, string $botao = 'Abrir chamado'): string
    {
        $app = e(cfg('app_name'));
        $btn = $link ? '<p style="margin:24px 0 8px"><a href="' . e($link) . '" style="background:#1f2937;color:#fff;text-decoration:none;padding:11px 20px;border-radius:6px;font-weight:600;display:inline-block">' . e($botao) . '</a></p>' : '';
        return '<!doctype html><html><body style="margin:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1f2937">'
            . '<table width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6;padding:24px 0"><tr><td align="center">'
            . '<table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:8px;border:1px solid #e5e7eb">'
            . '<tr><td style="padding:18px 28px;border-bottom:1px solid #e5e7eb;font-size:13px;color:#6b7280;letter-spacing:.04em;text-transform:uppercase">' . $app . '</td></tr>'
            . '<tr><td style="padding:24px 28px"><h2 style="margin:0 0 14px;font-size:19px">' . e($titulo) . '</h2>'
            . '<div style="font-size:14px;line-height:1.6">' . $conteudoHtml . '</div>' . $btn . '</td></tr>'
            . '<tr><td style="padding:14px 28px;border-top:1px solid #e5e7eb;font-size:12px;color:#9ca3af">Mensagem automática — não responda este e-mail. Desenvolvido por Siebra Tech.</td></tr>'
            . '</table></td></tr></table></body></html>';
    }
}
