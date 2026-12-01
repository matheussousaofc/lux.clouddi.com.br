-- Additive migration for the scheduling, finance and subscription foundations.
-- Run once against the existing MariaDB database after taking a backup.

ALTER TABLE profissionais
  ADD COLUMN IF NOT EXISTS nome_social VARCHAR(150) NULL,
  ADD COLUMN IF NOT EXISTS rg VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS data_nascimento DATE NULL,
  ADD COLUMN IF NOT EXISTS cargo VARCHAR(80) NULL,
  ADD COLUMN IF NOT EXISTS especialidades TEXT NULL,
  ADD COLUMN IF NOT EXISTS descricao TEXT NULL,
  ADD COLUMN IF NOT EXISTS pode_ser_assistente TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS possui_agenda TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS aparece_agendamento_online TINYINT(1) NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS cor_agenda VARCHAR(9) NOT NULL DEFAULT '#8b5cf6',
  ADD COLUMN IF NOT EXISTS intervalo_agendamento_min SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  ADD COLUMN IF NOT EXISTS ordem_agenda INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS comissao_percentual DECIMAL(5,2) NOT NULL DEFAULT 0;

ALTER TABLE company_settings
  ADD COLUMN IF NOT EXISTS email_notificacoes VARCHAR(160) NULL,
  ADD COLUMN IF NOT EXISTS whatsapp_notificacoes VARCHAR(20) NULL,
  ADD COLUMN IF NOT EXISTS cor_primaria VARCHAR(9) NOT NULL DEFAULT '#7c3aed';

