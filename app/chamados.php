<?php
declare(strict_types=1);

/* ============================================================
 * REGRAS DO CHAMADO
 * ============================================================ */

// Prioridades (padrão de mercado – ITIL simplificado)
const PRIORIDADES = [
    1 => ['nome' => 'Crítica', 'classe' => 'critica', 'desc' => 'Sistema parado ou impede faturamento / obrigação fiscal.'],
    2 => ['nome' => 'Alta',    'classe' => 'alta',    'desc' => 'Afeta uma operação importante e não há alternativa.'],
    3 => ['nome' => 'Média',   'classe' => 'media',   'desc' => 'Afeta a operação, mas existe alternativa temporária.'],
    4 => ['nome' => 'Baixa',   'classe' => 'baixa',   'desc' => 'Melhoria, ajuste visual ou dúvida, sem urgência.'],
];

// SLA padrão (horas corridas com a Baliza) – editável em Configurações
const SLA_PADRAO = [1 => 24, 2 => 72, 3 => 168, 4 => 360];

// "com" = quem precisa agir. O relógio de tempo de resposta só corre quando está com a Baliza.
const STATUS = [
    'aberto'               => ['nome' => 'Aberto',                      'com' => 'baliza', 'final' => false],
    'em_analise'           => ['nome' => 'Em análise',                  'com' => 'baliza', 'final' => false],
    'aguardando_solicitante' => ['nome' => 'Aguardando o solicitante',   'com' => 'russi',  'final' => false],
    'aguardando_aprovacao' => ['nome' => 'Aguardando aprovação', 'com' => 'russi', 'final' => false],
    'em_desenvolvimento'   => ['nome' => 'Em desenvolvimento',          'com' => 'baliza', 'final' => false],
    'em_teste'             => ['nome' => 'Em teste / homologação',      'com' => 'russi',  'final' => false],
    'concluido'            => ['nome' => 'Concluído',                   'com' => null,     'final' => true],
    'cancelado'            => ['nome' => 'Cancelado',                   'com' => null,     'final' => true],
];

const STATUS_FINAIS = ['concluido', 'cancelado'];

const COBRANCA = [
    'manutencao' => 'Coberto pela taxa de manutenção',
    'orcamento'  => 'Orçamento novo',
    'misto'      => 'Manutenção + orçamento adicional',
];

const ORC_STATUS = [
    'coberto'     => 'Coberto pela manutenção',
    'pendente'    => 'Aguardando aprovação',
    'aprovado'    => 'Aprovado',
    'recusado'    => 'Recusado',
    'substituido' => 'Substituído',
    'cancelado'   => 'Cancelado com o chamado',
];

const ORC_MODALIDADE = [
    'inicial'      => 'Inicial',
    'acrescimo'    => 'Acréscimo',
    'substituicao' => 'Substituição',
];

function status_nome(?string $s): string
{
    return STATUS[$s]['nome'] ?? (string)$s;
}

function status_badge(string $s): string
{
    return '<span class="badge st-' . e($s) . '">' . e(status_nome($s)) . '</span>';
}

function prioridade_badge(int $p): string
{
    $x = PRIORIDADES[$p] ?? PRIORIDADES[3];
    return '<span class="prio prio-' . $x['classe'] . '" title="' . e($x['desc']) . '">' . e($x['nome']) . '</span>';
}

function com_quem_badge(string $s): string
{
    $c = STATUS[$s]['com'] ?? null;
    if ($c === 'baliza') {
        return '<span class="com com-baliza">Com a Baliza</span>';
    }
    if ($c === 'russi') {
        return '<span class="com com-russi">Com a Russi</span>';
    }
    return '';
}

function eh_final(string $s): bool
{
    return in_array($s, STATUS_FINAIS, true);
}

/* ---------- Tempo / SLA ---------- */

/** Segundos acumulados aguardando a Baliza (inclui o período em andamento) */
function tempo_baliza(array $ch): int
{
    $t = (int)$ch['tempo_baliza_seg'];
    if (!empty($ch['aguardando_desde'])) {
        $t += max(0, time() - (int)strtotime($ch['aguardando_desde']));
    }
    return $t;
}

function sla_horas(int $prio): int
{
    return max(1, (int)setting('sla_p' . $prio, SLA_PADRAO[$prio] ?? 168));
}

/** @return array{seg:int,limite:int,pct:int,estourado:bool,classe:string} */
function sla_info(array $ch): array
{
    $seg = tempo_baliza($ch);
    $limite = sla_horas((int)$ch['prioridade']) * 3600;
    $pct = (int)min(100, round($seg / $limite * 100));
    $estourado = $seg > $limite;
    $classe = $estourado ? 'sla-estourado' : ($pct >= 75 ? 'sla-alerta' : 'sla-ok');
    return compact('seg', 'limite', 'pct', 'estourado', 'classe');
}

