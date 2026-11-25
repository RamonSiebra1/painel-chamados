<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();
exigir_perfil($u, 'admin', 'gestor', 'desenvolvedor');

$mes = get('mes', date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $mes)) $mes = date('Y-m');
$ini = $mes . '-01 00:00:00';
$fim = date('Y-m-t 23:59:59', strtotime($ini));
$setor = (int)get('setor');

$params = [];
$w = vis_where($u, $params);
if ($setor) {
    $w .= ' AND c.setor_id = :rs';
    $params['rs'] = $setor;
}
$base = "SELECT c.*, t.nome AS tipo_nome, s.nome AS setor_nome, us.nome AS solicitante_nome, ur.nome AS responsavel_nome
           FROM chamados c JOIN tipos t ON t.id = c.tipo_id JOIN setores s ON s.id = c.setor_id
           JOIN usuarios us ON us.id = c.solicitante_id LEFT JOIN usuarios ur ON ur.id = c.responsavel_id
          WHERE $w";

$abertos = q_all("$base AND c.criado_em BETWEEN :i1 AND :f1 ORDER BY c.id", $params + ['i1' => $ini, 'f1' => $fim]);
$concluidos = q_all("$base AND c.status = 'concluido' AND c.concluido_em BETWEEN :i2 AND :f2 ORDER BY c.concluido_em", $params + ['i2' => $ini, 'f2' => $fim]);
$orcDecididos = q_all("$base AND c.orc_decidido_em BETWEEN :i3 AND :f3 ORDER BY c.orc_decidido_em", $params + ['i3' => $ini, 'f3' => $fim]);
$orcPendentes = q_all("$base AND c.status = 'aguardando_aprovacao' ORDER BY c.criado_em", $params);

$concManut = array_filter($concluidos, fn($c) => $c['cobranca'] === 'manutencao');
$concOrc = array_filter($concluidos, fn($c) => $c['cobranca'] === 'orcamento');
$aprov = array_filter($orcDecididos, fn($c) => $c['orc_status'] === 'aprovado');
$recus = array_filter($orcDecididos, fn($c) => $c['orc_status'] === 'recusado');
$somaAprov = array_sum(array_map(fn($c) => (float)$c['orc_valor'], $aprov));
$horasAprov = array_sum(array_map(fn($c) => (float)$c['orc_horas'], $aprov));
$tempos = array_map('tempo_baliza', $concluidos);
$medio = $tempos ? (int)(array_sum($tempos) / count($tempos)) : null;
$dentroMeta = count(array_filter($concluidos, fn($c) => !sla_info($c)['estourado']));
$primeiras = array_filter(array_map(fn($c) => $c['primeira_resposta_em'] ? strtotime($c['primeira_resposta_em']) - strtotime($c['criado_em']) : null, $abertos), fn($x) => $x !== null);
$medio1 = $primeiras ? (int)(array_sum($primeiras) / count($primeiras)) : null;
$porTipo = [];
foreach ($abertos as $c) $porTipo[$c['tipo_nome']] = ($porTipo[$c['tipo_nome']] ?? 0) + 1;
arsort($porTipo);
$porSetor = [];
foreach ($abertos as $c) $porSetor[$c['setor_nome']] = ($porSetor[$c['setor_nome']] ?? 0) + 1;
arsort($porSetor);

