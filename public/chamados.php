<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();

$f = [
    'busca'      => get('busca'),
    'situacao'   => get('situacao', 'ativos'),   // ativos | todos | um status específico
    'prioridade' => get('prioridade'),
    'setor'      => get('setor'),
    'tipo'       => get('tipo'),
    'cobranca'   => get('cobranca'),
    'responsavel' => get('responsavel'),
    'atrasados'  => get('atrasados'),
    'meus'       => get('meus'),
];

$params = [];
$where = [vis_where($u, $params)];

if ($f['situacao'] === 'ativos') {
    $where[] = "c.status NOT IN ('concluido','cancelado')";
} elseif (isset(STATUS[$f['situacao']])) {
    $where[] = 'c.status = :st';
    $params['st'] = $f['situacao'];
}
if (isset(PRIORIDADES[(int)$f['prioridade']])) {
    $where[] = 'c.prioridade = :pr';
    $params['pr'] = (int)$f['prioridade'];
}
if ((int)$f['setor']) {
    $where[] = 'c.setor_id = :se';
    $params['se'] = (int)$f['setor'];
}
if ((int)$f['tipo']) {
    $where[] = 'c.tipo_id = :ti';
    $params['ti'] = (int)$f['tipo'];
}
if ($f['cobranca'] === 'indefinida') {
    $where[] = 'c.cobranca IS NULL';
} elseif (isset(COBRANCA[$f['cobranca']])) {
    $where[] = 'c.cobranca = :co';
    $params['co'] = $f['cobranca'];
}
if ($f['responsavel'] === 'nenhum') {
    $where[] = 'c.responsavel_id IS NULL';
} elseif ((int)$f['responsavel']) {
    $where[] = 'c.responsavel_id = :re';
    $params['re'] = (int)$f['responsavel'];
}
if ($f['atrasados'] === '1') {
    $where[] = "c.data_limite IS NOT NULL AND c.data_limite < :hoje AND c.status NOT IN ('concluido','cancelado')";
    $params['hoje'] = hoje();
}
if ($f['meus'] === '1') {
    $where[] = '(c.solicitante_id = :meu1 OR c.responsavel_id = :meu2 OR EXISTS (SELECT 1 FROM chamado_participantes mp WHERE mp.chamado_id = c.id AND mp.usuario_id = :meu3))';
    $params['meu1'] = $params['meu2'] = $params['meu3'] = (int)$u['id'];
}
if ($f['busca'] !== '') {
    if (ctype_digit(ltrim($f['busca'], '#'))) {
        $where[] = 'c.id = :bid';
        $params['bid'] = (int)ltrim($f['busca'], '#');
    } else {
        $where[] = '(c.titulo LIKE :b1 OR c.descricao LIKE :b2)';
        $params['b1'] = $params['b2'] = '%' . $f['busca'] . '%';
    }
}

$w = implode(' AND ', $where);
$porPagina = 25;
$pagina = max(1, (int)get('p', '1'));
$total = (int)q_val("SELECT COUNT(*) FROM chamados c WHERE $w", $params);

$ordem = "CASE WHEN c.status IN ('concluido','cancelado') THEN 1 ELSE 0 END,
          c.prioridade ASC,
          CASE WHEN c.data_limite IS NULL THEN 1 ELSE 0 END, c.data_limite ASC,
          c.criado_em ASC";
$rows = q_all(
    "SELECT c.*, t.nome AS tipo_nome, s.nome AS setor_nome, us.nome AS solicitante_nome, ur.nome AS responsavel_nome
       FROM chamados c
       JOIN tipos t ON t.id = c.tipo_id
       JOIN setores s ON s.id = c.setor_id
       JOIN usuarios us ON us.id = c.solicitante_id
  LEFT JOIN usuarios ur ON ur.id = c.responsavel_id
      WHERE $w ORDER BY $ordem LIMIT $porPagina OFFSET " . (($pagina - 1) * $porPagina),
    $params
);

$setores = q_all('SELECT id, nome FROM setores ORDER BY nome');
$tipos = q_all('SELECT id, nome FROM tipos ORDER BY nome');
$devs = q_all("SELECT id, nome FROM usuarios WHERE perfil IN ('desenvolvedor','admin') ORDER BY nome");

