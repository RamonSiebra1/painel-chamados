<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$ch = $id ? carregar_chamado($id) : null;
if (!$ch || !pode_ver($u, $ch)) {
    http_response_code(404);
    layout_inicio('Chamado não encontrado', 'chamados');
    echo '<div class="card"><p>Chamado não encontrado ou sem permissão de acesso.</p><a class="btn" href="' . e(url('chamados.php')) . '">Voltar</a></div>';
    layout_fim();
    exit;
}

$voltar = fn() => redirect('chamado.php?id=' . $id);
$st = $ch['status'];

/* ============================================================
 * AÇÕES
 * ============================================================ */
if (is_post()) {
    $acao = post('acao');
    $msg = post('mensagem');

    switch ($acao) {

        case 'comentar':
            if (!pode_comentar($u, $ch)) break;
            $temArquivo = !empty($_FILES['anexos']['name'][0]);
            if ($msg === '' && !$temArquivo) {
                flash('erro', 'Escreva uma mensagem ou anexe um arquivo.');
                break;
            }
            $ev = registrar_evento($id, (int)$u['id'], 'comentario', $msg);
            [$n, $errs] = salvar_anexos($id, $ev, (int)$u['id']);
            foreach ($errs as $er) flash('aviso', $er);
            q_update('chamados', $id, ['atualizado_em' => agora()]);
            marcar_primeira_resposta($ch, $u);
            $corpo = '<p style="background:#f9fafb;border-left:3px solid #9ca3af;padding:10px 14px">' . nl2br(e($msg !== '' ? $msg : '(anexo enviado)')) . '</p>' . ($n ? "<p>$n anexo(s) adicionado(s).</p>" : '');
            notificar(carregar_chamado($id), 'Nova mensagem no chamado #' . $id, $corpo, $u, 'comentario');
            break;

        case 'iniciar_analise':
            if (!pode_agir_como_dev($u) || $st !== 'aberto') break;
            $extra = [];
            if (empty($ch['responsavel_id']) && $u['perfil'] === 'desenvolvedor') $extra['responsavel_id'] = (int)$u['id'];
            mudar_status($ch, 'em_analise', $u, $msg, $extra);
            flash('sucesso', 'Chamado em análise.');
            break;

        case 'assumir':
            if ($u['perfil'] !== 'desenvolvedor' || eh_final($st)) break;
            q_update('chamados', $id, ['responsavel_id' => (int)$u['id'], 'atualizado_em' => agora()]);
            registrar_evento($id, (int)$u['id'], 'sistema', $u['nome'] . ' assumiu o chamado.');
            marcar_primeira_resposta($ch, $u);
            flash('sucesso', 'Você é o responsável por este chamado.');
            break;

        case 'classificar':
            if (!pode_agir_como_dev($u) || !in_array($st, ['em_analise', 'em_desenvolvimento'], true)) break;
            $cob = post('cobranca');
            if (!isset(COBRANCA[$cob])) { flash('erro', 'Escolha se é manutenção ou orçamento novo.'); break; }
            $extra = ['cobranca' => $cob];
            if (empty($ch['responsavel_id']) && $u['perfil'] === 'desenvolvedor') $extra['responsavel_id'] = (int)$u['id'];
            if ($cob === 'manutencao') {
                $extra += ['orc_valor' => null, 'orc_horas' => null, 'orc_prazo' => null, 'orc_status' => null, 'orc_justificativa' => null, 'orc_decidido_por' => null, 'orc_decidido_em' => null];
                $texto = 'Classificado como: coberto pela taxa de manutenção.' . ($msg !== '' ? "\n" . $msg : '');
                if ($st === 'em_analise') {
                    mudar_status($ch, 'em_desenvolvimento', $u, $texto, $extra);
                } else {
                    $extra['atualizado_em'] = agora();
                    q_update('chamados', $id, $extra);
                    registrar_evento($id, (int)$u['id'], 'sistema', $texto);
                }
            } else {
                $valor = parse_decimal(post('orc_valor'));
                $horas = parse_decimal(post('orc_horas'));
                $prazo = post('orc_prazo');
                if (!$valor || $valor <= 0 || !$horas || $horas <= 0) { flash('erro', 'Informe o valor e as horas estimadas do orçamento.'); break; }
                if ($prazo !== '' && !data_valida($prazo)) { flash('erro', 'Prazo de entrega inválido.'); break; }
                $extra += ['orc_valor' => $valor, 'orc_horas' => $horas, 'orc_prazo' => $prazo ?: null, 'orc_status' => 'pendente', 'orc_justificativa' => null, 'orc_decidido_por' => null, 'orc_decidido_em' => null];
                $texto = 'Orçamento enviado: ' . fmt_moeda($valor) . ' · ' . fmt_horas($horas) . ($prazo ? ' · entrega prevista ' . fmt_data($prazo) : '') . ($msg !== '' ? "\n" . $msg : '');
                mudar_status($ch, 'aguardando_aprovacao', $u, $texto, $extra);
            }
            flash('sucesso', 'Classificação registrada.');
            break;

        case 'decidir_orcamento':
            if ($st !== 'aguardando_aprovacao' || !pode_decidir_orcamento($u, $ch)) break;
            $dec = post('decisao');
            if (!in_array($dec, ['aprovado', 'recusado'], true)) break;
            if ($dec === 'recusado' && $msg === '') { flash('erro', 'Descreva o motivo da recusa.'); break; }
            $texto = ($dec === 'aprovado' ? 'Orçamento APROVADO (' : 'Orçamento RECUSADO (') . fmt_moeda($ch['orc_valor']) . ').' . ($msg !== '' ? "\n" . $msg : '');
            mudar_status($ch, 'em_desenvolvimento', $u, $texto, [
                'orc_status' => $dec, 'orc_justificativa' => $msg ?: null,
                'orc_decidido_por' => (int)$u['id'], 'orc_decidido_em' => agora(),
            ]);
            flash('sucesso', $dec === 'aprovado' ? 'Orçamento aprovado.' : 'Orçamento recusado – chamado voltou para desenvolvimento.');
            break;

        case 'enviar_teste':
            if (!pode_agir_como_dev($u) || $st !== 'em_desenvolvimento') break;
            if (empty($ch['cobranca'])) { flash('erro', 'Classifique a cobrança (manutenção ou orçamento) antes de enviar para teste.'); break; }
            mudar_status($ch, 'em_teste', $u, $msg);
            flash('sucesso', 'Enviado para teste / homologação.');
            break;

        case 'homologar':
            if ($st !== 'em_teste' || !pode_homologar($u, $ch)) break;
            $dec = post('decisao');
            if ($dec === 'recusado') {
                if ($msg === '') { flash('erro', 'Descreva o que não está funcionando.'); break; }
                mudar_status($ch, 'em_desenvolvimento', $u, 'Homologação RECUSADA.' . "\n" . $msg);
                flash('sucesso', 'Chamado devolvido para desenvolvimento.');
            } elseif ($dec === 'aprovado') {
                mudar_status($ch, 'concluido', $u, 'Homologação APROVADA.' . ($msg !== '' ? "\n" . $msg : ''));
                flash('sucesso', 'Chamado concluído.');
            }
            break;

        case 'cancelar':
            if (!pode_cancelar($u, $ch)) break;
            if ($msg === '') { flash('erro', 'Informe o motivo do cancelamento.'); break; }
            mudar_status($ch, 'cancelado', $u, $msg);
            flash('sucesso', 'Chamado cancelado.');
            break;

        case 'reabrir':
            if (!tem_perfil($u, 'admin') || !eh_final($st)) break;
            if ($msg === '') { flash('erro', 'Informe o motivo da reabertura.'); break; }
            mudar_status($ch, 'em_analise', $u, 'Chamado reaberto. ' . $msg);
            flash('sucesso', 'Chamado reaberto.');
            break;

        case 'editar':
            if (!pode_editar_basico($u, $ch)) break;
            $admin = tem_perfil($u, 'admin');
            $novo = [];
            $titulo = mb_substr(post('titulo'), 0, 160);
            $desc = post('descricao');
            if ($titulo === '' || $desc === '') { flash('erro', 'Título e descrição são obrigatórios.'); break; }
            $novo['titulo'] = $titulo;
            $novo['descricao'] = $desc;
            if (post('prazo_tipo') === 'definida') {
                $d = post('data_limite');
                if (!data_valida($d)) { flash('erro', 'Data limite inválida.'); break; }
                $novo['data_limite'] = $d;
            } else {
                $novo['data_limite'] = null;
            }
            if ($admin) {
                $p = (int)post('prioridade');
                if (isset(PRIORIDADES[$p])) $novo['prioridade'] = $p;
                $t = (int)post('tipo_id');
                if ($t && q_val('SELECT id FROM tipos WHERE id = :i', ['i' => $t])) $novo['tipo_id'] = $t;
                $s = (int)post('setor_id');
                if ($s && q_val('SELECT id FROM setores WHERE id = :i', ['i' => $s])) $novo['setor_id'] = $s;
                $r = (int)post('responsavel_id');
                $novo['responsavel_id'] = ($r && q_val("SELECT id FROM usuarios WHERE id = :i AND perfil IN ('desenvolvedor','admin')", ['i' => $r])) ? $r : null;
                if (!empty($ch['cobranca']) && $ch['cobranca'] === 'orcamento') {
                    $v = parse_decimal(post('orc_valor'));
                    $h = parse_decimal(post('orc_horas'));
                    $pz = post('orc_prazo');
                    if ($v !== null) $novo['orc_valor'] = $v;
                    if ($h !== null) $novo['orc_horas'] = $h;
                    $novo['orc_prazo'] = ($pz !== '' && data_valida($pz)) ? $pz : null;
                }
            }
            // Registra o que mudou
            $rotulos = ['titulo' => 'Título', 'descricao' => 'Descrição', 'data_limite' => 'Data limite', 'prioridade' => 'Prioridade', 'tipo_id' => 'Tipo', 'setor_id' => 'Setor', 'responsavel_id' => 'Responsável', 'orc_valor' => 'Valor do orçamento', 'orc_horas' => 'Horas estimadas', 'orc_prazo' => 'Prazo de entrega'];
            $mud = [];
            foreach ($novo as $k => $v) {
                $antes = $ch[$k];
                if ((string)$antes === (string)$v || (in_array($k, ['orc_valor', 'orc_horas'], true) && (float)$antes === (float)$v)) continue;
                $fmt = function ($k, $x) {
                    if ($x === null || $x === '') return 'indefinida';
                    return match ($k) {
                        'data_limite', 'orc_prazo' => fmt_data((string)$x),
                        'prioridade' => PRIORIDADES[(int)$x]['nome'],
                        'tipo_id' => (string)q_val('SELECT nome FROM tipos WHERE id = :i', ['i' => $x]),
                        'setor_id' => (string)q_val('SELECT nome FROM setores WHERE id = :i', ['i' => $x]),
                        'responsavel_id' => (string)q_val('SELECT nome FROM usuarios WHERE id = :i', ['i' => $x]),
                        'orc_valor' => fmt_moeda($x),
                        'orc_horas' => fmt_horas($x),
                        default => '',
                    };
                };
                $mud[] = in_array($k, ['titulo', 'descricao'], true) ? $rotulos[$k] . ' alterado(a)' : $rotulos[$k] . ': ' . $fmt($k, $antes) . ' → ' . $fmt($k, $v);
            }
            if ($mud) {
                $novo['atualizado_em'] = agora();
                q_update('chamados', $id, $novo);
                $texto = "Dados alterados:\n• " . implode("\n• ", $mud);
                registrar_evento($id, (int)$u['id'], 'sistema', $texto);
                notificar(carregar_chamado($id), 'Chamado #' . $id . ' atualizado', '<p>' . nl2br(e($texto)) . '</p>', $u, 'etapa');
                flash('sucesso', 'Alterações salvas.');
            } else {
                flash('aviso', 'Nenhuma alteração.');
            }
            break;

        case 'add_participante':
            if (!pode_gerir_participantes($u, $ch)) break;
            $pid = (int)post('usuario_id');
            $papel = post('papel');
            if (!in_array($papel, ['coautor', 'expectador'], true) || !$pid) break;
            $pu = q_one('SELECT id, nome FROM usuarios WHERE id = :i AND ativo = 1', ['i' => $pid]);
            if (!$pu) break;
            if ((int)$pu['id'] === (int)$ch['solicitante_id']) { flash('aviso', 'Essa pessoa já é a solicitante.'); break; }
            $exist = q_val('SELECT id FROM chamado_participantes WHERE chamado_id = :c AND usuario_id = :u', ['c' => $id, 'u' => $pid]);
            if ($exist) {
                q('UPDATE chamado_participantes SET papel = :p WHERE id = :i', ['p' => $papel, 'i' => $exist]);
            } else {
                q_insert('chamado_participantes', ['chamado_id' => $id, 'usuario_id' => $pid, 'papel' => $papel, 'adicionado_por' => (int)$u['id'], 'criado_em' => agora()]);
            }
            $texto = $pu['nome'] . ' adicionado(a) como ' . ($papel === 'coautor' ? 'coautor(a)' : 'expectador(a)') . '.';
            registrar_evento($id, (int)$u['id'], 'sistema', $texto);
            notificar(carregar_chamado($id), 'Chamado #' . $id . ' – novo participante', '<p>' . e($texto) . '</p>', $u, 'etapa');
            flash('sucesso', $texto);
            break;

        case 'rem_participante':
            if (!pode_gerir_participantes($u, $ch)) break;
            $pid = (int)post('usuario_id');
            $nome = q_val('SELECT nome FROM usuarios WHERE id = :i', ['i' => $pid]);
            q('DELETE FROM chamado_participantes WHERE chamado_id = :c AND usuario_id = :u', ['c' => $id, 'u' => $pid]);
            registrar_evento($id, (int)$u['id'], 'sistema', $nome . ' removido(a) dos participantes.');
            flash('sucesso', 'Participante removido.');
            break;
    }
    $voltar();
}

