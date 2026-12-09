<?php

function companyBackupQuoteIdentifier(string $identifier): string
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
        throw new RuntimeException('Identificador de tabela inválido no esquema do banco.');
    }

    return '`' . $identifier . '`';
}

function companyBackupSchema(PDO $pdo): array
{
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $tables = [];
    $foreignKeys = [];

    if ($driver === 'mysql') {
        $columns = $pdo->query(
            "SELECT c.TABLE_NAME, c.COLUMN_NAME
             FROM information_schema.COLUMNS c
             INNER JOIN information_schema.TABLES t
                 ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME
             WHERE c.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE'
             ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION"
        );

        foreach ($columns->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $tables[$column['TABLE_NAME']][$column['COLUMN_NAME']] = true;
        }

        $keys = $pdo->query(
            'SELECT TABLE_NAME, REFERENCED_TABLE_NAME
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL'
        );
        foreach ($keys->fetchAll(PDO::FETCH_ASSOC) as $key) {
            $foreignKeys[] = [$key['TABLE_NAME'], $key['REFERENCED_TABLE_NAME']];
        }
    } elseif ($driver === 'sqlite') {
        $tableRows = $pdo->query(
            "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'"
        )->fetchAll(PDO::FETCH_COLUMN);

        foreach ($tableRows as $tableName) {
            $quotedTable = companyBackupQuoteIdentifier((string) $tableName);
            $columnRows = $pdo->query('PRAGMA table_info(' . $quotedTable . ')')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($columnRows as $column) {
                $tables[$tableName][$column['name']] = true;
            }

            $keyRows = $pdo->query('PRAGMA foreign_key_list(' . $quotedTable . ')')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($keyRows as $key) {
                $foreignKeys[] = [$tableName, $key['table']];
            }
        }
    } else {
        throw new RuntimeException('O driver do banco não é compatível com a geração de backup.');
    }

    return ['tables' => $tables, 'foreign_keys' => $foreignKeys];
}