/* ---------- Exportação CSV (abre no Excel) ---------- */
if (get('csv') === '1') {
    $todos = [];
    foreach (array_merge($abertos, $concluidos, $orcDecididos) as $c) $todos[(int)$c['id']] = $c;
    ksort($todos);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="chamados-' . $mes . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Nº', 'Título', 'Tipo', 'Setor', 'Solicitante', 'Responsável', 'Prioridade', 'Status', 'Aberto em', 'Data limite', 'Concluído em', 'Tempo com a Baliza (h)', 'Meta (h)', 'Meta estourada', 'Cobrança', 'Valor orçamento', 'Horas orçamento', 'Situação orçamento', 'Decisão em'], ';');
    foreach ($todos as $c) {
        $s = sla_info($c);
        fputcsv($out, [
            $c['id'], $c['titulo'], $c['tipo_nome'], $c['setor_nome'], $c['solicitante_nome'], $c['responsavel_nome'] ?? '',
            PRIORIDADES[(int)$c['prioridade']]['nome'], status_nome($c['status']), fmt_datahora($c['criado_em']),
            $c['data_limite'] ? fmt_data($c['data_limite']) : 'Indefinida', $c['concluido_em'] ? fmt_datahora($c['concluido_em']) : '',
            number_format($s['seg'] / 3600, 1, ',', ''), sla_horas((int)$c['prioridade']), $s['estourado'] ? 'Sim' : 'Não',
            $c['cobranca'] ? COBRANCA[$c['cobranca']] : 'A definir',
            $c['orc_valor'] !== null ? number_format((float)$c['orc_valor'], 2, ',', '') : '',
            $c['orc_horas'] !== null ? number_format((float)$c['orc_horas'], 2, ',', '') : '',
            $c['orc_status'] ?? '', $c['orc_decidido_em'] ? fmt_datahora($c['orc_decidido_em']) : '',
        ], ';');
    }
    exit;
}

$setores = q_all('SELECT id, nome FROM setores ORDER BY nome');
$meses = ['01' => 'Janeiro', '02' => 'Fevereiro', '03' => 'Março', '04' => 'Abril', '05' => 'Maio', '06' => 'Junho', '07' => 'Julho', '08' => 'Agosto', '09' => 'Setembro', '10' => 'Outubro', '11' => 'Novembro', '12' => 'Dezembro'];
$mesNome = $meses[substr($mes, 5, 2)] . '/' . substr($mes, 0, 4);