/* ============================================================
 * DADOS PARA A TELA
 * ============================================================ */
$eventos = q_all('SELECT e.*, u.nome AS usuario_nome, u.perfil AS usuario_perfil FROM chamado_eventos e LEFT JOIN usuarios u ON u.id = e.usuario_id WHERE e.chamado_id = :c ORDER BY e.id', ['c' => $id]);
$anexos = q_all('SELECT a.*, u.nome AS usuario_nome FROM anexos a LEFT JOIN usuarios u ON u.id = a.usuario_id WHERE a.chamado_id = :c ORDER BY a.id', ['c' => $id]);
$anexosPorEvento = [];
foreach ($anexos as $a) {
    $anexosPorEvento[(int)$a['evento_id']][] = $a;
}
$participantes = q_all('SELECT p.*, u.nome, u.email, u.perfil FROM chamado_participantes p JOIN usuarios u ON u.id = p.usuario_id WHERE p.chamado_id = :c ORDER BY p.papel, u.nome', ['c' => $id]);
$sla = sla_info($ch);
$prio = PRIORIDADES[(int)$ch['prioridade']];
$podeComentar = pode_comentar($u, $ch);
$ehDev = pode_agir_como_dev($u);

layout_inicio('Chamado #' . $id, 'chamados');
?>
<div class="cab-chamado">
  <div>
    <div class="cab-linha"><?= prioridade_badge((int)$ch['prioridade']) ?> <?= status_badge($st) ?> <?= com_quem_badge($st) ?> <?php if (atrasado($ch)): ?><span class="badge badge-atraso">Atrasado</span><?php endif; ?></div>
    <h2 class="titulo-chamado">#<?= $id ?> · <?= e($ch['titulo']) ?></h2>
    <p class="muted"><?= e($ch['tipo_nome']) ?> · <?= e($ch['setor_nome']) ?> · aberto por <strong><?= e($ch['solicitante_nome']) ?></strong> em <?= fmt_datahora($ch['criado_em']) ?></p>
  </div>
  <a class="btn" href="<?= e(url('chamados.php')) ?>">&larr; Voltar à lista</a>
