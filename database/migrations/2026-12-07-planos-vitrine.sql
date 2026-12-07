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
