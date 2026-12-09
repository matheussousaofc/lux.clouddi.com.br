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
