<?php

function urlRecursoVersionado(string $caminho): string
{
    if (!preg_match('#^/assets/(?:css|js|img|fonts)/[a-zA-Z0-9_./-]+$#D', $caminho)
        || strpos($caminho, '..') !== false) {
        throw new InvalidArgumentException('Caminho de recurso inválido.');
    }

    static $versoes = [];
    if (!isset($versoes[$caminho])) {
        $arquivo = dirname(__DIR__) . $caminho;
        if (!is_file($arquivo) || !is_readable($arquivo)) {
            throw new RuntimeException('Recurso local indisponível: ' . $caminho);
        }
        $hash = hash_file('sha256', $arquivo);
        if ($hash === false) {
            throw new RuntimeException('Não foi possível calcular a versão do recurso: ' . $caminho);
        }
        $versoes[$caminho] = $hash;
    }

    return $caminho . '?v=' . $versoes[$caminho];
}
