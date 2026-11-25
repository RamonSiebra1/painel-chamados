<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';
$u = exigir_login();
exigir_perfil($u, 'admin');

if (is_post()) {
    $acao = post('acao');
    if ($acao === 'toggle') {
        // Botões liga/desliga (salvam na hora)
        $chave = post('chave');
        if (in_array($chave, ['email_ativo', 'email_comentarios'], true)) {
            setting_set($chave, post('valor') === '1' ? '1' : '0');
            flash('sucesso', 'Configuração de e-mail atualizada.');
        }
    } elseif ($acao === 'salvar') {
        foreach (PRIORIDADES as $p => $x) {
            $h = (int)post('sla_p' . $p);
            if ($h >= 1 && $h <= 8760) setting_set('sla_p' . $p, $h);
        }
        $mb = (int)post('upload_max_mb');
        if ($mb >= 1 && $mb <= 20) setting_set('upload_max_mb', $mb);
        flash('sucesso', 'Configurações salvas.');
    } elseif ($acao === 'teste_email') {
        $ok = Mailer::enviar([$u['email']], 'Teste – ' . cfg('app_name'), Mailer::modelo('E-mail de teste', '<p>Se você recebeu esta mensagem, o envio de e-mails está funcionando.</p>'));
        $drv = cfg('mail')['driver'] ?? 'log';
        flash($ok ? 'sucesso' : 'erro', $ok
            ? ($drv === 'log' ? 'Modo de teste: o e-mail foi gravado em storage/logs/mail.log.' : 'E-mail de teste enviado para ' . $u['email'] . '.')
            : 'Falha no envio. Veja storage/logs/mail-erros.log.');
    }
    redirect('configuracoes.php');
}

$emailAtivo = setting('email_ativo', '1') === '1';
$emailComent = setting('email_comentarios', '1') === '1';
$driver = cfg('mail')['driver'] ?? 'log';

layout_inicio('Configurações', 'config');
?>
<div class="grid-dash">
  <div class="card">
    <h3>Notificações por e-mail</h3>
    <form method="post" class="toggle-form">
      <?= csrf_field() ?><input type="hidden" name="acao" value="toggle"><input type="hidden" name="chave" value="email_ativo"><input type="hidden" name="valor" value="<?= $emailAtivo ? '0' : '1' ?>">
      <label class="toggle toggle-grande"><input type="checkbox" <?= $emailAtivo ? 'checked' : '' ?> data-autosubmit><span class="toggle-ui"></span>
        <span><strong>Enviar e-mails aos envolvidos</strong><small>A cada nova etapa do chamado (abertura, mudança de status, orçamento, homologação, participantes).</small></span></label>
    </form>
    <form method="post" class="toggle-form">
      <?= csrf_field() ?><input type="hidden" name="acao" value="toggle"><input type="hidden" name="chave" value="email_comentarios"><input type="hidden" name="valor" value="<?= $emailComent ? '0' : '1' ?>">
      <label class="toggle toggle-grande <?= $emailAtivo ? '' : 'desabilitado' ?>"><input type="checkbox" <?= $emailComent ? 'checked' : '' ?> <?= $emailAtivo ? '' : 'disabled' ?> data-autosubmit><span class="toggle-ui"></span>
        <span><strong>Avisar também sobre novas mensagens</strong><small>Envia e-mail quando alguém escreve na conversa do chamado.</small></span></label>
    </form>
    <p class="muted pequeno">Envolvidos: solicitante, responsável da Baliza (ou toda a equipe Baliza, se ainda não houver responsável), coautores, expectadores e gestores do setor. Quem fez a ação não recebe o próprio aviso.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="acao" value="teste_email">
      <button class="btn btn-pequeno">Enviar e-mail de teste para mim</button>
      <span class="muted pequeno">Modo atual: <strong><?= $driver === 'smtp' ? 'SMTP (envio real)' : ($driver === 'mail' ? 'mail() do servidor' : 'teste – grava em log') ?></strong></span>
    </form>
  </div>

  <form method="post" class="card form col-2">
    <?= csrf_field() ?><input type="hidden" name="acao" value="salvar">
    <h3>Metas de tempo de resposta (horas corridas com a Baliza)</h3>
    <p class="muted pequeno">O relógio só corre enquanto o chamado está com a Baliza (Aberto, Em análise, Em desenvolvimento). Ele pausa quando aguarda a Russi (aprovação de orçamento e homologação).</p>
    <div class="grid-4">
      <?php foreach (PRIORIDADES as $p => $x): ?>
        <label><?= prioridade_badge($p) ?>
          <input type="number" name="sla_p<?= $p ?>" min="1" max="8760" value="<?= sla_horas($p) ?>">
          <small class="muted">= <?= fmt_duracao(sla_horas($p) * 3600) ?></small>
        </label>
      <?php endforeach; ?>
    </div>
    <h3>Anexos</h3>
    <label style="max-width:260px">Tamanho máximo por arquivo (MB)
      <input type="number" name="upload_max_mb" min="1" max="20" value="<?= (int)setting('upload_max_mb', '5') ?>">
    </label>
    <p class="muted pequeno">Os arquivos ficam em uma pasta protegida do servidor, não dentro do banco de dados. O banco guarda só o nome e o caminho, por isso continua leve. Recomendado: 5 MB.</p>
    <div class="acoes-form"><button class="btn btn-primario">Salvar configurações</button></div>
  </form>
</div>
<?php layout_fim();
