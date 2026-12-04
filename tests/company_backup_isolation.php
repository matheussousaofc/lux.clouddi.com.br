<?php

if (getenv('RUN_COMPANY_BACKUP_TESTS') !== '1') {
    fwrite(STDERR, "Defina RUN_COMPANY_BACKUP_TESTS=1 para executar este teste de integração.\n");
    exit(2);
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/company_backup.php';

if (!defined('DB_NAME') || !preg_match('/(^|[_-])test($|[_-])/i', DB_NAME)) {
    fwrite(STDERR, "Teste interrompido: DB_NAME deve identificar explicitamente um banco de teste.\n");
    exit(2);
}

function backupTestExpect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$pdo = getDB();
$pdo->beginTransaction();
$stream = null;

try {
    $companyInsert = $pdo->prepare('INSERT INTO companies (nome_fantasia) VALUES (?)');
    $companyInsert->execute(['Teste de isolamento A ' . bin2hex(random_bytes(4))]);
    $companyA = (int) $pdo->lastInsertId();
    $companyInsert->execute(['Teste de isolamento B ' . bin2hex(random_bytes(4))]);
    $companyB = (int) $pdo->lastInsertId();

    $settingsInsert = $pdo->prepare(
        'INSERT INTO company_settings (company_id, intervalo_agendamento_min, antecedencia_minima_min)
         VALUES (?, 30, 0)'
    );
    $settingsInsert->execute([$companyA]);
    $settingsInsert->execute([$companyB]);

    $professionalInsert = $pdo->prepare(
        'INSERT INTO profissionais (company_id, nome, email, senha_hash)
         VALUES (?, ?, ?, ?)'
    );
    $professionalInsert->execute([
        $companyA,
        'Profissional A',
        'backup-test-a-' . bin2hex(random_bytes(4)) . '@example.invalid',
        password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
    ]);
    $professionalA = (int) $pdo->lastInsertId();
    $professionalInsert->execute([
        $companyB,
        'Profissional B',
        'backup-test-b-' . bin2hex(random_bytes(4)) . '@example.invalid',
        password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
    ]);
    $professionalB = (int) $pdo->lastInsertId();

    $availabilityInsert = $pdo->prepare(
        'INSERT INTO profissional_disponibilidade (profissional_id, dia_semana, hora_inicio, hora_fim)
         VALUES (?, 1, "09:00:00", "17:00:00")'
    );
    $availabilityInsert->execute([$professionalA]);
    $availabilityInsert->execute([$professionalB]);

    $stream = fopen('php://temp', 'w+b');
    backupTestExpect($stream !== false, 'Não foi possível criar o fluxo temporário do teste.');
    escreverBackupEmpresaJson($pdo, $companyA, $stream);
    rewind($stream);

    $payload = json_decode(stream_get_contents($stream), true);
    backupTestExpect(is_array($payload), 'O arquivo gerado não contém JSON válido.');
    backupTestExpect($payload['format'] === 'agendai-company-backup', 'Identificador do backup inesperado.');
    backupTestExpect((int) $payload['company_id'] === $companyA, 'O backup não identifica a empresa selecionada.');
    backupTestExpect(count($payload['tables']['companies']) === 1, 'O backup não contém exatamente uma empresa.');
    backupTestExpect(
        (int) $payload['tables']['companies'][0]['id'] === $companyA,
        'O backup contém uma empresa diferente da selecionada.'
    );

    foreach ($payload['tables'] as $rows) {
        foreach ($rows as $row) {
            if (isset($row['company_id'])) {
                backupTestExpect(
                    (int) $row['company_id'] === $companyA,
                    'O backup incluiu uma linha diretamente pertencente a outra empresa.'
                );
            }
        }
    }

    $availability = $payload['tables']['profissional_disponibilidade'] ?? [];
    backupTestExpect(count($availability) === 1, 'A disponibilidade relacionada não foi isolada corretamente.');
    backupTestExpect(
        (int) $availability[0]['profissional_id'] === $professionalA
            && (int) $availability[0]['profissional_id'] !== $professionalB,
        'O backup incluiu disponibilidade de profissional de outra empresa.'
    );

    fwrite(STDOUT, "OK: geração JSON e isolamento entre empresas verificados.\n");
} finally {
    if (is_resource($stream)) {
        fclose($stream);
    }
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
