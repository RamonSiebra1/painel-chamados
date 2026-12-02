<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();

$params = [];
$w = vis_where($u, $params);
$todos = q_all(
    "SELECT c.id, c.titulo, c.status, c.prioridade, c.data_limite, c.tempo_baliza_seg, c.aguardando_desde,
            c.criado_em, c.concluido_em, c.primeira_resposta_em, c.cobranca, c.orc_valor, c.orc_status, c.orc_decidido_em, c.orc_pendente_valor,
            c.setor_id, s.nome AS setor_nome, t.nome AS tipo_nome, ur.nome AS responsavel_nome
       FROM chamados c
       JOIN setores s ON s.id = c.setor_id
       JOIN tipos t ON t.id = c.tipo_id
  LEFT JOIN usuarios ur ON ur.id = c.responsavel_id
      WHERE $w",
    $params
);

$inicioMes = date('Y-m-01 00:00:00');
$ha30 = date('Y-m-d H:i:s', strtotime('-30 days'));

$k = ['ativos' => 0, 'criticos' => 0, 'atrasados' => 0, 'sla' => 0, 'aprov' => 0, 'aprov_valor' => 0.0,
      'teste' => 0, 'com_baliza' => 0, 'concl_mes' => 0, 'orc_mes' => 0.0, 'sem_resp' => 0];
$porStatus = array_fill_keys(array_keys(STATUS), 0);
$porPrio = array_fill_keys(array_keys(PRIORIDADES), 0);
$porSetor = [];
$temposConcl = [];
$primeiras = [];
$fila = [];

foreach ($todos as $c) {
    $final = eh_final($c['status']);
    if (!$final) {
        $k['ativos']++;
        $porStatus[$c['status']]++;
        $porPrio[(int)$c['prioridade']]++;
        $porSetor[$c['setor_nome']] = ($porSetor[$c['setor_nome']] ?? 0) + 1;
        if ((int)$c['prioridade'] <= 2) $k['criticos']++;
        if (atrasado($c)) $k['atrasados']++;
        if (sla_info($c)['estourado']) $k['sla']++;
        if ($c['status'] === 'aguardando_aprovacao') { $k['aprov']++; $k['aprov_valor'] += (float)$c['orc_pendente_valor']; }
        if ($c['status'] === 'em_teste') $k['teste']++;
        if ((STATUS[$c['status']]['com'] ?? '') === 'baliza') $k['com_baliza']++;
        if (empty($c['primeira_resposta_em'])) $k['sem_resp']++;
        $fila[] = $c;
    }
    if ($c['status'] === 'concluido' && $c['concluido_em'] >= $inicioMes) $k['concl_mes']++;
    if ($c['status'] === 'concluido' && $c['concluido_em'] >= $ha30) $temposConcl[] = tempo_baliza($c);
    if ($c['primeira_resposta_em'] && $c['criado_em'] >= $ha30) $primeiras[] = strtotime($c['primeira_resposta_em']) - strtotime($c['criado_em']);
}
$fechMes = fechamento_periodo($u, $inicioMes, date('Y-m-t 23:59:59'));
$faturar = a_faturar($u);
$medio = $temposConcl ? (int)(array_sum($temposConcl) / count($temposConcl)) : null;
$medio1 = $primeiras ? (int)(array_sum($primeiras) / count($primeiras)) : null;

usort($fila, function ($a, $b) {
    return [(int)$a['prioridade'], $a['data_limite'] === null ? 1 : 0, $a['data_limite'], $a['criado_em']]
       <=> [(int)$b['prioridade'], $b['data_limite'] === null ? 1 : 0, $b['data_limite'], $b['criado_em']];
});
$fila = array_slice($fila, 0, 10);
arsort($porSetor);

function barras(array $dados, array $rotulos = [], array $classes = []): string
{
    $max = max(1, ...array_values($dados ?: [0]));
    $h = '<div class="barras">';
    foreach ($dados as $chave => $v) {
        $rot = $rotulos[$chave] ?? $chave;
        $cls = $classes[$chave] ?? '';
        $h .= '<div class="barra-linha"><span class="barra-rot">' . e($rot) . '</span><span class="barra-trilho"><span class="barra ' . e($cls) . '" style="width:' . round($v / $max * 100) . '%"></span></span><span class="barra-val">' . (int)$v . '</span></div>';
    }
    return $h . '</div>';
}

