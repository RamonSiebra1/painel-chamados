-- Painel de Chamados Russi x Baliza — SQLite (somente para testes locais)

CREATE TABLE IF NOT EXISTS setores (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nome TEXT NOT NULL UNIQUE COLLATE NOCASE,
  ativo INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS tipos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nome TEXT NOT NULL UNIQUE COLLATE NOCASE,
  ativo INTEGER NOT NULL DEFAULT 1
);

CREATE TABLE IF NOT EXISTS usuarios (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  nome TEXT NOT NULL,
  email TEXT NOT NULL UNIQUE COLLATE NOCASE,
  senha_hash TEXT NOT NULL,
  perfil TEXT NOT NULL,
  setor_id INTEGER NULL REFERENCES setores(id),
  ativo INTEGER NOT NULL DEFAULT 1,
  trocar_senha INTEGER NOT NULL DEFAULT 0,
  sessao_versao INTEGER NOT NULL DEFAULT 0,
  ultimo_login TEXT NULL,
  criado_em TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS gestor_setores (
  usuario_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
  setor_id INTEGER NOT NULL REFERENCES setores(id) ON DELETE CASCADE,
  PRIMARY KEY (usuario_id, setor_id)
);

CREATE TABLE IF NOT EXISTS chamados (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  titulo TEXT NOT NULL,
  descricao TEXT NOT NULL,
  tipo_id INTEGER NOT NULL REFERENCES tipos(id),
  setor_id INTEGER NOT NULL REFERENCES setores(id),
  solicitante_id INTEGER NOT NULL REFERENCES usuarios(id),
  responsavel_id INTEGER NULL REFERENCES usuarios(id),
  prioridade INTEGER NOT NULL DEFAULT 3,
  status TEXT NOT NULL DEFAULT 'aberto',
  data_limite TEXT NULL,
  cobranca TEXT NULL,
  orc_valor REAL NULL,
  orc_horas REAL NULL,
  orc_prazo TEXT NULL,
  orc_status TEXT NULL,
  orc_justificativa TEXT NULL,
  orc_decidido_por INTEGER NULL,
  orc_decidido_em TEXT NULL,
  orc_pendente_valor REAL NULL,
  tempo_baliza_seg INTEGER NOT NULL DEFAULT 0,
  aguardando_desde TEXT NULL,
  primeira_resposta_em TEXT NULL,
  concluido_em TEXT NULL,
  status_retorno TEXT NULL,
  satisfacao_nota INTEGER NULL,
  satisfacao_comentario TEXT NULL,
  satisfacao_em TEXT NULL,
  satisfacao_por INTEGER NULL,
  criado_em TEXT NOT NULL,
  atualizado_em TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_chamados_status ON chamados(status);
CREATE INDEX IF NOT EXISTS idx_chamados_setor ON chamados(setor_id);

CREATE TABLE IF NOT EXISTS chamado_orcamentos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  chamado_id INTEGER NOT NULL REFERENCES chamados(id) ON DELETE CASCADE,
  tipo TEXT NOT NULL,
  modalidade TEXT NOT NULL DEFAULT 'inicial',
  valor REAL NULL,
  horas REAL NULL,
  prazo TEXT NULL,
  status TEXT NOT NULL,
  valor_substituido REAL NULL,
  observacao TEXT NULL,
  justificativa TEXT NULL,
  criado_por INTEGER NULL,
  criado_em TEXT NOT NULL,
  decidido_por INTEGER NULL,
  decidido_em TEXT NULL,
  substituido_por INTEGER NULL,
  substituido_em TEXT NULL
);
CREATE INDEX IF NOT EXISTS idx_orc_chamado ON chamado_orcamentos(chamado_id);

CREATE TABLE IF NOT EXISTS chamado_participantes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  chamado_id INTEGER NOT NULL REFERENCES chamados(id) ON DELETE CASCADE,
  usuario_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
  papel TEXT NOT NULL,
  adicionado_por INTEGER NULL,
  criado_em TEXT NOT NULL,
  UNIQUE (chamado_id, usuario_id)
);

CREATE TABLE IF NOT EXISTS chamado_eventos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  chamado_id INTEGER NOT NULL REFERENCES chamados(id) ON DELETE CASCADE,
  usuario_id INTEGER NULL,
  tipo TEXT NOT NULL,
  status_de TEXT NULL,
  status_para TEXT NULL,
  mensagem TEXT NULL,
  criado_em TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_ev_chamado ON chamado_eventos(chamado_id);

CREATE TABLE IF NOT EXISTS anexos (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  chamado_id INTEGER NOT NULL REFERENCES chamados(id) ON DELETE CASCADE,
  evento_id INTEGER NULL,
  usuario_id INTEGER NULL,
  nome_original TEXT NOT NULL,
  arquivo TEXT NOT NULL,
  tamanho INTEGER NOT NULL,
  mime TEXT NULL,
  criado_em TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS configuracoes (
  chave TEXT NOT NULL PRIMARY KEY,
  valor TEXT NULL
);

CREATE TABLE IF NOT EXISTS login_tentativas (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  ip TEXT NOT NULL,
  email TEXT NULL,
  criado_em TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS email_fila (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  destinatarios TEXT NOT NULL,
  assunto TEXT NOT NULL,
  html TEXT NOT NULL,
  tentativas INTEGER NOT NULL DEFAULT 0,
  proxima_tentativa TEXT NULL,
  ultimo_erro TEXT NULL,
  enviado_em TEXT NULL,
  criado_em TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS notificacoes (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  usuario_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
  chamado_id INTEGER NULL,
  titulo TEXT NOT NULL,
  texto TEXT NULL,
  lida_em TEXT NULL,
  criado_em TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_notif_usuario ON notificacoes(usuario_id, lida_em);

CREATE TABLE IF NOT EXISTS senha_tokens (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  usuario_id INTEGER NOT NULL REFERENCES usuarios(id) ON DELETE CASCADE,
  token_hash TEXT NOT NULL UNIQUE,
  ip TEXT NULL,
  expira_em TEXT NOT NULL,
  usado_em TEXT NULL,
  criado_em TEXT NOT NULL
);
