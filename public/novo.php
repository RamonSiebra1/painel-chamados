<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();
if (!pode_abrir_chamado($u)) {
    flash('aviso', 'A equipe da Baliza não abre chamados: eles são abertos pela Russi.');
    redirect('chamados.php');
}

// Setores em que o usuário pode abrir chamado
if (tem_perfil($u, 'admin')) {
    $setores = q_all('SELECT id, nome FROM setores WHERE ativo = 1 ORDER BY nome');
} else {
    $ids = setores_do_usuario($u);
    $setores = [];
    foreach ($ids as $sid) {
        $s = q_one('SELECT id, nome FROM setores WHERE id = :id AND ativo = 1', ['id' => $sid]);
        if ($s) {
            $setores[] = $s;
        }
    }
}
$tipos = q_all('SELECT id, nome FROM tipos WHERE ativo = 1 ORDER BY id');

if (is_post()) {
    $titulo = mb_substr(post('titulo'), 0, 160);
    $descricao = post('descricao');
    $tipo = (int)post('tipo_id');
    $setor = (int)post('setor_id');
    $prio = (int)post('prioridade', '3');
    $temData = post('prazo_tipo') === 'definida';
    $data = post('data_limite');

    $erros = [];
    if ($titulo === '') $erros[] = 'Informe o título.';
    if ($descricao === '') $erros[] = 'Descreva a solicitação.';
    if (!in_array($tipo, array_map('intval', array_column($tipos, 'id')), true)) $erros[] = 'Escolha o tipo.';
    if (!in_array($setor, array_map('intval', array_column($setores, 'id')), true)) $erros[] = 'Setor inválido.';
    if (!isset(PRIORIDADES[$prio])) $erros[] = 'Prioridade inválida.';
    if ($temData && (!data_valida($data) || $data < hoje())) $erros[] = 'Informe uma data limite válida (hoje ou depois).';

    if (!$erros) {
        $ag = agora();
        $id = q_insert('chamados', [
            'titulo' => $titulo, 'descricao' => $descricao, 'tipo_id' => $tipo, 'setor_id' => $setor,
            'solicitante_id' => (int)$u['id'], 'responsavel_id' => null, 'prioridade' => $prio,
            'status' => 'aberto', 'data_limite' => $temData ? $data : null,
            'tempo_baliza_seg' => 0, 'aguardando_desde' => $ag, 'criado_em' => $ag, 'atualizado_em' => $ag,
        ]);
        $ev = registrar_evento($id, (int)$u['id'], 'status', 'Chamado aberto.', null, 'aberto');
        [$n, $errosAnexo] = salvar_anexos($id, $ev, (int)$u['id']);
        foreach ($errosAnexo as $ea) {
            flash('aviso', $ea);
        }
        $ch = carregar_chamado($id);
        $corpo = '<p>' . nl2br(e(mb_strimwidth($descricao, 0, 800, '…'))) . '</p>';
        notificar($ch, 'Novo chamado #' . $id . ' – ' . $titulo, $corpo, $u, 'novo');
        flash('sucesso', "Chamado #$id aberto com sucesso.");
        redirect('chamado.php?id=' . $id);
    }
    foreach ($erros as $er) {
        flash('erro', $er);
    }
}

layout_inicio('Novo chamado', 'novo');
if (!$setores): ?>
  <div class="card"><p>Seu usuário ainda não tem um setor atribuído. Peça ao administrador para definir o seu setor.</p></div>
<?php layout_fim(); exit; endif; ?>

<form method="post" enctype="multipart/form-data" class="card form form-largo">
  <?= csrf_field() ?>
  <div class="grid-2">
    <label class="col-2">Título <small class="muted">(resumo curto do problema ou pedido)</small>
      <input name="titulo" maxlength="160" required value="<?= e(post('titulo')) ?>" placeholder="Ex.: Ajustar cálculo da alíquota de CBS na NF-e de saída">
    </label>
    <label>Tipo
      <select name="tipo_id" required>
        <option value="">Selecione…</option>
        <?php foreach ($tipos as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)post('tipo_id') === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['nome']) ?></option><?php endforeach; ?>
      </select>
    </label>
    <label>Setor
      <?php if (count($setores) === 1): ?>
        <input type="hidden" name="setor_id" value="<?= (int)$setores[0]['id'] ?>">
        <input value="<?= e($setores[0]['nome']) ?>" disabled>
      <?php else: ?>
        <select name="setor_id" required>
          <?php foreach ($setores as $s): ?><option value="<?= (int)$s['id'] ?>" <?= ((int)post('setor_id', $u['setor_id']) === (int)$s['id']) ? 'selected' : '' ?>><?= e($s['nome']) ?></option><?php endforeach; ?>
        </select>
      <?php endif; ?>
    </label>
  </div>

  <fieldset>
    <legend>Prioridade</legend>
    <div class="opcoes-prio">
      <?php foreach (PRIORIDADES as $p => $x): ?>
        <label class="opcao-prio prio-borda-<?= $x['classe'] ?>">
          <input type="radio" name="prioridade" value="<?= $p ?>" <?= (int)post('prioridade', '3') === $p ? 'checked' : '' ?>>
          <span><strong><?= e($x['nome']) ?></strong><small><?= e($x['desc']) ?></small></span>
        </label>
      <?php endforeach; ?>
    </div>
  </fieldset>

  <fieldset>
    <legend>Data limite</legend>
    <div class="linha-opcoes" data-prazo>
      <label class="radio"><input type="radio" name="prazo_tipo" value="indefinida" <?= post('prazo_tipo', 'indefinida') !== 'definida' ? 'checked' : '' ?>> Indefinida</label>
      <label class="radio"><input type="radio" name="prazo_tipo" value="definida" <?= post('prazo_tipo') === 'definida' ? 'checked' : '' ?>> Definir data</label>
      <input type="date" name="data_limite" min="<?= hoje() ?>" value="<?= e(post('data_limite')) ?>" data-prazo-data>
    </div>
  </fieldset>

  <label>Descrição detalhada
    <textarea name="descricao" rows="8" required placeholder="O que acontece? Em qual tela? Passo a passo para reproduzir, mensagem de erro, exemplo de nota/pedido…"><?= e(post('descricao')) ?></textarea>
  </label>

  <label>Anexos <small class="muted">(prints, XML, PDF… até <?= fmt_bytes(upload_max_bytes()) ?> cada)</small>
    <input type="file" name="anexos[]" multiple>
  </label>

  <div class="acoes-form">
    <a class="btn" href="<?= e(url('chamados.php')) ?>">Cancelar</a>
    <button class="btn btn-primario">Abrir chamado</button>
  </div>
</form>
<?php layout_fim();