layout_inicio('Chamados', 'chamados');
?>
<form class="filtros card" method="get">
  <input type="search" name="busca" placeholder="Buscar por nº ou texto…" value="<?= e($f['busca']) ?>">
  <select name="situacao">
    <option value="ativos" <?= $f['situacao'] === 'ativos' ? 'selected' : '' ?>>Em andamento</option>
    <option value="todos" <?= $f['situacao'] === 'todos' ? 'selected' : '' ?>>Todos</option>
    <?php foreach (STATUS as $k => $s): ?><option value="<?= $k ?>" <?= $f['situacao'] === $k ? 'selected' : '' ?>><?= e($s['nome']) ?></option><?php endforeach; ?>
  </select>
  <select name="prioridade"><option value="">Prioridade</option><?php foreach (PRIORIDADES as $p => $x): ?><option value="<?= $p ?>" <?= (int)$f['prioridade'] === $p ? 'selected' : '' ?>><?= e($x['nome']) ?></option><?php endforeach; ?></select>
  <select name="setor"><option value="">Setor</option><?php foreach ($setores as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$f['setor'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['nome']) ?></option><?php endforeach; ?></select>
  <select name="tipo"><option value="">Tipo</option><?php foreach ($tipos as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)$f['tipo'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['nome']) ?></option><?php endforeach; ?></select>
  <select name="cobranca"><option value="">Cobrança</option><option value="manutencao" <?= $f['cobranca'] === 'manutencao' ? 'selected' : '' ?>>Manutenção</option><option value="orcamento" <?= $f['cobranca'] === 'orcamento' ? 'selected' : '' ?>>Orçamento</option><option value="misto" <?= $f['cobranca'] === 'misto' ? 'selected' : '' ?>>Manutenção + orçamento</option><option value="indefinida" <?= $f['cobranca'] === 'indefinida' ? 'selected' : '' ?>>A definir</option></select>
  <select name="responsavel"><option value="">Responsável</option><option value="nenhum" <?= $f['responsavel'] === 'nenhum' ? 'selected' : '' ?>>Sem responsável</option><?php foreach ($devs as $d): ?><option value="<?= (int)$d['id'] ?>" <?= (int)$f['responsavel'] === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['nome']) ?></option><?php endforeach; ?></select>
  <label class="check"><input type="checkbox" name="atrasados" value="1" <?= $f['atrasados'] === '1' ? 'checked' : '' ?>> Atrasados</label>
  <label class="check"><input type="checkbox" name="meus" value="1" <?= $f['meus'] === '1' ? 'checked' : '' ?>> Só os meus</label>
  <button class="btn btn-primario">Filtrar</button>
  <a class="btn" href="<?= e(url('chamados.php')) ?>">Limpar</a>
</form>

<div class="card sem-padding">
  <div class="tabela-cab"><strong><?= $total ?></strong> chamado(s) · ordenados por prioridade e data limite <?php if (pode_abrir_chamado($u)): ?><a class="btn btn-primario btn-pequeno" href="<?= e(url('novo.php')) ?>">+ Novo chamado</a><?php endif; ?></div>
  <div class="tabela-scroll">
  <table class="tabela">
    <thead><tr><th>#</th><th>Prioridade</th><th>Chamado</th><th>Setor</th><th>Status</th><th>Responsável</th><th>Data limite</th><th>Tempo c/ Baliza</th><th>Cobrança</th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="9" class="vazio">Nenhum chamado encontrado.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): $sla = sla_info($r); ?>
      <tr class="linha-link <?= eh_final($r['status']) ? 'linha-final' : '' ?>" data-href="<?= e(url('chamado.php?id=' . (int)$r['id'])) ?>">
        <td class="num"><a href="<?= e(url('chamado.php?id=' . (int)$r['id'])) ?>">#<?= (int)$r['id'] ?></a></td>
        <td><?= prioridade_badge((int)$r['prioridade']) ?></td>
        <td class="col-titulo"><strong><?= e($r['titulo']) ?></strong><small class="muted bloco"><?= e($r['tipo_nome']) ?> · <?= e($r['solicitante_nome']) ?> · <?= fmt_data($r['criado_em']) ?></small></td>
        <td><?= e($r['setor_nome']) ?></td>
        <td><?= status_badge($r['status']) ?></td>
        <td><?= e($r['responsavel_nome'] ?? '—') ?></td>
        <td><?= $r['data_limite'] ? fmt_data($r['data_limite']) : '<span class="muted">Indefinida</span>' ?><?= atrasado($r) ? ' <span class="badge badge-atraso">Atrasado</span>' : '' ?></td>
        <td><span class="tempo <?= $sla['classe'] ?>"><?= fmt_duracao($sla['seg']) ?></span></td>
        <td><?= cobranca_curta($r) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <?= paginacao($total, $pagina, $porPagina, array_filter($f, fn($v) => $v !== '')) ?>
</div>
<?php layout_fim();
