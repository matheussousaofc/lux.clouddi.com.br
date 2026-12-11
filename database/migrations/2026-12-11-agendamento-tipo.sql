-- Após backup e validação em uma cópia descartável.
-- O tipo do agendamento é independente da permissão para sobrepor horários.
ALTER TABLE agendamentos
    ADD COLUMN tipo_agendamento ENUM('agendamento','encaixe') NOT NULL DEFAULT 'agendamento'
        AFTER status;

UPDATE agendamentos
SET tipo_agendamento = 'encaixe'
WHERE encaixe_forcado = 1;
