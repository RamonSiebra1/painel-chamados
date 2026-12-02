<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();
exigir_perfil($u, 'admin');

$id = (int)get('id', (string)post('id'));
$reg = $id ? q_one('SELECT * FROM usuarios WHERE id = :id', ['id' => $id]) : null;
if ($id && !$reg) {
    redirect('usuarios.php');
}
$setores = q_all('SELECT id, nome, ativo FROM setores ORDER BY nome');
$geridos = $id ? array_map('intval', array_column(q_all('SELECT setor_id FROM gestor_setores WHERE usuario_id = :u', ['u' => $id]), 'setor_id')) : [];

if (is_post()) {
    $nome = post('nome');
    $email = mb_strtolower(post('email'));
    $perfil = post('perfil');
    $setor = (int)post('setor_id') ?: null;
    $ativo = post('ativo') === '1' ? 1 : 0;
    $trocar = post('trocar_senha') === '1' ? 1 : 0;
    $senha = (string)($_POST['senha'] ?? '');
    $novosGeridos = array_map('intval', (array)($_POST['geridos'] ?? []));

    $erros = [];
    if ($nome === '') $erros[] = 'Informe o nome.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $erros[] = 'E-mail inválido.';
    if (!isset(PERFIS[$perfil])) $erros[] = 'Perfil inválido.';
    if (in_array($perfil, ['solicitante', 'gestor'], true) && !$setor) $erros[] = 'Solicitantes e gestores precisam de um setor.';
    $dup = q_val('SELECT id FROM usuarios WHERE email = :e AND id <> :i', ['e' => $email, 'i' => $id]);
    if ($dup) $erros[] = 'Já existe um usuário com este e-mail.';
    if (!$id || $senha !== '') {
        if ($er = validar_senha($senha)) $erros[] = $er;
    }
    if ($id === (int)$u['id'] && ($perfil !== 'admin' || !$ativo)) $erros[] = 'Você não pode remover seu próprio acesso de administrador.';

    if (!$erros) {
        $dados = ['nome' => $nome, 'email' => $email, 'perfil' => $perfil, 'setor_id' => $setor, 'ativo' => $ativo, 'trocar_senha' => $trocar];
        if ($senha !== '') {
            $dados['senha_hash'] = password_hash($senha, PASSWORD_DEFAULT);
        }
        if ($id) {
            q_update('usuarios', $id, $dados);
            if ($senha !== '' || !$ativo) {
                renovar_versao_sessao($id);   // senha redefinida ou usuário desativado: encerra as sessões dele
            }
        } else {
            $dados['criado_em'] = agora();
            $id = q_insert('usuarios', $dados);
        }
        q('DELETE FROM gestor_setores WHERE usuario_id = :u', ['u' => $id]);
        if ($perfil === 'gestor') {
            foreach (array_unique($novosGeridos) as $sid) {
                if ($sid && $sid !== $setor) {
                    q_insert('gestor_setores', ['usuario_id' => $id, 'setor_id' => $sid]);
                }
            }
        }
        flash('sucesso', 'Usuário salvo.');
        redirect('usuarios.php');
    }
    foreach ($erros as $er) flash('erro', $er);
    $reg = array_merge($reg ?? [], ['nome' => $nome, 'email' => $email, 'perfil' => $perfil, 'setor_id' => $setor, 'ativo' => $ativo, 'trocar_senha' => $trocar]);
    $geridos = $novosGeridos;
}

$v = fn($k, $d = '') => $reg[$k] ?? $d;
layout_inicio($id ? 'Editar usuário' : 'Novo usuário', 'usuarios');
?>
<form method="post" class="card form form-largo" data-form-usuario>
  <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
  <div class="grid-2">
    <label>Nome<input name="nome" required value="<?= e($v('nome')) ?>"></label>
    <label>E-mail (login)<input type="email" name="email" required value="<?= e($v('email')) ?>"></label>
    <label>Perfil
      <select name="perfil" required data-perfil>
        <?php foreach (PERFIS as $k => $n): ?><option value="<?= $k ?>" <?= $v('perfil', 'solicitante') === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Setor
      <select name="setor_id">
        <option value="">— Nenhum —</option>
        <?php foreach ($setores as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$v('setor_id') === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['nome']) ?><?= $s['ativo'] ? '' : ' (inativo)' ?></option><?php endforeach; ?>
      </select>
    </label>
  </div>

  <fieldset data-geridos>
    <legend>Setores adicionais em que este gestor aprova orçamentos, homologa e gerencia participantes <small class="muted">(ele vê os chamados de todos os setores)</small></legend>
    <div class="checks">
      <?php foreach ($setores as $s): ?><label class="check"><input type="checkbox" name="geridos[]" value="<?= (int)$s['id'] ?>" <?= in_array((int)$s['id'], $geridos, true) ? 'checked' : '' ?>> <?= e($s['nome']) ?></label><?php endforeach; ?>
    </div>
  </fieldset>

  <div class="grid-2">
    <label><?= $id ? 'Nova senha <small class="muted">(deixe em branco para manter)</small>' : 'Senha' ?>
      <input type="password" name="senha" <?= $id ? '' : 'required' ?> minlength="8" autocomplete="new-password">
    </label>
    <div class="checks checks-coluna">
      <label class="toggle"><input type="checkbox" name="ativo" value="1" <?= (int)$v('ativo', 1) ? 'checked' : '' ?>><span class="toggle-ui"></span> Usuário ativo</label>
      <label class="toggle"><input type="checkbox" name="trocar_senha" value="1" <?= (int)$v('trocar_senha', $id ? 0 : 1) ? 'checked' : '' ?>><span class="toggle-ui"></span> Exigir troca de senha no próximo acesso</label>
    </div>
  </div>
  <div class="acoes-form">
    <a class="btn" href="<?= e(url('usuarios.php')) ?>">Voltar</a>
    <button class="btn btn-primario">Salvar</button>
  </div>
</form>
<?php layout_fim();
