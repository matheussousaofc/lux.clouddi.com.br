<?php
require_once __DIR__ . '/../includes/master_assinaturas.php';

foreach (['0', '199.90', '99999999.99'] as $valor) {
    if (!masterValorPlanoValido($valor)) {
        throw new RuntimeException('Preço válido recusado.');
    }
}
foreach (['-1', '1.999', '100000000', '', '1,50', []] as $valor) {
    if (masterValorPlanoValido($valor)) {
        throw new RuntimeException('Preço inválido aceito.');
    }
}
foreach (['', '2028-02-29'] as $data) {
    if (!masterVencimentoValido($data)) {
        throw new RuntimeException('Vencimento válido recusado.');
    }
}
foreach (['2029-02-29', '2028-13-01', '01/01/2028', []] as $data) {
    if (masterVencimentoValido($data)) {
        throw new RuntimeException('Vencimento inválido aceito.');
    }
}
$plano = ['valor_anual' => null, 'duracao_dias' => null];
if (!masterCicloDisponivel('mensal', $plano) || masterCicloDisponivel('anual', $plano)) {
    throw new RuntimeException('Ciclo anual requer preço configurado.');
}
$plano['valor_anual'] = '199.90';
if (!masterCicloDisponivel('anual', $plano) || masterCicloDisponivel('semanal', $plano)) {
    throw new RuntimeException('Ciclo de plano inválido.');
}
$plano['duracao_dias'] = 15;
if (masterCicloDisponivel('anual', $plano)) {
    throw new RuntimeException('Plano de teste não pode ter ciclo anual.');
}
fwrite(STDOUT, "OK: preços, vencimentos e ciclos de assinatura.\n");
