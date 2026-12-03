-- Add appointment cancellation notes and make a client's birth date optional.
-- Existing observation and birth date values are preserved.

ALTER TABLE agendamentos
  ADD COLUMN IF NOT EXISTS observacoes TEXT NULL AFTER status;

ALTER TABLE clientes
  MODIFY COLUMN data_nascimento DATE NULL;
