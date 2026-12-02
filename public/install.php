<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

/**
 * INSTALADOR – cria as tabelas, os cadastros iniciais e o primeiro administrador.
 * Depois de usado, ele se bloqueia sozinho (storage/installed.lock).
 */
$lock = ROOT . '/storage/installed.lock';
$erroConexao = null;
try {
    db();
} catch (Throwable $e) {
    // A mensagem técnica (usuário, host) só aparece em teste local; no servidor vai para o log.
    app_log('php-error.log', 'Instalador – falha de conexão: ' . $e->getMessage());
    $erroConexao = requisicao_local() ? $e->getMessage() : 'Detalhes gravados em storage/logs/php-error.log.';
}

$jaInstalado = is_file($lock) || (!$erroConexao && db_instalado() && (int)q_val('SELECT COUNT(*) FROM usuarios') > 0);

if (!$jaInstalado && !$erroConexao && is_post()) {
    csrf_check();
    $nome = post('nome');
    $email = mb_strtolower(post('email'));
    $senha = (string)($_POST['senha'] ?? '');
    $erro = null;
    if ($nome === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Informe nome e um e-mail válido.';
    } elseif ($e2 = validar_senha($senha)) {
        $erro = $e2;
    }
    if ($erro) {
        flash('erro', $erro);
    } else {
        $schema = file_get_contents(ROOT . '/sql/schema_' . db_driver() . '.sql');
        $schema = preg_replace('/^\s*--.*$/m', '', $schema);
        foreach (array_filter(array_map('trim', explode(';', $schema))) as $sql) {
            db()->exec($sql);
        }
        $ag = agora();
        foreach (['Estoque', 'Fiscal', 'Compras', 'Contas a Pagar', 'Contas a Receber', 'Auditoria'] as $s) {
            if (!q_val('SELECT id FROM setores WHERE nome = :n', ['n' => $s])) {
                q_insert('setores', ['nome' => $s, 'ativo' => 1]);
            }
        }
        foreach (['Correção de bug', 'Melhoria em tela existente', 'Fiscal / Tributário (ex.: CBS/IBS)', 'Nova funcionalidade', 'Relatório', 'Dúvida / Suporte', 'Outros'] as $t) {
            if (!q_val('SELECT id FROM tipos WHERE nome = :n', ['n' => $t])) {
                q_insert('tipos', ['nome' => $t, 'ativo' => 1]);
            }
        }
        $padrao = ['db_versao' => (string)DB_VERSAO, 'email_ativo' => '1', 'email_comentarios' => '1', 'upload_max_mb' => '5'];
        foreach (SLA_PADRAO as $p => $h) {
            $padrao['sla_p' . $p] = (string)$h;
        }
        foreach ($padrao as $k => $v) {
            if (q_val('SELECT COUNT(*) FROM configuracoes WHERE chave = :c', ['c' => $k]) == 0) {
                setting_set($k, $v);
            }
        }
        q_insert('usuarios', [
            'nome' => $nome, 'email' => $email, 'senha_hash' => password_hash($senha, PASSWORD_DEFAULT),
            'perfil' => 'admin', 'setor_id' => null, 'ativo' => 1, 'trocar_senha' => 0, 'criado_em' => $ag,
        ]);
        @file_put_contents($lock, 'Instalado em ' . $ag);
        flash('sucesso', 'Instalação concluída! Entre com o administrador criado. Por segurança, apague o arquivo public/install.php do servidor.');
        redirect('login.php');
    }
}

layout_simples_inicio('Instalação');
?>
<h2>Instalação</h2>
<?php if ($erroConexao): ?>
  <div class="alerta alerta-erro"><strong>Não foi possível conectar ao banco de dados.</strong><br>Confira os dados em <code>config/config.php</code>.<br><small><?= e($erroConexao) ?></small></div>
<?php elseif ($jaInstalado): ?>
  <div class="alerta alerta-aviso">O sistema já está instalado. Por segurança, apague o arquivo <code>public/install.php</code> do servidor.</div>
  <a class="btn btn-primario btn-bloco" href="<?= e(url('login.php')) ?>">Ir para o login</a>
<?php else: ?>
  <p class="muted">Banco: <strong><?= e(strtoupper(db_driver())) ?></strong>. Crie o primeiro administrador do sistema.</p>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <label>Nome<input name="nome" required value="<?= e(post('nome')) ?>"></label>
    <label>E-mail<input type="email" name="email" required value="<?= e(post('email')) ?>"></label>
    <label>Senha <small class="muted">(mín. 8, com letras e números)</small><input type="password" name="senha" required minlength="8"></label>
    <button class="btn btn-primario btn-bloco">Instalar</button>
  </form>
<?php endif; ?>
<?php layout_simples_fim();
