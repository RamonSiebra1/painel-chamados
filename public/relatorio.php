<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();
exigir_perfil($u, 'admin', 'gestor', 'desenvolvedor');

// Período: de / até (padrão: mês atual). Aceita também ?mes=AAAA-MM (links antigos).
$de = get('de');
$ate = get('ate');
$mesParam = get('mes');
if ($mesParam !== '' && preg_match('/^\d{4}-\d{2}$/', $mesParam) && $de === '' && $ate === '') {
    $de = $mesParam . '-01';
    $ate = date('Y-m-t', strtotime($de));
}
if (!data_valida($de)) $de = date('Y-m-01');
if (!data_valida($ate)) $ate = date('Y-m-t');
if ($de > $ate) [$de, $ate] = [$ate, $de];
$ini = $de . ' 00:00:00';
$fim = $ate . ' 23:59:59';
$periodoTxt = fmt_data($de) . ' a ' . fmt_data($ate);
$sufixoArq = $de . '_a_' . $ate;
$atalhos = [
    'Este mês'        => [date('Y-m-01'), date('Y-m-t')],
    'Mês anterior'    => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
    'Últimos 30 dias' => [date('Y-m-d', strtotime('-29 days')), date('Y-m-d')],
    'Este ano'        => [date('Y-01-01'), date('Y-12-31')],
];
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
$lanc = lancamentos_periodo($u, $ini, $fim, $setor);
$fech = fechamento_periodo($u, $ini, $fim, $setor);
$faturar = a_faturar($u, $setor);
$orcPendentes = q_all("$base AND c.status = 'aguardando_aprovacao' ORDER BY c.criado_em", $params);

$concManut = array_filter($concluidos, fn($c) => $c['cobranca'] === 'manutencao');
$concOrc = array_filter($concluidos, fn($c) => in_array($c['cobranca'], ['orcamento', 'misto'], true));
$porChamado = orcamentos_por_chamado($lanc, $ini, $fim);
$considerados = array_filter($porChamado, fn($l) => $l['considerado']);
$impacto = array_sum(array_column($considerados, 'valor'));
$horasImpacto = array_sum(array_column($considerados, 'horas'));
$notas = array_values(array_filter(array_map(fn($c) => $c['satisfacao_nota'] !== null ? (int)$c['satisfacao_nota'] : null, $concluidos), fn($n) => $n !== null));
$satisfacao = $notas ? round(array_sum($notas) / count($notas), 1) : null;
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
if (get('csv') === 'orc') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="orcamentos-' . $sufixoArq . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    csv_linha($out, ['Chamado', 'Título', 'Setor', 'Status do chamado', 'Cobrança', 'Valor final', 'Horas', 'Situação para o fechamento', 'Considerado no fechamento', 'Valor considerado', 'Histórico de lançamentos']);
    foreach ($porChamado as $l) {
        $c = $l['chamado'];
        $hist = [];
        foreach ($l['historico'] as $o) {
            $hist[] = fmt_data($o['criado_em']) . ' ' . ($o['tipo'] === 'manutencao' ? 'Manutenção' : 'R$ ' . number_format((float)$o['valor'], 2, ',', '.'))
                . ' (' . ORC_MODALIDADE[$o['modalidade']] . ', ' . (ORC_STATUS[$o['status']] ?? $o['status']) . ')';
        }
        csv_linha($out, [
            $c['id'], $c['titulo'], $c['setor_nome'], status_nome($c['status']),
            $c['cobranca'] ? COBRANCA[$c['cobranca']] : 'A definir',
            $l['valor'] !== null ? number_format($l['valor'], 2, ',', '') : '',
            $l['horas'] !== null ? number_format($l['horas'], 2, ',', '') : '',
            SITUACAO_LANC[$l['situacao']][0], $l['considerado'] ? 'Sim' : 'Não',
            $l['considerado'] ? number_format($l['valor'], 2, ',', '') : '0,00',
            implode(' | ', $hist),
        ]);
    }
    exit;
}