function atrasado(array $ch): bool
{
    return !empty($ch['data_limite']) && !eh_final($ch['status']) && $ch['data_limite'] < hoje();
}

/* ---------- Visibilidade e permissões ---------- */

/**
 * Cláusula WHERE com o que o usuário pode ver.
 * Admin, Gestor e Desenvolvedor: todos os setores.
 * Solicitante: próprio setor. Todos: chamados em que são coautores/expectadores.
 */
function vis_where(array $u, array &$params, string $a = 'c'): string
{
    if (tem_perfil($u, 'admin', 'desenvolvedor', 'gestor')) {
        return '1=1';
    }
    $params['vis_uid'] = (int)$u['id'];
    $params['vis_uid2'] = (int)$u['id'];
    $conds = [
        "$a.solicitante_id = :vis_uid",
        "EXISTS (SELECT 1 FROM chamado_participantes vp WHERE vp.chamado_id = $a.id AND vp.usuario_id = :vis_uid2)",
    ];
    $set = setores_do_usuario($u);
    if ($set) {
        $ph = [];
        foreach ($set as $i => $sid) {
            $ph[] = ':vis_s' . $i;
            $params['vis_s' . $i] = $sid;
        }
        $conds[] = "$a.setor_id IN (" . implode(',', $ph) . ')';
    }
    return '(' . implode(' OR ', $conds) . ')';
}

function papel_participante(array $u, array $ch): ?string
{
    $p = q_val('SELECT papel FROM chamado_participantes WHERE chamado_id = :c AND usuario_id = :u', ['c' => $ch['id'], 'u' => $u['id']]);
    return $p ?: null;
}

function do_setor(array $u, array $ch): bool
{
    return in_array((int)$ch['setor_id'], setores_do_usuario($u), true);
}

function pode_ver(array $u, array $ch): bool
{
    if (tem_perfil($u, 'admin', 'desenvolvedor', 'gestor')) {
        return true;
    }
    if ((int)$ch['solicitante_id'] === (int)$u['id'] || do_setor($u, $ch)) {
        return true;
    }
    return papel_participante($u, $ch) !== null;
}

/** Expectador que só enxerga por ter sido adicionado: apenas acompanha */
function somente_expectador(array $u, array $ch): bool
{
    if (tem_perfil($u, 'admin', 'desenvolvedor', 'gestor') || (int)$ch['solicitante_id'] === (int)$u['id'] || do_setor($u, $ch)) {
        return false;
    }
    return papel_participante($u, $ch) === 'expectador';
}

function pode_comentar(array $u, array $ch): bool
{
    return pode_ver($u, $ch) && !somente_expectador($u, $ch);
}

function eh_gestor_do_setor(array $u, array $ch): bool
{
    return $u['perfil'] === 'gestor' && do_setor($u, $ch);
}

function pode_gerir_participantes(array $u, array $ch): bool
{
    return tem_perfil($u, 'admin') || eh_gestor_do_setor($u, $ch);
}

function pode_decidir_orcamento(array $u, array $ch): bool
{
    return tem_perfil($u, 'admin') || eh_gestor_do_setor($u, $ch);
}

function pode_homologar(array $u, array $ch): bool
{
    if (tem_perfil($u, 'admin') || eh_gestor_do_setor($u, $ch) || (int)$ch['solicitante_id'] === (int)$u['id']) {
        return true;
    }
    return papel_participante($u, $ch) === 'coautor';
}

/** Chamados são abertos pela Russi; a equipe da Baliza (desenvolvedor) não abre */
function pode_abrir_chamado(array $u): bool
{
    return !tem_perfil($u, 'desenvolvedor');
}

function pode_agir_como_dev(array $u): bool
{
    return tem_perfil($u, 'admin', 'desenvolvedor');
}

function pode_cancelar(array $u, array $ch): bool
{
    return !eh_final($ch['status']) && (tem_perfil($u, 'admin') || eh_gestor_do_setor($u, $ch));
}

/** Solicitante/coautor podem editar título, descrição e data enquanto o chamado está "Aberto" */
function pode_editar_basico(array $u, array $ch): bool
{
    if (tem_perfil($u, 'admin')) {
        return true;
    }
    if ($ch['status'] !== 'aberto') {
        return false;
    }
    return (int)$ch['solicitante_id'] === (int)$u['id'] || papel_participante($u, $ch) === 'coautor';
}

/* ---------- Leitura ---------- */