function companyBackupRelatedQueries(int $companyId, array $schema): array
{
    $tables = $schema['tables'];
    $queries = [
        'cash_transactions' => [
            'requires' => ['cash_registers', 'appointments'],
            'sql' => 'SELECT ct.*
                      FROM cash_transactions ct
                      INNER JOIN cash_registers cr ON cr.id = ct.cash_register_id
                      LEFT JOIN appointments a ON a.id = ct.appointment_id
                      WHERE cr.company_id = ?
                        AND (ct.appointment_id IS NULL OR a.company_id = ?)',
            'params' => [$companyId, $companyId],
            'validate_sql' => 'SELECT COUNT(*)
                               FROM cash_transactions ct
                               INNER JOIN cash_registers cr ON cr.id = ct.cash_register_id
                               LEFT JOIN appointments a ON a.id = ct.appointment_id
                               WHERE cr.company_id = ? AND ct.appointment_id IS NOT NULL
                                 AND (a.id IS NULL OR a.company_id <> ?)',
            'validate_params' => [$companyId, $companyId],
        ],
        'professional_services' => [
            'requires' => ['professionals', 'services'],
            'sql' => 'SELECT ps.*
                      FROM professional_services ps
                      INNER JOIN professionals p ON p.id = ps.professional_id
                      INNER JOIN services s ON s.id = ps.service_id
                      WHERE p.company_id = ? AND s.company_id = ?',
            'params' => [$companyId, $companyId],
            'validate_sql' => 'SELECT COUNT(*)
                               FROM professional_services ps
                               LEFT JOIN professionals p ON p.id = ps.professional_id
                               LEFT JOIN services s ON s.id = ps.service_id
                               WHERE (p.company_id = ? OR s.company_id = ?)
                                 AND NOT (p.company_id = ? AND s.company_id = ?)',
            'validate_params' => [$companyId, $companyId, $companyId, $companyId],
        ],
        'profissional_disponibilidade' => [
            'requires' => ['profissionais'],
            'sql' => 'SELECT pd.*
                      FROM profissional_disponibilidade pd
                      INNER JOIN profissionais p ON p.id = pd.profissional_id
                      WHERE p.company_id = ?',
            'params' => [$companyId],
        ],
        'profissional_servicos' => [
            'requires' => ['profissionais', 'servicos'],
            'sql' => 'SELECT ps.*
                      FROM profissional_servicos ps
                      INNER JOIN profissionais p ON p.id = ps.profissional_id
                      INNER JOIN servicos s ON s.id = ps.servico_id
                      WHERE p.company_id = ? AND s.company_id = ?',
            'params' => [$companyId, $companyId],
            'validate_sql' => 'SELECT COUNT(*)
                               FROM profissional_servicos ps
                               LEFT JOIN profissionais p ON p.id = ps.profissional_id
                               LEFT JOIN servicos s ON s.id = ps.servico_id
                               WHERE (p.company_id = ? OR s.company_id = ?)
                                 AND NOT (p.company_id = ? AND s.company_id = ?)',
            'validate_params' => [$companyId, $companyId, $companyId, $companyId],
        ],
        'agendamento_servicos' => [
            'requires' => ['agendamentos', 'profissionais', 'servicos'],
            'sql' => 'SELECT ass.*
                      FROM agendamento_servicos ass
                      INNER JOIN agendamentos a ON a.id = ass.agendamento_id
                      INNER JOIN profissionais p ON p.id = ass.profissional_id
                      INNER JOIN servicos s ON s.id = ass.servico_id
                      WHERE a.company_id = ? AND p.company_id = ? AND s.company_id = ?',
            'params' => [$companyId, $companyId, $companyId],
            'validate_sql' => 'SELECT COUNT(*)
                               FROM agendamento_servicos ass
                               LEFT JOIN agendamentos a ON a.id = ass.agendamento_id
                               LEFT JOIN profissionais p ON p.id = ass.profissional_id
                               LEFT JOIN servicos s ON s.id = ass.servico_id
                               WHERE (a.company_id = ? OR p.company_id = ? OR s.company_id = ?)
                                 AND NOT (a.company_id = ? AND p.company_id = ? AND s.company_id = ?)',
            'validate_params' => [
                $companyId, $companyId, $companyId,
                $companyId, $companyId, $companyId,
            ],
        ],
        'comanda_itens' => [
            'requires' => ['comandas', 'agendamentos', 'servicos'],
            'sql' => 'SELECT ci.*
                      FROM comanda_itens ci
                      INNER JOIN comandas c ON c.id = ci.comanda_id
                      LEFT JOIN agendamentos a ON a.id = ci.agendamento_id
                      LEFT JOIN servicos s ON s.id = ci.servico_id
                      WHERE c.company_id = ?
                        AND (ci.agendamento_id IS NULL OR a.company_id = ?)
                        AND (ci.servico_id IS NULL OR s.company_id = ?)',
            'params' => [$companyId, $companyId, $companyId],
            'validate_sql' => 'SELECT COUNT(*)
                               FROM comanda_itens ci
                               INNER JOIN comandas c ON c.id = ci.comanda_id
                               LEFT JOIN agendamentos a ON a.id = ci.agendamento_id
                               LEFT JOIN servicos s ON s.id = ci.servico_id
                               WHERE c.company_id = ?
                                 AND ((ci.agendamento_id IS NOT NULL AND (a.id IS NULL OR a.company_id <> ?))
                                   OR (ci.servico_id IS NOT NULL AND (s.id IS NULL OR s.company_id <> ?)))',
            'validate_params' => [$companyId, $companyId, $companyId],
        ],
        'comanda_pagamentos' => [
            'requires' => ['comandas'],
            'sql' => 'SELECT cp.*
                      FROM comanda_pagamentos cp
                      INNER JOIN comandas c ON c.id = cp.comanda_id
                      WHERE c.company_id = ?',
            'params' => [$companyId],
        ],
        'subscription_events' => [
            'requires' => ['company_subscriptions'],
            'sql' => 'SELECT se.*
                      FROM subscription_events se
                      INNER JOIN company_subscriptions cs ON cs.id = se.subscription_id
                      WHERE cs.company_id = ?',
            'params' => [$companyId],
        ],
    ];

    if (isset($tables['comanda_pagamentos']) && isset($tables['comanda_pagamentos']['cash_transaction_id'])) {
        $queries['comanda_pagamentos'] = [
            'requires' => ['comandas', 'cash_transactions', 'cash_registers'],
            'sql' => 'SELECT cp.*
                      FROM comanda_pagamentos cp
                      INNER JOIN comandas c ON c.id = cp.comanda_id
                      LEFT JOIN cash_transactions ct ON ct.id = cp.cash_transaction_id
                      LEFT JOIN cash_registers cr ON cr.id = ct.cash_register_id
                      WHERE c.company_id = ?
                        AND (cp.cash_transaction_id IS NULL OR cr.company_id = ?)',
            'params' => [$companyId, $companyId],
            'validate_sql' => 'SELECT COUNT(*)
                               FROM comanda_pagamentos cp
                               INNER JOIN comandas c ON c.id = cp.comanda_id
                               LEFT JOIN cash_transactions ct ON ct.id = cp.cash_transaction_id
                               LEFT JOIN cash_registers cr ON cr.id = ct.cash_register_id
                               WHERE c.company_id = ? AND cp.cash_transaction_id IS NOT NULL
                                 AND (cr.id IS NULL OR cr.company_id <> ?)',
            'validate_params' => [$companyId, $companyId],
        ];
    }

    foreach ($queries as $tableName => $query) {
        if (!isset($tables[$tableName])) {
            unset($queries[$tableName]);
            continue;
        }

        foreach ($query['requires'] as $requiredTable) {
            if (!isset($tables[$requiredTable])) {
                throw new RuntimeException(
                    'O esquema não contém uma tabela necessária para incluir os dados relacionados: ' . $requiredTable
                );
            }
        }
    }

    if (isset($tables['subscription_plans']) && isset($tables['company_subscriptions'])) {
        $queries['subscription_plans'] = [
            'requires' => ['company_subscriptions'],
            'sql' => 'SELECT DISTINCT sp.*
                      FROM subscription_plans sp
                      INNER JOIN company_subscriptions cs ON cs.plan_id = sp.id
                      WHERE cs.company_id = ?',
            'params' => [$companyId],
        ];
    }

    return $queries;
}