if (get('csv') === '1') {
    $todos = [];
    foreach (array_merge($abertos, $concluidos) as $c) $todos[(int)$c['id']] = $c;
    ksort($todos);
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="chamados-' . $sufixoArq . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    csv_linha($out, ['Nº', 'Título', 'Tipo', 'Setor', 'Solicitante', 'Responsável', 'Prioridade', 'Status', 'Aberto em', 'Data limite', 'Concluído em', 'Tempo com a Baliza (h)', 'Meta (h)', 'Meta estourada', 'Cobrança', 'Valor aprovado vigente', 'Horas aprovadas vigentes', 'Situação orçamento', 'Última decisão em', 'Avaliação (1-5)']);
    foreach ($todos as $c) {
        $s = sla_info($c);
        csv_linha($out, [
            $c['id'], $c['titulo'], $c['tipo_nome'], $c['setor_nome'], $c['solicitante_nome'], $c['responsavel_nome'] ?? '',
            PRIORIDADES[(int)$c['prioridade']]['nome'], status_nome($c['status']), fmt_datahora($c['criado_em']),
            $c['data_limite'] ? fmt_data($c['data_limite']) : 'Indefinida', $c['concluido_em'] ? fmt_datahora($c['concluido_em']) : '',
            number_format($s['seg'] / 3600, 1, ',', ''), sla_horas((int)$c['prioridade']), $s['estourado'] ? 'Sim' : 'Não',
            $c['cobranca'] ? COBRANCA[$c['cobranca']] : 'A definir',
            ($c['orc_valor'] !== null && $c['status'] !== 'cancelado') ? number_format((float)$c['orc_valor'], 2, ',', '') : '',
            ($c['orc_horas'] !== null && $c['status'] !== 'cancelado') ? number_format((float)$c['orc_horas'], 2, ',', '') : '',
            $c['orc_status'] ?? '', $c['orc_decidido_em'] ? fmt_datahora($c['orc_decidido_em']) : '',
            $c['satisfacao_nota'] ?? '',
        ]);
    }
    exit;
}

$setores = q_all('SELECT id, nome FROM setores ORDER BY nome');

layout_inicio('Relatório – ' . $periodoTxt, 'relatorio');
?>
<form class="filtros card nao-imprimir" method="get">
  <label class="inline-label">De <input type="date" name="de" value="<?= e($de) ?>" required></label>
  <label class="inline-label">Até <input type="date" name="ate" value="<?= e($ate) ?>" required></label>
  <select name="setor"><option value="">Todos os setores</option><?php foreach ($setores as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $setor === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['nome']) ?></option><?php endforeach; ?></select>
  <button class="btn btn-primario">Ver</button>
  <a class="btn" href="?<?= e(http_build_query(['de' => $de, 'ate' => $ate, 'setor' => $setor ?: null, 'csv' => 1])) ?>">Exportar chamados (CSV)</a>
  <a class="btn" href="?<?= e(http_build_query(['de' => $de, 'ate' => $ate, 'setor' => $setor ?: null, 'csv' => 'orc'])) ?>">Exportar orçamentos (CSV)</a>
  <button class="btn" type="button" data-imprimir>Imprimir / PDF</button>
  <div class="atalhos">
    <span class="muted pequeno">Atalhos:</span>
    <?php foreach ($atalhos as $rot => [$a1, $a2]): ?>
      <a class="chip <?= $a1 === $de && $a2 === $ate ? 'ativo' : '' ?>" href="?<?= e(http_build_query(['de' => $a1, 'ate' => $a2, 'setor' => $setor ?: null])) ?>"><?= e($rot) ?></a>
    <?php endforeach; ?>
  </div>
</form>
<p class="impressao-periodo">Período: <?= e($periodoTxt) ?><?= $setor ? ' · Setor: ' . e((string)q_val('SELECT nome FROM setores WHERE id = :i', ['i' => $setor])) : '' ?></p>

<div class="kpis">
  <div class="kpi"><span>Abertos no período</span><strong><?= count($abertos) ?></strong></div>
  <div class="kpi"><span>Concluídos no período</span><strong><?= count($concluidos) ?></strong><small><?= count($concManut) ?> manutenção · <?= count($concOrc) ?> orçamento</small></div>
  <div class="kpi kpi-destaque"><span>Fechamento do período</span><strong class="kpi-txt"><?= fmt_moeda($fech['valor']) ?></strong><small>orçamentos aprovados de <?= $fech['qtd'] ?> chamado(s) concluído(s) · <?= fmt_horas($fech['horas']) ?></small></div>
  <div class="kpi"><span>A faturar (em andamento)</span><strong class="kpi-txt"><?= fmt_moeda($faturar['valor']) ?></strong><small>aprovados em <?= $faturar['qtd'] ?> chamado(s) ainda não concluído(s) · fora do fechamento</small></div>
  <div class="kpi"><span>Aguardando aprovação</span><strong><?= count($orcPendentes) ?></strong><small>orçamentos sem decisão · fora do fechamento</small></div>
  <div class="kpi"><span>Tempo médio c/ Baliza</span><strong class="kpi-txt"><?= $medio !== null ? fmt_duracao($medio) : '—' ?></strong><small>dos concluídos</small></div>
  <div class="kpi"><span>Dentro da meta</span><strong><?= $concluidos ? round($dentroMeta / count($concluidos) * 100) . '%' : '—' ?></strong><small><?= $dentroMeta ?> de <?= count($concluidos) ?> concluídos</small></div>
  <div class="kpi"><span>Satisfação (média)</span><strong class="kpi-txt"><?= $satisfacao !== null ? number_format($satisfacao, 1, ',', '') . ' / 5' : '—' ?></strong><small><?= count($notas) ?> avaliação(ões) de <?= count($concluidos) ?> concluído(s)</small></div>
  <div class="kpi"><span>1ª resposta (média)</span><strong class="kpi-txt"><?= $medio1 !== null ? fmt_duracao($medio1) : '—' ?></strong><small>dos abertos no período</small></div>
