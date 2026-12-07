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