function companyBackupAssertRelationsSupported(array $schema, array $directTables, array $relatedTables): void
{
    $companyTables = array_fill_keys(array_merge(['companies'], $directTables), true);
    $supportedTables = array_fill_keys(
        array_merge(array_keys($companyTables), $relatedTables, ['subscription_plans']),
        true
    );
    $relationshipTables = array_fill_keys(array_merge(array_keys($companyTables), $relatedTables), true);

    foreach ($schema['foreign_keys'] as [$childTable, $parentTable]) {
        if (
            isset($relationshipTables[$parentTable])
            && !isset($supportedTables[$childTable])
        ) {
            throw new RuntimeException(
                'Há uma relação de dados da empresa sem regra de inclusão no backup: ' . $childTable
            );
        }
    }
}

function companyBackupAssertNoCrossCompanyRelations(PDO $pdo, array $relatedQueries): void
{
    foreach ($relatedQueries as $query) {
        if (!isset($query['validate_sql'])) {
            continue;
        }

        $statement = $pdo->prepare($query['validate_sql']);
        $statement->execute($query['validate_params']);
        if ((int) $statement->fetchColumn() > 0) {
            throw new RuntimeException(
                'Há registros associados a outra empresa; o backup foi interrompido para proteger o isolamento dos dados.'
            );
        }
    }
}

