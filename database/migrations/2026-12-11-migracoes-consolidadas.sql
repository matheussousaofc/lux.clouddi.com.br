-- Migracoes consolidadas ate 2026-12-11, na ordem de dependencias.
-- Para banco existente somente se nenhuma destas migracoes tiver sido aplicada.
-- Nao execute sobre database/u121600320_uply.sql; o dump ja inclui estas alteracoes.
-- Faca backup e valide este arquivo completo em uma base descartavel antes de executar.


-- Origem: database/migrations/2026-12-06-codigos-identificadores.sql

-- Execute uma única vez, após backup e conferência do banco de destino.
-- O código 00000/000000 fica reservado; cada tipo recebe sua própria sequência.
-- A migração interrompe a preparação se algum tipo exceder seu espaço numérico.

CREATE TEMPORARY TABLE _codigo_capacity_guard (
    table_name VARCHAR(40) NOT NULL,
    row_count INT UNSIGNED NOT NULL,
    max_rows INT UNSIGNED NOT NULL,
    CONSTRAINT chk_codigo_capacity CHECK (row_count <= max_rows)
) ENGINE=InnoDB;

INSERT INTO _codigo_capacity_guard (table_name, row_count, max_rows)
SELECT 'agendamentos', COUNT(*), 99999 FROM agendamentos
UNION ALL SELECT 'agendamento_servicos', COUNT(*), 99999 FROM agendamento_servicos
UNION ALL SELECT 'agenda_bloqueios', COUNT(*), 99999 FROM agenda_bloqueios
UNION ALL SELECT 'appointment_recurrences', COUNT(*), 99999 FROM appointment_recurrences
UNION ALL SELECT 'business_hours', COUNT(*), 99999 FROM business_hours
UNION ALL SELECT 'cash_registers', COUNT(*), 99999 FROM cash_registers
UNION ALL SELECT 'cash_transactions', COUNT(*), 99999 FROM cash_transactions
UNION ALL SELECT 'clientes', COUNT(*), 999999 FROM clientes
UNION ALL SELECT 'comandas', COUNT(*), 99999 FROM comandas
UNION ALL SELECT 'comanda_itens', COUNT(*), 99999 FROM comanda_itens
UNION ALL SELECT 'comanda_pagamentos', COUNT(*), 99999 FROM comanda_pagamentos
UNION ALL SELECT 'companies', COUNT(*), 99999 FROM companies
UNION ALL SELECT 'company_subscriptions', COUNT(*), 99999 FROM company_subscriptions
UNION ALL SELECT 'master_users', COUNT(*), 99999 FROM master_users
UNION ALL SELECT 'owner_users', COUNT(*), 99999 FROM owner_users
UNION ALL SELECT 'profissionais', COUNT(*), 99999 FROM profissionais
UNION ALL SELECT 'profissional_disponibilidade', COUNT(*), 99999 FROM profissional_disponibilidade
UNION ALL SELECT 'servicos', COUNT(*), 99999 FROM servicos
UNION ALL SELECT 'subscription_events', COUNT(*), 99999 FROM subscription_events
UNION ALL SELECT 'subscription_plans', COUNT(*), 99999 FROM subscription_plans;

DROP TEMPORARY TABLE _codigo_capacity_guard;

