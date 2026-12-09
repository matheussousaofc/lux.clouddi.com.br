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