function companyBackupResolveUpload(string $storedPath, string $directory): ?array
{
    $parts = parse_url($storedPath);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
        return null;
    }

    $path = ltrim($parts['path'] ?? '', '/');
    $prefix = 'uploads/' . $directory . '/';
    if (strpos($path, $prefix) !== 0) {
        return null;
    }

    $filename = substr($path, strlen($prefix));
    if (
        $filename === ''
        || basename($filename) !== $filename
        || strpos($filename, '\\') !== false
        || $filename === '.'
        || $filename === '..'
    ) {
        throw new RuntimeException('O caminho de um arquivo associado à empresa não é seguro.');
    }

    $uploadDirectory = realpath(__DIR__ . '/../uploads/' . $directory);
    if ($uploadDirectory === false) {
        throw new RuntimeException('A pasta de arquivos associados à empresa não foi encontrada.');
    }

    $filePath = realpath($uploadDirectory . DIRECTORY_SEPARATOR . $filename);
    $directoryPrefix = rtrim($uploadDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    $comparisonPath = DIRECTORY_SEPARATOR === '\\' ? strtolower((string) $filePath) : (string) $filePath;
    $comparisonPrefix = DIRECTORY_SEPARATOR === '\\' ? strtolower($directoryPrefix) : $directoryPrefix;
    if (
        $filePath === false
        || strpos($comparisonPath, $comparisonPrefix) !== 0
        || !is_file($filePath)
        || !is_readable($filePath)
    ) {
        throw new RuntimeException('Um arquivo associado à empresa não está disponível para o backup.');
    }

    return [
        'path' => $prefix . $filename,
        'file_path' => $filePath,
    ];
}

function companyBackupWrite($stream, string $content): void
{
    $offset = 0;
    $length = strlen($content);

    while ($offset < $length) {
        $written = fwrite($stream, substr($content, $offset));
        if ($written === false || $written === 0) {
            throw new RuntimeException('Não foi possível gravar o arquivo de backup temporário.');
        }
        $offset += $written;
    }
}

function companyBackupEncode($value): string
{
    $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        throw new RuntimeException('Não foi possível codificar os dados do backup: ' . json_last_error_msg());
    }

    return $encoded;
}

function companyBackupWriteFileBase64($output, string $filePath): void
{
    $input = fopen($filePath, 'rb');
    if ($input === false) {
        throw new RuntimeException('Não foi possível ler um arquivo associado à empresa.');
    }

    try {
        $carry = '';
        while (!feof($input)) {
            $chunk = fread($input, 49152);
            if ($chunk === false || ($chunk === '' && !feof($input))) {
                throw new RuntimeException('Não foi possível ler um arquivo associado à empresa.');
            }

            $data = $carry . $chunk;
            $completeLength = strlen($data) - (strlen($data) % 3);
            if ($completeLength > 0) {
                companyBackupWrite($output, base64_encode(substr($data, 0, $completeLength)));
            }
            $carry = substr($data, $completeLength);
        }

        if ($carry !== '') {
            companyBackupWrite($output, base64_encode($carry));
        }
    } finally {
        fclose($input);
    }
}

