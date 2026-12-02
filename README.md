# Painel de Chamados — Russi × Baliza

Sistema web para registrar e acompanhar os chamados que a Russi abre para a **Baliza**, a empresa que desenvolveu o ERP interno. Cobre correções de bugs, melhorias de telas e demandas fiscais, como a alíquota única de CBS.

Feito em **PHP 8 + MySQL**, sem frameworks nem dependências externas, para rodar direto na hospedagem **Hostinger Business**. Para testar no computador, usa **SQLite**, então não é preciso instalar um banco de dados.

---

## O que o sistema faz

| Área | Recursos |
|---|---|
| **Login** | Tela de login, bloqueio após várias tentativas erradas, troca de senha no primeiro acesso, **"Esqueci minha senha"** por e-mail, sessão que expira após 2 h sem uso |
| **Usuários** | O administrador cria, edita e desativa usuários, redefine senhas, define perfil e setor |
| **Perfis** | Administrador · Gestor · Solicitante · Desenvolvedor (Baliza) |
| **Participantes** | Dentro de cada chamado, o gestor ou o admin adiciona **coautores** (conversam, anexam e homologam) e **expectadores** (só acompanham) |
| **Setores e tipos** | Estoque, Fiscal, Compras, Contas a Pagar, Contas a Receber e Auditoria. O admin cadastra novos setores e tipos |
| **Prioridades** | Crítica, Alta, Média e Baixa (padrão de mercado). O solicitante define e o admin pode alterar |
| **Data limite** | Definida ou indefinida, com alerta de **Atrasado** |
| **Fluxo** | Aberto → Em análise → (Aguardando aprovação) → Em desenvolvimento → Em teste/homologação → Concluído |
| **Cobrança** | A Baliza marca **Coberto pela manutenção** (pula a aprovação) ou **Orçamento novo** (valor, horas e prazo opcional) |
| **Aprovação** | Aprovar ou recusar orçamento e homologação. A recusa exige descrição e devolve o chamado para desenvolvimento |
| **Tempo de resposta** | Relógio em **horas corridas**, que passa a ser exibido em dias. Só conta enquanto o chamado está **com a Baliza** e pausa quando aguarda a Russi. Tem meta por prioridade, configurável |
| **Conversa** | Histórico em formato de chat, com anexos (prints, XML, PDF…) |
| **E-mails** | Todos os envolvidos recebem aviso a cada etapa, enviados por uma fila (a tela não trava). O admin liga e desliga os avisos com um botão de alternância |
| **Avisos no sistema** | Sininho no topo com os avisos não lidos de cada usuário |
| **Aguardando o solicitante** | A Baliza pede uma informação e o relógio dela pausa. O chamado volta sozinho quando a Russi responde |
| **Satisfação** | Ao concluir, o solicitante avalia o atendimento de 1 a 5. A média aparece no relatório |
| **Painel** | Indicadores, fila prioritária e gráficos por status, prioridade e setor |
| **Lista** | Ordenada por prioridade e data limite, com filtros (status, prioridade, setor, tipo, cobrança, responsável, atrasados) |
| **Relatório mensal** | Orçamentos aprovados (R$ e horas) para conferir a fatura, chamados concluídos e tempo médio. Exporta para Excel (CSV) e imprime em PDF |

---

## Estrutura de pastas

```
painel-chamados/
├── app/            → regras do sistema (login, chamados, e-mail, layout)
├── config/         → config.example.php (modelo) e config.php (seu, fica fora do Git)
├── public/         → páginas acessíveis pelo navegador
│   └── assets/     → CSS, JS e imagens (coloque o logo aqui)
├── sql/            → estrutura do banco (MySQL e SQLite)
├── storage/        → banco de teste, anexos e logs (protegido)
├── .htaccess       → direciona o site para /public e bloqueia as pastas internas
└── DEPLOY_HOSTINGER.md → passo a passo para publicar
```

---

## Testar no VS Code (no seu computador)

### 1. Instale o PHP (só uma vez)
- **Windows:** o caminho mais simples é instalar o [XAMPP](https://www.apachefriends.org/pt_br/), que já vem com PHP. Depois, adicione `C:\xampp\php` ao PATH do Windows ou use o caminho completo `C:\xampp\php\php.exe` no comando do passo 3.
- **Mac:** `brew install php`

Confira no terminal: `php -v` deve mostrar a versão 8.1 ou superior.

> Se aparecer o erro *"could not find driver"*, abra o `php.ini` e tire o `;` da frente das linhas `extension=pdo_sqlite` e `extension=sqlite3`.

### 2. Abra a pasta no VS Code
Menu **Arquivo → Abrir pasta…** e escolha `painel-chamados`.

### 3. Rode o servidor
Pressione **Ctrl+Shift+B** (tarefa já configurada) ou, no terminal do VS Code:

```bash
php -S localhost:8000 -t public
```

### 4. Acesse e instale
Abra **http://localhost:8000** no navegador. Na primeira vez aparece o **instalador**: crie o administrador e pronto.

Em modo de teste:
- o banco fica em `storage/database.sqlite`;
- os e-mails **não são enviados**, são gravados em `storage/logs/mail.log` para você conferir.

Para recomeçar do zero, apague `storage/database.sqlite` e `storage/installed.lock`.

---

## Logo da Russi

Salve o logo oficial (com as asas) em:

```
public/assets/img/logo-russi.png   (ou .svg)
```

Use **PNG com fundo transparente** ou **SVG**. No menu lateral escuro, o logo fica branco automaticamente. Na tela de login, aparece na cor original. Sem o arquivo, o sistema mostra o texto "RUSSI".

---

## Git

O repositório já vem iniciado, com o primeiro commit feito. Para enviar ao GitHub:

1. Crie um repositório **vazio e privado** no GitHub (ex.: `painel-chamados`).
2. No VS Code, abra a aba **Controle do Código-Fonte** e clique em **Publicar no GitHub**. Se preferir o terminal:

```bash
git remote add origin https://github.com/SEU-USUARIO/painel-chamados.git
git branch -M main
git push -u origin main
```

O arquivo `config/config.php` (com as senhas do banco e do e-mail), o banco de teste e os anexos **nunca** vão para o Git (estão no `.gitignore`).

---

## Publicar na Hostinger

Veja **[DEPLOY_HOSTINGER.md](DEPLOY_HOSTINGER.md)**.

---

Desenvolvido por **Siebra Tech**.
