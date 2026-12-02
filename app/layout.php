<?php
declare(strict_types=1);

function icone(string $n): string
{
    $p = [
        'painel'   => '<path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/>',
        'lista'    => '<path d="M4 6h16M4 12h16M4 18h10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
        'novo'     => '<path d="M12 5v14M5 12h14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/>',
        'relat'    => '<path d="M5 20V10M12 20V4M19 20v-7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/>',
        'usuarios' => '<path d="M16 11a4 4 0 1 0-8 0 4 4 0 0 0 8 0zM4 21c0-4 3.6-6 8-6s8 2 8 6" fill="none" stroke="currentColor" stroke-width="2"/>',
        'setores'  => '<path d="M4 21V8l8-5 8 5v13M9 21v-6h6v6" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>',
        'tipos'    => '<path d="M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z" fill="none" stroke="currentColor" stroke-width="2"/>',
        'config'   => '<circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1 7 17M17 7l2.1-2.1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
        'sair'     => '<path d="M15 4h4v16h-4M10 8l-4 4 4 4M6 12h10" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
        'sino'     => '<path d="M6 16V11a6 6 0 1 1 12 0v5l2 2H4l2-2zM10 20a2 2 0 0 0 4 0" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>',
        'clipe'    => '<path d="M20 11.5 12 19.5a5 5 0 0 1-7-7l8.5-8.5a3.5 3.5 0 0 1 5 5L10 17.5a2 2 0 0 1-3-3l7.5-7.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">' . ($p[$n] ?? '') . '</svg>';
}

function logo_html(string $classe = 'logo'): string
{
    $l = logo_url();
    if ($l) {
        return '<img class="' . e($classe) . '" src="' . e($l) . '" alt="Russi">';
    }
    return '<span class="' . e($classe) . ' logo-texto">RUSSI</span>';
}

function layout_inicio(string $titulo, string $ativo = ''): void
{
    $u = usuario_atual();
    $app = cfg('app_name');
    $nav = [];
    if ($u) {
        $nav[] = ['index.php', 'Painel', 'painel', 'painel'];
        $nav[] = ['chamados.php', 'Chamados', 'lista', 'chamados'];
        if (pode_abrir_chamado($u)) {
            $nav[] = ['novo.php', 'Novo chamado', 'novo', 'novo'];
        }
        if (tem_perfil($u, 'admin', 'gestor', 'desenvolvedor')) {
            $nav[] = ['relatorio.php', 'Relatórios', 'relat', 'relatorio'];
        }
        if (tem_perfil($u, 'admin')) {
            $nav[] = ['-', 'Administração'];
            $nav[] = ['usuarios.php', 'Usuários', 'usuarios', 'usuarios'];
            $nav[] = ['cadastros.php?t=setores', 'Setores', 'setores', 'setores'];
            $nav[] = ['cadastros.php?t=tipos', 'Tipos de chamado', 'tipos', 'tipos'];
            $nav[] = ['configuracoes.php', 'Configurações', 'config', 'config'];
        }
    }
    ?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> · <?= e($app) ?></title>
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>?v=1">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='6' fill='%23111827'/><text x='16' y='22' font-family='Arial' font-weight='700' font-size='15' fill='white' text-anchor='middle'>R</text></svg>">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(url('index.php')) ?>"><?= logo_html() ?><span class="brand-sub">Painel de Chamados</span></a>
    <nav>
    <?php foreach ($nav as $n): ?>
      <?php if ($n[0] === '-'): ?>
        <div class="nav-sep"><?= e($n[1]) ?></div>
      <?php else: ?>
        <a href="<?= e(url($n[0])) ?>" class="<?= $ativo === $n[3] ? 'ativo' : '' ?>"><?= icone($n[2]) ?><span><?= e($n[1]) ?></span></a>
      <?php endif; ?>
    <?php endforeach; ?>
    </nav>
  </aside>
  <div class="principal">
    <header class="topo">
      <button class="menu-btn" type="button" data-toggle-sidebar aria-label="Menu">&#9776;</button>
      <h1><?= e($titulo) ?></h1>
      <?php if ($u): ?>
      <div class="usuario">
        <?php $naoLidos = avisos_nao_lidos((int)$u['id']); ?>
        <a href="<?= e(url('notificacoes.php')) ?>" class="sino <?= $naoLidos ? 'tem' : '' ?>" title="Avisos" aria-label="Avisos<?= $naoLidos ? ' (' . $naoLidos . ' não lidos)' : '' ?>"><?= icone('sino') ?><?php if ($naoLidos): ?><span class="sino-num"><?= $naoLidos > 99 ? '99+' : $naoLidos ?></span><?php endif; ?></a>
        <a href="<?= e(url('perfil.php')) ?>" class="usuario-link" title="Meu perfil">
          <span class="avatar"><?= e(iniciais($u['nome'])) ?></span>
          <span class="usuario-info"><strong><?= e($u['nome']) ?></strong><small><?= e(PERFIS[$u['perfil']] ?? $u['perfil']) ?><?= $u['setor_nome'] ? ' · ' . e($u['setor_nome']) : '' ?></small></span>
        </a>
        <form method="post" action="<?= e(url('logout.php')) ?>" class="form-sair"><?= csrf_field() ?><button class="sair" title="Sair" aria-label="Sair"><?= icone('sair') ?></button></form>
      </div>
      <?php endif; ?>
    </header>
    <main class="conteudo">
    <?php foreach (flashes() as [$tipo, $msg]): ?>
      <div class="alerta alerta-<?= e($tipo) ?>"><?= e($msg) ?></div>
    <?php endforeach; ?>
<?php
}

function layout_fim(): void
{
    ?>
    </main>
    <footer class="rodape">Desenvolvido por <strong>Siebra Tech</strong></footer>
  </div>
</div>
<script src="<?= e(url('assets/js/app.js')) ?>?v=1"></script>
</body>
</html>
<?php
}

/** Layout simples (login / instalação) */
function layout_simples_inicio(string $titulo): void
{
    ?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> · <?= e(cfg('app_name')) ?></title>
<link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>?v=1">
</head>
<body class="tela-simples">
<div class="caixa-simples">
  <div class="caixa-logo"><?= logo_html('logo-grande') ?><p>Painel de Chamados</p></div>
  <?php foreach (flashes() as [$tipo, $msg]): ?>
    <div class="alerta alerta-<?= e($tipo) ?>"><?= e($msg) ?></div>
  <?php endforeach; ?>
<?php
}

function layout_simples_fim(): void
{
    ?>
</div>
<footer class="rodape rodape-simples">Desenvolvido por <strong>Siebra Tech</strong></footer>
<script src="<?= e(url('assets/js/app.js')) ?>?v=1"></script>
</body>
</html>
<?php
}

/** Paginação simples */
function paginacao(int $total, int $pagina, int $porPagina, array $query): string
{
    $paginas = (int)ceil($total / $porPagina);
    if ($paginas <= 1) {
        return '';
    }
    $h = '<nav class="paginacao">';
    for ($i = 1; $i <= $paginas; $i++) {
        if ($paginas > 9 && $i > 2 && $i < $paginas - 1 && abs($i - $pagina) > 2) {
            if ($i === 3 || $i === $paginas - 2) {
                $h .= '<span>…</span>';
            }
            continue;
        }
        $query['p'] = $i;
        $h .= '<a class="' . ($i === $pagina ? 'ativo' : '') . '" href="?' . e(http_build_query($query)) . '">' . $i . '</a>';
    }
    return $h . '</nav>';
}
