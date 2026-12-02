<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

if (!db_instalado()) {
    redirect('install.php');
}
migrar_banco();
if (usuario_atual()) {
    redirect('index.php');
}

if (is_post()) {
    csrf_check();
    $r = tentar_login(post('email'), (string)($_POST['senha'] ?? ''));
    if ($r === true) {
        $voltar = $_SESSION['voltar'] ?? '';
        unset($_SESSION['voltar']);
        if ($voltar && str_starts_with($voltar, '/') && !str_starts_with($voltar, '//')) {
            header('Location: ' . $voltar);
            exit;
        }
        redirect('index.php');
    }
    flash('erro', $r);
}

layout_simples_inicio('Entrar');
?>
<form method="post" class="form">
  <?= csrf_field() ?>
  <label>E-mail<input type="email" name="email" required autofocus autocomplete="username" value="<?= e(post('email')) ?>"></label>
  <label>Senha<input type="password" name="senha" required autocomplete="current-password"></label>
  <button class="btn btn-primario btn-bloco">Entrar</button>
</form>
<p class="centro pequeno"><a href="<?= e(url('esqueci.php')) ?>">Esqueci minha senha</a></p>
<?php layout_simples_fim();
