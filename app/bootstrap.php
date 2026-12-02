<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));

/** Requisição feita no próprio computador (testes locais / linha de comando) */
function requisicao_local(): bool
{
    if (PHP_SAPI === 'cli') {
        return true;
    }
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return in_array($ip, ['127.0.0.1', '::1'], true);
}

// Configuração: em produção o config/config.php é OBRIGATÓRIO.
// O modelo (config.example.php) só é usado para testes no próprio computador.
$cfgFile = ROOT . '/config/config.php';
if (!is_file($cfgFile)) {
    if (!requisicao_local()) {
        http_response_code(503);
        header('Content-Type: text/plain; charset=UTF-8');
        exit('Sistema não configurado. Crie o arquivo config/config.php (veja DEPLOY_HOSTINGER.md).');
    }
    $cfgFile = ROOT . '/config/config.example.php';
}
$GLOBALS['CONFIG'] = require $cfgFile;

date_default_timezone_set($GLOBALS['CONFIG']['timezone'] ?? 'America/Sao_Paulo');

// Erros detalhados só aparecem na tela em testes locais com debug ligado.
// Em produção vão sempre para storage/logs/php-error.log.
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', ROOT . '/storage/logs/php-error.log');
ini_set('display_errors', (!empty($GLOBALS['CONFIG']['debug']) && requisicao_local()) ? '1' : '0');

// Sessão segura, guardada numa pasta própria (protegida) e com validade definida
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
define('HTTPS', $https);
define('SESSAO_INATIVIDADE', max(5, (int)($GLOBALS['CONFIG']['sessao_inatividade_min'] ?? 120)) * 60);
define('SESSAO_MAXIMA', max(1, (int)($GLOBALS['CONFIG']['sessao_maxima_horas'] ?? 12)) * 3600);

if (PHP_SAPI !== 'cli') {
    $dirSessoes = ROOT . '/storage/sessions';
    if (!is_dir($dirSessoes)) {
        @mkdir($dirSessoes, 0770, true);
    }
    if (is_dir($dirSessoes) && is_writable($dirSessoes)) {
        session_save_path($dirSessoes);
    }
    ini_set('session.gc_maxlifetime', (string)SESSAO_MAXIMA);
    ini_set('session.use_strict_mode', '1');
    session_name('painelchamados');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    // Cabeçalhos de segurança
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
    if ($https) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/notificacoes.php';
require __DIR__ . '/chamados.php';
require __DIR__ . '/migracoes.php';
require __DIR__ . '/layout.php';
