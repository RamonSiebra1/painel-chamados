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
    $email = mb_strtolower(post('email'));
    $ip = client_ip();
    $umaHora = date('Y-m-d H:i:s', time() - 3600);
    // Limite: 5 pedidos por IP por hora (evita abuso do envio de e-mails)
    $porIp = (int)q_val('SELECT COUNT(*) FROM senha_tokens WHERE ip = :ip AND criado_em >= :d', ['ip' => $ip, 'd' => $umaHora]);
    $usr = filter_var($email, FILTER_VALIDATE_EMAIL) ? q_one('SELECT * FROM usuarios WHERE email = :e AND ativo = 1', ['e' => $email]) : null;
    if ($usr && $porIp < 5) {
        $porUsuario = (int)q_val('SELECT COUNT(*) FROM senha_tokens WHERE usuario_id = :u AND criado_em >= :d', ['u' => $usr['id'], 'd' => $umaHora]);
        if ($porUsuario < 3) {
            $token = bin2hex(random_bytes(32));
            // Pedidos anteriores deixam de valer
            q('UPDATE senha_tokens SET usado_em = :a WHERE usuario_id = :u AND usado_em IS NULL', ['a' => agora(), 'u' => $usr['id']]);
            q_insert('senha_tokens', [
                'usuario_id' => $usr['id'],
                'token_hash' => hash('sha256', $token),
                'ip'         => $ip,
                'expira_em'  => date('Y-m-d H:i:s', time() + 3600),
                'criado_em'  => agora(),
            ]);
            $link = url_abs('redefinir.php?t=' . $token);
            $html = Mailer::modelo('Redefinição de senha',
                '<p>Olá, ' . e($usr['nome']) . '.</p><p>Recebemos um pedido para redefinir a sua senha do Painel de Chamados. O link vale por <strong>1 hora</strong> e só pode ser usado uma vez.</p><p>Se não foi você, ignore este e-mail: sua senha continua a mesma.</p>',
                $link, 'Criar nova senha');
            enfileirar_email([$usr['email']], 'Redefinição de senha – ' . cfg('app_name'), $html);
        }
    }
    // Mensagem sempre igual: não revela se o e-mail existe
    flash('sucesso', 'Se o e-mail estiver cadastrado, você vai receber um link para criar uma nova senha. Confira também a caixa de spam.');
    redirect('login.php');
}

layout_simples_inicio('Esqueci minha senha');
?>
<h2>Esqueci minha senha</h2>
<p class="muted pequeno">Informe o e-mail de acesso. Enviaremos um link para criar uma nova senha.</p>
<form method="post" class="form">
  <?= csrf_field() ?>
  <label>E-mail<input type="email" name="email" required autofocus autocomplete="username"></label>
  <button class="btn btn-primario btn-bloco">Enviar link</button>
</form>
<p class="centro pequeno"><a href="<?= e(url('login.php')) ?>">Voltar para o login</a></p>
<?php layout_simples_fim();
