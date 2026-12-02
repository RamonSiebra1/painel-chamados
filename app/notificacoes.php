<?php
declare(strict_types=1);

/* ============================================================
 * FILA DE E-MAILS
 * Os avisos são gravados na fila e enviados depois que a página já
 * respondeu ao usuário (a tela não trava esperando o servidor de e-mail).
 * Um agendamento (cron) a cada 5 min reenvia o que tiver falhado.
 * ============================================================ */

const FILA_MAX_TENTATIVAS = 5;

function enfileirar_email(array $destinatarios, string $assunto, string $html): void
{
    $destinatarios = array_values(array_unique(array_filter($destinatarios, fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
    if (!$destinatarios) {
        return;
    }
    q_insert('email_fila', [
        'destinatarios' => json_encode($destinatarios),
        'assunto'       => mb_substr($assunto, 0, 255),
        'html'          => $html,
        'tentativas'    => 0,
        'criado_em'     => agora(),
    ]);
    agendar_envio_fila();
}

/** Processa a fila ao final da requisição, depois de liberar o navegador */
function agendar_envio_fila(): void
{
    static $agendado = false;
    if ($agendado || PHP_SAPI === 'cli') {
        return;
    }
    $agendado = true;
    register_shutdown_function(function (): void {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        ignore_user_abort(true);
        @set_time_limit(90);
        try {
            processar_fila_email(10);
        } catch (Throwable $e) {
            app_log('mail-erros.log', 'Fila: ' . $e->getMessage());
        }
    });
}

/**
 * Envia os e-mails pendentes. Cada item é "reservado" antes do envio,
 * para que dois processos não mandem o mesmo e-mail.
 * @return array{enviados:int, falhas:int}
 */
function processar_fila_email(int $limite = 20): array
{
    $agora = agora();
    $itens = q_all(
        'SELECT * FROM email_fila WHERE enviado_em IS NULL AND tentativas < ' . FILA_MAX_TENTATIVAS . '
            AND (proxima_tentativa IS NULL OR proxima_tentativa <= :a) ORDER BY id LIMIT ' . max(1, $limite),
        ['a' => $agora]
    );
    $r = ['enviados' => 0, 'falhas' => 0];
    foreach ($itens as $it) {
        $tent = (int)$it['tentativas'] + 1;
        $reserva = date('Y-m-d H:i:s', time() + 300 * $tent);   // espera crescente entre tentativas
        $st = q('UPDATE email_fila SET tentativas = :t, proxima_tentativa = :p WHERE id = :i AND tentativas = :t0',
            ['t' => $tent, 'p' => $reserva, 'i' => $it['id'], 't0' => $it['tentativas']]);
        if ($st->rowCount() !== 1) {
            continue;   // outro processo já pegou este item
        }
        $dest = json_decode((string)$it['destinatarios'], true) ?: [];
        if (Mailer::enviar($dest, (string)$it['assunto'], (string)$it['html'])) {
            q_update('email_fila', (int)$it['id'], ['enviado_em' => agora(), 'ultimo_erro' => null]);
            $r['enviados']++;
        } else {
            q_update('email_fila', (int)$it['id'], ['ultimo_erro' => mb_substr(Mailer::$ultimoErro, 0, 1000)]);
            $r['falhas']++;
        }
    }
    // Limpeza eventual: e-mails enviados há mais de 30 dias e avisos lidos há mais de 90 dias
    if (random_int(1, 50) === 1) {
        q('DELETE FROM email_fila WHERE enviado_em IS NOT NULL AND enviado_em < :d', ['d' => date('Y-m-d H:i:s', strtotime('-30 days'))]);
        q('DELETE FROM notificacoes WHERE lida_em IS NOT NULL AND lida_em < :d', ['d' => date('Y-m-d H:i:s', strtotime('-90 days'))]);
    }
    return $r;
}

/** @return array{pendentes:int, falhas:int, ultimo_erro:?string} */
function situacao_fila_email(): array
{
    return [
        'pendentes'   => (int)q_val('SELECT COUNT(*) FROM email_fila WHERE enviado_em IS NULL AND tentativas < ' . FILA_MAX_TENTATIVAS),
        'falhas'      => (int)q_val('SELECT COUNT(*) FROM email_fila WHERE enviado_em IS NULL AND tentativas >= ' . FILA_MAX_TENTATIVAS),
        'ultimo_erro' => q_val('SELECT ultimo_erro FROM email_fila WHERE ultimo_erro IS NOT NULL ORDER BY id DESC LIMIT 1'),
    ];
}

/* ============================================================
 * AVISOS DENTRO DO SISTEMA (sininho)
 * ============================================================ */

function criar_avisos(array $usuarioIds, ?int $chamadoId, string $titulo, string $texto): void
{
    $ag = agora();
    foreach (array_unique(array_map('intval', $usuarioIds)) as $uid) {
        if ($uid <= 0) {
            continue;
        }
        q_insert('notificacoes', [
            'usuario_id' => $uid,
            'chamado_id' => $chamadoId,
            'titulo'     => mb_substr($titulo, 0, 255),
            'texto'      => mb_substr($texto, 0, 600),
            'criado_em'  => $ag,
        ]);
    }
}

function avisos_nao_lidos(int $uid): int
{
    try {
        return (int)q_val('SELECT COUNT(*) FROM notificacoes WHERE usuario_id = :u AND lida_em IS NULL', ['u' => $uid]);
    } catch (Throwable $e) {
        return 0;   // antes da atualização do banco
    }
}

function marcar_avisos_chamado_lidos(int $uid, int $chamadoId): void
{
    q('UPDATE notificacoes SET lida_em = :a WHERE usuario_id = :u AND chamado_id = :c AND lida_em IS NULL',
        ['a' => agora(), 'u' => $uid, 'c' => $chamadoId]);
}

/** Converte o HTML do aviso em texto curto para o sininho */
function texto_do_html(string $html): string
{
    $t = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</tr>'], ' ', $html)), ENT_QUOTES, 'UTF-8');
    return trim((string)preg_replace('/\s+/u', ' ', $t));
}