CREATE TABLE IF NOT EXISTS profissional_servicos (
  profissional_id INT(11) NOT NULL,
  servico_id INT(11) NOT NULL,
  comissao_percentual DECIMAL(5,2) NOT NULL DEFAULT 0,
  PRIMARY KEY (profissional_id, servico_id),
  KEY idx_profissional_servicos_servico (servico_id),
  CONSTRAINT fk_profissional_servicos_profissional
    FOREIGN KEY (profissional_id) REFERENCES profissionais (id) ON DELETE CASCADE,
  CONSTRAINT fk_profissional_servicos_servico
    FOREIGN KEY (servico_id) REFERENCES servicos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS appointment_recurrences (
  id INT(11) NOT NULL AUTO_INCREMENT,
  company_id INT(11) NOT NULL,
  frequencia ENUM('diaria','semanal','quinzenal','mensal') NOT NULL,
  data_inicio DATE NOT NULL,
  data_fim DATE NOT NULL,
  criado_por_tipo ENUM('owner','profissional') NOT NULL,
  criado_por_id INT(11) NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_appointment_recurrences_company (company_id),
  CONSTRAINT fk_appointment_recurrences_company
    FOREIGN KEY (company_id) REFERENCES companies (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS agenda_bloqueios (
  id INT(11) NOT NULL AUTO_INCREMENT,
  company_id INT(11) NOT NULL,
  profissional_id INT(11) NULL,
  data_hora_inicio DATETIME NOT NULL,
  data_hora_fim DATETIME NOT NULL,
  motivo VARCHAR(255) NULL,
  criado_por_tipo ENUM('owner','profissional') NOT NULL,
  criado_por_id INT(11) NOT NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_agenda_bloqueios_company_periodo (company_id, data_hora_inicio, data_hora_fim),
  KEY idx_agenda_bloqueios_profissional (profissional_id, data_hora_inicio, data_hora_fim),
  CONSTRAINT fk_agenda_bloqueios_company FOREIGN KEY (company_id) REFERENCES companies (id),
  CONSTRAINT fk_agenda_bloqueios_profissional FOREIGN KEY (profissional_id) REFERENCES profissionais (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE agendamentos
  ADD COLUMN IF NOT EXISTS recurrence_id INT(11) NULL,
  ADD COLUMN IF NOT EXISTS encaixe_forcado TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE agendamentos
  ADD CONSTRAINT fk_agendamentos_recurrence
    FOREIGN KEY (recurrence_id) REFERENCES appointment_recurrences (id);

CREATE TABLE IF NOT EXISTS agendamento_servicos (
  id INT(11) NOT NULL AUTO_INCREMENT,
  agendamento_id INT(11) NOT NULL,
  servico_id INT(11) NOT NULL,
  profissional_id INT(11) NOT NULL,
  ordem SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  duracao_min INT(11) NOT NULL,
  valor DECIMAL(10,2) NOT NULL,
  data_hora_inicio DATETIME NOT NULL,
  data_hora_fim DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_agendamento_servicos_agendamento (agendamento_id, ordem),
  KEY idx_agendamento_servicos_profissional_horario (profissional_id, data_hora_inicio, data_hora_fim),
  CONSTRAINT fk_agendamento_servicos_agendamento
    FOREIGN KEY (agendamento_id) REFERENCES agendamentos (id) ON DELETE CASCADE,
  CONSTRAINT fk_agendamento_servicos_servico
    FOREIGN KEY (servico_id) REFERENCES servicos (id),
  CONSTRAINT fk_agendamento_servicos_profissional
    FOREIGN KEY (profissional_id) REFERENCES profissionais (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS comandas (
  id INT(11) NOT NULL AUTO_INCREMENT,
  company_id INT(11) NOT NULL,
  cliente_id INT(11) NOT NULL,
  status ENUM('aberta','finalizada','cancelada') NOT NULL DEFAULT 'aberta',
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  aberta_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finalizada_em DATETIME NULL,
  criada_por_tipo ENUM('owner','profissional') NOT NULL,
  criada_por_id INT(11) NOT NULL,
  criada_por_nome VARCHAR(150) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_comandas_company_status (company_id, status, aberta_em),
  KEY idx_comandas_cliente (cliente_id),
  CONSTRAINT fk_comandas_company FOREIGN KEY (company_id) REFERENCES companies (id),
  CONSTRAINT fk_comandas_cliente FOREIGN KEY (cliente_id) REFERENCES clientes (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE comandas
  ADD COLUMN IF NOT EXISTS observacao VARCHAR(255) NULL;

CREATE TABLE IF NOT EXISTS comanda_itens (
  id INT(11) NOT NULL AUTO_INCREMENT,
  comanda_id INT(11) NOT NULL,
  agendamento_id INT(11) NULL,
  servico_id INT(11) NULL,
  descricao VARCHAR(255) NOT NULL,
  quantidade DECIMAL(8,2) NOT NULL DEFAULT 1,
  valor_unitario DECIMAL(10,2) NOT NULL,
  total DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_comanda_itens_comanda (comanda_id),
  KEY idx_comanda_itens_agendamento (agendamento_id),
  CONSTRAINT fk_comanda_itens_comanda
    FOREIGN KEY (comanda_id) REFERENCES comandas (id) ON DELETE CASCADE,
  CONSTRAINT fk_comanda_itens_agendamento
    FOREIGN KEY (agendamento_id) REFERENCES agendamentos (id),
  CONSTRAINT fk_comanda_itens_servico
    FOREIGN KEY (servico_id) REFERENCES servicos (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS comanda_pagamentos (
  id INT(11) NOT NULL AUTO_INCREMENT,
  comanda_id INT(11) NOT NULL,
  forma_pagamento ENUM('dinheiro','cartao_debito','cartao_credito','pix','outro') NOT NULL,
  valor DECIMAL(10,2) NOT NULL,
  recebido_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  recebido_por INT(11) NOT NULL,
  PRIMARY KEY (id),
  KEY idx_comanda_pagamentos_comanda (comanda_id),
  CONSTRAINT fk_comanda_pagamentos_comanda
    FOREIGN KEY (comanda_id) REFERENCES comandas (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscription_plans (
  id INT(11) NOT NULL AUTO_INCREMENT,
  nome VARCHAR(80) NOT NULL,
  descricao VARCHAR(255) NULL,
  valor_mensal DECIMAL(10,2) NOT NULL,
  limite_profissionais SMALLINT UNSIGNED NULL,
  ativo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_subscription_plans_nome (nome)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS company_subscriptions (
  id INT(11) NOT NULL AUTO_INCREMENT,
  company_id INT(11) NOT NULL,
  plan_id INT(11) NOT NULL,
  status ENUM('pendente','ativa','atrasada','suspensa','cancelada') NOT NULL DEFAULT 'pendente',
  provedor VARCHAR(40) NULL,
  id_cliente_provedor VARCHAR(160) NULL,
  id_assinatura_provedor VARCHAR(160) NULL,
  inicio_vigencia DATE NULL,
  proxima_cobranca DATE NULL,
  cancelada_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  atualizado_em DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_company_subscriptions_company (company_id),
  KEY idx_company_subscriptions_plan (plan_id),
  CONSTRAINT fk_company_subscriptions_company
    FOREIGN KEY (company_id) REFERENCES companies (id),
  CONSTRAINT fk_company_subscriptions_plan
    FOREIGN KEY (plan_id) REFERENCES subscription_plans (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscription_events (
  id INT(11) NOT NULL AUTO_INCREMENT,
  subscription_id INT(11) NOT NULL,
  tipo_evento VARCHAR(80) NOT NULL,
  status_anterior VARCHAR(20) NULL,
  status_novo VARCHAR(20) NULL,
  referencia_provedor VARCHAR(160) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_subscription_events_subscription (subscription_id, criado_em),
  CONSTRAINT fk_subscription_events_subscription
    FOREIGN KEY (subscription_id) REFERENCES company_subscriptions (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
