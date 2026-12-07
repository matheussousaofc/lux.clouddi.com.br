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
