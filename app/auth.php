<?php
declare(strict_types=1);

const PERFIS = [
    'admin'         => 'Administrador',
    'gestor'        => 'Gestor',
    'solicitante'   => 'Solicitante',
    'desenvolvedor' => 'Desenvolvedor (Baliza)',
];

function usuario_atual(): ?array
{
    static $u = false;
    if ($u !== false) {
        return $u;
    }
    $u = null;
    $id = (int)($_SESSION['uid'] ?? 0);
    if ($id <= 0) {
        return null;
    }
    $agora = time();
    // Validade da sessão: inatividade e tempo máximo
    if ($agora - (int)($_SESSION['ultimo'] ?? 0) > SESSAO_INATIVIDADE || $agora - (int)($_SESSION['inicio'] ?? 0) > SESSAO_MAXIMA) {
        encerrar_sessao('Sua sessão expirou. Entre novamente.');
        return null;
    }
    $row = q_one('SELECT u.*, s.nome AS setor_nome FROM usuarios u LEFT JOIN setores s ON s.id = u.setor_id WHERE u.id = :id', ['id' => $id]);
    if (!$row || (int)$row['ativo'] !== 1) {
        encerrar_sessao();
        return null;
    }
    // Senha trocada em outro lugar: as demais sessões deixam de valer
    if ((int)($row['sessao_versao'] ?? 0) !== (int)($_SESSION['sv'] ?? 0)) {
        encerrar_sessao('Sua senha foi alterada. Entre novamente.');
        return null;
    }
    $_SESSION['ultimo'] = $agora;
    return $u = $row;
}

/** Encerra a sessão atual (mantém uma sessão nova e vazia para a mensagem) */
function encerrar_sessao(?string $aviso = null): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    if ($aviso) {
        flash('aviso', $aviso);
    }
}

/** Invalida as outras sessões do usuário (troca/redefinição de senha) */
function renovar_versao_sessao(int $uid): void
{
    q('UPDATE usuarios SET sessao_versao = sessao_versao + 1 WHERE id = :i', ['i' => $uid]);
    if ((int)($_SESSION['uid'] ?? 0) === $uid) {
        $_SESSION['sv'] = (int)q_val('SELECT sessao_versao FROM usuarios WHERE id = :i', ['i' => $uid]);
    }
}

function exigir_login(): array
{
    if (!db_instalado()) {
        redirect('install.php');
    }
    migrar_banco();
    $u = usuario_atual();
    if (!$u) {
        $_SESSION['voltar'] = $_SERVER['REQUEST_URI'] ?? '';
        redirect('login.php');
    }
    $script = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if ((int)$u['trocar_senha'] === 1 && !in_array($script, ['perfil.php', 'logout.php'], true)) {
        flash('aviso', 'Defina uma nova senha para continuar.');
        redirect('perfil.php');
    }
    csrf_check();
    return $u;
}

function tem_perfil(array $u, string ...$perfis): bool
{
    return in_array($u['perfil'], $perfis, true);
}

function exigir_perfil(array $u, string ...$perfis): void
{
    if (!tem_perfil($u, ...$perfis)) {
        http_response_code(403);
        layout_inicio('Acesso negado', '');
        echo '<div class="card"><h2>Acesso negado</h2><p>Você não tem permissão para acessar esta página.</p><a class="btn" href="' . e(url('index.php')) . '">Voltar ao painel</a></div>';
        layout_fim();
        exit;
    }
}

/** Setores que o usuário "enxerga": o próprio + os que gere (gestor) */
function setores_do_usuario(array $u): array
{
    static $cache = [];
    $id = (int)$u['id'];
    if (isset($cache[$id])) {
        return $cache[$id];
    }
    $ids = [];
    if (!empty($u['setor_id'])) {
        $ids[] = (int)$u['setor_id'];
    }
    if ($u['perfil'] === 'gestor') {
        foreach (q_all('SELECT setor_id FROM gestor_setores WHERE usuario_id = :u', ['u' => $id]) as $r) {
            $ids[] = (int)$r['setor_id'];
        }
    }
    return $cache[$id] = array_values(array_unique($ids));
}

function login_bloqueado(string $ip): bool
{
    $desde = date('Y-m-d H:i:s', time() - 15 * 60);
    $n = (int)q_val('SELECT COUNT(*) FROM login_tentativas WHERE ip = :ip AND criado_em >= :d', ['ip' => $ip, 'd' => $desde]);
    return $n >= 8;
}

/** @return true|string  true = ok, string = mensagem de erro */
function tentar_login(string $email, string $senha)
{
    $ip = client_ip();
    if (login_bloqueado($ip)) {
        return 'Muitas tentativas. Aguarde 15 minutos e tente novamente.';
    }
    $u = q_one('SELECT * FROM usuarios WHERE email = :e', ['e' => mb_strtolower($email)]);
    if (!$u || !password_verify($senha, $u['senha_hash'])) {
        q_insert('login_tentativas', ['ip' => $ip, 'email' => mb_substr($email, 0, 160), 'criado_em' => agora()]);
        return 'E-mail ou senha incorretos.';
    }
    if ((int)$u['ativo'] !== 1) {
        return 'Usuário desativado. Fale com o administrador.';
    }
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$u['id'];
    $_SESSION['sv'] = (int)($u['sessao_versao'] ?? 0);
    $_SESSION['inicio'] = $_SESSION['ultimo'] = time();
    q('DELETE FROM login_tentativas WHERE ip = :ip', ['ip' => $ip]);
    q_update('usuarios', (int)$u['id'], ['ultimo_login' => agora()]);
    if (password_needs_rehash($u['senha_hash'], PASSWORD_DEFAULT)) {
        q_update('usuarios', (int)$u['id'], ['senha_hash' => password_hash($senha, PASSWORD_DEFAULT)]);
    }
    return true;
}

function validar_senha(string $s): ?string
{
    if (mb_strlen($s) < 8) {
        return 'A senha precisa ter pelo menos 8 caracteres.';
    }
    if (!preg_match('/[A-Za-z]/', $s) || !preg_match('/\d/', $s)) {
        return 'A senha precisa ter letras e números.';
    }
    return null;
}
