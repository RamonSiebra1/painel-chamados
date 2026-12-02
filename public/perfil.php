<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();

if (is_post()) {
    $nome = post('nome');
    $atual = (string)($_POST['senha_atual'] ?? '');
    $nova = (string)($_POST['senha_nova'] ?? '');
    $conf = (string)($_POST['senha_conf'] ?? '');
    $reg = q_one('SELECT senha_hash FROM usuarios WHERE id = :i', ['i' => $u['id']]);
    $erros = [];
    if ($nome === '') $erros[] = 'Informe o nome.';
    $dados = ['nome' => $nome];
    if ($nova !== '' || (int)$u['trocar_senha'] === 1) {
        if (!password_verify($atual, $reg['senha_hash'])) $erros[] = 'Senha atual incorreta.';
        if ($er = validar_senha($nova)) $erros[] = $er;
        if ($nova !== $conf) $erros[] = 'A confirmação não confere.';
        if ($nova !== '' && password_verify($nova, $reg['senha_hash'])) $erros[] = 'A nova senha deve ser diferente da atual.';
        $dados['senha_hash'] = password_hash($nova, PASSWORD_DEFAULT);
        $dados['trocar_senha'] = 0;
    }
    if (!$erros) {
        q_update('usuarios', (int)$u['id'], $dados);
        if (isset($dados['senha_hash'])) {
            renovar_versao_sessao((int)$u['id']);   // encerra as outras sessões abertas
        }
        flash('sucesso', 'Dados atualizados.');
        redirect(isset($dados['senha_hash']) ? 'index.php' : 'perfil.php');
    }
    foreach ($erros as $er) flash('erro', $er);
}

layout_inicio('Meu perfil', '');
?>
<form method="post" class="card form" style="max-width:560px">
  <?= csrf_field() ?>
  <label>Nome<input name="nome" required value="<?= e($u['nome']) ?>"></label>
  <label>E-mail<input value="<?= e($u['email']) ?>" disabled></label>
  <p class="muted pequeno">Perfil: <?= e(PERFIS[$u['perfil']]) ?><?= $u['setor_nome'] ? ' · Setor: ' . e($u['setor_nome']) : '' ?></p>
  <h3>Alterar senha</h3>
  <label>Senha atual<input type="password" name="senha_atual" autocomplete="current-password" <?= (int)$u['trocar_senha'] ? 'required' : '' ?>></label>
  <label>Nova senha <small class="muted">(mín. 8, com letras e números)</small><input type="password" name="senha_nova" minlength="8" autocomplete="new-password" <?= (int)$u['trocar_senha'] ? 'required' : '' ?>></label>
  <label>Confirmar nova senha<input type="password" name="senha_conf" autocomplete="new-password" <?= (int)$u['trocar_senha'] ? 'required' : '' ?>></label>
  <div class="acoes-form"><button class="btn btn-primario">Salvar</button></div>
</form>
<?php layout_fim();
