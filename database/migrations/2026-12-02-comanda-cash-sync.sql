-- Add an optional one-to-one link from a comanda payment to its cash entry.
-- Apply once after 2026-12-01-saas-features.sql. Existing payments remain unlinked.

ALTER TABLE comanda_pagamentos
  ADD COLUMN cash_transaction_id INT(11) NULL AFTER recebido_por,
  ADD UNIQUE KEY uq_comanda_pagamentos_cash_transaction_id (cash_transaction_id),
  ADD CONSTRAINT fk_comanda_pagamentos_cash_transaction
    FOREIGN KEY (cash_transaction_id) REFERENCES cash_transactions (id);
