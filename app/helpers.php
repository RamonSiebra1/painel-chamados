<?php
declare(strict_types=1);

function cfg(string $key, $default = null)
{
    return $GLOBALS['CONFIG'][$key] ?? $default;
}

function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function url(string $path = ''): string
{
    return rtrim((string)cfg('base_path', ''), '/') . '/' . ltrim($path, '/');
}

function url_abs(string $path = ''): string
{
    return rtrim((string)cfg('app_url', ''), '/') . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function agora(): string
{
    return date('Y-m-d H:i:s');
}

function hoje(): string
{
    return date('Y-m-d');
}

function post(string $k, $default = '')
{
    $v = $_POST[$k] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function get(string $k, $default = '')
{
    $v = $_GET[$k] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/* ---------- CSRF ---------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!is_post()) {
        return;
    }
    $t = $_POST['_csrf'] ?? '';
    if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
        http_response_code(400);
        exit('Sessão expirada ou requisição inválida. Volte e tente novamente.');
    }
}

/* ---------- Mensagens ---------- */
function flash(string $tipo, string $msg): void
{
    $_SESSION['flash'][] = [$tipo, $msg];
}

function flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

/* ---------- Configurações gravadas no banco ---------- */
function setting(string $chave, $default = null)
{
    static $cache = null;
    if ($chave === '__reset') {
        $cache = null;
        return null;
    }
    if ($cache === null) {
        $cache = [];
        foreach (q_all('SELECT chave, valor FROM configuracoes') as $r) {
            $cache[$r['chave']] = $r['valor'];
        }
    }
    return array_key_exists($chave, $cache) ? $cache[$chave] : $default;
}

function setting_set(string $chave, $valor): void
{
    $existe = q_val('SELECT COUNT(*) FROM configuracoes WHERE chave = :c', ['c' => $chave]);
    if ($existe) {
        q('UPDATE configuracoes SET valor = :v WHERE chave = :c', ['v' => (string)$valor, 'c' => $chave]);
    } else {
        q('INSERT INTO configuracoes (chave, valor) VALUES (:c, :v)', ['c' => $chave, 'v' => (string)$valor]);
    }
    setting('__reset');
}

/* ---------- Formatação ---------- */
function fmt_data(?string $d): string
{
    if (!$d) {
        return '—';
    }
    $t = strtotime($d);
    return $t ? date('d/m/Y', $t) : '—';
}

function fmt_datahora(?string $d): string
{
    if (!$d) {
        return '—';
    }
    $t = strtotime($d);
    return $t ? date('d/m/Y H:i', $t) : '—';
}

/** Horas corridas; acima de 24h passa a mostrar em dias */
function fmt_duracao(int $seg): string
{
    if ($seg < 60) {
        return 'menos de 1 min';
    }
    if ($seg < 3600) {
        return floor($seg / 60) . ' min';
    }
    if ($seg < 86400) {
        $h = intdiv($seg, 3600);
        $m = intdiv($seg % 3600, 60);
        return $h . 'h' . ($m ? ' ' . str_pad((string)$m, 2, '0', STR_PAD_LEFT) . 'min' : '');
    }
    $d = intdiv($seg, 86400);
    $h = intdiv($seg % 86400, 3600);
    return $d . ($d === 1 ? ' dia' : ' dias') . ($h ? ' ' . $h . 'h' : '');
}

function fmt_moeda($v): string
{
    if ($v === null || $v === '') {
        return '—';
    }
    return 'R$' . "\u{00A0}" . number_format((float)$v, 2, ',', '.');
}

function fmt_horas($v): string
{
    if ($v === null || $v === '') {
        return '—';
    }
    $f = (float)$v;
    return rtrim(rtrim(number_format($f, 2, ',', '.'), '0'), ',') . 'h';
}

function fmt_bytes(int $b): string
{
    if ($b < 1024) {
        return $b . ' B';
    }
    if ($b < 1048576) {
        return round($b / 1024) . ' KB';
    }
    return number_format($b / 1048576, 1, ',', '.') . ' MB';
}

/** Aceita "1.234,56", "1234,56" ou "1234.56" */
function parse_decimal(string $s): ?float
{
    $s = trim(str_replace(['R$', ' '], '', $s));
    if ($s === '') {
        return null;
    }
    if (str_contains($s, ',')) {
        $s = str_replace('.', '', $s);
        $s = str_replace(',', '.', $s);
    }
    return is_numeric($s) ? (float)$s : null;
}

function data_valida(string $d): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt && $dt->format('Y-m-d') === $d;
}

function client_ip(): string
{
    return substr((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'), 0, 45);
}

function app_log(string $arquivo, string $msg): void
{
    $dir = ROOT . '/storage/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    @file_put_contents($dir . '/' . $arquivo, '[' . agora() . '] ' . $msg . PHP_EOL, FILE_APPEND);
}

function iniciais(string $nome): string
{
    $p = preg_split('/\s+/', trim($nome)) ?: [];
    $i = mb_substr($p[0] ?? '?', 0, 1);
    if (count($p) > 1) {
        $i .= mb_substr(end($p), 0, 1);
    }
    return mb_strtoupper($i);
}

function logo_url(): ?string
{
    foreach (['logo-russi.svg', 'logo-russi.png', 'logo-russi.webp', 'logo-russi.jpg'] as $f) {
        if (is_file(ROOT . '/public/assets/img/' . $f)) {
            return url('assets/img/' . $f);
        }
    }
    return null;
}

/**
 * Linha de CSV protegida contra injeção de fórmulas (Excel/Sheets):
 * textos que começam com = + - @ TAB ou CR ganham um apóstrofo na frente.
 * Números (ex.: -5000,00) não são alterados.
 */
function csv_linha($arquivo, array $campos): void
{
    foreach ($campos as &$v) {
        $v = (string)($v ?? '');
        if ($v !== '' && preg_match('/^[=+\-@\t\r]/', $v) && !is_numeric(str_replace(['.', ','], ['', '.'], $v))) {
            $v = "'" . $v;
        }
    }
    unset($v);
    fputcsv($arquivo, $campos, ';');
}

/**
 * Confere, pelo endereço público, se as pastas internas estão bloqueadas.
 * Cada endereço deve responder 403 ou 404; 200 significa que está exposto.
 * @return array<int, array{caminho:string, codigo:int, ok:bool}>
 */
function verificar_protecao_pastas(): array
{
    $caminhos = ['config/config.example.php', 'storage/logs/.gitkeep', 'storage/.htaccess', 'sql/schema_mysql.sql', 'app/db.php', '.git/HEAD', 'README.md'];
    $ctx = stream_context_create(['http' => ['method' => 'GET', 'timeout' => 6, 'ignore_errors' => true, 'follow_location' => 0],
                                  'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
    $res = [];
    foreach ($caminhos as $c) {
        $codigo = 0;
        $http_response_header = [];
        @file_get_contents(url_abs($c), false, $ctx);
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s?/', $http_response_header[0], $m)) {
            $codigo = (int)$m[1];
        }
        $res[] = ['caminho' => '/' . $c, 'codigo' => $codigo, 'ok' => in_array($codigo, [301, 302, 403, 404], true)];
    }
    return $res;
}
