<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();

// Abrir um aviso: marca como lido e vai para o chamado
if (get('abrir') !== '') {
    $av = q_one('SELECT * FROM notificacoes WHERE id = :i AND usuario_id = :u', ['i' => (int)get('abrir'), 'u' => $u['id']]);
    if ($av) {
        q('UPDATE notificacoes SET lida_em = :a WHERE id = :i AND lida_em IS NULL', ['a' => agora(), 'i' => $av['id']]);
        redirect($av['chamado_id'] ? 'chamado.php?id=' . (int)$av['chamado_id'] : 'notificacoes.php');
    }
    redirect('notificacoes.php');
}
if (is_post() && post('acao') === 'ler_todas') {
    q('UPDATE notificacoes SET lida_em = :a WHERE usuario_id = :u AND lida_em IS NULL', ['a' => agora(), 'u' => $u['id']]);
    flash('sucesso', 'Todos os avisos foram marcados como lidos.');
    redirect('notificacoes.php');
}

$avisos = q_all('SELECT * FROM notificacoes WHERE usuario_id = :u ORDER BY id DESC LIMIT 60', ['u' => $u['id']]);
$naoLidos = count(array_filter($avisos, fn($a) => $a['lida_em'] === null));

layout_inicio('Avisos', '');
?>
<div class="card sem-padding" style="max-width:820px">
  <div class="tabela-cab"><strong><?= $naoLidos ?></strong> não lido(s)
    <?php if ($naoLidos): ?><form method="post" style="margin-left:auto"><?= csrf_field() ?><input type="hidden" name="acao" value="ler_todas"><button class="btn btn-pequeno">Marcar todos como lidos</button></form><?php endif; ?>
  </div>
  <?php if (!$avisos): ?>
    <p class="vazio">Nenhum aviso ainda.</p>
  <?php else: ?>
    <ul class="avisos">
      <?php foreach ($avisos as $a): ?>
        <li class="<?= $a['lida_em'] === null ? 'nao-lido' : '' ?>">
          <a href="<?= e(url('notificacoes.php?abrir=' . (int)$a['id'])) ?>">
            <strong><?= e($a['titulo']) ?></strong> <small class="muted">· <?= fmt_datahora($a['criado_em']) ?></small>
            <span class="aviso-texto"><?= e(mb_strimwidth((string)$a['texto'], 0, 220, '…')) ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</div>
<p class="muted pequeno">Os avisos aparecem aqui mesmo quando o envio de e-mails está desligado. Os lidos são apagados depois de 90 dias.</p>
<?php layout_fim();