function carregar_chamado(int $id): ?array
{
    return q_one(
        'SELECT c.*, t.nome AS tipo_nome, s.nome AS setor_nome,
                us.nome AS solicitante_nome, us.email AS solicitante_email,
                ur.nome AS responsavel_nome, ud.nome AS orc_decidido_nome
           FROM chamados c
           JOIN tipos t ON t.id = c.tipo_id
           JOIN setores s ON s.id = c.setor_id
           JOIN usuarios us ON us.id = c.solicitante_id
      LEFT JOIN usuarios ur ON ur.id = c.responsavel_id
      LEFT JOIN usuarios ud ON ud.id = c.orc_decidido_por
          WHERE c.id = :id',
        ['id' => $id]
    );
}

/* ---------- Escrita ---------- */

function registrar_evento(int $chId, ?int $uid, string $tipo, string $msg = '', ?string $de = null, ?string $para = null): int
{
    return q_insert('chamado_eventos', [
        'chamado_id' => $chId,
        'usuario_id' => $uid,
        'tipo'       => $tipo,
        'status_de'  => $de,
        'status_para' => $para,
        'mensagem'   => $msg,
        'criado_em'  => agora(),
    ]);
}

/** Primeira resposta = primeira ação de alguém da Baliza */
function marcar_primeira_resposta(array $ch, array $u): void
{
    if ($u['perfil'] === 'desenvolvedor' && empty($ch['primeira_resposta_em'])) {
        q_update('chamados', (int)$ch['id'], ['primeira_resposta_em' => agora()]);
    }
}

/**
 * Muda o status controlando o relógio "aguardando a Baliza" e avisa os envolvidos.
 */
function mudar_status(array $ch, string $novo, array $u, string $msg = '', array $extra = []): void
{
    $antigo = $ch['status'];
    $ag = agora();
    $campos = $extra;
    $campos['status'] = $novo;
    $campos['atualizado_em'] = $ag;

    $eraBaliza = (STATUS[$antigo]['com'] ?? null) === 'baliza';
    $seraBaliza = (STATUS[$novo]['com'] ?? null) === 'baliza';

    if ($eraBaliza && !$seraBaliza) {
        $campos['tempo_baliza_seg'] = tempo_baliza($ch);
        $campos['aguardando_desde'] = null;
    } elseif (!$eraBaliza && $seraBaliza) {
        $campos['aguardando_desde'] = $ag;
    }
    if ($novo === 'concluido') {
        $campos['concluido_em'] = $ag;
    } elseif (!eh_final($novo)) {
        $campos['concluido_em'] = null;
    }

    q_update('chamados', (int)$ch['id'], $campos);
    if ($novo === 'cancelado') {
        // Orçamento que ainda aguardava aprovação deixa de valer junto com o chamado
        q("UPDATE chamado_orcamentos SET status = 'cancelado' WHERE chamado_id = :c AND status = 'pendente'", ['c' => $ch['id']]);
        recalcular_cobranca((int)$ch['id']);
    }
    registrar_evento((int)$ch['id'], (int)$u['id'], 'status', $msg, $antigo, $novo);
    marcar_primeira_resposta($ch, $u);

    $ch = carregar_chamado((int)$ch['id']);
    $corpo = '<p><strong>' . e(status_nome($antigo)) . '</strong> &rarr; <strong>' . e(status_nome($novo)) . '</strong></p>';
    if ($msg !== '') {
        $corpo .= '<p style="background:#f9fafb;border-left:3px solid #9ca3af;padding:10px 14px;margin:12px 0">' . nl2br(e($msg)) . '</p>';
    }
    if ($novo === 'concluido') {
        $corpo .= '<p>Chamado concluído. O solicitante pode avaliar o atendimento da Baliza (nota de 1 a 5) na página do chamado.</p>';
    }
    notificar($ch, 'Chamado #' . $ch['id'] . ' – ' . status_nome($novo), $corpo, $u, 'etapa');
}

/** Ids de todos os envolvidos no chamado (sem quem fez a ação) */
function destinatarios_ids(array $ch, ?int $excluirUid = null, bool $incluirTodosDevs = false): array
{
    $ids = [(int)$ch['solicitante_id']];
    if (!empty($ch['responsavel_id'])) {
        $ids[] = (int)$ch['responsavel_id'];
    }
    foreach (q_all('SELECT usuario_id FROM chamado_participantes WHERE chamado_id = :c', ['c' => $ch['id']]) as $r) {
        $ids[] = (int)$r['usuario_id'];
    }
    // Gestores do setor
    foreach (q_all(
        "SELECT u.id FROM usuarios u WHERE u.perfil = 'gestor' AND (u.setor_id = :s1 OR EXISTS (SELECT 1 FROM gestor_setores g WHERE g.usuario_id = u.id AND g.setor_id = :s2))",
        ['s1' => $ch['setor_id'], 's2' => $ch['setor_id']]
    ) as $r) {
        $ids[] = (int)$r['id'];
    }
    // Sem responsável definido (ou chamado novo): toda a equipe da Baliza é avisada
    if ($incluirTodosDevs || empty($ch['responsavel_id'])) {
        foreach (q_all("SELECT id FROM usuarios WHERE perfil = 'desenvolvedor'") as $r) {
            $ids[] = (int)$r['id'];
        }
    }
    $ids = array_values(array_unique(array_filter($ids, fn($i) => $i !== $excluirUid)));
    if (!$ids) {
        return [];
    }
    $ph = [];
    $p = [];
    foreach ($ids as $i => $id) {
        $ph[] = ':d' . $i;
        $p['d' . $i] = $id;
    }
    return array_map('intval', array_column(q_all('SELECT id FROM usuarios WHERE ativo = 1 AND id IN (' . implode(',', $ph) . ')', $p), 'id'));
}

