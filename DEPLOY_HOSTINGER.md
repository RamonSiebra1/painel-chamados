# Publicar na Hostinger (plano Business)

Tempo estimado: 20 a 30 minutos. Os nomes dos menus podem mudar um pouco no hPanel, mas o caminho é este.

> **Domínio:** os exemplos usam `chamados.russi.com.br`. Use o domínio que realmente está na conta da Hostinger. Se o site for `russiacessorios.com.br`, o subdomínio fica `chamados.russiacessorios.com.br`.

---

## 1. Criar o subdomínio
hPanel → **Domínios → Subdomínios** → crie `chamados`.
Anote a pasta que a Hostinger criar (normalmente `public_html/chamados`).

## 2. Ativar o SSL (cadeado https)
hPanel → **Segurança → SSL** → instale o SSL gratuito para `chamados.seudominio.com.br`.
Pode levar alguns minutos para ficar ativo.

## 3. Versão do PHP
hPanel → **Avançado → Configuração do PHP** → selecione **PHP 8.2 ou 8.3** (o sistema foi testado em 8.3).
Na mesma tela, confira se `upload_max_filesize` e `post_max_size` são de pelo menos **10M**.

## 4. Criar o banco de dados MySQL
hPanel → **Bancos de dados → Gerenciamento** → crie um banco novo.
Anote os quatro dados:
- nome do banco (ex.: `u123456789_chamados`)
- usuário (ex.: `u123456789_chamados`)
- senha
- host (normalmente `localhost`)

## 5. Criar o e-mail que envia os avisos
hPanel → **E-mails** → crie uma conta, por exemplo `chamados@seudominio.com.br`.
Dados de SMTP da Hostinger: servidor **smtp.hostinger.com**, porta **465**, criptografia **SSL**.

> Se o e-mail da empresa estiver em outro provedor (Google Workspace, Microsoft 365), use o SMTP desse provedor.

## 6. Enviar os arquivos
**Opção A – Gerenciador de Arquivos (mais simples)**
1. Compacte a pasta do projeto em `.zip` (sem `storage/database.sqlite`).
2. hPanel → **Arquivos → Gerenciador de Arquivos** → entre em `public_html/chamados`.
3. Faça upload do `.zip` e use **Extrair**. O arquivo `.htaccess` precisa ficar **direto dentro** de `public_html/chamados` (junto com as pastas `app`, `public`, `config`…).

**Opção B – Git (atualizações automáticas)**
hPanel → **Avançado → Git** → conecte o repositório do GitHub com destino `public_html/chamados`. A cada atualização, basta clicar em *Deploy*. Também dá para ativar o deploy automático.

## 7. Criar o arquivo de configuração
No Gerenciador de Arquivos, dentro de `config/`:
1. Copie `config.example.php` → `config.php`.
2. Edite o `config.php`:

```php
'app_url'  => 'https://chamados.seudominio.com.br',
'debug'    => false,

'db' => [
    'driver'   => 'mysql',
    'host'     => 'localhost',
    'port'     => 3306,
    'database' => 'u123456789_chamados',
    'username' => 'u123456789_chamados',
    'password' => 'SENHA_DO_BANCO',
    'sqlite'   => __DIR__ . '/../storage/database.sqlite',
],

'mail' => [
    'driver'     => 'smtp',
    'host'       => 'smtp.hostinger.com',
    'port'       => 465,
    'encryption' => 'ssl',
    'username'   => 'chamados@seudominio.com.br',
    'password'   => 'SENHA_DO_EMAIL',
    'from_email' => 'chamados@seudominio.com.br',
    'from_name'  => 'Painel de Chamados Russi',
],
```

> **O `config.php` é obrigatório no servidor.** Sem ele, o sistema mostra "Sistema não configurado" e não roda (de propósito: evita subir com a configuração de teste).

## 8. Permissões
As pastas `storage/`, `storage/uploads/`, `storage/logs/` e `storage/sessions/` precisam permitir gravação (permissão **755**, que já é o padrão da Hostinger).

## 9. Instalar
Acesse **https://chamados.seudominio.com.br**. O instalador abre sozinho:
1. Crie o administrador.
2. O instalador cria as tabelas, os setores e os tipos, e se bloqueia em seguida.
3. **Apague o arquivo `public/install.php`** pelo Gerenciador de Arquivos.

## 10. Agendar o envio de e-mails (cron)
Os avisos por e-mail entram numa fila. O sistema tenta enviá-los logo após cada ação, e um agendamento garante o reenvio do que falhar.

hPanel → **Avançado → Cron Jobs** → novo job **a cada 5 minutos** com o comando:

```
php /home/SEU_USUARIO/domains/SEU_DOMINIO/public_html/chamados/scripts/processar-emails.php
```

O caminho exato aparece no topo do Gerenciador de Arquivos. Em **Configurações** do painel dá para ver quantos e-mails estão na fila e forçar o envio.

## 11. Conferir a segurança (obrigatório)
1. Entre como admin → **Configurações** → **Verificação de segurança das pastas** → **Verificar agora**. Todos os itens devem aparecer como **Bloqueado**.
2. Se algum aparecer como **EXPOSTO**, não use o sistema: confira se o `.htaccess` está na raiz da pasta do subdomínio. Se aparecer "Não foi possível testar", abra no navegador `https://chamados.seudominio.com.br/storage/logs/.gitkeep` e `/config/config.example.php`: os dois devem dar erro 403.
3. Ainda em Configurações, clique em **Enviar e-mail de teste para mim**.
4. Cadastre os usuários: a equipe da Baliza com o perfil *Desenvolvedor*, e gestores e solicitantes nos respectivos setores.

> Opcional e ainda mais seguro: no hPanel, aponte a pasta do subdomínio direto para `public_html/chamados/public`. Assim as pastas internas ficam fora do alcance da web mesmo sem o `.htaccess`.

O acesso por **https** é forçado automaticamente pelo `.htaccess` (por isso o SSL do passo 2 precisa estar ativo).

## Backup
- **Banco:** hPanel → Backups (diário no plano Business) ou exporte pelo phpMyAdmin.
- **Anexos:** pasta `storage/uploads/` (não fica dentro do banco: inclua no backup).

## Problemas comuns
| Sintoma | Solução |
|---|---|
| Tela branca ou erro 500 | Veja `storage/logs/php-error.log` (os erros não aparecem na tela no servidor, por segurança) |
| "Sistema não configurado" | Falta o arquivo `config/config.php` (passo 7) |
| E-mails ficam na fila | Confira o cron (passo 10) e o último erro em Configurações |
| "Não foi possível conectar ao banco" | Confira nome do banco, usuário e senha no `config.php` |
| E-mails não chegam | Veja `storage/logs/mail-erros.log`; confira usuário e senha do e-mail; teste em Configurações |
| Anexo maior não sobe | hPanel → Configuração do PHP → aumente `upload_max_filesize` e `post_max_size` |
| Página "403" em tudo | Confira se o `.htaccess` está na raiz da pasta do subdomínio |