layout_inicio('Painel', 'painel');
?>
<div class="kpis">
  <a class="kpi" href="<?= e(url('chamados.php')) ?>"><span>Em andamento</span><strong><?= $k['ativos'] ?></strong><small><?= $k['com_baliza'] ?> com a Baliza</small></a>
  <a class="kpi kpi-critico" href="<?= e(url('chamados.php?prioridade=1')) ?>"><span>Críticos / Altos</span><strong><?= $k['criticos'] ?></strong><small>em aberto</small></a>
  <a class="kpi <?= $k['atrasados'] ? 'kpi-alerta' : '' ?>" href="<?= e(url('chamados.php?atrasados=1')) ?>"><span>Atrasados</span><strong><?= $k['atrasados'] ?></strong><small>data limite vencida</small></a>
  <div class="kpi <?= $k['sla'] ? 'kpi-alerta' : '' ?>"><span>Meta de resposta estourada</span><strong><?= $k['sla'] ?></strong><small>tempo com a Baliza</small></div>
  <a class="kpi" href="<?= e(url('chamados.php?situacao=aguardando_aprovacao')) ?>"><span>Orçamentos p/ aprovar</span><strong><?= $k['aprov'] ?></strong><small>aguardando decisão da Russi</small></a>
  <a class="kpi" href="<?= e(url('chamados.php?situacao=em_teste')) ?>"><span>Em homologação</span><strong><?= $k['teste'] ?></strong><small>aguardando teste da Russi</small></a>
  <div class="kpi"><span>Tempo médio c/ Baliza</span><strong class="kpi-txt"><?= $medio !== null ? fmt_duracao($medio) : '—' ?></strong><small>concluídos nos últimos 30 dias</small></div>
  <div class="kpi"><span>1ª resposta (média)</span><strong class="kpi-txt"><?= $medio1 !== null ? fmt_duracao($medio1) : '—' ?></strong><small><?= $k['sem_resp'] ?> ainda sem resposta</small></div>
  <div class="kpi"><span>Concluídos no mês</span><strong><?= $k['concl_mes'] ?></strong><small><?= e(date('m/Y')) ?></small></div>
  <?php if (tem_perfil($u, 'admin', 'gestor', 'desenvolvedor')): ?>
  <div class="kpi"><span>Fechamento do mês</span><strong class="kpi-txt"><?= fmt_moeda($fechMes['valor']) ?></strong><small>aprovados de <?= $fechMes['qtd'] ?> chamado(s) concluído(s)</small></div>
  <div class="kpi"><span>A faturar</span><strong class="kpi-txt"><?= fmt_moeda($faturar['valor']) ?></strong><small>aprovados em <?= $faturar['qtd'] ?> chamado(s) em andamento</small></div>
  <?php endif; ?>
</div>

<div class="dash-dupla">
  <div class="card">
    <div class="card-cab"><h3>Fila prioritária</h3><a class="btn btn-pequeno" href="<?= e(url('chamados.php')) ?>">Ver lista completa</a></div>
    <div class="tabela-scroll">
    <table class="tabela tabela-compacta">
      <thead><tr><th>#</th><th>Prioridade</th><th>Chamado</th><th>Status</th><th>Data limite</th><th>Tempo c/ Baliza</th></tr></thead>
      <tbody>
      <?php if (!$fila): ?><tr><td colspan="6" class="vazio">Nenhum chamado em andamento.</td></tr><?php endif; ?>
      <?php foreach ($fila as $c): $s = sla_info($c); ?>
        <tr class="linha-link" data-href="<?= e(url('chamado.php?id=' . (int)$c['id'])) ?>">
          <td class="num"><a href="<?= e(url('chamado.php?id=' . (int)$c['id'])) ?>">#<?= (int)$c['id'] ?></a></td>
          <td><?= prioridade_badge((int)$c['prioridade']) ?></td>
          <td class="col-titulo"><strong><?= e($c['titulo']) ?></strong><small class="muted bloco"><?= e($c['setor_nome']) ?> · <?= e($c['tipo_nome']) ?></small></td>
          <td><?= status_badge($c['status']) ?></td>
          <td><?= $c['data_limite'] ? fmt_data($c['data_limite']) : '<span class="muted">Indefinida</span>' ?><?= atrasado($c) ? ' <span class="badge badge-atraso">Atrasado</span>' : '' ?></td>
          <td><span class="tempo <?= $s['classe'] ?>"><?= fmt_duracao($s['seg']) ?></span></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  </div>

  <div>
  <div class="card">
    <h3>Por status</h3>
    <?php $ativosStatus = array_filter($porStatus, fn($v, $kk) => !eh_final($kk), ARRAY_FILTER_USE_BOTH); ?>
    <?= barras($ativosStatus, array_map(fn($s) => $s['nome'], STATUS), array_combine(array_keys(STATUS), array_map(fn($k) => 'b-' . $k, array_keys(STATUS)))) ?>
  </div>
  <div class="card">
    <h3>Por prioridade</h3>
    <?= barras($porPrio, array_map(fn($p) => $p['nome'], PRIORIDADES), array_map(fn($p) => 'b-' . $p['classe'], PRIORIDADES)) ?>
  </div>
  <div class="card">
    <h3>Por setor</h3>
    <?= $porSetor ? barras($porSetor) : '<p class="muted">Sem chamados em andamento.</p>' ?>
  </div>
  </div>
</div>
<?php layout_fim();