function emails_dos_usuarios(array $ids): array
{
    if (!$ids) {
        return [];
    }
    $ph = [];
    $p = [];
    foreach (array_values($ids) as $i => $id) {
        $ph[] = ':e' . $i;
        $p['e' . $i] = (int)$id;
    }
    return array_column(q_all('SELECT email FROM usuarios WHERE id IN (' . implode(',', $ph) . ')', $p), 'email');
}

/**
 * Avisa os envolvidos: aviso no sistema (sininho, sempre) e e-mail
 * (respeita os botões liga/desliga das Configurações; vai pela fila).
 * $tipo: 'etapa' | 'comentario' | 'novo'
 */
function notificar(array $ch, string $assunto, string $corpoHtml, array $ator, string $tipo = 'etapa'): void
{
    $ids = destinatarios_ids($ch, (int)$ator['id'], $tipo === 'novo');
    if (!$ids) {
        return;
    }
    criar_avisos($ids, (int)$ch['id'], $assunto, $ator['nome'] . ': ' . texto_do_html($corpoHtml));

    if (setting('email_ativo', '1') !== '1') {
        return;
    }
    if ($tipo === 'comentario' && setting('email_comentarios', '1') !== '1') {
        return;
    }
    $resumo = '<table cellpadding="0" cellspacing="0" style="font-size:13px;color:#4b5563;margin:0 0 14px">'
        . '<tr><td style="padding:2px 12px 2px 0">Chamado</td><td><strong>#' . (int)$ch['id'] . ' – ' . e($ch['titulo']) . '</strong></td></tr>'
        . '<tr><td style="padding:2px 12px 2px 0">Prioridade</td><td>' . e(PRIORIDADES[(int)$ch['prioridade']]['nome']) . '</td></tr>'
        . '<tr><td style="padding:2px 12px 2px 0">Setor</td><td>' . e($ch['setor_nome']) . '</td></tr>'
        . '<tr><td style="padding:2px 12px 2px 0">Status</td><td>' . e(status_nome($ch['status'])) . '</td></tr>'
        . '<tr><td style="padding:2px 12px 2px 0">Por</td><td>' . e($ator['nome']) . '</td></tr>'
        . '</table>';
    $html = Mailer::modelo($assunto, $resumo . $corpoHtml, url_abs('chamado.php?id=' . (int)$ch['id']));
    enfileirar_email(emails_dos_usuarios($ids), $assunto, $html);
}

/* ---------- Anexos ---------- */

function upload_max_bytes(): int
{
    return max(1, (int)setting('upload_max_mb', '5')) * 1048576;
}

/**
 * Salva os anexos enviados no campo $campo. Os arquivos ficam no disco (storage/uploads),
 * fora da pasta pública – o banco guarda só o nome e o caminho.
 * @return array{0:int,1:string[]}  [quantidade salva, erros]
 */
