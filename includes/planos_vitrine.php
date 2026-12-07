<?php

function organizarPlanosVitrine(array $planos): array
{
    $nomes = ['solo' => 'Solo', 'equipe' => 'Equipe', 'completo' => 'Completo'];
    $ordenados = [];
    foreach ($planos as $plano) {
        $chave = strtolower((string) $plano['nome']);
        if (isset($nomes[$chave]) && (int) $plano['ativo'] === 1) {
            $plano['nome'] = $nomes[$chave];
            $ordenados[$chave] = $plano;
        }
    }

    $resultado = [];
    foreach ($nomes as $chave => $nome) {
        if (isset($ordenados[$chave])) {
            $resultado[] = $ordenados[$chave];
        }
    }
    return $resultado;
}

function opcoesPlanosVitrine(array $planos, string $nomePlanoAtual, bool $acessoAtivo): array
{
    $nomePlanoAtual = trim($nomePlanoAtual);
    return array_values(array_filter(
        $planos,
        static fn (array $plano): bool => !$acessoAtivo
            || $nomePlanoAtual === ''
            || strcasecmp($plano['nome'], $nomePlanoAtual) !== 0
    ));
}