</div>

<!-- Linha do tempo do fluxo -->
<?php
$fluxo = ['aberto', 'em_analise', 'aguardando_aprovacao', 'em_desenvolvimento', 'em_teste', 'concluido'];
if ($ch['cobranca'] === 'manutencao') {
    $fluxo = array_values(array_diff($fluxo, ['aguardando_aprovacao']));
}
$idxAtual = array_search($st, $fluxo, true);
?>
<ol class="fluxo <?= $st === 'cancelado' ? 'fluxo-cancelado' : '' ?>">
  <?php foreach ($fluxo as $i => $f): ?>
    <li class="<?= $idxAtual !== false && $i < $idxAtual ? 'feito' : '' ?> <?= $i === $idxAtual ? 'atual' : '' ?>"><span><?= e(status_nome($f)) ?></span></li>
  <?php endforeach; ?>
</ol>

<div class="layout-chamado">
  <section class="coluna-principal">

    <div class="card">
      <h3>Descrição</h3>
      <div class="texto-livre"><?= nl2br(e($ch['descricao'])) ?></div>
    </div>

    <!-- AÇÕES DISPONÍVEIS -->
    <?php ob_start(); ?>

    <?php if ($ehDev && $st === 'aberto'): ?>
      <form method="post" class="acao">
        <?= csrf_field() ?><input type="hidden" name="acao" value="iniciar_analise">
        <h4>Iniciar análise</h4>
        <textarea name="mensagem" rows="2" placeholder="Mensagem para o solicitante (opcional)"></textarea>
        <button class="btn btn-primario">Iniciar análise</button>
      </form>
    <?php endif; ?>

    <?php if ($ehDev && in_array($st, ['em_analise', 'em_desenvolvimento'], true)): ?>
      <form method="post" class="acao" data-classificar>
        <?= csrf_field() ?><input type="hidden" name="acao" value="classificar">
        <h4><?= $st === 'em_analise' ? 'Classificar e dar andamento' : 'Reclassificar cobrança / revisar orçamento' ?></h4>
        <div class="linha-opcoes">
          <label class="radio"><input type="radio" name="cobranca" value="manutencao" <?= $ch['cobranca'] === 'manutencao' ? 'checked' : '' ?> required> Coberto pela taxa de manutenção</label>
          <label class="radio"><input type="radio" name="cobranca" value="orcamento" <?= $ch['cobranca'] === 'orcamento' ? 'checked' : '' ?>> Orçamento novo</label>
        </div>
        <div class="grid-3 campos-orcamento" data-orcamento>
          <label>Valor (R$)<input name="orc_valor" inputmode="decimal" placeholder="0,00" value="<?= $ch['orc_valor'] !== null ? e(number_format((float)$ch['orc_valor'], 2, ',', '.')) : '' ?>"></label>
          <label>Horas estimadas<input name="orc_horas" inputmode="decimal" placeholder="Ex.: 12" value="<?= $ch['orc_horas'] !== null ? e(rtrim(rtrim(number_format((float)$ch['orc_horas'], 2, ',', ''), '0'), ',')) : '' ?>"></label>
          <label>Prazo de entrega <small class="muted">(opcional)</small><input type="date" name="orc_prazo" value="<?= e($ch['orc_prazo']) ?>"></label>
        </div>
        <textarea name="mensagem" rows="2" placeholder="Observações (opcional)"></textarea>
        <p class="muted pequeno">Manutenção segue direto para desenvolvimento. Orçamento novo vai para aprovação da Russi.</p>
        <button class="btn btn-primario">Salvar</button>
      </form>
    <?php endif; ?>

    <?php if ($st === 'aguardando_aprovacao' && pode_decidir_orcamento($u, $ch)): ?>
      <form method="post" class="acao">
        <?= csrf_field() ?><input type="hidden" name="acao" value="decidir_orcamento">
        <h4>Aprovar orçamento de <?= fmt_moeda($ch['orc_valor']) ?> · <?= fmt_horas($ch['orc_horas']) ?></h4>
        <textarea name="mensagem" rows="2" placeholder="Descrição / justificativa (obrigatória em caso de recusa)"></textarea>
        <div class="botoes">
          <button class="btn btn-sucesso" name="decisao" value="aprovado">Aprovar</button>
          <button class="btn btn-perigo" name="decisao" value="recusado">Recusar</button>
        </div>
      </form>
    <?php endif; ?>

    <?php if ($ehDev && $st === 'em_desenvolvimento'): ?>
      <form method="post" class="acao">
        <?= csrf_field() ?><input type="hidden" name="acao" value="enviar_teste">
        <h4>Enviar para teste / homologação</h4>
        <textarea name="mensagem" rows="2" placeholder="O que foi feito e como testar (opcional)"></textarea>
        <button class="btn btn-primario">Enviar para teste</button>
      </form>
    <?php endif; ?>

    <?php if ($st === 'em_teste' && pode_homologar($u, $ch)): ?>
      <form method="post" class="acao">
        <?= csrf_field() ?><input type="hidden" name="acao" value="homologar">
        <h4>Homologação</h4>
        <textarea name="mensagem" rows="2" placeholder="Descrição (obrigatória em caso de recusa)"></textarea>
        <div class="botoes">
          <button class="btn btn-sucesso" name="decisao" value="aprovado">Aprovar e concluir</button>
          <button class="btn btn-perigo" name="decisao" value="recusado">Recusar (volta para desenvolvimento)</button>
        </div>
      </form>
    <?php endif; ?>

    <?php if (tem_perfil($u, 'admin') && eh_final($st)): ?>
      <form method="post" class="acao">
        <?= csrf_field() ?><input type="hidden" name="acao" value="reabrir">
        <h4>Reabrir chamado</h4>
        <textarea name="mensagem" rows="2" required placeholder="Motivo da reabertura"></textarea>
        <button class="btn">Reabrir</button>
      </form>
    <?php endif; ?>

    <?php $acoesHtml = trim(ob_get_clean()); ?>
    <?php if ($acoesHtml !== ''): ?>
      <div class="card card-acoes"><h3>Próximo passo</h3><?= $acoesHtml ?></div>
    <?php elseif (!eh_final($st)): ?>
      <div class="card card-acoes"><p class="muted">Aguardando <?= (STATUS[$st]['com'] ?? '') === 'baliza' ? 'a Baliza' : 'a Russi' ?> – nenhuma ação pendente para você.</p></div>
    <?php endif; ?>

    <!-- CONVERSA + HISTÓRICO -->
    <div class="card">
      <h3>Conversa e histórico</h3>
      <div class="conversa" id="conversa">
        <?php foreach ($eventos as $ev):
            $meu = (int)$ev['usuario_id'] === (int)$u['id'];
            $anx = $anexosPorEvento[(int)$ev['id']] ?? [];
            $daBaliza = $ev['usuario_perfil'] === 'desenvolvedor';
        ?>
          <?php if ($ev['tipo'] === 'comentario'): ?>
            <div class="msg <?= $meu ? 'msg-minha' : '' ?> <?= $daBaliza ? 'msg-baliza' : '' ?>">
              <div class="msg-cab"><span class="avatar avatar-p"><?= e(iniciais($ev['usuario_nome'] ?? '?')) ?></span><strong><?= e($ev['usuario_nome'] ?? 'Usuário removido') ?></strong><?php if ($daBaliza): ?><span class="tag-baliza">Baliza</span><?php endif; ?><time><?= fmt_datahora($ev['criado_em']) ?></time></div>
              <?php if ($ev['mensagem'] !== ''): ?><div class="msg-corpo"><?= nl2br(e($ev['mensagem'])) ?></div><?php endif; ?>
              <?php foreach ($anx as $a): ?><a class="anexo" href="<?= e(url('download.php?id=' . (int)$a['id'])) ?>"><?= icone('clipe') ?><?= e($a['nome_original']) ?> <small><?= fmt_bytes((int)$a['tamanho']) ?></small></a><?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="evento">
              <div class="evento-linha">
                <?php if ($ev['tipo'] === 'status'): ?>
                  <?= $ev['status_de'] ? status_badge($ev['status_de']) . ' <span class="seta">→</span> ' : '' ?><?= status_badge((string)$ev['status_para']) ?>
                <?php endif; ?>
                <span class="muted pequeno"><?= e($ev['usuario_nome'] ?? 'Sistema') ?> · <?= fmt_datahora($ev['criado_em']) ?></span>
              </div>
              <?php if ($ev['mensagem'] !== '' && $ev['mensagem'] !== null): ?><div class="evento-msg"><?= nl2br(e($ev['mensagem'])) ?></div><?php endif; ?>
              <?php foreach ($anx as $a): ?><a class="anexo" href="<?= e(url('download.php?id=' . (int)$a['id'])) ?>"><?= icone('clipe') ?><?= e($a['nome_original']) ?> <small><?= fmt_bytes((int)$a['tamanho']) ?></small></a><?php endforeach; ?>
            </div>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>

      <?php if ($podeComentar): ?>
        <form method="post" enctype="multipart/form-data" class="nova-msg">
          <?= csrf_field() ?><input type="hidden" name="acao" value="comentar">
          <textarea name="mensagem" rows="3" placeholder="Escreva uma mensagem…"></textarea>
          <div class="nova-msg-rodape">
            <label class="btn btn-arquivo"><?= icone('clipe') ?> Anexar<input type="file" name="anexos[]" multiple hidden data-arquivos></label>
            <span class="muted pequeno" data-arquivos-nomes>Até <?= fmt_bytes(upload_max_bytes()) ?> por arquivo</span>
            <button class="btn btn-primario">Enviar</button>
          </div>
        </form>
      <?php else: ?>
        <p class="muted pequeno">Você está acompanhando este chamado como expectador(a).</p>
      <?php endif; ?>
    </div>
  </section>

  <!-- COLUNA LATERAL -->
  <aside class="coluna-lateral">
    <div class="card">
      <h3>Tempo de resposta</h3>
      <div class="sla <?= $sla['classe'] ?>">
        <div class="sla-valor"><?= fmt_duracao($sla['seg']) ?></div>
        <div class="sla-barra"><span style="width:<?= $sla['pct'] ?>%"></span></div>
        <div class="muted pequeno">aguardando a Baliza · meta <?= fmt_duracao($sla['limite']) ?> (<?= e($prio['nome']) ?>)<?= $sla['estourado'] ? ' · <strong>meta estourada</strong>' : '' ?></div>
        <?php if (!empty($ch['aguardando_desde'])): ?><div class="pequeno relogio">● relógio correndo</div><?php else: ?><div class="pequeno muted">relógio pausado (<?= eh_final($st) ? 'finalizado' : 'com a Russi' ?>)</div><?php endif; ?>
      </div>
      <dl class="dados">
        <dt>1ª resposta da Baliza</dt><dd><?= $ch['primeira_resposta_em'] ? fmt_duracao(max(0, strtotime($ch['primeira_resposta_em']) - strtotime($ch['criado_em']))) . ' <small class="muted">(' . fmt_datahora($ch['primeira_resposta_em']) . ')</small>' : '—' ?></dd>
        <dt>Data limite</dt><dd><?= $ch['data_limite'] ? fmt_data($ch['data_limite']) . (atrasado($ch) ? ' <span class="badge badge-atraso">Atrasado</span>' : '') : 'Indefinida' ?></dd>
        <?php if ($ch['concluido_em']): ?><dt>Concluído em</dt><dd><?= fmt_datahora($ch['concluido_em']) ?></dd><?php endif; ?>
      </dl>
    </div>

    <div class="card">
      <h3>Detalhes</h3>
      <dl class="dados">
        <dt>Responsável (Baliza)</dt><dd><?= e($ch['responsavel_nome'] ?? 'Não atribuído') ?>
          <?php if ($u['perfil'] === 'desenvolvedor' && (int)$ch['responsavel_id'] !== (int)$u['id'] && !eh_final($st)): ?>
            <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="acao" value="assumir"><button class="link">Assumir</button></form>
          <?php endif; ?>
        </dd>
        <dt>Cobrança</dt><dd><?= $ch['cobranca'] ? e(COBRANCA[$ch['cobranca']]) : '<span class="muted">A definir pela Baliza</span>' ?></dd>
        <?php if ($ch['cobranca'] === 'orcamento'): ?>
          <dt>Orçamento</dt>
          <dd><strong><?= fmt_moeda($ch['orc_valor']) ?></strong> · <?= fmt_horas($ch['orc_horas']) ?><br>
            <small class="muted">Entrega: <?= $ch['orc_prazo'] ? fmt_data($ch['orc_prazo']) : 'não informada' ?></small><br>
            <?php $os = $ch['orc_status']; ?>
            <span class="badge orc-<?= e((string)$os) ?>"><?= e(['pendente' => 'Aguardando aprovação', 'aprovado' => 'Aprovado', 'recusado' => 'Recusado'][$os] ?? '—') ?></span>
            <?php if ($ch['orc_decidido_nome']): ?><br><small class="muted">por <?= e($ch['orc_decidido_nome']) ?> em <?= fmt_datahora($ch['orc_decidido_em']) ?></small><?php endif; ?>
          </dd>
        <?php endif; ?>
      </dl>
    </div>

    <div class="card">
      <h3>Participantes</h3>
      <ul class="pessoas">
        <li><span class="avatar avatar-p"><?= e(iniciais($ch['solicitante_nome'])) ?></span><span><?= e($ch['solicitante_nome']) ?><small>Solicitante</small></span></li>
        <?php foreach ($participantes as $p): ?>
          <li><span class="avatar avatar-p"><?= e(iniciais($p['nome'])) ?></span><span><?= e($p['nome']) ?><small><?= $p['papel'] === 'coautor' ? 'Coautor(a)' : 'Expectador(a)' ?></small></span>
            <?php if (pode_gerir_participantes($u, $ch)): ?>
              <form method="post" class="inline" onsubmit="return confirm('Remover participante?')"><?= csrf_field() ?><input type="hidden" name="acao" value="rem_participante"><input type="hidden" name="usuario_id" value="<?= (int)$p['usuario_id'] ?>"><button class="link perigo" title="Remover">&times;</button></form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if (pode_gerir_participantes($u, $ch)):
          $cands = q_all('SELECT u.id, u.nome, s.nome AS setor FROM usuarios u LEFT JOIN setores s ON s.id = u.setor_id WHERE u.ativo = 1 AND u.id <> :s ORDER BY u.nome', ['s' => $ch['solicitante_id']]); ?>
        <form method="post" class="form form-compacto">
          <?= csrf_field() ?><input type="hidden" name="acao" value="add_participante">
          <select name="usuario_id" required><option value="">Adicionar pessoa…</option><?php foreach ($cands as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['nome']) ?><?= $c['setor'] ? ' (' . e($c['setor']) . ')' : '' ?></option><?php endforeach; ?></select>
          <div class="linha-opcoes">
            <label class="radio"><input type="radio" name="papel" value="expectador" checked> Expectador</label>
            <label class="radio"><input type="radio" name="papel" value="coautor"> Coautor</label>
          </div>
          <button class="btn btn-pequeno">Adicionar</button>
          <p class="muted pequeno">Expectador acompanha e recebe e-mails. Coautor também conversa, anexa e homologa.</p>
        </form>
      <?php endif; ?>
    </div>

    <?php if ($anexos): ?>
      <div class="card">
        <h3>Anexos (<?= count($anexos) ?>)</h3>
        <?php foreach ($anexos as $a): ?><a class="anexo anexo-bloco" href="<?= e(url('download.php?id=' . (int)$a['id'])) ?>"><?= icone('clipe') ?><span><?= e($a['nome_original']) ?><small><?= fmt_bytes((int)$a['tamanho']) ?> · <?= e($a['usuario_nome']) ?></small></span></a><?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if (pode_editar_basico($u, $ch)):
        $adm = tem_perfil($u, 'admin'); ?>
      <details class="card">
        <summary><h3>Editar dados<?= $adm ? ' (admin)' : '' ?></h3></summary>
        <form method="post" class="form form-compacto">
          <?= csrf_field() ?><input type="hidden" name="acao" value="editar">
          <label>Título<input name="titulo" maxlength="160" value="<?= e($ch['titulo']) ?>" required></label>
          <label>Descrição<textarea name="descricao" rows="5" required><?= e($ch['descricao']) ?></textarea></label>
          <div class="linha-opcoes" data-prazo>
            <label class="radio"><input type="radio" name="prazo_tipo" value="indefinida" <?= !$ch['data_limite'] ? 'checked' : '' ?>> Sem data limite</label>
            <label class="radio"><input type="radio" name="prazo_tipo" value="definida" <?= $ch['data_limite'] ? 'checked' : '' ?>> Data</label>
            <input type="date" name="data_limite" value="<?= e($ch['data_limite']) ?>" data-prazo-data>
          </div>
          <?php if ($adm): ?>
            <label>Prioridade<select name="prioridade"><?php foreach (PRIORIDADES as $p => $x): ?><option value="<?= $p ?>" <?= (int)$ch['prioridade'] === $p ? 'selected' : '' ?>><?= e($x['nome']) ?></option><?php endforeach; ?></select></label>
            <label>Tipo<select name="tipo_id"><?php foreach (q_all('SELECT id, nome FROM tipos ORDER BY nome') as $t): ?><option value="<?= (int)$t['id'] ?>" <?= (int)$ch['tipo_id'] === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['nome']) ?></option><?php endforeach; ?></select></label>
            <label>Setor<select name="setor_id"><?php foreach (q_all('SELECT id, nome FROM setores ORDER BY nome') as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (int)$ch['setor_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['nome']) ?></option><?php endforeach; ?></select></label>
            <label>Responsável<select name="responsavel_id"><option value="">Não atribuído</option><?php foreach (q_all("SELECT id, nome FROM usuarios WHERE perfil IN ('desenvolvedor','admin') AND ativo = 1 ORDER BY nome") as $d): ?><option value="<?= (int)$d['id'] ?>" <?= (int)$ch['responsavel_id'] === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['nome']) ?></option><?php endforeach; ?></select></label>
            <?php if ($ch['cobranca'] === 'orcamento'): ?>
              <label>Valor (R$)<input name="orc_valor" value="<?= e(number_format((float)$ch['orc_valor'], 2, ',', '.')) ?>"></label>
              <label>Horas<input name="orc_horas" value="<?= e((string)(float)$ch['orc_horas']) ?>"></label>
              <label>Prazo de entrega<input type="date" name="orc_prazo" value="<?= e($ch['orc_prazo']) ?>"></label>
            <?php endif; ?>
          <?php endif; ?>
          <button class="btn btn-primario">Salvar alterações</button>
        </form>
      </details>
    <?php endif; ?>

    <?php if (pode_cancelar($u, $ch)): ?>
      <details class="card">
        <summary><h3>Cancelar chamado</h3></summary>
        <form method="post" class="form form-compacto">
          <?= csrf_field() ?><input type="hidden" name="acao" value="cancelar">
          <textarea name="mensagem" rows="2" required placeholder="Motivo do cancelamento"></textarea>
          <button class="btn btn-perigo" onclick="return confirm('Cancelar este chamado?')">Cancelar chamado</button>
        </form>
      </details>
    <?php endif; ?>
  </aside>
</div>
<?php layout_fim();
