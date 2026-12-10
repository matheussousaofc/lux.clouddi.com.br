-- Após as migrações de planos e trial, faça backup e valide em banco descartável.
-- Preços anuais ficam não configurados até o Master defini-los; assinaturas
-- existentes permanecem mensais. Nenhuma cobrança ou renovação é criada.
ALTER TABLE subscription_plans
    ADD COLUMN valor_anual DECIMAL(10,2) NULL AFTER valor_mensal;

ALTER TABLE company_subscriptions
    ADD COLUMN ciclo ENUM('mensal','anual') NOT NULL DEFAULT 'mensal' AFTER status,
    ADD COLUMN valor_ciclo DECIMAL(10,2) NULL AFTER ciclo;
