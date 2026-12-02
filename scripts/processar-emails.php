<?php
/**
 * Envia os e-mails da fila. Rode pelo agendador (cron) da Hostinger a cada 5 minutos:
 *   php /home/SEU_USUARIO/domains/SEU_DOMINIO/public_html/chamados/scripts/processar-emails.php
 * (o caminho exato aparece no Gerenciador de Arquivos do hPanel)
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Somente pela linha de comando.');
}
require __DIR__ . '/../app/bootstrap.php';
migrar_banco();
$total = ['enviados' => 0, 'falhas' => 0];
for ($i = 0; $i < 10; $i++) {
    $r = processar_fila_email(50);
    $total['enviados'] += $r['enviados'];
    $total['falhas'] += $r['falhas'];
    if ($r['enviados'] + $r['falhas'] === 0) {
        break;
    }
}
echo date('Y-m-d H:i:s') . " – enviados: {$total['enviados']}, falhas: {$total['falhas']}\n";
