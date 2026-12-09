-- Execute após as migrações 2026-12-06-codigos-identificadores.sql
-- e 2026-12-06-servicos-categorias.sql, após backup e validação em cópia descartável.

ALTER TABLE companies
    ADD COLUMN configuracao_inicial_concluida TINYINT(1) NOT NULL DEFAULT 0
    AFTER status_mensalidade;
