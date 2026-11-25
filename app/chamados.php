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
 * Admin e Desenvolvedor: tudo. Gestor: setores que gere + próprio setor.
 * Solicitante: próprio setor. Todos: chamados em que são coautores/expectadores.
 */
function vis_where(array $u, array &$params, string $a = 'c'): string
{
    if (tem_perfil($u, 'admin', 'desenvolvedor')) {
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
    if (tem_perfil($u, 'admin', 'desenvolvedor')) {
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
    if (tem_perfil($u, 'admin', 'desenvolvedor') || (int)$ch['solicitante_id'] === (int)$u['id'] || do_setor($u, $ch)) {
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
    registrar_evento((int)$ch['id'], (int)$u['id'], 'status', $msg, $antigo, $novo);
    marcar_primeira_resposta($ch, $u);

    $ch = carregar_chamado((int)$ch['id']);
    $corpo = '<p><strong>' . e(status_nome($antigo)) . '</strong> &rarr; <strong>' . e(status_nome($novo)) . '</strong></p>';
    if ($msg !== '') {
        $corpo .= '<p style="background:#f9fafb;border-left:3px solid #9ca3af;padding:10px 14px;margin:12px 0">' . nl2br(e($msg)) . '</p>';
    }
    notificar($ch, 'Chamado #' . $ch['id'] . ' – ' . status_nome($novo), $corpo, $u, 'etapa');
}

/** E-mails de todos os envolvidos no chamado */
function destinatarios(array $ch, ?int $excluirUid = null, bool $incluirTodosDevs = false): array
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
    return array_column(q_all('SELECT email FROM usuarios WHERE ativo = 1 AND id IN (' . implode(',', $ph) . ')', $p), 'email');
}

/**
 * Notifica os envolvidos por e-mail (respeita os botões liga/desliga das Configurações).
 * $tipo: 'etapa' | 'comentario' | 'novo'
 */
function notificar(array $ch, string $assunto, string $corpoHtml, array $ator, string $tipo = 'etapa'): void
{
    if (setting('email_ativo', '1') !== '1') {
        return;
    }
    if ($tipo === 'comentario' && setting('email_comentarios', '1') !== '1') {
        return;
    }
    $dest = destinatarios($ch, (int)$ator['id'], $tipo === 'novo');
    if (!$dest) {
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
    Mailer::enviar($dest, $assunto, $html);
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
