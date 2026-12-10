<?php

function masterValorPlanoValido($valor): bool
{
    return is_string($valor) && preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $valor) === 1;
}

function masterVencimentoValido($valor): bool
{
    if (!is_string($valor)) {
        return false;
    }
    if ($valor === '') {
        return true;
    }
    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    return $data !== false && $data->format('Y-m-d') === $valor;
}

function masterCicloDisponivel(string $ciclo, array $plano): bool
{
    return $ciclo === 'mensal'
        || ($ciclo === 'anual' && $plano['valor_anual'] !== null && $plano['duracao_dias'] === null);
}