</div>

<div class="card sem-padding">
  <div class="tabela-cab"><strong>Orçamentos do período</strong> <span class="muted">um chamado por linha, com o valor final (inclusive os cobertos pela manutenção) · só entram no fechamento os aprovados de chamados concluídos no período</span></div>
  <div class="tabela-scroll">
  <table class="tabela">
    <thead><tr><th>#</th><th>Chamado</th><th>Setor</th><th>Status</th><th>Cobrança</th><th>Valor final</th><th>Horas</th><th>Fechamento</th><th>Histórico</th></tr></thead>
    <tbody>
    <?php if (!$porChamado): ?><tr><td colspan="9" class="vazio">Nenhum orçamento neste período.</td></tr><?php endif; ?>
    <?php foreach ($porChamado as $l): $c = $l['chamado']; ?>
      <tr class="<?= $l['considerado'] ? '' : 'linha-fora' ?>">
        <td class="num"><a href="<?= e(url('chamado.php?id=' . (int)$c['id'])) ?>">#<?= (int)$c['id'] ?></a></td>
        <td class="col-titulo"><?= e($c['titulo']) ?></td>
        <td><?= e($c['setor_nome']) ?></td>
        <td><?= status_badge($c['status']) ?></td>
        <td><?= $c['cobranca'] ? e(COBRANCA[$c['cobranca']]) : '<span class="muted">—</span>' ?></td>
        <td class="valor"><?php if ($l['valor'] === null): ?><span class="muted">—</span><?php elseif ($l['origem'] === 'manutencao'): ?><span class="muted">Sem custo</span><?php else: ?><strong><?= fmt_moeda($l['valor']) ?></strong><?php if ($l['origem'] === 'pendente'): ?><small class="muted bloco">aguardando aprovação</small><?php elseif ($l['origem'] === 'recusado'): ?><small class="muted bloco">valor recusado</small><?php endif; ?><?php endif; ?></td>
        <td><?= $l['horas'] ? fmt_horas($l['horas']) : '—' ?></td>
        <td><?= situacao_badge($l['situacao']) ?></td>
        <td>
          <details class="hist-mini">
            <summary><?= count($l['historico']) ?> lançamento(s)</summary>
            <ol>
              <?php foreach ($l['historico'] as $o): ?>
                <li><?= fmt_data($o['criado_em']) ?> · <?= $o['tipo'] === 'manutencao' ? 'Manutenção' : fmt_moeda($o['valor']) ?> <?= modalidade_badge($o['modalidade']) ?> <?= $o['tipo'] === 'manutencao' && $o['status'] === 'coberto' ? orc_status_badge('coberto') : orc_status_badge($o['status']) ?></li>
              <?php endforeach; ?>
            </ol>
          </details>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
    <?php if ($porChamado): ?><tfoot><tr><td colspan="5">Total do fechamento <small class="muted">(só "Considerado no fechamento")</small></td><td><strong><?= fmt_moeda($impacto) ?></strong></td><td><?= fmt_horas($horasImpacto) ?></td><td colspan="2"></td></tr></tfoot><?php endif; ?>
  </table>
  </div>
</div>

<div class="card sem-padding">
  <div class="tabela-cab"><strong>Chamados concluídos no período</strong></div>
  <div class="tabela-scroll">
  <table class="tabela">
    <thead><tr><th>#</th><th>Chamado</th><th>Prioridade</th><th>Setor</th><th>Cobrança</th><th>Tempo c/ Baliza</th><th>Meta</th><th>Concluído</th></tr></thead>
    <tbody>
    <?php if (!$concluidos): ?><tr><td colspan="8" class="vazio">Nenhum chamado concluído neste período.</td></tr><?php endif; ?>
    <?php foreach ($concluidos as $c): $s = sla_info($c); ?>
      <tr><td class="num"><a href="<?= e(url('chamado.php?id=' . (int)$c['id'])) ?>">#<?= (int)$c['id'] ?></a></td><td><?= e($c['titulo']) ?><small class="muted bloco"><?= e($c['tipo_nome']) ?></small></td>
        <td><?= prioridade_badge((int)$c['prioridade']) ?></td><td><?= e($c['setor_nome']) ?></td>
        <td><?= cobranca_curta($c) ?></td>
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
