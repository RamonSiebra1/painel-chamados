<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();
exigir_perfil($u, 'admin');

$busca = get('busca');
$perfil = get('perfil');
$params = [];
$where = ['1=1'];
if ($busca !== '') {
    $where[] = '(u.nome LIKE :b1 OR u.email LIKE :b2)';
    $params['b1'] = $params['b2'] = '%' . $busca . '%';
}
if (isset(PERFIS[$perfil])) {
    $where[] = 'u.perfil = :p';
    $params['p'] = $perfil;
}
$rows = q_all('SELECT u.*, s.nome AS setor_nome FROM usuarios u LEFT JOIN setores s ON s.id = u.setor_id WHERE ' . implode(' AND ', $where) . ' ORDER BY u.ativo DESC, u.nome', $params);

layout_inicio('Usuários', 'usuarios');
?>
<form class="filtros card" method="get">
  <input type="search" name="busca" placeholder="Nome ou e-mail…" value="<?= e($busca) ?>">
  <select name="perfil"><option value="">Todos os perfis</option><?php foreach (PERFIS as $k => $v): ?><option value="<?= $k ?>" <?= $perfil === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select>
  <button class="btn btn-primario">Filtrar</button>
  <a class="btn btn-primario" href="<?= e(url('usuario.php')) ?>" style="margin-left:auto">+ Novo usuário</a>
</form>
<div class="card sem-padding">
  <div class="tabela-scroll">
  <table class="tabela">
    <thead><tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Setor</th><th>Situação</th><th>Último acesso</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr class="linha-link <?= (int)$r['ativo'] ? '' : 'linha-final' ?>" data-href="<?= e(url('usuario.php?id=' . (int)$r['id'])) ?>">
        <td><a href="<?= e(url('usuario.php?id=' . (int)$r['id'])) ?>"><strong><?= e($r['nome']) ?></strong></a></td>
        <td><?= e($r['email']) ?></td>
        <td><span class="badge perfil-<?= e($r['perfil']) ?>"><?= e(PERFIS[$r['perfil']] ?? $r['perfil']) ?></span></td>
        <td><?= e($r['setor_nome'] ?? '—') ?></td>
        <td><?= (int)$r['ativo'] ? 'Ativo' : '<span class="muted">Inativo</span>' ?></td>
        <td><?= fmt_datahora($r['ultimo_login']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>
<div class="card">
  <h3>Perfis de acesso</h3>
  <ul class="lista-perfis">
    <li><strong>Administrador</strong> – controle total: usuários, setores, configurações, edita qualquer dado do chamado, aprova orçamentos, reabre e cancela.</li>
    <li><strong>Gestor</strong> – vê os chamados e relatórios de todos os setores; nos setores que gere, aprova orçamentos, homologa, cancela e adiciona coautores/expectadores.</li>
    <li><strong>Solicitante</strong> – abre chamados e vê os do próprio setor (e aqueles em que foi incluído como coautor/expectador). Não acessa relatórios.</li>
    <li><strong>Desenvolvedor (Baliza)</strong> – vê todos os chamados, responde, classifica (manutenção × orçamento) e conduz o desenvolvimento.</li>
  </ul>
  <p class="muted pequeno">Coautor e expectador são definidos dentro de cada chamado pelo gestor ou administrador.</p>
</div>
<?php layout_fim();
