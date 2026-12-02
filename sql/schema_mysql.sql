-- Painel de Chamados Russi x Baliza — MySQL / MariaDB (Hostinger)
-- Normalmente NÃO é preciso importar manualmente: o instalador (install.php) executa este arquivo.

CREATE TABLE IF NOT EXISTS setores (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_setores_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tipos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(80) NOT NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_tipos_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS usuarios (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nome VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL,
  senha_hash VARCHAR(255) NOT NULL,
  perfil VARCHAR(20) NOT NULL,
  setor_id INT UNSIGNED NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  trocar_senha TINYINT(1) NOT NULL DEFAULT 0,
  sessao_versao INT UNSIGNED NOT NULL DEFAULT 0,
  ultimo_login DATETIME NULL,
  criado_em DATETIME NOT NULL,
  UNIQUE KEY uq_usuarios_email (email),
  KEY idx_usuarios_setor (setor_id),
  CONSTRAINT fk_usuarios_setor FOREIGN KEY (setor_id) REFERENCES setores(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gestor_setores (
  usuario_id INT UNSIGNED NOT NULL,
  setor_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (usuario_id, setor_id),
  CONSTRAINT fk_gs_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
  CONSTRAINT fk_gs_setor FOREIGN KEY (setor_id) REFERENCES setores(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chamados (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  titulo VARCHAR(160) NOT NULL,
  descricao TEXT NOT NULL,
  tipo_id INT UNSIGNED NOT NULL,
  setor_id INT UNSIGNED NOT NULL,
  solicitante_id INT UNSIGNED NOT NULL,
  responsavel_id INT UNSIGNED NULL,
  prioridade TINYINT UNSIGNED NOT NULL DEFAULT 3,
  status VARCHAR(30) NOT NULL DEFAULT 'aberto',
  data_limite DATE NULL,
  cobranca VARCHAR(20) NULL,
  orc_valor DECIMAL(12,2) NULL,
  orc_horas DECIMAL(8,2) NULL,
  orc_prazo DATE NULL,
  orc_status VARCHAR(20) NULL,
  orc_justificativa TEXT NULL,
  orc_decidido_por INT UNSIGNED NULL,
  orc_decidido_em DATETIME NULL,
  orc_pendente_valor DECIMAL(12,2) NULL,
  tempo_baliza_seg INT UNSIGNED NOT NULL DEFAULT 0,
  aguardando_desde DATETIME NULL,
  primeira_resposta_em DATETIME NULL,
  concluido_em DATETIME NULL,
  status_retorno VARCHAR(30) NULL,
  satisfacao_nota TINYINT UNSIGNED NULL,
  satisfacao_comentario TEXT NULL,
  satisfacao_em DATETIME NULL,
  satisfacao_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL,
  atualizado_em DATETIME NOT NULL,
  KEY idx_chamados_status (status),
  KEY idx_chamados_setor (setor_id),
  KEY idx_chamados_prioridade (prioridade),
  KEY idx_chamados_solicitante (solicitante_id),
  CONSTRAINT fk_ch_tipo FOREIGN KEY (tipo_id) REFERENCES tipos(id),
  CONSTRAINT fk_ch_setor FOREIGN KEY (setor_id) REFERENCES setores(id),
  CONSTRAINT fk_ch_solic FOREIGN KEY (solicitante_id) REFERENCES usuarios(id),
  CONSTRAINT fk_ch_resp FOREIGN KEY (responsavel_id) REFERENCES usuarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chamado_orcamentos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  chamado_id INT UNSIGNED NOT NULL,
  tipo VARCHAR(20) NOT NULL,
  modalidade VARCHAR(20) NOT NULL DEFAULT 'inicial',
  valor DECIMAL(12,2) NULL,
  horas DECIMAL(8,2) NULL,
  prazo DATE NULL,
  status VARCHAR(20) NOT NULL,
  valor_substituido DECIMAL(12,2) NULL,
  observacao TEXT NULL,
  justificativa TEXT NULL,
  criado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL,
  decidido_por INT UNSIGNED NULL,
  decidido_em DATETIME NULL,
  substituido_por INT UNSIGNED NULL,
  substituido_em DATETIME NULL,
  KEY idx_orc_chamado (chamado_id),
  KEY idx_orc_decidido (decidido_em),
  CONSTRAINT fk_orc_ch FOREIGN KEY (chamado_id) REFERENCES chamados(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chamado_participantes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  chamado_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NOT NULL,
  papel VARCHAR(20) NOT NULL,
  adicionado_por INT UNSIGNED NULL,
  criado_em DATETIME NOT NULL,
  UNIQUE KEY uq_part (chamado_id, usuario_id),
  KEY idx_part_usuario (usuario_id),
  CONSTRAINT fk_part_ch FOREIGN KEY (chamado_id) REFERENCES chamados(id) ON DELETE CASCADE,
  CONSTRAINT fk_part_us FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chamado_eventos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  chamado_id INT UNSIGNED NOT NULL,
  usuario_id INT UNSIGNED NULL,
  tipo VARCHAR(20) NOT NULL,
  status_de VARCHAR(30) NULL,
  status_para VARCHAR(30) NULL,
  mensagem TEXT NULL,
  criado_em DATETIME NOT NULL,
  KEY idx_ev_chamado (chamado_id),
  CONSTRAINT fk_ev_ch FOREIGN KEY (chamado_id) REFERENCES chamados(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS anexos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  chamado_id INT UNSIGNED NOT NULL,
  evento_id INT UNSIGNED NULL,
  usuario_id INT UNSIGNED NULL,
  nome_original VARCHAR(255) NOT NULL,
  arquivo VARCHAR(255) NOT NULL,
  tamanho INT UNSIGNED NOT NULL,
  mime VARCHAR(120) NULL,
  criado_em DATETIME NOT NULL,
  KEY idx_anexos_chamado (chamado_id),
  CONSTRAINT fk_anx_ch FOREIGN KEY (chamado_id) REFERENCES chamados(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS configuracoes (
  chave VARCHAR(60) NOT NULL PRIMARY KEY,
  valor TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_tentativas (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  email VARCHAR(160) NULL,
  criado_em DATETIME NOT NULL,
  KEY idx_lt_ip (ip, criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS email_fila (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  destinatarios TEXT NOT NULL,
  assunto VARCHAR(255) NOT NULL,
  html MEDIUMTEXT NOT NULL,
  tentativas INT UNSIGNED NOT NULL DEFAULT 0,
  proxima_tentativa DATETIME NULL,
  ultimo_erro TEXT NULL,
  enviado_em DATETIME NULL,
  criado_em DATETIME NOT NULL,
  KEY idx_fila_pendente (enviado_em, tentativas)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notificacoes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  chamado_id INT UNSIGNED NULL,
  titulo VARCHAR(255) NOT NULL,
  texto TEXT NULL,
  lida_em DATETIME NULL,
  criado_em DATETIME NOT NULL,
  KEY idx_notif_usuario (usuario_id, lida_em),
  CONSTRAINT fk_notif_us FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS senha_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  usuario_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  ip VARCHAR(45) NULL,
  expira_em DATETIME NOT NULL,
  usado_em DATETIME NULL,
  criado_em DATETIME NOT NULL,
  UNIQUE KEY uq_token (token_hash),
  KEY idx_tok_usuario (usuario_id),
  CONSTRAINT fk_tok_us FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
