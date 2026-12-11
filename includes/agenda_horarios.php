<?php

function duracaoTotalServicos(array $servicos): int
{
    return array_sum(array_map(static fn (array $servico): int => (int) $servico['duracao_min'], $servicos));
}

function dentroDosHorariosFuncionamento(string $horaInicio, string $horaFim, array $periodos): bool
{
    $horaInicio = substr($horaInicio, 0, 5);
    $horaFim = substr($horaFim, 0, 5);
    foreach ($periodos as $periodo) {
        if ($horaInicio >= substr((string) $periodo['hora_inicio'], 0, 5)
            && $horaFim <= substr((string) $periodo['hora_fim'], 0, 5)) {
            return true;
        }
    }
    return false;
}

function gerarHorariosInicioDisponiveis(
    string $data,
    int $duracaoMinutos,
    int $intervaloMinutos,
    array $periodos,
    array $indisponiveis,
    DateTimeImmutable $agora,
    int $antecedenciaMinimaMinutos = 0
): array {
    if ($duracaoMinutos < 1 || $intervaloMinutos < 1 || !$periodos) {
        return [];
    }

    $fuso = new DateTimeZone('America/Sao_Paulo');
    $limiteAntecedencia = $agora->modify('+' . max(0, $antecedenciaMinimaMinutos) . ' minutes');
    $livres = [];
    foreach ($periodos as $periodo) {
        $inicioExpediente = new DateTimeImmutable($data . ' ' . substr((string) $periodo['hora_inicio'], 0, 5), $fuso);
        $fimExpediente = new DateTimeImmutable($data . ' ' . substr((string) $periodo['hora_fim'], 0, 5), $fuso);
        for ($inicio = $inicioExpediente; $inicio < $fimExpediente; $inicio = $inicio->modify('+' . $intervaloMinutos . ' minutes')) {
            $fim = $inicio->modify('+' . $duracaoMinutos . ' minutes');
            if ($fim > $fimExpediente) {
                break;
            }
            if ($inicio <= $agora || $inicio < $limiteAntecedencia) {
                continue;
            }

            $inicioBanco = $inicio->format('Y-m-d H:i:s');
            $fimBanco = $fim->format('Y-m-d H:i:s');
            $sobrepoe = false;
            foreach ($indisponiveis as $periodoIndisponivel) {
                if ($inicioBanco < (string) $periodoIndisponivel['data_hora_fim']
                    && $fimBanco > (string) $periodoIndisponivel['data_hora_inicio']) {
                    $sobrepoe = true;
                    break;
                }
            }
            if (!$sobrepoe) {
                $livres[$inicio->format('H:i')] = $inicio->format('H:i');
            }
        }
    }

    return array_values($livres);
}
