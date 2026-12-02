<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

if (!db_instalado()) {
    redirect('install.php');
}
migrar_banco();

$token = (string)($_GET['t'] ?? $_POST['t'] ?? '');
$reg = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $reg = q_one('SELECT t.*, u.nome, u.email, u.ativo FROM senha_tokens t JOIN usuarios u ON u.id = t.usuario_id
                   WHERE t.token_hash = :h AND t.usado_em IS NULL AND t.expira_em >= :a',
        ['h' => hash('sha256', $token), 'a' => agora()]);
    if ($reg && (int)$reg['ativo'] !== 1) {
        $reg = null;
    }
}

if ($reg && is_post()) {
    csrf_check();
    $nova = (string)($_POST['senha_nova'] ?? '');
    $conf = (string)($_POST['senha_conf'] ?? '');
    $erro = validar_senha($nova) ?? ($nova !== $conf ? 'A confirmação não confere.' : null);
    if ($erro) {
        flash('erro', $erro);
    } else {
        $uid = (int)$reg['usuario_id'];
        q_update('usuarios', $uid, ['senha_hash' => password_hash($nova, PASSWORD_DEFAULT), 'trocar_senha' => 0]);
        q_update('senha_tokens', (int)$reg['id'], ['usado_em' => agora()]);
        renovar_versao_sessao($uid);   // encerra sessões abertas com a senha antiga
        q('DELETE FROM login_tentativas WHERE ip = :ip', ['ip' => client_ip()]);
        flash('sucesso', 'Senha alterada. Entre com a nova senha.');
        redirect('login.php');
    }
}

layout_simples_inicio('Nova senha');
?>
<h2>Criar nova senha</h2>
<?php if (!$reg): ?>
  <div class="alerta alerta-erro">Este link é inválido, já foi usado ou expirou (vale por 1 hora).</div>
  <a class="btn btn-primario btn-bloco" href="<?= e(url('esqueci.php')) ?>">Pedir um novo link</a>
<?php else: ?>
  <p class="muted pequeno">Usuário: <strong><?= e($reg['email']) ?></strong></p>
  <form method="post" class="form">
    <?= csrf_field() ?><input type="hidden" name="t" value="<?= e($token) ?>">
    <label>Nova senha <small class="muted">(mín. 8, com letras e números)</small><input type="password" name="senha_nova" required minlength="8" autocomplete="new-password" autofocus></label>
    <label>Confirmar nova senha<input type="password" name="senha_conf" required minlength="8" autocomplete="new-password"></label>
    <button class="btn btn-primario btn-bloco">Salvar nova senha</button>
  </form>
<?php endif; ?>
<?php layout_simples_fim();
