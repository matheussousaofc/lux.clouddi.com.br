<?php
require_once __DIR__ . '/../includes/agenda_horarios.php';

$servicoUnico = [['duracao_min' => 60]];
$servicosCombinados = [['duracao_min' => 45], ['duracao_min' => 45]];
if (duracaoTotalServicos($servicoUnico) !== 60 || duracaoTotalServicos($servicosCombinados) !== 90) {
    throw new RuntimeException('A duração conjunta dos serviços deve ser somada.');
}

$periodos = [['hora_inicio' => '09:00:00', 'hora_fim' => '12:00:00']];
$fuso = new DateTimeZone('America/Sao_Paulo');
$agora = new DateTimeImmutable('2030-01-01 00:00:00', $fuso);
$unicos = gerarHorariosInicioDisponiveis('2030-01-07', duracaoTotalServicos($servicoUnico), 30, $periodos, [], $agora);
$multiplos = gerarHorariosInicioDisponiveis('2030-01-07', duracaoTotalServicos($servicosCombinados), 30, $periodos, [], $agora);
if ($unicos !== ['09:00', '09:30', '10:00', '10:30', '11:00']) {
    throw new RuntimeException('Horários para um serviço devem respeitar o expediente até 12:00.');
}
if ($multiplos !== ['09:00', '09:30', '10:00', '10:30']) {
    throw new RuntimeException('A duração combinada deve remover horários que ultrapassam o fechamento.');
}
if (gerarHorariosInicioDisponiveis('2030-01-07', 181, 30, $periodos, [], $agora) !== []
    || gerarHorariosInicioDisponiveis('2030-01-07', 60, 30, [], [], $agora) !== []) {
    throw new RuntimeException('Não deve haver horários sem período compatível.');
}
$periodosRegra = [['hora_inicio' => '09:00:00', 'hora_fim' => '12:00:00']];
$agoraRegra = new DateTimeImmutable('2030-01-07 09:00:00', $fuso);
$horariosRegra = gerarHorariosInicioDisponiveis(
    '2030-01-07',
    30,
    15,
    $periodosRegra,
    [],
    $agoraRegra,
    45
);
if ($horariosRegra !== ['09:45', '10:00', '10:15', '10:30', '10:45', '11:00', '11:15', '11:30']) {
    throw new RuntimeException('Os horários devem respeitar o intervalo e a antecedência mínima configurados.');
}
if (!dentroDosHorariosFuncionamento('11:00:00', '12:00:00', $periodos)
    || dentroDosHorariosFuncionamento('11:30:00', '12:30:00', $periodos)
    || dentroDosHorariosFuncionamento('09:00:00', '10:00:00', [])) {
    throw new RuntimeException('A validação de expediente deve recusar horários sem janela configurada ou além do fechamento.');
}

$ocupados = [[
    'data_hora_inicio' => '2030-01-07 09:30:00',
    'data_hora_fim' => '2030-01-07 10:15:00',
]];
if (gerarHorariosInicioDisponiveis('2030-01-07', 60, 30, $periodos, $ocupados, $agora)
    !== ['10:30', '11:00']) {
    throw new RuntimeException('Os horários sobrepostos a períodos ocupados devem ser excluídos.');
}
fwrite(STDOUT, "OK: seleção única/múltipla, expediente, intervalo e antecedência configurados.\n");