function salvar_anexos(int $chId, ?int $eventoId, int $uid, string $campo = 'anexos'): array
{
    $erros = [];
    $ok = 0;
    if (empty($_FILES[$campo]) || !is_array($_FILES[$campo]['name'])) {
        return [0, []];
    }
    $f = $_FILES[$campo];
    $max = upload_max_bytes();
    $exts = cfg('upload_ext', []);
    $base = rtrim((string)cfg('upload_dir'), '/');
    $sub = date('Y/m');
    if (!is_dir("$base/$sub") && !mkdir("$base/$sub", 0775, true) && !is_dir("$base/$sub")) {
        return [0, ['Não foi possível criar a pasta de anexos.']];
    }
    $n = count($f['name']);
    for ($i = 0; $i < $n; $i++) {
        if ($f['error'][$i] === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $nome = basename((string)$f['name'][$i]);
        if ($f['error'][$i] === UPLOAD_ERR_INI_SIZE || $f['error'][$i] === UPLOAD_ERR_FORM_SIZE || $f['size'][$i] > $max) {
            $erros[] = "\"$nome\" passa do limite de " . fmt_bytes($max) . '.';
            continue;
        }
        if ($f['error'][$i] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'][$i])) {
            $erros[] = "Falha ao enviar \"$nome\".";
            continue;
        }
        $ext = strtolower(pathinfo($nome, PATHINFO_EXTENSION));
        if (!in_array($ext, $exts, true)) {
            $erros[] = "\"$nome\": tipo de arquivo não permitido.";
            continue;
        }
        $arquivo = $sub . '/' . bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($f['tmp_name'][$i], "$base/$arquivo")) {
            $erros[] = "Não foi possível salvar \"$nome\".";
            continue;
        }
        $mime = function_exists('mime_content_type') ? (mime_content_type("$base/$arquivo") ?: null) : null;
        q_insert('anexos', [
            'chamado_id'    => $chId,
            'evento_id'     => $eventoId,
            'usuario_id'    => $uid,
            'nome_original' => mb_substr($nome, 0, 255),
            'arquivo'       => $arquivo,
            'tamanho'       => (int)$f['size'][$i],
            'mime'          => $mime,
            'criado_em'     => agora(),
        ]);
        $ok++;
    }
    return [$ok, $erros];
}

/* ============================================================
 * HISTÓRICO DE ORÇAMENTO / COBRANÇA
 * Cada classificação da Baliza vira um lançamento em chamado_orcamentos.
 * "Vigentes" = lançamentos que valem hoje (coberto pela manutenção ou orçamento aprovado).
 * Um novo lançamento pode ser ACRÉSCIMO (soma aos vigentes) ou SUBSTITUIÇÃO (passa a valer no lugar deles).
 * ============================================================ */

function orcamentos(int $chId): array
{
    return q_all(
        'SELECT o.*, uc.nome AS criado_nome, ud.nome AS decidido_nome
           FROM chamado_orcamentos o
      LEFT JOIN usuarios uc ON uc.id = o.criado_por
      LEFT JOIN usuarios ud ON ud.id = o.decidido_por
          WHERE o.chamado_id = :c ORDER BY o.id',
        ['c' => $chId]
    );
}

function orcamentos_vigentes(int $chId): array
{
    return q_all("SELECT * FROM chamado_orcamentos WHERE chamado_id = :c AND status IN ('coberto','aprovado') ORDER BY id", ['c' => $chId]);
}

function orcamento_pendente(int $chId): ?array
{
    return q_one("SELECT * FROM chamado_orcamentos WHERE chamado_id = :c AND status = 'pendente' ORDER BY id DESC", ['c' => $chId]);
}

/** @return array{manutencao:bool, valor:float, horas:float, qtd:int} */
function resumo_vigente(array $vigentes): array
{
    $r = ['manutencao' => false, 'valor' => 0.0, 'horas' => 0.0, 'qtd' => 0];
    foreach ($vigentes as $o) {
        if ($o['tipo'] === 'manutencao') {
            $r['manutencao'] = true;
        } else {
            $r['valor'] += (float)$o['valor'];
            $r['horas'] += (float)$o['horas'];
            $r['qtd']++;
        }
    }
    return $r;
}

function descrever_vigente(array $r): string
{
    $p = [];
    if ($r['manutencao']) {
        $p[] = 'coberto pela manutenção';
    }
    if ($r['qtd'] > 0) {
        $p[] = fmt_moeda($r['valor']) . ' (' . fmt_horas($r['horas']) . ')';
    }
    return $p ? implode(' + ', $p) : 'nada aprovado';
}

