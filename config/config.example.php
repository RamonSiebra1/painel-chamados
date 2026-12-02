<?php
/**
 * CONFIGURAÇÃO DO PAINEL DE CHAMADOS
 *
 * - Para TESTAR no computador: não precisa mexer em nada. Se config/config.php
 *   não existir, o sistema usa este arquivo (SQLite + e-mails gravados em log).
 * - Para PRODUÇÃO (Hostinger): copie este arquivo para config/config.php
 *   e preencha os dados do MySQL e do e-mail. O config.php NÃO vai para o Git.
 */
return [
    // Nome exibido no sistema e nos e-mails
    'app_name' => 'Painel de Chamados Russi',

    // Endereço público (usado nos links dos e-mails), sem barra no final
    'app_url'  => 'http://localhost:8000',

    // Deixe vazio quando o sistema estiver na raiz do (sub)domínio
    'base_path' => '',

    'timezone' => 'America/Sao_Paulo',

    // true = mostra erros detalhados na tela. Só funciona em testes no próprio computador;
    // no servidor os erros vão sempre para storage/logs/php-error.log. Em produção use false.
    'debug' => true,

    // Sessão: sai sozinho após X minutos sem uso e, no máximo, após Y horas
    'sessao_inatividade_min' => 120,
    'sessao_maxima_horas'    => 12,

    // ---------------- BANCO DE DADOS ----------------
    // 'sqlite' para testar localmente | 'mysql' para a Hostinger
    'db' => [
        'driver'   => 'sqlite',
        'sqlite'   => __DIR__ . '/../storage/database.sqlite',
        'host'     => 'localhost',
        'port'     => 3306,
        'database' => 'u000000000_chamados',
        'username' => 'u000000000_chamados',
        'password' => '',
    ],

    // ---------------- E-MAIL ----------------
    // driver: 'log' (grava em storage/logs/mail.log, para testes) | 'smtp' (produção)
    'mail' => [
        'driver'     => 'log',
        'host'       => 'smtp.hostinger.com',
        'port'       => 465,
        'encryption' => 'ssl',          // 'ssl' (porta 465) ou 'tls' (porta 587)
        'username'   => 'chamados@seudominio.com.br',
        'password'   => '',
        'from_email' => 'chamados@seudominio.com.br',
        'from_name'  => 'Painel de Chamados Russi',
    ],

    // ---------------- ANEXOS ----------------
    'upload_dir' => __DIR__ . '/../storage/uploads',
    'upload_ext' => ['pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'xml', 'txt', 'csv', 'xls', 'xlsx', 'doc', 'docx', 'zip', 'rar', 'log', 'json'],
];
