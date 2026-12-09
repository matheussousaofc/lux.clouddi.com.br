<?php

final class CadastroCodigoException extends RuntimeException
{
}

function comprimentoCodigoCadastro(string $tipo): int
{
    $tiposComCliente = [
        'clientes',
    ];

    $tiposValidos = [
        'agendamentos',
        'agendamento_servicos',
        'agenda_bloqueios',
        'appointment_recurrences',
        'business_hours',
        'categorias_servicos',
        'cash_registers',
        'cash_transactions',
        'comandas',
        'comanda_itens',
        'comanda_pagamentos',
        'companies',
        'company_subscriptions',
        'master_users',
        'owner_users',
        'profissionais',
        'profissional_disponibilidade',
        'servicos',
        'subscription_events',
        'subscription_plans',
    ];

    if (in_array($tipo, $tiposComCliente, true)) {
        return 6;
    }

    if (in_array($tipo, $tiposValidos, true)) {
        return 5;
    }

    throw new InvalidArgumentException('Tipo de cadastro sem formato de código configurado.');
}

function formatarCodigoCadastro(string $tipo, int $numero): string
{
    $comprimento = comprimentoCodigoCadastro($tipo);
    $limite = (10 ** $comprimento) - 1;
    if ($numero < 1 || $numero > $limite) {
        throw new OutOfRangeException('O número está fora do limite do código para este tipo de cadastro.');
    }

    return str_pad((string) $numero, $comprimento, '0', STR_PAD_LEFT);
}

function proximoCodigoCadastro(PDO $pdo, string $tipo): string
{
    $comprimento = comprimentoCodigoCadastro($tipo);
    $limite = (10 ** $comprimento) - 1;
    $stmt = $pdo->prepare('
        UPDATE cadastro_codigo_sequencias
        SET ultimo_numero = LAST_INSERT_ID(ultimo_numero + 1)
        WHERE tipo = ? AND ultimo_numero < ?
    ');
    $stmt->execute([$tipo, $limite]);

    if ($stmt->rowCount() !== 1) {
        $stmt = $pdo->prepare('SELECT ultimo_numero FROM cadastro_codigo_sequencias WHERE tipo = ?');
        $stmt->execute([$tipo]);
        $ultimoNumero = $stmt->fetchColumn();
        if ($ultimoNumero === false) {
            throw new CadastroCodigoException('A sequência de códigos não está configurada para este cadastro. Aplique a migração de códigos.');
        }

        throw new CadastroCodigoException('O limite de códigos numéricos deste tipo de cadastro foi atingido.');
    }

    $numero = (int) $pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();
    return formatarCodigoCadastro($tipo, $numero);
}