function escreverBackupEmpresaJson(PDO $pdo, int $companyId, $stream): void
{
    if ($companyId < 1) {
        throw new InvalidArgumentException('Selecione uma empresa válida para gerar o backup.');
    }
    if (!is_resource($stream) || get_resource_type($stream) !== 'stream') {
        throw new InvalidArgumentException('Destino temporário do backup inválido.');
    }

    $schema = companyBackupSchema($pdo);
    if (!isset($schema['tables']['companies'])) {
        throw new RuntimeException('A tabela de empresas não foi encontrada no banco de dados.');
    }

    $companyStatement = $pdo->prepare('SELECT * FROM companies WHERE id = ?');
    $companyStatement->execute([$companyId]);
    if (!$companyStatement->fetch(PDO::FETCH_ASSOC)) {
        throw new OutOfBoundsException('A empresa selecionada não foi encontrada.');
    }

    $directTables = [];
    foreach ($schema['tables'] as $tableName => $columns) {
        if (isset($columns['company_id'])) {
            $directTables[] = $tableName;
        }
    }
    sort($directTables, SORT_STRING);

    $relatedQueries = companyBackupRelatedQueries($companyId, $schema);
    companyBackupAssertRelationsSupported($schema, $directTables, array_keys($relatedQueries));
    companyBackupAssertNoCrossCompanyRelations($pdo, $relatedQueries);

    $queries = [
        'companies' => [
            'sql' => 'SELECT * FROM companies WHERE id = ?',
            'params' => [$companyId],
        ],
    ];

    foreach ($directTables as $tableName) {
        if ($tableName === 'companies') {
            continue;
        }
        $quotedTable = companyBackupQuoteIdentifier($tableName);
        $queries[$tableName] = [
            'sql' => 'SELECT * FROM ' . $quotedTable . ' WHERE `company_id` = ?',
            'params' => [$companyId],
        ];
    }

    foreach ($relatedQueries as $tableName => $query) {
        $queries[$tableName] = ['sql' => $query['sql'], 'params' => $query['params']];
    }

    $tableNames = array_keys($queries);
    usort($tableNames, function (string $left, string $right): int {
        if ($left === $right) {
            return 0;
        }
        if ($left === 'companies') {
            return -1;
        }
        if ($right === 'companies') {
            return 1;
        }
        return strcmp($left, $right);
    });

    companyBackupWrite(
        $stream,
        '{"format":"agendai-company-backup","version":1,"generated_at":'
        . companyBackupEncode(gmdate('Y-m-d\TH:i:s\Z'))
        . ',"company_id":' . $companyId . ',"tables":{'
    );

    $uploadedFiles = [];
    $firstTable = true;
    foreach ($tableNames as $tableName) {
        if (!$firstTable) {
            companyBackupWrite($stream, ',');
        }
        $firstTable = false;

        companyBackupWrite($stream, companyBackupEncode($tableName) . ':[');
        $statement = $pdo->prepare($queries[$tableName]['sql']);
        $statement->execute($queries[$tableName]['params']);

        $firstRow = true;
        while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
            if (!$firstRow) {
                companyBackupWrite($stream, ',');
            }
            $firstRow = false;
            companyBackupWrite($stream, companyBackupEncode($row));

            if ($tableName === 'companies' && !empty($row['foto'])) {
                $file = companyBackupResolveUpload((string) $row['foto'], 'empresas');
                if ($file !== null) {
                    $uploadedFiles[$file['path']] = $file['file_path'];
                }
            } elseif ($tableName === 'profissionais' && !empty($row['foto_url'])) {
                $file = companyBackupResolveUpload((string) $row['foto_url'], 'profissionais');
                if ($file !== null) {
                    $uploadedFiles[$file['path']] = $file['file_path'];
                }
            } elseif ($tableName === 'categorias_servicos' && !empty($row['foto_url'])) {
                $file = companyBackupResolveUpload((string) $row['foto_url'], 'categorias-servicos');
                if ($file !== null) {
                    $uploadedFiles[$file['path']] = $file['file_path'];
                }
            } elseif ($tableName === 'servicos' && !empty($row['foto_url'])) {
                $file = companyBackupResolveUpload((string) $row['foto_url'], 'servicos');
                if ($file !== null) {
                    $uploadedFiles[$file['path']] = $file['file_path'];
                }
            }
        }
        companyBackupWrite($stream, ']');
    }

    ksort($uploadedFiles, SORT_STRING);
    companyBackupWrite($stream, '},"files":[');
    $firstFile = true;
    foreach ($uploadedFiles as $relativePath => $filePath) {
        if (!$firstFile) {
            companyBackupWrite($stream, ',');
        }
        $firstFile = false;
        companyBackupWrite($stream, '{"path":' . companyBackupEncode($relativePath) . ',"encoding":"base64","content":"');
        companyBackupWriteFileBase64($stream, $filePath);
        companyBackupWrite($stream, '"}');
    }

    companyBackupWrite($stream, ']}');
}