/** Recalcula o resumo de cobrança gravado no chamado (usado em listas, painel e relatórios) */
function recalcular_cobranca(int $chId): void
{
    $vig = orcamentos_vigentes($chId);
    $r = resumo_vigente($vig);
    $pend = orcamento_pendente($chId);
    $ultimoOrc = q_one("SELECT * FROM chamado_orcamentos WHERE chamado_id = :c AND tipo = 'orcamento' ORDER BY id DESC", ['c' => $chId]);
    $ultimaDecisao = q_one("SELECT * FROM chamado_orcamentos WHERE chamado_id = :c AND tipo = 'orcamento' AND decidido_em IS NOT NULL ORDER BY decidido_em DESC, id DESC", ['c' => $chId]);

    if ($r['manutencao'] && $r['qtd'] > 0) {
        $cob = 'misto';
    } elseif ($r['manutencao']) {
        $cob = 'manutencao';
    } elseif ($r['qtd'] > 0 || $pend) {
        $cob = 'orcamento';
    } else {
        $cob = null;
    }
    if ($pend) {
        $st = 'pendente';
    } elseif ($r['qtd'] > 0) {
        $st = 'aprovado';
    } elseif ($ultimoOrc && $ultimoOrc['status'] === 'recusado') {
        $st = 'recusado';
    } else {
        $st = null;
    }
    $prazo = null;
    foreach (array_merge($vig, $pend ? [$pend] : []) as $o) {
        if (!empty($o['prazo']) && ($prazo === null || $o['prazo'] > $prazo)) {
            $prazo = $o['prazo'];
        }
    }
    q_update('chamados', $chId, [
        'cobranca'           => $cob,
        'orc_valor'          => $r['qtd'] > 0 ? $r['valor'] : null,
        'orc_horas'          => $r['qtd'] > 0 ? $r['horas'] : null,
        'orc_prazo'          => $prazo,
        'orc_status'         => $st,
        'orc_pendente_valor' => $pend ? $pend['valor'] : null,
        'orc_justificativa'  => $ultimaDecisao['justificativa'] ?? null,
        'orc_decidido_por'   => $ultimaDecisao['decidido_por'] ?? null,
        'orc_decidido_em'    => $ultimaDecisao['decidido_em'] ?? null,
    ]);
}

/**
 * Coloca em vigor uma SUBSTITUIÇÃO: os lançamentos vigentes passam a "substituído".
 * Retorna a soma dos valores substituídos (para calcular o impacto líquido).
 */
function aplicar_substituicao(int $chId, int $novoId): float
{
    $soma = 0.0;
    $ag = agora();
    foreach (orcamentos_vigentes($chId) as $o) {
        if ((int)$o['id'] === $novoId) {
            continue;
        }
        $soma += (float)$o['valor'];
        q_update('chamado_orcamentos', (int)$o['id'], ['status' => 'substituido', 'substituido_por' => $novoId, 'substituido_em' => $ag]);
    }
    q_update('chamado_orcamentos', $novoId, ['valor_substituido' => $soma]);
    return $soma;
}

/** Texto que explica o efeito de um lançamento sobre o que está vigente */
function efeito_lancamento(string $tipo, string $modalidade, float $valor, array $vigente): string
{
    $atual = descrever_vigente($vigente);
    if ($tipo === 'manutencao') {
        if ($modalidade === 'substituicao') {
            return 'Substitui o que estava valendo (' . $atual . '). Passa a ser coberto só pela manutenção'
                . ($vigente['valor'] > 0 ? ' – redução de ' . fmt_moeda($vigente['valor']) . '.' : '.');
        }
        if ($modalidade === 'acrescimo') {
            return 'Acréscimo coberto pela manutenção, sem custo extra. Continua valendo: ' . $atual . '.';
        }
        return 'Coberto pela taxa de manutenção, sem custo extra.';
    }
    if ($modalidade === 'acrescimo') {
        return 'Acréscimo de ' . fmt_moeda($valor) . ' ao que já vale (' . $atual . '). Total de orçamento passa a ' . fmt_moeda($vigente['valor'] + $valor) . '.';
    }
    if ($modalidade === 'substituicao') {
        $dif = $valor - $vigente['valor'];
        return 'Substitui o que estava valendo (' . $atual . '). Total de orçamento passa a ' . fmt_moeda($valor)
            . ' (diferença ' . ($dif >= 0 ? '+' : '−') . fmt_moeda(abs($dif)) . ')'
            . ($vigente['manutencao'] ? ' e deixa de ser coberto pela manutenção.' : '.');
    }
    return '';
}

/** Lançamento de orçamento que o admin pode corrigir: o pendente ou, se não houver, o último aprovado */
function orcamento_editavel(int $chId): ?array
{
    return orcamento_pendente($chId)
        ?? q_one("SELECT * FROM chamado_orcamentos WHERE chamado_id = :c AND tipo = 'orcamento' AND status = 'aprovado' ORDER BY id DESC", ['c' => $chId]);
}

function orc_status_badge(string $s): string
{
    return '<span class="badge orc-' . e($s) . '">' . e(ORC_STATUS[$s] ?? $s) . '</span>';
}

function modalidade_badge(string $m): string
{
    return '<span class="badge mod-' . e($m) . '">' . e(ORC_MODALIDADE[$m] ?? $m) . '</span>';
}

/** Texto curto da cobrança para listas */
function cobranca_curta(array $c): string
{
    $pend = !empty($c['orc_pendente_valor']) ? ' <small class="pendente-mini">+' . fmt_moeda($c['orc_pendente_valor']) . ' pendente</small>' : '';
    switch ($c['cobranca']) {
        case 'misto':
            return 'Manut. + ' . fmt_moeda($c['orc_valor']) . $pend;
        case 'manutencao':
            return '<span class="muted">Manutenção</span>' . $pend;
        case 'orcamento':
            return ($c['orc_valor'] !== null ? fmt_moeda($c['orc_valor']) : '<span class="muted">—</span>') . $pend;
    }
    return $c['orc_status'] === 'recusado' ? '<span class="muted">Orç. recusado</span>' : '<span class="muted">—</span>';
}

