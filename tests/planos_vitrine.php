<?php
require_once __DIR__ . '/../includes/planos_vitrine.php';

$planos = organizarPlanosVitrine([
    ['id' => 3, 'nome' => 'Completo', 'ativo' => 1],
    ['id' => 4, 'nome' => 'Outro', 'ativo' => 1],
    ['id' => 2, 'nome' => 'Equipe', 'ativo' => 0],
    ['id' => 1, 'nome' => 'solo', 'ativo' => 1],
]);
if (array_column($planos, 'nome') !== ['Solo', 'Completo']
    || array_column($planos, 'id') !== [1, 3]) {
    throw new RuntimeException('A vitrine deve exibir apenas planos reconhecidos e ativos na ordem correta.');
}
if (organizarPlanosVitrine([]) !== []) {
    throw new RuntimeException('A vitrine não deve inventar planos quando nenhum está disponível.');
}
if (array_column(opcoesPlanosVitrine($planos, ' solo ', true), 'nome') !== ['Completo']) {
    throw new RuntimeException('O plano atual ativo não deve aparecer entre as outras opções.');
}
if (opcoesPlanosVitrine($planos, 'Solo', false) !== $planos
    || opcoesPlanosVitrine($planos, '', true) !== $planos) {
    throw new RuntimeException('Um plano suspenso ou não definido não deve ser ocultado das opções.');
}
fwrite(STDOUT, "OK: planos da vitrine filtrados e ordenados.\n");
