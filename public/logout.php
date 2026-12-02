<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

// Sair só por formulário (POST + código anti-falsificação): um link externo não desloga o usuário.
if (!is_post()) {
    redirect('index.php');
}
csrf_check();
encerrar_sessao();
flash('sucesso', 'Você saiu do sistema.');
redirect('login.php');