/**
 * Lançamentos de cobrança do período (orçamentos e manutenção), para painel e relatório.
 * Aparecem TODOS (aprovados, recusados, pendentes, de chamados cancelados), mas só entram no
 * FECHAMENTO os aprovados de chamados CONCLUÍDOS dentro do período.
 * Linhas: lançamentos criados no período + todos os lançamentos dos chamados concluídos no período.
 * impacto = valor − valor substituído (substituições descontam o anterior); horas_impacto idem.
 * situacao: fechamento | a_faturar | concluido_fora | recusado | recusado_encerrado | pendente | cancelado
 */
function lancamentos_periodo(array $u, string $ini, string $fim, int $setor = 0): array
{
    $p = [];
    $w = vis_where($u, $p);
    if ($setor) {
        $w .= ' AND c.setor_id = :ls';
        $p['ls'] = $setor;
    }
    $rows = q_all(
        "SELECT o.*, c.titulo, c.status AS chamado_status, c.concluido_em AS chamado_concluido_em,
                s.nome AS setor_nome, ud.nome AS decidido_nome
           FROM chamado_orcamentos o
           JOIN chamados c ON c.id = o.chamado_id
           JOIN setores s ON s.id = c.setor_id
      LEFT JOIN usuarios ud ON ud.id = o.decidido_por
          WHERE $w
            AND (o.criado_em BETWEEN :li AND :lf
                 OR (c.status = 'concluido' AND c.concluido_em BETWEEN :li2 AND :lf2))
       ORDER BY c.id, o.id",
        $p + ['li' => $ini, 'lf' => $fim, 'li2' => $ini, 'lf2' => $fim]
    );
    foreach ($rows as &$r) {
        $horasSubst = 0.0;
        if ($r['modalidade'] === 'substituicao') {
            $horasSubst = (float)q_val("SELECT COALESCE(SUM(horas), 0) FROM chamado_orcamentos WHERE substituido_por = :i AND tipo = 'orcamento'", ['i' => $r['id']]);
        }
        $aprovado = $r['tipo'] === 'manutencao' || in_array($r['status'], ['aprovado', 'substituido'], true);
        $r['impacto'] = $aprovado ? (float)$r['valor'] - (float)$r['valor_substituido'] : 0.0;
        $r['horas_impacto'] = $aprovado ? (float)$r['horas'] - $horasSubst : 0.0;
        if ($r['status'] === 'recusado') {
            $r['situacao'] = $r['chamado_status'] === 'cancelado' ? 'recusado_encerrado' : 'recusado';
        } elseif ($r['status'] === 'pendente') {
            $r['situacao'] = 'pendente';
        } elseif ($r['chamado_status'] === 'cancelado') {
            $r['situacao'] = 'cancelado';
        } elseif ($r['chamado_status'] === 'concluido') {
            $r['situacao'] = ($r['chamado_concluido_em'] >= $ini && $r['chamado_concluido_em'] <= $fim) ? 'fechamento' : 'concluido_fora';
        } else {
            $r['situacao'] = 'a_faturar';
        }
        $r['considerado'] = $r['situacao'] === 'fechamento';
    }
    return $rows;
}

/**
 * Agrupa os lançamentos do período em UMA linha por chamado, com o valor final.
 * Valor final: aprovado vigente; se não houver, o pendente; se não houver, o último recusado.
 */