CREATE TABLE cadastro_codigo_sequencias (
    tipo VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    ultimo_numero INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (tipo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE agendamentos ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE agendamento_servicos ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE agenda_bloqueios ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE appointment_recurrences ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE business_hours ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE cash_registers ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE cash_transactions ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE clientes ADD COLUMN codigo CHAR(6) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE comandas ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE comanda_itens ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE comanda_pagamentos ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE companies ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE company_subscriptions ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE master_users ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE owner_users ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE profissionais ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE profissional_disponibilidade ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE servicos ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE subscription_events ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;
ALTER TABLE subscription_plans ADD COLUMN codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NULL;

CREATE TEMPORARY TABLE _codigo_backfill (
    id INT NOT NULL PRIMARY KEY,
    codigo VARCHAR(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL
) ENGINE=InnoDB;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM agendamentos;
UPDATE agendamentos t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM agendamento_servicos;
UPDATE agendamento_servicos t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM agenda_bloqueios;
UPDATE agenda_bloqueios t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM appointment_recurrences;
UPDATE appointment_recurrences t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM business_hours;
UPDATE business_hours t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM cash_registers;
UPDATE cash_registers t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM cash_transactions;
UPDATE cash_transactions t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 6, '0') FROM clientes;
UPDATE clientes t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM comandas;
UPDATE comandas t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM comanda_itens;
UPDATE comanda_itens t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM comanda_pagamentos;
UPDATE comanda_pagamentos t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM companies;
UPDATE companies t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM company_subscriptions;
UPDATE company_subscriptions t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM master_users;
UPDATE master_users t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM owner_users;
UPDATE owner_users t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM profissionais;
UPDATE profissionais t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM profissional_disponibilidade;
UPDATE profissional_disponibilidade t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM servicos;
UPDATE servicos t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM subscription_events;
UPDATE subscription_events t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DELETE FROM _codigo_backfill;
INSERT INTO _codigo_backfill
SELECT id, LPAD(ROW_NUMBER() OVER (ORDER BY id), 5, '0') FROM subscription_plans;
UPDATE subscription_plans t JOIN _codigo_backfill b ON b.id = t.id SET t.codigo = b.codigo;

DROP TEMPORARY TABLE _codigo_backfill;

ALTER TABLE agendamentos MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_agendamentos_codigo (codigo), ADD CONSTRAINT chk_codigo_agendamentos CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE agendamento_servicos MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_agendamento_servicos_codigo (codigo), ADD CONSTRAINT chk_codigo_agendamento_servicos CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE agenda_bloqueios MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_agenda_bloqueios_codigo (codigo), ADD CONSTRAINT chk_codigo_agenda_bloqueios CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE appointment_recurrences MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_appointment_recurrences_codigo (codigo), ADD CONSTRAINT chk_codigo_appointment_recurrences CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE business_hours MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_business_hours_codigo (codigo), ADD CONSTRAINT chk_codigo_business_hours CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE cash_registers MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_cash_registers_codigo (codigo), ADD CONSTRAINT chk_codigo_cash_registers CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE cash_transactions MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_cash_transactions_codigo (codigo), ADD CONSTRAINT chk_codigo_cash_transactions CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE clientes MODIFY codigo CHAR(6) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_clientes_codigo (codigo), ADD CONSTRAINT chk_codigo_clientes CHECK (codigo REGEXP '^[0-9]{6}$');
ALTER TABLE comandas MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_comandas_codigo (codigo), ADD CONSTRAINT chk_codigo_comandas CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE comanda_itens MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_comanda_itens_codigo (codigo), ADD CONSTRAINT chk_codigo_comanda_itens CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE comanda_pagamentos MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_comanda_pagamentos_codigo (codigo), ADD CONSTRAINT chk_codigo_comanda_pagamentos CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE companies MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_companies_codigo (codigo), ADD CONSTRAINT chk_codigo_companies CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE company_subscriptions MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_company_subscriptions_codigo (codigo), ADD CONSTRAINT chk_codigo_company_subscriptions CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE master_users MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_master_users_codigo (codigo), ADD CONSTRAINT chk_codigo_master_users CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE owner_users MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_owner_users_codigo (codigo), ADD CONSTRAINT chk_codigo_owner_users CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE profissionais MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_profissionais_codigo (codigo), ADD CONSTRAINT chk_codigo_profissionais CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE profissional_disponibilidade MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_profissional_disponibilidade_codigo (codigo), ADD CONSTRAINT chk_codigo_profissional_disponibilidade CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE servicos MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_servicos_codigo (codigo), ADD CONSTRAINT chk_codigo_servicos CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE subscription_events MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_subscription_events_codigo (codigo), ADD CONSTRAINT chk_codigo_subscription_events CHECK (codigo REGEXP '^[0-9]{5}$');
ALTER TABLE subscription_plans MODIFY codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE KEY uq_subscription_plans_codigo (codigo), ADD CONSTRAINT chk_codigo_subscription_plans CHECK (codigo REGEXP '^[0-9]{5}$');

INSERT INTO cadastro_codigo_sequencias (tipo, ultimo_numero)
SELECT 'agendamentos', COUNT(*) FROM agendamentos
UNION ALL SELECT 'agendamento_servicos', COUNT(*) FROM agendamento_servicos
UNION ALL SELECT 'agenda_bloqueios', COUNT(*) FROM agenda_bloqueios
UNION ALL SELECT 'appointment_recurrences', COUNT(*) FROM appointment_recurrences
UNION ALL SELECT 'business_hours', COUNT(*) FROM business_hours
UNION ALL SELECT 'cash_registers', COUNT(*) FROM cash_registers
UNION ALL SELECT 'cash_transactions', COUNT(*) FROM cash_transactions
UNION ALL SELECT 'clientes', COUNT(*) FROM clientes
UNION ALL SELECT 'comandas', COUNT(*) FROM comandas
UNION ALL SELECT 'comanda_itens', COUNT(*) FROM comanda_itens
UNION ALL SELECT 'comanda_pagamentos', COUNT(*) FROM comanda_pagamentos
UNION ALL SELECT 'companies', COUNT(*) FROM companies
UNION ALL SELECT 'company_subscriptions', COUNT(*) FROM company_subscriptions
UNION ALL SELECT 'master_users', COUNT(*) FROM master_users
UNION ALL SELECT 'owner_users', COUNT(*) FROM owner_users
UNION ALL SELECT 'profissionais', COUNT(*) FROM profissionais
UNION ALL SELECT 'profissional_disponibilidade', COUNT(*) FROM profissional_disponibilidade
UNION ALL SELECT 'servicos', COUNT(*) FROM servicos
UNION ALL SELECT 'subscription_events', COUNT(*) FROM subscription_events
UNION ALL SELECT 'subscription_plans', COUNT(*) FROM subscription_plans;


-- Origem: database/migrations/2026-12-06-servicos-categorias.sql

-- Requer a migração de códigos identificadores aplicada anteriormente.
-- Execute uma única vez após backup e validação em uma cópia descartável.

CREATE TEMPORARY TABLE _categoria_codigo_capacity_guard (
    row_count INT UNSIGNED NOT NULL,
    CONSTRAINT chk_categoria_codigo_capacity CHECK (row_count <= 99999)
) ENGINE=InnoDB;

INSERT INTO _categoria_codigo_capacity_guard (row_count)
SELECT COUNT(*)
FROM (
    SELECT company_id, TRIM(categoria) AS nome
    FROM servicos
    WHERE categoria IS NOT NULL AND TRIM(categoria) <> ''
    GROUP BY company_id, TRIM(categoria)
) categorias_existentes;

DROP TEMPORARY TABLE _categoria_codigo_capacity_guard;

CREATE TABLE categorias_servicos (
    id INT(11) NOT NULL AUTO_INCREMENT,
    codigo CHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    company_id INT(11) NOT NULL,
    nome VARCHAR(100) NOT NULL,
    descricao TEXT DEFAULT NULL,
    foto_url VARCHAR(255) DEFAULT NULL,
    observacoes TEXT DEFAULT NULL,
    status ENUM('ativo','inativo') NOT NULL DEFAULT 'ativo',
    criado_em TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_categorias_servicos_codigo (codigo),
    UNIQUE KEY uq_categorias_servicos_company_nome (company_id, nome),
    UNIQUE KEY uq_categorias_servicos_company_id_id (company_id, id),
    KEY idx_categorias_servicos_company (company_id),
    CONSTRAINT chk_codigo_categorias_servicos CHECK (codigo REGEXP '^[0-9]{5}$'),
    CONSTRAINT fk_categorias_servicos_company
        FOREIGN KEY (company_id) REFERENCES companies (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE servicos
    ADD COLUMN categoria_id INT(11) DEFAULT NULL AFTER categoria,
    ADD COLUMN descricao TEXT DEFAULT NULL AFTER nome,
    ADD COLUMN visivel_clientes TINYINT(1) NOT NULL DEFAULT 1 AFTER status,
    ADD COLUMN preco_sob_consulta TINYINT(1) NOT NULL DEFAULT 0 AFTER preco,
    ADD COLUMN preco_a_partir TINYINT(1) NOT NULL DEFAULT 0 AFTER preco_sob_consulta,
    ADD COLUMN foto_url VARCHAR(255) DEFAULT NULL AFTER preco_a_partir,
    ADD COLUMN observacoes TEXT DEFAULT NULL AFTER foto_url;

INSERT INTO categorias_servicos (codigo, company_id, nome)
SELECT LPAD(ROW_NUMBER() OVER (ORDER BY categorias_existentes.company_id, categorias_existentes.nome), 5, '0'),
       categorias_existentes.company_id,
       categorias_existentes.nome
FROM (
    SELECT company_id, TRIM(categoria) AS nome
    FROM servicos
    WHERE categoria IS NOT NULL AND TRIM(categoria) <> ''
    GROUP BY company_id, TRIM(categoria)
) categorias_existentes;

UPDATE servicos s
JOIN categorias_servicos cs
  ON cs.company_id = s.company_id
 AND cs.nome = TRIM(s.categoria)
SET s.categoria_id = cs.id;

INSERT INTO cadastro_codigo_sequencias (tipo, ultimo_numero)
SELECT 'categorias_servicos', COUNT(*) FROM categorias_servicos;

ALTER TABLE servicos
    ADD KEY idx_servicos_categoria (company_id, categoria_id),
    ADD CONSTRAINT fk_servicos_categoria_company
        FOREIGN KEY (company_id, categoria_id)
        REFERENCES categorias_servicos (company_id, id);


-- Origem: database/migrations/2026-12-06-dashboard-agenda-hoje.sql

-- Execute após as migrações 2026-12-06-codigos-identificadores.sql
-- e 2026-12-06-servicos-categorias.sql, após backup e validação em cópia descartável.

ALTER TABLE companies
    ADD COLUMN configuracao_inicial_concluida TINYINT(1) NOT NULL DEFAULT 0
    AFTER status_mensalidade;


-- Origem: database/migrations/2026-12-06-comandas-caixa-sincronizacao.sql

-- Execute após as migrações de códigos, catálogo e dashboard, após backup.

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns
     WHERE table_schema = DATABASE() AND table_name = 'comanda_pagamentos'
       AND column_name = 'cash_transaction_id') = 0,
    'ALTER TABLE comanda_pagamentos ADD COLUMN cash_transaction_id INT(11) DEFAULT NULL AFTER recebido_por',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.statistics
     WHERE table_schema = DATABASE() AND table_name = 'comanda_pagamentos'
       AND index_name = 'uq_comanda_pagamentos_cash_transaction_id') = 0,
    'ALTER TABLE comanda_pagamentos ADD UNIQUE KEY uq_comanda_pagamentos_cash_transaction_id (cash_transaction_id)',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
    (SELECT COUNT(*) FROM information_schema.table_constraints
     WHERE constraint_schema = DATABASE() AND table_name = 'comanda_pagamentos'
       AND constraint_name = 'fk_comanda_pagamentos_cash_transaction') = 0,
    'ALTER TABLE comanda_pagamentos ADD CONSTRAINT fk_comanda_pagamentos_cash_transaction FOREIGN KEY (cash_transaction_id) REFERENCES cash_transactions (id)',
    'SELECT 1'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;


-- Origem: database/migrations/2026-12-06-agendamentos-financeiro.sql

-- Requer a migração de códigos identificadores aplicada anteriormente.
-- Execute após backup e validação em uma cópia descartável.

ALTER TABLE agendamentos
    ADD COLUMN concluido_em DATETIME DEFAULT NULL AFTER atualizado_em,
    ADD KEY idx_agendamentos_company_status_concluido
        (company_id, status, concluido_em, data_hora_inicio);

UPDATE agendamentos
SET concluido_em = COALESCE(atualizado_em, data_hora_fim)
WHERE status = 'concluido';

ALTER TABLE agendamento_servicos
    ADD COLUMN comissao_percentual DECIMAL(5,2) DEFAULT NULL AFTER valor;

UPDATE agendamento_servicos ags
JOIN agendamentos a ON a.id = ags.agendamento_id
JOIN profissionais p ON p.id = ags.profissional_id AND p.company_id = a.company_id
LEFT JOIN profissional_servicos ps
    ON ps.profissional_id = ags.profissional_id AND ps.servico_id = ags.servico_id
SET ags.comissao_percentual = CASE
    WHEN ps.comissao_percentual > 0 THEN ps.comissao_percentual
    ELSE p.comissao_percentual
END
WHERE a.status = 'concluido';


-- Origem: database/migrations/2026-12-07-planos-vitrine.sql

-- Após a migração de códigos: faça backup e valide em banco descartável.
-- Atualiza e ativa planos existentes com estes nomes; não altera assinaturas
-- nem os valores de mensalidade anteriormente registrados nas empresas.
DELIMITER //
CREATE PROCEDURE migrar_planos_vitrine()
BEGIN
    DECLARE base_codigo INT DEFAULT -1;
    DECLARE faltantes INT DEFAULT 0;
    DECLARE proximo INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    UPDATE cadastro_codigo_sequencias SET ultimo_numero = ultimo_numero
    WHERE tipo = 'subscription_plans';
    SELECT COALESCE(
        (SELECT ultimo_numero FROM cadastro_codigo_sequencias WHERE tipo = 'subscription_plans'),
        -1
    ) INTO base_codigo;
    SET faltantes = 3 - (
        SELECT COUNT(*) FROM subscription_plans WHERE nome IN ('Solo', 'Equipe', 'Completo')
    );
    IF base_codigo < 0 OR base_codigo + faltantes > 99999 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Sequência de planos indisponível ou sem códigos suficientes.';
    END IF;

    UPDATE subscription_plans
    SET nome = CASE
            WHEN nome = 'Solo' THEN 'Solo'
            WHEN nome = 'Equipe' THEN 'Equipe'
            ELSE 'Completo'
        END,
        valor_mensal = CASE
            WHEN nome = 'Solo' THEN 24.90
            WHEN nome = 'Equipe' THEN 59.90
            ELSE 119.90
        END,
        limite_profissionais = CASE
            WHEN nome = 'Solo' THEN 1
            WHEN nome = 'Equipe' THEN 5
            ELSE NULL
        END,
        ativo = 1,
        atualizado_em = NOW()
    WHERE nome IN ('Solo', 'Equipe', 'Completo');

    SET proximo = base_codigo;
    IF NOT EXISTS (SELECT 1 FROM subscription_plans WHERE nome = 'Solo') THEN
        SET proximo = proximo + 1;
        INSERT INTO subscription_plans (codigo, nome, valor_mensal, limite_profissionais)
        VALUES (LPAD(proximo, 5, '0'), 'Solo', 24.90, 1);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM subscription_plans WHERE nome = 'Equipe') THEN
        SET proximo = proximo + 1;
        INSERT INTO subscription_plans (codigo, nome, valor_mensal, limite_profissionais)
        VALUES (LPAD(proximo, 5, '0'), 'Equipe', 59.90, 5);
    END IF;
    IF NOT EXISTS (SELECT 1 FROM subscription_plans WHERE nome = 'Completo') THEN
        SET proximo = proximo + 1;
        INSERT INTO subscription_plans (codigo, nome, valor_mensal, limite_profissionais)
        VALUES (LPAD(proximo, 5, '0'), 'Completo', 119.90, NULL);
    END IF;
    UPDATE cadastro_codigo_sequencias SET ultimo_numero = proximo
    WHERE tipo = 'subscription_plans';
    COMMIT;
END//
DELIMITER ;
CALL migrar_planos_vitrine();
DROP PROCEDURE migrar_planos_vitrine;


-- Origem: database/migrations/2026-12-07-planos-trial-migracao.sql

-- Pré-requisitos: migrações de códigos e planos da vitrine aplicadas.
-- Faça backup; valide em banco descartável antes de executar.
-- Solo, Equipe e Completo foram confirmados como os três planos a preservar.
-- Empresas associadas a outros planos recebem 15 dias a partir desta migração.

ALTER TABLE subscription_plans
    ADD COLUMN duracao_dias SMALLINT UNSIGNED DEFAULT NULL AFTER limite_profissionais;

DELIMITER //
CREATE PROCEDURE migrar_planos_para_trial()
BEGIN
    DECLARE trial_id INT DEFAULT 0;
    DECLARE sequencia_base INT DEFAULT 0;
    DECLARE quantidade_orfas INT DEFAULT 0;
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    START TRANSACTION;
    SELECT ultimo_numero INTO sequencia_base
    FROM cadastro_codigo_sequencias
    WHERE tipo = 'subscription_plans'
    FOR UPDATE;

    IF sequencia_base >= 99999
       AND NOT EXISTS (SELECT 1 FROM subscription_plans WHERE nome = 'Teste Gratis') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Sequência de planos sem códigos suficientes para Teste Gratis.';
    END IF;

    INSERT INTO subscription_plans
        (codigo, nome, descricao, valor_mensal, limite_profissionais, duracao_dias, ativo)
    SELECT LPAD(sequencia_base + 1, 5, '0'), 'Teste Gratis',
           'Acesso de teste por 15 dias', 0.00, 1, 15, 1
    WHERE NOT EXISTS (SELECT 1 FROM subscription_plans WHERE nome = 'Teste Gratis');
    IF ROW_COUNT() = 1 THEN
        UPDATE cadastro_codigo_sequencias
        SET ultimo_numero = sequencia_base + 1
        WHERE tipo = 'subscription_plans';
    END IF;
    SELECT id INTO trial_id FROM subscription_plans WHERE nome = 'Teste Gratis' FOR UPDATE;
    UPDATE subscription_plans
    SET descricao = 'Acesso de teste por 15 dias',
        valor_mensal = 0.00,
        limite_profissionais = 1,
        duracao_dias = 15,
        ativo = 1,
        atualizado_em = NOW()
    WHERE id = trial_id;

    CREATE TEMPORARY TABLE _empresas_sem_assinatura_trial (
        company_id INT NOT NULL PRIMARY KEY,
        codigo VARCHAR(5) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
        status VARCHAR(20) NOT NULL
    ) ENGINE=InnoDB;

    SELECT ultimo_numero INTO sequencia_base
    FROM cadastro_codigo_sequencias
    WHERE tipo = 'company_subscriptions'
    FOR UPDATE;

    INSERT INTO _empresas_sem_assinatura_trial (company_id, codigo, status)
    SELECT c.id,
           LPAD(sequencia_base + ROW_NUMBER() OVER (ORDER BY c.id), 5, '0'),
           c.status_mensalidade
    FROM companies c
    LEFT JOIN company_subscriptions cs ON cs.company_id = c.id
    WHERE cs.id IS NULL
      AND c.plano IS NOT NULL AND TRIM(c.plano) <> ''
      AND c.plano NOT IN ('Solo', 'Equipe', 'Completo', 'Teste Gratis');

    SELECT COUNT(*) INTO quantidade_orfas FROM _empresas_sem_assinatura_trial;
    IF sequencia_base + quantidade_orfas > 99999 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Sequência de assinaturas sem códigos suficientes.';
    END IF;

    INSERT INTO company_subscriptions
        (codigo, company_id, plan_id, status, inicio_vigencia, proxima_cobranca)
    SELECT codigo, company_id, trial_id,
           CASE status
               WHEN 'ativa' THEN 'ativa'
               WHEN 'atrasada' THEN 'atrasada'
               WHEN 'suspensa' THEN 'suspensa'
               WHEN 'cancelada' THEN 'cancelada'
               ELSE 'pendente'
           END,
           IF(status = 'ativa', CURRENT_DATE, NULL),
           IF(status = 'ativa', DATE_ADD(CURRENT_DATE, INTERVAL 15 DAY), NULL)
    FROM _empresas_sem_assinatura_trial;
    UPDATE cadastro_codigo_sequencias
    SET ultimo_numero = sequencia_base + quantidade_orfas
    WHERE tipo = 'company_subscriptions';

    UPDATE company_subscriptions cs
    JOIN subscription_plans old_plan ON old_plan.id = cs.plan_id
    SET cs.plan_id = trial_id,
        cs.proxima_cobranca = IF(
            cs.status = 'ativa',
            DATE_ADD(CURRENT_DATE, INTERVAL 15 DAY),
            NULL
        ),
        cs.atualizado_em = NOW()
    WHERE old_plan.nome NOT IN ('Solo', 'Equipe', 'Completo', 'Teste Gratis');

    UPDATE companies c
    LEFT JOIN company_subscriptions cs ON cs.company_id = c.id
    LEFT JOIN subscription_plans assigned_plan ON assigned_plan.id = cs.plan_id
    SET c.plano = COALESCE(assigned_plan.nome, c.plano),
        c.valor_mensalidade = COALESCE(assigned_plan.valor_mensal, c.valor_mensalidade)
    WHERE (cs.plan_id = trial_id)
       OR (c.plano IS NOT NULL AND TRIM(c.plano) <> ''
           AND c.plano NOT IN ('Solo', 'Equipe', 'Completo', 'Teste Gratis'));

    IF EXISTS (
        SELECT 1 FROM company_subscriptions cs
        JOIN subscription_plans p ON p.id = cs.plan_id
        WHERE p.nome NOT IN ('Solo', 'Equipe', 'Completo', 'Teste Gratis')
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Ainda existem assinaturas vinculadas aos planos que seriam removidos.';
    END IF;

    DELETE FROM subscription_plans
    WHERE nome NOT IN ('Solo', 'Equipe', 'Completo', 'Teste Gratis');

    DROP TEMPORARY TABLE _empresas_sem_assinatura_trial;
    COMMIT;
END//
DELIMITER ;
CALL migrar_planos_para_trial();
DROP PROCEDURE migrar_planos_para_trial;


-- Origem: database/migrations/2026-12-09-master-ciclos.sql

-- Após as migrações de planos e trial, faça backup e valide em banco descartável.
-- Preços anuais ficam não configurados até o Master defini-los; assinaturas
-- existentes permanecem mensais. Nenhuma cobrança ou renovação é criada.
ALTER TABLE subscription_plans
    ADD COLUMN valor_anual DECIMAL(10,2) NULL AFTER valor_mensal;

ALTER TABLE company_subscriptions
    ADD COLUMN ciclo ENUM('mensal','anual') NOT NULL DEFAULT 'mensal' AFTER status,
    ADD COLUMN valor_ciclo DECIMAL(10,2) NULL AFTER ciclo;


-- Origem: database/migrations/2026-12-11-agendamento-tipo.sql

-- Após backup e validação em uma cópia descartável.
-- O tipo do agendamento é independente da permissão para sobrepor horários.
ALTER TABLE agendamentos
    ADD COLUMN tipo_agendamento ENUM('agendamento','encaixe') NOT NULL DEFAULT 'agendamento'
        AFTER status;

UPDATE agendamentos
SET tipo_agendamento = 'encaixe'
WHERE encaixe_forcado = 1;
