<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();

$a = q_one('SELECT * FROM anexos WHERE id = :id', ['id' => (int)get('id')]);
$ch = $a ? carregar_chamado((int)$a['chamado_id']) : null;
if (!$a || !$ch || !pode_ver($u, $ch)) {
    http_response_code(404);
    exit('Arquivo não encontrado.');
}
$base = realpath((string)cfg('upload_dir'));
$path = realpath($base . '/' . $a['arquivo']);
if (!$base || !$path || !str_starts_with($path, $base) || !is_file($path)) {
    http_response_code(404);
    exit('Arquivo não encontrado.');
}

$ext = strtolower(pathinfo($a['nome_original'], PATHINFO_EXTENSION));
$inline = in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp', 'pdf'], true) && get('baixar') !== '1';
$tipos = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'pdf' => 'application/pdf'];
$nome = str_replace(['"', "\r", "\n"], '', $a['nome_original']);

header('Content-Type: ' . ($inline ? $tipos[$ext] : 'application/octet-stream'));
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $nome . '"; filename*=UTF-8\'\'' . rawurlencode($a['nome_original']));
header('Cache-Control: private, max-age=0');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
readfile($path);