layout_inicio('Relatório – ' . $mesNome, 'relatorio');
?>
<form class="filtros card nao-imprimir" method="get">
  <label class="inline-label">Mês <input type="month" name="mes" value="<?= e($mes) ?>"></label>
  <select name="setor"><option value="">Todos os setores</option><?php foreach ($setores as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $setor === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['nome']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-primario">Ver</button>
  <a class="btn" href="?<?= e(http_build_query(['mes' => $mes, 'setor' => $setor ?: null, 'csv' => 1])) ?>">Exportar Excel (CSV)</a>
  <button class="btn" type="button" onclick="window.print()">Imprimir / PDF</button>
</form>

<div class="kpis">
  <div class="kpi"><span>Abertos no mês</span><strong><?= count($abertos) ?></strong></div>
  <div class="kpi"><span>Concluídos no mês</span><strong><?= count($concluidos) ?></strong><small><?= count($concManut) ?> manutenção · <?= count($concOrc) ?> orçamento</small></div>
  <div class="kpi"><span>Orçamentos aprovados</span><strong class="kpi-txt"><?= fmt_moeda($somaAprov) ?></strong><small><?= count($aprov) ?> orçamento(s) · <?= fmt_horas($horasAprov) ?></small></div>
  <div class="kpi"><span>Orçamentos recusados</span><strong><?= count($recus) ?></strong><small><?= count($orcPendentes) ?> aguardando aprovação agora</small></div>
  <div class="kpi"><span>Tempo médio c/ Baliza</span><strong class="kpi-txt"><?= $medio !== null ? fmt_duracao($medio) : '—' ?></strong><small>dos concluídos</small></div>
  <div class="kpi"><span>Dentro da meta</span><strong><?= $concluidos ? round($dentroMeta / count($concluidos) * 100) . '%' : '—' ?></strong><small><?= $dentroMeta ?> de <?= count($concluidos) ?> concluídos</small></div>
  <div class="kpi"><span>1ª resposta (média)</span><strong class="kpi-txt"><?= $medio1 !== null ? fmt_duracao($medio1) : '—' ?></strong><small>dos abertos no mês</small></div>
</div>

<div class="card sem-padding">
  <div class="tabela-cab"><strong>Orçamentos decididos no mês</strong> <span class="muted">base para conferência da fatura (fora da taxa de manutenção)</span></div>
  <div class="tabela-scroll">
  <table class="tabela">
    <thead><tr><th>#</th><th>Chamado</th><th>Setor</th><th>Valor</th><th>Horas</th><th>Entrega</th><th>Decisão</th><th>Data</th></tr></thead>
    <tbody>
    <?php if (!$orcDecididos): ?><tr><td colspan="8" class="vazio">Nenhum orçamento decidido neste mês.</td></tr><?php endif; ?>
    <?php foreach ($orcDecididos as $c): ?>
      <tr><td class="num"><a href="<?= e(url('chamado.php?id=' . (int)$c['id'])) ?>">#<?= (int)$c['id'] ?></a></td><td><?= e($c['titulo']) ?></td><td><?= e($c['setor_nome']) ?></td>
        <td><strong><?= fmt_moeda($c['orc_valor']) ?></strong></td><td><?= fmt_horas($c['orc_horas']) ?></td><td><?= fmt_data($c['orc_prazo']) ?></td>
        <td><span class="badge orc-<?= e($c['orc_status']) ?>"><?= $c['orc_status'] === 'aprovado' ? 'Aprovado' : 'Recusado' ?></span></td><td><?= fmt_datahora($c['orc_decidido_em']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
    <?php if ($aprov): ?><tfoot><tr><td colspan="3">Total aprovado</td><td><strong><?= fmt_moeda($somaAprov) ?></strong></td><td><?= fmt_horas($horasAprov) ?></td><td colspan="3"></td></tr></tfoot><?php endif; ?>
  </table>
  </div>
</div>

<div class="card sem-padding">
  <div class="tabela-cab"><strong>Chamados concluídos no mês</strong></div>
  <div class="tabela-scroll">
  <table class="tabela">
    <thead><tr><th>#</th><th>Chamado</th><th>Prioridade</th><th>Setor</th><th>Cobrança</th><th>Tempo c/ Baliza</th><th>Meta</th><th>Concluído</th></tr></thead>
    <tbody>
    <?php if (!$concluidos): ?><tr><td colspan="8" class="vazio">Nenhum chamado concluído neste mês.</td></tr><?php endif; ?>
    <?php foreach ($concluidos as $c): $s = sla_info($c); ?>
      <tr><td class="num"><a href="<?= e(url('chamado.php?id=' . (int)$c['id'])) ?>">#<?= (int)$c['id'] ?></a></td><td><?= e($c['titulo']) ?><small class="muted bloco"><?= e($c['tipo_nome']) ?></small></td>
        <td><?= prioridade_badge((int)$c['prioridade']) ?></td><td><?= e($c['setor_nome']) ?></td>
        <td><?= $c['cobranca'] === 'orcamento' ? 'Orçamento · ' . fmt_moeda($c['orc_valor']) : 'Manutenção' ?></td>
        <td><span class="tempo <?= $s['classe'] ?>"><?= fmt_duracao($s['seg']) ?></span></td><td><?= $s['estourado'] ? '<span class="badge badge-atraso">Estourada</span>' : 'OK' ?></td><td><?= fmt_datahora($c['concluido_em']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<div class="grid-dash">
  <div class="card"><h3>Abertos por tipo</h3>
    <?php if (!$porTipo): ?><p class="muted">Sem dados.</p><?php else: ?><table class="tabela tabela-compacta"><?php foreach ($porTipo as $n => $q): ?><tr><td><?= e($n) ?></td><td class="direita"><strong><?= $q ?></strong></td></tr><?php endforeach; ?></table><?php endif; ?>
  </div>
  <div class="card"><h3>Abertos por setor</h3>
    <?php if (!$porSetor): ?><p class="muted">Sem dados.</p><?php else: ?><table class="tabela tabela-compacta"><?php foreach ($porSetor as $n => $q): ?><tr><td><?= e($n) ?></td><td class="direita"><strong><?= $q ?></strong></td></tr><?php endforeach; ?></table><?php endif; ?>
  </div>
</div>
<?php layout_fim();
