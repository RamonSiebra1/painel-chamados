<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();
exigir_perfil($u, 'admin');

$t = get('t', (string)post('t')) === 'tipos' ? 'tipos' : 'setores';
$cfg = [
    'setores' => ['titulo' => 'Setores', 'singular' => 'setor', 'uso' => ['chamados' => 'setor_id', 'usuarios' => 'setor_id']],
    'tipos'   => ['titulo' => 'Tipos de chamado', 'singular' => 'tipo', 'uso' => ['chamados' => 'tipo_id']],
][$t];

if (is_post()) {
    $acao = post('acao');
    $id = (int)post('id');
    $nome = mb_substr(post('nome'), 0, 80);
    if ($acao === 'salvar') {
        if ($nome === '') {
            flash('erro', 'Informe o nome.');
        } elseif (q_val("SELECT id FROM $t WHERE LOWER(nome) = LOWER(:n) AND id <> :i", ['n' => $nome, 'i' => $id])) {
            flash('erro', 'Já existe um cadastro com esse nome.');
        } elseif ($id) {
            q_update($t, $id, ['nome' => $nome]);
            flash('sucesso', 'Atualizado.');
        } else {
            q_insert($t, ['nome' => $nome, 'ativo' => 1]);
            flash('sucesso', ucfirst($cfg['singular']) . ' cadastrado.');
        }
    } elseif ($acao === 'alternar' && $id) {
        q("UPDATE $t SET ativo = CASE WHEN ativo = 1 THEN 0 ELSE 1 END WHERE id = :i", ['i' => $id]);
        flash('sucesso', 'Situação alterada.');
    }
    redirect('cadastros.php?t=' . $t);
}

$rows = q_all("SELECT * FROM $t ORDER BY ativo DESC, nome");
foreach ($rows as &$r) {
    $r['uso'] = (int)q_val('SELECT COUNT(*) FROM chamados WHERE ' . $cfg['uso']['chamados'] . ' = :i', ['i' => $r['id']]);
}
unset($r);

layout_inicio($cfg['titulo'], $t);
?>
<div class="grid-dash">
  <div class="card col-2 sem-padding">
    <table class="tabela">
      <thead><tr><th>Nome</th><th>Chamados</th><th>Situação</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr class="<?= (int)$r['ativo'] ? '' : 'linha-final' ?>">
          <td>
            <form method="post" class="inline-edit">
              <?= csrf_field() ?><input type="hidden" name="t" value="<?= $t ?>"><input type="hidden" name="acao" value="salvar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <input name="nome" value="<?= e($r['nome']) ?>" required maxlength="80"><button class="btn btn-pequeno">Salvar</button>
            </form>
          </td>
          <td><?= $r['uso'] ?></td>
          <td><?= (int)$r['ativo'] ? 'Ativo' : '<span class="muted">Inativo</span>' ?></td>
          <td class="direita">
            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="t" value="<?= $t ?>"><input type="hidden" name="acao" value="alternar"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button class="btn btn-pequeno"><?= (int)$r['ativo'] ? 'Desativar' : 'Reativar' ?></button></form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="card">
    <h3>Novo <?= e($cfg['singular']) ?></h3>
    <form method="post" class="form form-compacto">
      <?= csrf_field() ?><input type="hidden" name="t" value="<?= $t ?>"><input type="hidden" name="acao" value="salvar">
      <label>Nome<input name="nome" required maxlength="80"></label>
      <button class="btn btn-primario">Adicionar</button>
    </form>
    <p class="muted pequeno">Cadastros com chamados não são excluídos, apenas desativados, para preservar o histórico.</p>
  </div>
</div>
<?php layout_fim();