function orcamentos_por_chamado(array $lanc, string $ini, string $fim): array
{
    $grupos = [];
    foreach ($lanc as $l) {
        $grupos[(int)$l['chamado_id']][] = $l;
    }
    if (!$grupos) {
        return [];
    }
    $ph = [];
    $p = [];
    foreach (array_keys($grupos) as $i => $id) {
        $ph[] = ':g' . $i;
        $p['g' . $i] = $id;
    }
    $chs = [];
    foreach (q_all('SELECT c.*, s.nome AS setor_nome FROM chamados c JOIN setores s ON s.id = c.setor_id WHERE c.id IN (' . implode(',', $ph) . ')', $p) as $c) {
        $chs[(int)$c['id']] = $c;
    }
    $linhas = [];
    foreach ($grupos as $id => $ls) {
        $c = $chs[$id];
        $todos = orcamentos($id);   // histórico completo, em ordem
        $pend = null;
        $ultimoRecusado = null;
        foreach ($todos as $o) {
            if ($o['status'] === 'pendente') $pend = $o;
            if ($o['status'] === 'recusado' && $o['tipo'] === 'orcamento') $ultimoRecusado = $o;
        }
        $temAprovado = $c['orc_valor'] !== null;
        $valor = null;
        $horas = null;
        $origem = '';
        if ($temAprovado) {
            $valor = (float)$c['orc_valor'];
            $horas = (float)$c['orc_horas'];
            $origem = 'aprovado';
        } elseif ($pend) {
            $valor = (float)$pend['valor'];
            $horas = (float)$pend['horas'];
            $origem = 'pendente';
        } elseif ($c['cobranca'] === 'manutencao') {
            $valor = 0.0;
            $origem = 'manutencao';
        } elseif ($ultimoRecusado) {
            $valor = (float)$ultimoRecusado['valor'];
            $horas = (float)$ultimoRecusado['horas'];
            $origem = 'recusado';
        }

        // Situação do chamado para o fechamento
        if ($c['status'] === 'cancelado') {
            $sit = ($origem === 'recusado') ? 'recusado_encerrado' : 'cancelado';
        } elseif ($c['status'] === 'concluido') {
            $noPeriodo = $c['concluido_em'] >= $ini && $c['concluido_em'] <= $fim;
            $sit = !$noPeriodo ? 'concluido_fora' : ($temAprovado ? 'fechamento' : 'manutencao_ok');
        } elseif ($pend) {
            $sit = 'pendente';
        } elseif ($temAprovado) {
            $sit = 'a_faturar';
        } elseif ($origem === 'recusado') {
            $sit = 'recusado';
        } else {
            $sit = 'manutencao_andamento';
        }
        $linhas[] = [
            'chamado'     => $c,
            'cobranca'    => $c['cobranca'],
            'valor'       => $valor,
            'horas'       => $horas,
            'origem'      => $origem,
            'situacao'    => $sit,
            'considerado' => $sit === 'fechamento',
            'historico'   => $todos,
            'pendente'    => $pend,
        ];
    }
    usort($linhas, fn($a, $b) => (int)$a['chamado']['id'] <=> (int)$b['chamado']['id']);
    return $linhas;
}

const SITUACAO_LANC = [
    'fechamento'         => ['Considerado no fechamento', 'sit-ok'],
    'a_faturar'          => ['A faturar – chamado em andamento', 'sit-faturar'],
    'concluido_fora'     => ['Chamado concluído fora do período', 'sit-fora'],
    'pendente'           => ['Aguardando aprovação', 'sit-pendente'],
    'recusado'           => ['Recusado', 'sit-nao'],
    'recusado_encerrado' => ['Recusado e chamado encerrado', 'sit-nao'],
    'cancelado'          => ['Chamado cancelado', 'sit-nao'],
    'manutencao_ok'      => ['Coberto pela manutenção (sem custo)', 'sit-fora'],
    'manutencao_andamento' => ['Manutenção – em andamento', 'sit-fora'],
];

function situacao_badge(string $s): string
{
    [$rot, $cls] = SITUACAO_LANC[$s] ?? [$s, ''];
    return '<span class="badge ' . $cls . '">' . e($rot) . '</span>';
}

/** Fechamento = valor aprovado vigente dos chamados CONCLUÍDOS no período */
function fechamento_periodo(array $u, string $ini, string $fim, int $setor = 0): array
{
    $p = [];
    $w = vis_where($u, $p);
    if ($setor) {
        $w .= ' AND c.setor_id = :fs';
        $p['fs'] = $setor;
    }
    $r = q_one("SELECT COUNT(*) AS qtd, COALESCE(SUM(c.orc_valor), 0) AS valor, COALESCE(SUM(c.orc_horas), 0) AS horas
                  FROM chamados c WHERE $w AND c.status = 'concluido' AND c.orc_valor IS NOT NULL AND c.concluido_em BETWEEN :fi AND :ff",
        $p + ['fi' => $ini, 'ff' => $fim]);
    return ['qtd' => (int)$r['qtd'], 'valor' => (float)$r['valor'], 'horas' => (float)$r['horas']];
}

/** A faturar = valor aprovado vigente dos chamados em andamento (foto de hoje) */
function a_faturar(array $u, int $setor = 0): array
{
    $p = [];
    $w = vis_where($u, $p);
    if ($setor) {
        $w .= ' AND c.setor_id = :afs';
        $p['afs'] = $setor;
    }
    $r = q_one("SELECT COUNT(*) AS qtd, COALESCE(SUM(c.orc_valor), 0) AS valor FROM chamados c
                 WHERE $w AND c.status NOT IN ('concluido','cancelado') AND c.orc_valor IS NOT NULL", $p);
    return ['qtd' => (int)$r['qtd'], 'valor' => (float)$r['valor']];
}
