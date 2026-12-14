<?php
/**
 * Agenda do salão — acessível pelo owner e pelo profissional (via sessão própria).
 * O profissional sempre vê a agenda completa; só pode EDITAR/CRIAR em nome de
 * outro profissional se tiver a permissão pode_gerenciar_agenda_geral = 1.
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/theme.php';
require_once __DIR__ . '/../includes/comanda_pagamentos.php';
require_once __DIR__ . '/../includes/agenda_horarios.php';

iniciarSessao();
date_default_timezone_set('America/Sao_Paulo');
$tipoUsuario = $_SESSION['tipo'] ?? '';
if ($tipoUsuario !== 'owner' && $tipoUsuario !== 'profissional') {
    header('Location: /owner/login.php');
    exit;
}

$pdo = getDB();
$usuarioNome = (string) ($_SESSION['nome'] ?? '');
$podeGerenciarTudo = $tipoUsuario === 'owner';
$meuProfissionalId = null;

if ($tipoUsuario === 'owner') {
    exigirOwner();
    $companyId = companyIdDoOwner();
    $usuarioId = (int) ($_SESSION['owner_id'] ?? 0);
} else {
    $companyId = (int) ($_SESSION['company_id'] ?? 0);
    $usuarioId = (int) ($_SESSION['profissional_id'] ?? 0);
    $meuProfissionalId = $usuarioId;
    if (!empresaTemAcessoAtivo($companyId)) {
        header('Location: /owner/assinatura.php');
        exit;
    }

    $stmtPerm = $pdo->prepare('
        SELECT pode_gerenciar_agenda_geral
        FROM profissionais
        WHERE id = ? AND company_id = ? AND status = "ativo"
    ');
    $stmtPerm->execute([$usuarioId, $companyId]);
    $permissao = $stmtPerm->fetchColumn();
    if ($permissao === false) {
        $_SESSION = [];
        header('Location: /profissional/login.php');
        exit;
    }
    $podeGerenciarTudo = (bool) $permissao;
}

function responderJson(array $resposta, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($resposta);
    exit;
}

function dataIsoValida(string $data): bool
{
    $valor = DateTime::createFromFormat('!Y-m-d', $data);
    $erros = DateTime::getLastErrors();
    return $valor !== false
        && ($erros === false || ($erros['warning_count'] === 0 && $erros['error_count'] === 0))
        && $valor->format('Y-m-d') === $data;
}

function existeConflito(PDO $pdo, int $companyId, int $profissionalId, string $inicio, string $fim, int $ignorarId = 0): bool
{
    $stmt = $pdo->prepare('
        SELECT id
        FROM agendamentos
        WHERE company_id = ?
          AND profissional_id = ?
          AND status <> "cancelado"
          AND id <> ?
          AND data_hora_inicio < ?
          AND data_hora_fim > ?
        LIMIT 1
        FOR UPDATE
    ');
    $stmt->execute([$companyId, $profissionalId, $ignorarId, $fim, $inicio]);
    return $stmt->fetchColumn() !== false;
}

function existeBloqueio(PDO $pdo, int $companyId, int $profissionalId, string $inicio, string $fim): bool
{
    $stmt = $pdo->prepare('
        SELECT id
        FROM agenda_bloqueios
        WHERE company_id = ?
          AND (profissional_id IS NULL OR profissional_id = ?)
          AND data_hora_inicio < ?
          AND data_hora_fim > ?
        LIMIT 1
        FOR UPDATE
    ');
    $stmt->execute([$companyId, $profissionalId, $fim, $inicio]);
    return $stmt->fetchColumn() !== false;
}

function dentroHorarioEmpresa(PDO $pdo, int $companyId, DateTimeImmutable $inicio, DateTimeImmutable $fim): bool
{
    $diaSemana = (int) $inicio->format('w') + 1;
    $stmt = $pdo->prepare('
        SELECT hora_inicio, hora_fim
        FROM business_hours
        WHERE company_id = ? AND professional_id IS NULL AND dia_semana = ?
    ');
    $stmt->execute([$companyId, $diaSemana]);
    $horarios = $stmt->fetchAll();
    if (!$horarios) {
        $stmt = $pdo->prepare('
            SELECT hora_inicio, hora_fim
            FROM business_hours
            WHERE company_id = ? AND professional_id IS NULL AND dia_semana = 0
        ');
        $stmt->execute([$companyId]);
        $horarios = $stmt->fetchAll();
    }

    $horaInicio = $inicio->format('H:i:s');
    $horaFim = $fim->format('H:i:s');
    return $inicio->format('Y-m-d') === $fim->format('Y-m-d')
        && dentroDosHorariosFuncionamento($horaInicio, $horaFim, $horarios);
}

function gravarServicosAgendamento(
    PDO $pdo,
    int $agendamentoId,
    int $profissionalId,
    DateTimeImmutable $inicio,
    array $servicos,
    ?DateTimeImmutable $fimAgendamento = null
): void {
    $stmt = $pdo->prepare('
        INSERT INTO agendamento_servicos
            (codigo, agendamento_id, servico_id, profissional_id, ordem, duracao_min, valor, data_hora_inicio, data_hora_fim)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $minutosPassados = 0;
    $duracaoOriginal = duracaoTotalServicos($servicos);
    $duracaoManual = $fimAgendamento !== null
        ? (int) (($fimAgendamento->getTimestamp() - $inicio->getTimestamp()) / 60)
        : $duracaoOriginal;
    foreach ($servicos as $indice => $servico) {
        $inicioServico = $inicio->modify('+' . $minutosPassados . ' minutes');
        $duracaoOriginalServico = (int) $servico['duracao_min'];
        if ($duracaoOriginal > 0 && $indice < count($servicos) - 1) {
            $duracao = (int) round(($duracaoOriginalServico / $duracaoOriginal) * $duracaoManual);
        } elseif ($indice === count($servicos) - 1) {
            $duracao = max(1, $duracaoManual - $minutosPassados);
        } else {
            $duracao = $duracaoOriginalServico;
        }
        $fimServico = $inicioServico->modify('+' . $duracao . ' minutes');
        $stmt->execute([
            proximoCodigoCadastro($pdo, 'agendamento_servicos'),
            $agendamentoId,
            (int) $servico['id'],
            $profissionalId,
            $indice + 1,
            $duracao,
            $servico['preco'],
            $inicioServico->format('Y-m-d H:i:s'),
            $fimServico->format('Y-m-d H:i:s'),
        ]);
        $minutosPassados += $duracao;
    }
}

function obterTodosHorariosTrabalho(PDO $pdo, int $companyId): array
{
    $stmt = $pdo->prepare(
        'SELECT dia_semana, hora_inicio, hora_fim
        FROM business_hours
        WHERE company_id = ? AND professional_id IS NULL
        ORDER BY dia_semana, id'
    );
    $stmt->execute([$companyId]);
    $horarios = [];

    while ($row = $stmt->fetch()) {
        $diaNome = match ((int) $row['dia_semana']) {
            0 => 'Todos os dias',
            1 => 'Domingo',
            2 => 'Segunda-feira',
            3 => 'Terça-feira',
            4 => 'Quarta-feira',
            5 => 'Quinta-feira',
            6 => 'Sexta-feira',
            7 => 'Sábado',
            default => 'Dia não identificado',
        };
        $horarios[] = [
            'dia' => $diaNome,
            'abertura' => substr((string) $row['hora_inicio'], 0, 5),
            'fechamento' => substr((string) $row['hora_fim'], 0, 5),
        ];
    }

    return $horarios;
}

if (isset($_GET['acao']) && $_GET['acao'] === 'listar_periodo') {
    $inicio = (string) ($_GET['inicio'] ?? '');
    $fim = (string) ($_GET['fim'] ?? '');
    if (!dataIsoValida($inicio) || !dataIsoValida($fim) || $fim <= $inicio) {
        responderJson(['ok' => false, 'erro' => 'Período inválido.'], 400);
    }

    $dias = (int) (new DateTimeImmutable($inicio))->diff(new DateTimeImmutable($fim))->days;
    if ($dias > 62) {
        responderJson(['ok' => false, 'erro' => 'Selecione um período de até 62 dias.'], 400);
    }

    $inicioPeriodo = $inicio . ' 00:00:00';
    $fimPeriodo = $fim . ' 00:00:00';
    $stmt = $pdo->prepare('
        SELECT a.*,
               COALESCE((SELECT GROUP_CONCAT(s2.nome ORDER BY ags.ordem SEPARATOR " + ")
                         FROM agendamento_servicos ags
                         JOIN servicos s2 ON s2.id = ags.servico_id AND s2.company_id = a.company_id
                         WHERE ags.agendamento_id = a.id), s.nome) AS servico_nome,
               COALESCE((SELECT SUM(ags.duracao_min) FROM agendamento_servicos ags
                         WHERE ags.agendamento_id = a.id), s.duracao_min) AS duracao_min,
               COALESCE((SELECT SUM(ags.valor) FROM agendamento_servicos ags
                         WHERE ags.agendamento_id = a.id), s.preco) AS valor,
               p.nome AS profissional_nome, p.cor_agenda,
               c.nome_completo AS cliente_nome, c.whatsapp AS cliente_whatsapp, c.codigo AS cliente_codigo,
               DATE_FORMAT(a.data_hora_inicio, "%Y-%m-%d") AS data_atendimento,
               DATE_FORMAT(a.data_hora_inicio, "%H:%i") AS hora_inicio,
               DATE_FORMAT(a.data_hora_fim, "%H:%i") AS hora_fim
        FROM agendamentos a
        JOIN servicos s ON s.id = a.servico_id AND s.company_id = a.company_id
        JOIN profissionais p ON p.id = a.profissional_id AND p.company_id = a.company_id
        JOIN clientes c ON c.id = a.cliente_id AND c.company_id = a.company_id
        WHERE a.company_id = ? AND a.data_hora_inicio >= ? AND a.data_hora_inicio < ?
        ORDER BY a.data_hora_inicio, p.ordem_agenda, p.nome
    ');
    $stmt->execute([$companyId, $inicioPeriodo, $fimPeriodo]);

    $bloqueios = $pdo->prepare('
        SELECT b.id, b.profissional_id, b.data_hora_inicio, b.data_hora_fim, b.motivo,
               p.nome AS profissional_nome
        FROM agenda_bloqueios b
        LEFT JOIN profissionais p ON p.id = b.profissional_id AND p.company_id = b.company_id
        WHERE b.company_id = ? AND b.data_hora_inicio < ? AND b.data_hora_fim > ?
        ORDER BY b.data_hora_inicio
    ');
    $bloqueios->execute([$companyId, $fimPeriodo, $inicioPeriodo]);
    responderJson([
        'ok' => true,
        'agendamentos' => $stmt->fetchAll(),
        'bloqueios' => $bloqueios->fetchAll(),
    ]);
}

if (isset($_GET['acao']) && $_GET['acao'] === 'listar') {
    $data = (string) ($_GET['data'] ?? date('Y-m-d'));
    if (!dataIsoValida($data)) {
        responderJson(['ok' => false, 'erro' => 'Data inválida.'], 400);
    }

    $inicioDia = $data . ' 00:00:00';
    $fimDia = date('Y-m-d 00:00:00', strtotime($data . ' +1 day'));
    $stmt = $pdo->prepare('
        SELECT a.*,
               COALESCE((SELECT GROUP_CONCAT(s2.nome ORDER BY ags.ordem SEPARATOR " + ")
                         FROM agendamento_servicos ags
                         JOIN servicos s2 ON s2.id = ags.servico_id AND s2.company_id = a.company_id
                         WHERE ags.agendamento_id = a.id), s.nome) AS servico_nome,
               COALESCE((SELECT SUM(ags.duracao_min) FROM agendamento_servicos ags
                         WHERE ags.agendamento_id = a.id), s.duracao_min) AS duracao_min,
               COALESCE((SELECT SUM(ags.valor) FROM agendamento_servicos ags
                         WHERE ags.agendamento_id = a.id), s.preco) AS valor,
               p.nome AS profissional_nome, c.nome_completo AS cliente_nome,
               DATE_FORMAT(a.data_hora_inicio, "%Y-%m-%d") AS data_atendimento,
               DATE_FORMAT(a.data_hora_inicio, "%H:%i") AS hora_inicio,
               DATE_FORMAT(a.data_hora_fim, "%H:%i") AS hora_fim
        FROM agendamentos a
        JOIN servicos s ON s.id = a.servico_id AND s.company_id = a.company_id
        JOIN profissionais p ON p.id = a.profissional_id AND p.company_id = a.company_id
        JOIN clientes c ON c.id = a.cliente_id AND c.company_id = a.company_id
        WHERE a.company_id = ? AND a.data_hora_inicio >= ? AND a.data_hora_inicio < ?
        ORDER BY a.data_hora_inicio
    ');
    $stmt->execute([$companyId, $inicioDia, $fimDia]);
    responderJson(['ok' => true, 'agendamentos' => $stmt->fetchAll()]);
}

if (isset($_GET['acao']) && $_GET['acao'] === 'opcoes') {
    $servicos = $pdo->prepare('
        SELECT id, nome, descricao, duracao_min, preco, status
        FROM servicos
        WHERE company_id = ?
        ORDER BY nome
    ');
    $servicos->execute([$companyId]);

    $profissionais = $pdo->prepare('
        SELECT id, nome, cor_agenda, ordem_agenda, possui_agenda
        FROM profissionais
        WHERE company_id = ? AND status = "ativo"
        ORDER BY ordem_agenda, nome
    ');
    $profissionais->execute([$companyId]);

    $configAgenda = $pdo->prepare('SELECT intervalo_agendamento_min FROM company_settings WHERE company_id = ?');
    $configAgenda->execute([$companyId]);
    $intervaloAgenda = (int) ($configAgenda->fetchColumn() ?: 30);

    responderJson([
        'ok' => true,
        'servicos' => $servicos->fetchAll(),
        'profissionais' => $profissionais->fetchAll(),
        'intervaloAgenda' => $intervaloAgenda,
        'podeGerenciarTudo' => $podeGerenciarTudo,
        'meuProfissionalId' => $meuProfissionalId,
        'csrfToken' => tokenCsrf(),
    ]);
}

if (isset($_GET['acao']) && $_GET['acao'] === 'buscar_clientes') {
    $termoRequisitado = $_GET['termo'] ?? '';
    if (!is_scalar($termoRequisitado)) {
        responderJson(['ok' => false, 'erro' => 'Informe um termo de busca válido.'], 400);
    }
    $termo = trim((string) $termoRequisitado);
    $termo = function_exists('mb_substr')
        ? mb_substr($termo, 0, 100, 'UTF-8')
        : substr($termo, 0, 100);
    $tamanhoTermo = function_exists('mb_strlen')
        ? mb_strlen($termo, 'UTF-8')
        : strlen($termo);
    if ($tamanhoTermo < 2) {
        responderJson(['ok' => true, 'clientes' => []]);
    }

    $termoLike = '%' . strtr($termo, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    $condicoes = ["nome_completo LIKE ? ESCAPE '!'"];
    $parametros = [$companyId, $termoLike];
    $digitos = preg_replace('/\D+/', '', $termo);
    if ($digitos !== '') {
        $condicoes[] = 'whatsapp LIKE ?';
        $parametros[] = '%' . $digitos . '%';
    }
    if (ctype_digit($termo) && strlen($termo) <= 6) {
        $condicoes[] = 'codigo = ?';
        $parametros[] = str_pad($termo, 6, '0', STR_PAD_LEFT);
    }

    try {
        $stmt = $pdo->prepare('
            SELECT id, codigo, nome_completo, whatsapp, data_nascimento
            FROM clientes
            WHERE company_id = ? AND (' . implode(' OR ', $condicoes) . ')
            ORDER BY nome_completo
            LIMIT 12
        ');
        $stmt->execute($parametros);
        responderJson(['ok' => true, 'clientes' => $stmt->fetchAll()]);
    } catch (PDOException $e) {
        error_log('Erro ao buscar clientes para agendamento: ' . $e->getMessage());
        responderJson(['ok' => false, 'erro' => 'Não foi possível buscar clientes. Tente novamente.'], 500);
    }
}

if (isset($_GET['acao']) && $_GET['acao'] === 'horarios') {
    $horarios = obterTodosHorariosTrabalho($pdo, $companyId);
    responderJson(['ok' => true, 'horarios' => $horarios]);
}

if (isset($_GET['acao']) && $_GET['acao'] === 'horarios_disponiveis') {
    $data = trim((string) ($_GET['data'] ?? ''));
    $profissionalId = (int) ($_GET['profissional_id'] ?? 0);
    $servicosPostados = $_GET['servico_ids'] ?? [];
    $ignorarId = (int) ($_GET['ignorar_id'] ?? 0);

    if (!is_array($servicosPostados) || count($servicosPostados) < 1 || count($servicosPostados) > 20) {
        responderJson(['ok' => false, 'erro' => 'Selecione de um a 20 serviços para consultar horários.'], 400);
    }
    $servicoIds = [];
    foreach ($servicosPostados as $servicoPostado) {
        $servicoId = is_scalar($servicoPostado) ? filter_var((string) $servicoPostado, FILTER_VALIDATE_INT) : false;
        if ($servicoId === false || $servicoId < 1) {
            responderJson(['ok' => false, 'erro' => 'A seleção de serviços é inválida.'], 400);
        }
        $servicoIds[] = (int) $servicoId;
    }
    $servicoIds = array_values(array_unique($servicoIds));
    if (!dataIsoValida($data) || $profissionalId < 1) {
        responderJson(['ok' => false, 'erro' => 'Informe uma data, profissional e serviços válidos.'], 400);
    }

    $placeholdersServicos = implode(',', array_fill(0, count($servicoIds), '?'));
    $stmtDuracao = $pdo->prepare("SELECT id, duracao_min FROM servicos WHERE company_id = ? AND id IN ($placeholdersServicos)");
    $stmtDuracao->execute(array_merge([$companyId], $servicoIds));
    $servicosParaDisponibilidade = $stmtDuracao->fetchAll();
    if (count($servicosParaDisponibilidade) !== count($servicoIds)
        || array_filter($servicosParaDisponibilidade, static fn (array $servico): bool => (int) $servico['duracao_min'] < 1)) {
        responderJson(['ok' => false, 'erro' => 'Um ou mais serviços não estão disponíveis para o agendamento.'], 400);
    }
    $duracao = duracaoTotalServicos($servicosParaDisponibilidade);

    $stmtProfissional = $pdo->prepare('
        SELECT id
        FROM profissionais
        WHERE id = ? AND company_id = ? AND status = "ativo"
    ');
    $stmtProfissional->execute([$profissionalId, $companyId]);
    $profissional = $stmtProfissional->fetch();
    if (!$profissional) {
        responderJson(['ok' => false, 'erro' => 'Profissional inválido ou inativo.'], 404);
    }

    $config = $pdo->prepare('
        SELECT intervalo_agendamento_min, antecedencia_minima_min
        FROM company_settings
        WHERE company_id = ?
    ');
    $config->execute([$companyId]);
    $regrasAgendamento = $config->fetch() ?: [];
    $intervalo = (int) ($regrasAgendamento['intervalo_agendamento_min'] ?? 30);
    if (!in_array($intervalo, [5, 10, 15, 20, 30, 60], true)) {
        $intervalo = 30;
    }
    $antecedenciaMinima = max(0, (int) ($regrasAgendamento['antecedencia_minima_min'] ?? 0));

    $diaSemana = (int) (new DateTimeImmutable($data))->format('w') + 1;
    $stmtHoras = $pdo->prepare('
        SELECT dia_semana, hora_inicio, hora_fim, professional_id
        FROM business_hours
        WHERE company_id = ?
          AND (dia_semana = 0 OR dia_semana = ?)
          AND professional_id IS NULL
        ORDER BY id
    ');
    $stmtHoras->execute([$companyId, $diaSemana]);
    $periodos = $stmtHoras->fetchAll();
    $especificos = array_values(array_filter($periodos, static fn (array $periodo): bool => (int) $periodo['dia_semana'] === $diaSemana));
    $periodos = $especificos ?: array_values(array_filter($periodos, static fn (array $periodo): bool => (int) $periodo['dia_semana'] === 0));

    if (!$periodos) {
        responderJson(['ok' => true, 'horarios' => [], 'intervalo' => $intervalo]);
    }

    $inicioDia = $data . ' 00:00:00';
    $fimDia = (new DateTimeImmutable($data))->modify('+1 day')->format('Y-m-d 00:00:00');
    $stmtOcupados = $pdo->prepare('
        SELECT data_hora_inicio, data_hora_fim
        FROM agendamentos
        WHERE company_id = ? AND profissional_id = ? AND status <> "cancelado"
          AND id <> ? AND data_hora_inicio < ? AND data_hora_fim > ?
    ');
    $stmtOcupados->execute([$companyId, $profissionalId, $ignorarId, $fimDia, $inicioDia]);
    $ocupados = $stmtOcupados->fetchAll();

    $stmtBloqueios = $pdo->prepare('
        SELECT data_hora_inicio, data_hora_fim
        FROM agenda_bloqueios
        WHERE company_id = ? AND (profissional_id IS NULL OR profissional_id = ?)
          AND data_hora_inicio < ? AND data_hora_fim > ?
    ');
    $stmtBloqueios->execute([$companyId, $profissionalId, $fimDia, $inicioDia]);
    $bloqueios = $stmtBloqueios->fetchAll();

    $indisponiveis = array_merge($ocupados, $bloqueios);
    $agora = new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
    $livres = gerarHorariosInicioDisponiveis(
        $data,
        $duracao,
        $intervalo,
        $periodos,
        $indisponiveis,
        $agora,
        $antecedenciaMinima
    );

    responderJson([
        'ok' => true,
        'horarios' => $livres,
        'intervalo' => $intervalo,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array($_POST['acao'] ?? '', ['bloquear', 'editar_bloqueio', 'excluir_bloqueio'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    if (!validarTokenCsrf()) {
        responderJson(['ok' => false, 'erro' => 'Sessão expirada. Atualize a página e tente novamente.'], 403);
    }

    $acaoBloqueio = $_POST['acao'];
    $idPostado = $_POST['id'] ?? null;
    $idBloqueio = is_scalar($idPostado) ? filter_var((string) $idPostado, FILTER_VALIDATE_INT) : false;
    if ($acaoBloqueio !== 'bloquear' && ($idBloqueio === false || $idBloqueio < 1)) {
        responderJson(['ok' => false, 'erro' => 'Informe um bloqueio válido.'], 400);
    }

    if ($acaoBloqueio !== 'excluir_bloqueio') {
        $profissionalPostado = $_POST['profissional_id'] ?? null;
        $profissionalId = is_scalar($profissionalPostado)
            ? filter_var((string) $profissionalPostado, FILTER_VALIDATE_INT) : false;
        $dataPostada = $_POST['data'] ?? '';
        $dataFimPostada = $acaoBloqueio === 'editar_bloqueio' ? ($_POST['data_fim'] ?? $dataPostada) : $dataPostada;
        $inicioPostado = $_POST['hora_inicio'] ?? '';
        $fimPostado = $_POST['hora_fim'] ?? '';
        $motivoPostado = $_POST['motivo'] ?? '';
        if ($profissionalId === false || $profissionalId < 0
            || !is_string($dataPostada) || !is_string($dataFimPostada) || !is_string($inicioPostado)
            || !is_string($fimPostado) || !is_string($motivoPostado)) {
            responderJson(['ok' => false, 'erro' => 'Informe profissional, data, horários e motivo válidos.'], 400);
        }
        $data = trim($dataPostada);
        $dataFim = trim($dataFimPostada);
        $horaInicio = trim($inicioPostado);
        $horaFim = trim($fimPostado);
        $motivo = trim($motivoPostado);
        $tamanhoMotivo = preg_match_all('/./us', $motivo);
        if (!dataIsoValida($data) || !dataIsoValida($dataFim)
            || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $horaInicio)
            || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $horaFim)
            || $dataFim < $data || ($dataFim === $data && $horaFim <= $horaInicio)
            || $tamanhoMotivo === false || $tamanhoMotivo > 255) {
            responderJson(['ok' => false, 'erro' => 'Informe data, horários e motivo válidos. O horário final deve ser posterior ao inicial.'], 400);
        }
        if (!$podeGerenciarTudo && $profissionalId !== $meuProfissionalId) {
            responderJson(['ok' => false, 'erro' => 'Você não pode bloquear a agenda de outro profissional.'], 403);
        }
    }

    try {
        $pdo->beginTransaction();
        $bloqueioAtual = null;
        if ($acaoBloqueio !== 'bloquear') {
            $stmt = $pdo->prepare('SELECT id, profissional_id FROM agenda_bloqueios WHERE id = ? AND company_id = ? FOR UPDATE');
            $stmt->execute([$idBloqueio, $companyId]);
            $bloqueioAtual = $stmt->fetch();
            if (!$bloqueioAtual) {
                $pdo->rollBack();
                responderJson(['ok' => false, 'erro' => 'Horário bloqueado não encontrado.'], 404);
            }
            if (!$podeGerenciarTudo && (int) $bloqueioAtual['profissional_id'] !== $meuProfissionalId) {
                $pdo->rollBack();
                responderJson(['ok' => false, 'erro' => 'Você não tem permissão para alterar este bloqueio.'], 403);
            }
        }

        if ($acaoBloqueio === 'excluir_bloqueio') {
            $stmt = $pdo->prepare('DELETE FROM agenda_bloqueios WHERE id = ? AND company_id = ?');
            $stmt->execute([$idBloqueio, $companyId]);
            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('O bloqueio não pôde ser excluído.');
            }
            $pdo->commit();
            responderJson(['ok' => true, 'mensagem' => 'Horário bloqueado excluído.']);
        }

        if ($profissionalId > 0) {
            $stmt = $pdo->prepare('SELECT status FROM profissionais WHERE id = ? AND company_id = ?');
            $stmt->execute([$profissionalId, $companyId]);
            $statusProfissional = $stmt->fetchColumn();
            if ($statusProfissional === false
                || ($statusProfissional !== 'ativo' && (int) ($bloqueioAtual['profissional_id'] ?? 0) !== $profissionalId)) {
                $pdo->rollBack();
                responderJson(['ok' => false, 'erro' => 'Profissional inválido ou inativo.'], 400);
            }
        }

        $valores = [
            $profissionalId ?: null,
            $data . ' ' . $horaInicio . ':00',
            $dataFim . ' ' . $horaFim . ':00',
            $motivo !== '' ? $motivo : null,
        ];
        if ($acaoBloqueio === 'editar_bloqueio') {
            $stmt = $pdo->prepare('
                UPDATE agenda_bloqueios
                SET profissional_id = ?, data_hora_inicio = ?, data_hora_fim = ?, motivo = ?
                WHERE id = ? AND company_id = ?
            ');
            $stmt->execute(array_merge($valores, [$idBloqueio, $companyId]));
            $mensagem = 'Horário bloqueado atualizado.';
        } else {
            $codigoBloqueio = proximoCodigoCadastro($pdo, 'agenda_bloqueios');
            $stmt = $pdo->prepare('
                INSERT INTO agenda_bloqueios
                    (codigo, company_id, profissional_id, data_hora_inicio, data_hora_fim, motivo, criado_por_tipo, criado_por_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute(array_merge([$codigoBloqueio, $companyId], $valores, [$tipoUsuario, $usuarioId]));
            $mensagem = 'Horário bloqueado.';
        }
        $pdo->commit();
        $respostaBloqueio = ['ok' => true, 'mensagem' => $mensagem];
        if ($acaoBloqueio === 'bloquear') {
            $respostaBloqueio['codigo'] = $codigoBloqueio;
        }
        responderJson($respostaBloqueio);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Erro ao gerenciar horário bloqueado: ' . $e->getMessage());
        $mensagem = $e instanceof CadastroCodigoException
            ? $e->getMessage() : 'Não foi possível salvar ou excluir o bloqueio. Tente novamente.';
        responderJson(['ok' => false, 'erro' => $mensagem], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'atualizar_status') {
    header('Content-Type: application/json; charset=utf-8');
    if (!validarTokenCsrf()) {
        responderJson(['ok' => false, 'erro' => 'Sessão expirada. Atualize a página e tente novamente.'], 403);
    }

    $idPostado = $_POST['id'] ?? null;
    $id = is_scalar($idPostado) ? filter_var((string) $idPostado, FILTER_VALIDATE_INT) : false;
    $status = $_POST['status'] ?? null;
    if ($id === false || $id < 1 || $status !== 'no_show') {
        responderJson(['ok' => false, 'erro' => 'Informe um agendamento e um status válidos.'], 400);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('
            SELECT id, profissional_id, status
            FROM agendamentos
            WHERE id = ? AND company_id = ?
            FOR UPDATE
        ');
        $stmt->execute([$id, $companyId]);
        $agendamento = $stmt->fetch();
        if (!$agendamento) {
            $pdo->rollBack();
            responderJson(['ok' => false, 'erro' => 'Agendamento não encontrado.'], 404);
        }
        if ($tipoUsuario === 'profissional'
            && !$podeGerenciarTudo
            && (int) $agendamento['profissional_id'] !== $meuProfissionalId) {
            $pdo->rollBack();
            responderJson(['ok' => false, 'erro' => 'Você não tem permissão para alterar este agendamento.'], 403);
        }
        if ($agendamento['status'] !== 'agendado') {
            $pdo->rollBack();
            responderJson(['ok' => false, 'erro' => 'Agendamentos concluídos, ausentes ou cancelados não podem ser reabertos.'], 409);
        }

        $stmt = $pdo->prepare('
            UPDATE agendamentos
            SET status = "no_show",
                atualizado_por_tipo = ?, atualizado_por_id = ?, atualizado_por_nome = ?, atualizado_em = NOW()
            WHERE id = ? AND company_id = ? AND status = "agendado"
        ');
        $stmt->execute([$tipoUsuario, $usuarioId, $usuarioNome, $id, $companyId]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('O agendamento mudou de estado. Atualize a agenda e tente novamente.');
        }
        $pdo->commit();
        responderJson(['ok' => true, 'mensagem' => 'Agendamento marcado como ausente.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException) {
            error_log('Erro ao alterar status do agendamento: ' . $e->getMessage());
            responderJson(['ok' => false, 'erro' => 'Não foi possível alterar o status do agendamento.'], 500);
        }
        if ($e instanceof RuntimeException) {
            responderJson(['ok' => false, 'erro' => $e->getMessage()], 409);
        }
        error_log('Erro ao marcar agendamento como ausente: ' . $e->getMessage());
        responderJson(['ok' => false, 'erro' => 'Não foi possível alterar o status do agendamento.'], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'concluir') {
    header('Content-Type: application/json; charset=utf-8');
    if ($tipoUsuario !== 'owner') {
        responderJson(['ok' => false, 'erro' => 'Somente o responsável pela empresa pode concluir atendimentos e receber pagamentos.'], 403);
    }
    if (!validarTokenCsrf()) {
        responderJson(['ok' => false, 'erro' => 'Sessão expirada. Atualize a página e tente novamente.'], 403);
    }

    $idPostado = $_POST['id'] ?? null;
    $id = is_scalar($idPostado) ? filter_var((string) $idPostado, FILTER_VALIDATE_INT) : false;
    $formaPagamento = $_POST['forma_pagamento'] ?? null;
    $valorPostado = $_POST['valor_recebido'] ?? null;
    if ($id === false || $id < 1) {
        responderJson(['ok' => false, 'erro' => 'Informe um agendamento válido.'], 400);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('
            SELECT a.id, a.status, a.servico_id, a.profissional_id, a.data_hora_inicio, a.data_hora_fim,
                   a.company_id, s.duracao_min, s.preco
            FROM agendamentos a
            JOIN servicos s ON s.id = a.servico_id AND s.company_id = a.company_id
            WHERE a.id = ? AND a.company_id = ?
            FOR UPDATE
        ');
        $stmt->execute([$id, $companyId]);
        $agendamento = $stmt->fetch();
        if (!$agendamento) {
            throw new RuntimeException('Agendamento não encontrado.');
        }
        if ($agendamento['status'] !== 'agendado') {
            throw new RuntimeException('Somente agendamentos ainda marcados como agendados podem ser concluídos.');
        }

        $stmt = $pdo->prepare('
            SELECT COUNT(cp.id), COALESCE(SUM(cp.valor), 0)
            FROM comanda_pagamentos cp
            JOIN comandas c ON c.id = cp.comanda_id
            WHERE c.company_id = ? AND c.status <> "cancelada"
              AND EXISTS (
                  SELECT 1 FROM comanda_itens ci
                  WHERE ci.comanda_id = c.id AND ci.agendamento_id = ?
              )
        ');
        $stmt->execute([$companyId, $id]);
        [$quantidadePagamentos, $valorPago] = $stmt->fetch(PDO::FETCH_NUM);
        if ((int) $quantidadePagamentos < 1 || (float) $valorPago <= 0) {
            $formasValidas = ['dinheiro', 'cartao_debito', 'cartao_credito', 'pix', 'outro'];
            $valorRecebimento = is_scalar($valorPostado)
                ? filter_var((string) $valorPostado, FILTER_VALIDATE_FLOAT)
                : false;
            if (!is_string($formaPagamento)
                || !in_array($formaPagamento, $formasValidas, true)
                || $valorRecebimento === false
                || (float) $valorRecebimento <= 0) {
                throw new RuntimeException('Informe o pagamento antes de concluir o atendimento.');
            }

            $stmt = $pdo->prepare('
                SELECT c.id
                FROM comandas c
                JOIN comanda_itens ci ON ci.comanda_id = c.id
                WHERE c.company_id = ? AND ci.agendamento_id = ? AND c.status <> "cancelada"
                ORDER BY c.id DESC
                LIMIT 1
                FOR UPDATE
            ');
            $stmt->execute([$companyId, $id]);
            $comandaId = (int) $stmt->fetchColumn();
            if ($comandaId < 1) {
                $comanda = abrirComandaParaAgendamento($pdo, $companyId, (int) $id, $usuarioId, $usuarioNome);
                $comandaId = (int) $comanda['id'];
            }
            registrarPagamentoEFinalizarComanda(
                $pdo,
                $companyId,
                $comandaId,
                $formaPagamento,
                $usuarioId,
                true,
                true,
                (float) $valorRecebimento,
                true
            );
        }


        $stmt = $pdo->prepare('
            UPDATE agendamento_servicos ags
            JOIN profissionais p
              ON p.id = ags.profissional_id AND p.company_id = ?
            LEFT JOIN profissional_servicos ps
              ON ps.profissional_id = ags.profissional_id AND ps.servico_id = ags.servico_id
            SET ags.comissao_percentual = CASE
                WHEN ps.comissao_percentual > 0 THEN ps.comissao_percentual
                ELSE p.comissao_percentual
            END
            WHERE ags.agendamento_id = ? AND ags.comissao_percentual IS NULL
        ');
        $stmt->execute([$companyId, $id]);

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM agendamento_servicos WHERE agendamento_id = ?');
        $stmt->execute([$id]);
        if ((int) $stmt->fetchColumn() === 0) {
            $stmt = $pdo->prepare('
                SELECT p.comissao_percentual,
                       CASE WHEN ps.comissao_percentual > 0 THEN ps.comissao_percentual ELSE p.comissao_percentual END
                           AS taxa_comissao
                FROM profissionais p
                LEFT JOIN profissional_servicos ps
                  ON ps.profissional_id = p.id AND ps.servico_id = ?
                WHERE p.id = ? AND p.company_id = ?
            ');
            $stmt->execute([$agendamento['servico_id'], $agendamento['profissional_id'], $companyId]);
            $taxaComissao = $stmt->fetchColumn(1);
            if ($taxaComissao === false) {
                throw new RuntimeException('Não foi possível localizar a comissão do profissional.');
            }
            $stmt = $pdo->prepare('
                INSERT INTO agendamento_servicos
                    (codigo, agendamento_id, servico_id, profissional_id, ordem, duracao_min, valor,
                     comissao_percentual, data_hora_inicio, data_hora_fim)
                VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([
                proximoCodigoCadastro($pdo, 'agendamento_servicos'),
                $id,
                $agendamento['servico_id'],
                $agendamento['profissional_id'],
                $agendamento['duracao_min'],
                $agendamento['preco'],
                $taxaComissao,
                $agendamento['data_hora_inicio'],
                $agendamento['data_hora_fim'],
            ]);
        }

        $stmt = $pdo->prepare('
            UPDATE agendamentos
            SET status = "concluido", concluido_em = NOW(),
                atualizado_por_tipo = "owner", atualizado_por_id = ?,
                atualizado_por_nome = ?, atualizado_em = NOW()
            WHERE id = ? AND company_id = ? AND status = "agendado"
        ');
        $stmt->execute([$usuarioId, $usuarioNome, $id, $companyId]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('O agendamento mudou de estado; atualize a agenda e tente novamente.');
        }
        $pdo->commit();
        responderJson([
            'ok' => true,
            'mensagem' => 'Atendimento concluído.',
        ]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException) {
            error_log('Erro ao concluir agendamento: ' . $e->getMessage());
            responderJson(['ok' => false, 'erro' => 'Não foi possível concluir o agendamento e registrar o pagamento.'], 500);
        }
        if ($e instanceof RuntimeException) {
            responderJson(['ok' => false, 'erro' => $e->getMessage()], 409);
        }
        error_log('Erro ao concluir agendamento: ' . $e->getMessage());
        responderJson(['ok' => false, 'erro' => 'Não foi possível concluir o agendamento e registrar o pagamento.'], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'cancelar') {
    header('Content-Type: application/json; charset=utf-8');
    if (!validarTokenCsrf()) {
        responderJson(['ok' => false, 'erro' => 'Sessão expirada. Atualize a página e tente novamente.'], 403);
    }

    $idPostado = $_POST['id'] ?? null;
    $id = is_scalar($idPostado) ? filter_var((string) $idPostado, FILTER_VALIDATE_INT) : false;
    $motivoPostado = $_POST['motivo'] ?? null;
    if ($id === false || $id < 1 || !is_string($motivoPostado)) {
        responderJson(['ok' => false, 'erro' => 'Informe um agendamento e um motivo válidos.'], 400);
    }
    $motivo = trim($motivoPostado);
    $comprimentoMotivo = strlen($motivo) <= 4000 ? preg_match_all('/./us', $motivo) : false;
    if ($motivo === '' || $comprimentoMotivo === false || $comprimentoMotivo > 1000) {
        responderJson(['ok' => false, 'erro' => 'O motivo do cancelamento é obrigatório e deve ter até 1.000 caracteres.'], 400);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('
            SELECT id, profissional_id, status
            FROM agendamentos
            WHERE id = ? AND company_id = ?
            FOR UPDATE
        ');
        $stmt->execute([$id, $companyId]);
        $agendamento = $stmt->fetch();
        if (!$agendamento) {
            $pdo->rollBack();
            responderJson(['ok' => false, 'erro' => 'Agendamento não encontrado.'], 404);
        }
        if ($tipoUsuario === 'profissional'
            && !$podeGerenciarTudo
            && (int) $agendamento['profissional_id'] !== $meuProfissionalId) {
            $pdo->rollBack();
            responderJson(['ok' => false, 'erro' => 'Você não tem permissão para cancelar este agendamento.'], 403);
        }
        if ($agendamento['status'] !== 'agendado') {
            $pdo->rollBack();
            responderJson(['ok' => false, 'erro' => 'Somente agendamentos ativos podem ser cancelados.'], 409);
        }

        $observacaoCancelamento = 'Motivo do cancelamento: ' . $motivo;
        $stmt = $pdo->prepare('
            UPDATE agendamentos
            SET status = "cancelado",
                observacoes = CASE
                    WHEN observacoes IS NULL OR TRIM(observacoes) = "" THEN ?
                    ELSE CONCAT(observacoes, CHAR(10), CHAR(10), ?)
                END,
                atualizado_por_tipo = ?, atualizado_por_id = ?, atualizado_por_nome = ?, atualizado_em = NOW()
            WHERE id = ? AND company_id = ? AND status = "agendado"
        ');
        $stmt->execute([
            $observacaoCancelamento, $observacaoCancelamento,
            $tipoUsuario, $usuarioId, $usuarioNome, $id, $companyId,
        ]);
        if ($stmt->rowCount() !== 1) {
            $pdo->rollBack();
            responderJson(['ok' => false, 'erro' => 'O agendamento mudou de estado. Atualize a agenda e tente novamente.'], 409);
        }
        $pdo->commit();
        responderJson(['ok' => true, 'mensagem' => 'Agendamento cancelado.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Erro ao cancelar agendamento: ' . $e->getMessage());
        responderJson(['ok' => false, 'erro' => 'Não foi possível cancelar o agendamento.'], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'excluir') {
    header('Content-Type: application/json; charset=utf-8');
    if (!validarTokenCsrf()) {
        responderJson(['ok' => false, 'erro' => 'Sessão expirada. Atualize a página e tente novamente.'], 403);
    }

    $idPostado = $_POST['id'] ?? null;
    $id = is_scalar($idPostado) ? filter_var((string) $idPostado, FILTER_VALIDATE_INT) : false;
    if ($id === false || $id < 1) {
        responderJson(['ok' => false, 'erro' => 'Agendamento inválido.'], 400);
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('
            SELECT id, profissional_id
            FROM agendamentos
            WHERE id = ? AND company_id = ?
            FOR UPDATE
        ');
        $stmt->execute([$id, $companyId]);
        $agendamento = $stmt->fetch();
        if (!$agendamento) {
            $pdo->rollBack();
            responderJson(['ok' => false, 'erro' => 'Agendamento não encontrado.'], 404);
        }
        if ($tipoUsuario === 'profissional'
            && !$podeGerenciarTudo
            && (int) $agendamento['profissional_id'] !== $meuProfissionalId) {
            $pdo->rollBack();
            responderJson(['ok' => false, 'erro' => 'Você não tem permissão para excluir este agendamento.'], 403);
        }

        $stmt = $pdo->prepare('
            UPDATE comanda_itens ci
            JOIN comandas c ON c.id = ci.comanda_id
            SET ci.agendamento_id = NULL
            WHERE ci.agendamento_id = ? AND c.company_id = ?
        ');
        $stmt->execute([$id, $companyId]);
        $stmt = $pdo->prepare('DELETE FROM agendamentos WHERE id = ? AND company_id = ?');
        $stmt->execute([$id, $companyId]);
        if ($stmt->rowCount() !== 1) {
            $pdo->rollBack();
            responderJson(['ok' => false, 'erro' => 'O agendamento não pôde ser excluído. Atualize a agenda e tente novamente.'], 409);
        }
        $pdo->commit();
        responderJson(['ok' => true, 'mensagem' => 'Agendamento excluído.']);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Erro ao excluir agendamento: ' . $e->getMessage());
        responderJson(['ok' => false, 'erro' => 'Não foi possível excluir o agendamento.'], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'salvar') {
    header('Content-Type: application/json; charset=utf-8');
    if (!validarTokenCsrf()) {
        responderJson(['ok' => false, 'erro' => 'Sessão expirada. Atualize a página e tente novamente.'], 403);
    }

    $id = (int) ($_POST['id'] ?? 0);
    $servicosPostados = $_POST['servico_ids'] ?? (isset($_POST['servico_id']) ? [$_POST['servico_id']] : []);
    if (!is_array($servicosPostados)) {
        responderJson(['ok' => false, 'erro' => 'A seleção de serviços é inválida.'], 400);
    }
    if (count($servicosPostados) > 20) {
        responderJson(['ok' => false, 'erro' => 'Selecione no máximo 20 serviços por agendamento.'], 400);
    }
    $servicoIds = [];
    foreach ($servicosPostados as $servicoPostado) {
        $servicoValidado = is_scalar($servicoPostado)
            ? filter_var((string) $servicoPostado, FILTER_VALIDATE_INT)
            : false;
        if ($servicoValidado === false || $servicoValidado < 1) {
            responderJson(['ok' => false, 'erro' => 'A seleção de serviços é inválida.'], 400);
        }
        $servicoIds[] = (int) $servicoValidado;
    }
    $servicoIds = array_values(array_unique($servicoIds));
    $servicoId = $servicoIds[0] ?? 0;
    $profissionalId = (int) ($_POST['profissional_id'] ?? 0);
    $clienteIdPostado = $_POST['cliente_id'] ?? '0';
    $clienteIdPostado = is_scalar($clienteIdPostado) ? trim((string) $clienteIdPostado) : null;
    $clienteIdSelecionado = $clienteIdPostado === null
        ? false
        : ($clienteIdPostado === '' ? 0 : filter_var($clienteIdPostado, FILTER_VALIDATE_INT));
    $data = trim((string) ($_POST['data_atendimento'] ?? ''));
    $horaInicio = trim((string) ($_POST['hora_inicio'] ?? ''));
    $horaFimInformada = trim((string) ($_POST['hora_fim'] ?? ''));
    $nomeCliente = trim((string) ($_POST['cliente_nome'] ?? ''));
    $whatsapp = trim((string) ($_POST['cliente_whatsapp'] ?? ''));
    $nascimento = trim((string) ($_POST['cliente_nascimento'] ?? ''));
    $observacoes = trim((string) ($_POST['observacoes'] ?? ''));
    $tipoAgendamento = trim((string) ($_POST['tipo_agendamento'] ?? 'agendamento'));
    $frequencia = (string) ($_POST['recorrencia'] ?? 'nenhuma');
    $repetirAte = trim((string) ($_POST['repetir_ate'] ?? ''));
    $encaixeForcado = isset($_POST['encaixe_forcado']) && $_POST['encaixe_forcado'] === '1';
    $whatsapp = preg_replace('/\D+/', '', $whatsapp);
    $nascimentoValido = $nascimento === ''
        || (dataIsoValida($nascimento) && $nascimento <= date('Y-m-d'));

    if ($tipoUsuario === 'profissional' && !$podeGerenciarTudo && $profissionalId !== $meuProfissionalId) {
        responderJson(['ok' => false, 'erro' => 'Você não tem permissão para gerenciar a agenda de outro profissional.'], 403);
    }
    if ($encaixeForcado && !$podeGerenciarTudo) {
        responderJson(['ok' => false, 'erro' => 'Você não tem permissão para registrar um encaixe com sobreposição.'], 403);
    }

    if (
        $id < 0 || !$servicoIds || $profissionalId < 1
        || !in_array($tipoAgendamento, ['agendamento', 'encaixe'], true)
        || $clienteIdSelecionado === false || $clienteIdSelecionado < 0
        || !dataIsoValida($data)
        || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $horaInicio)
        || ($horaFimInformada !== '' && !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $horaFimInformada))
        || $nomeCliente === '' || strlen($nomeCliente) > 150
        || strlen($whatsapp) < 8 || strlen($whatsapp) > 20
        || !$nascimentoValido
        || strlen($observacoes) > 1000
    ) {
        responderJson(['ok' => false, 'erro' => 'Revise os dados do agendamento e do cliente.'], 400);
    }

    $frequenciasValidas = ['nenhuma', 'diaria', 'semanal', 'quinzenal', 'mensal'];
    if (!in_array($frequencia, $frequenciasValidas, true) || ($id > 0 && $frequencia !== 'nenhuma')) {
        responderJson(['ok' => false, 'erro' => 'A recorrência selecionada não é válida para este agendamento.'], 400);
    }
    $datasAgendamento = [$data];
    if ($frequencia !== 'nenhuma') {
        if (!dataIsoValida($repetirAte) || $repetirAte <= $data
            || $repetirAte > (new DateTimeImmutable($data))->modify('+1 year')->format('Y-m-d')) {
            responderJson(['ok' => false, 'erro' => 'Informe uma data final de recorrência dentro do próximo ano.'], 400);
        }
        $dataAtual = new DateTimeImmutable($data);
        $diaDoMes = (int) $dataAtual->format('j');
        while (true) {
            if ($frequencia === 'diaria') {
                $proxima = $dataAtual->modify('+1 day');
            } elseif ($frequencia === 'semanal') {
                $proxima = $dataAtual->modify('+1 week');
            } elseif ($frequencia === 'quinzenal') {
                $proxima = $dataAtual->modify('+2 weeks');
            } else {
                $primeiroDiaProximoMes = $dataAtual->modify('first day of next month');
                $ultimoDiaMes = (int) $primeiroDiaProximoMes->modify('last day of this month')->format('j');
                $proxima = $primeiroDiaProximoMes->setDate(
                    (int) $primeiroDiaProximoMes->format('Y'),
                    (int) $primeiroDiaProximoMes->format('n'),
                    min($diaDoMes, $ultimoDiaMes)
                );
            }
            if ($proxima->format('Y-m-d') > $repetirAte) {
                break;
            }
            $datasAgendamento[] = $proxima->format('Y-m-d');
            if (count($datasAgendamento) > 100) {
                responderJson(['ok' => false, 'erro' => 'A recorrência excede o limite de 100 agendamentos.'], 400);
            }
            $dataAtual = $proxima;
        }
    }

    $placeholdersServicos = implode(',', array_fill(0, count($servicoIds), '?'));
    $stmtServicos = $pdo->prepare("
        SELECT id, nome, duracao_min, preco, status
        FROM servicos
        WHERE company_id = ? AND id IN ($placeholdersServicos)
    ");
    $stmtServicos->execute(array_merge([$companyId], $servicoIds));
    $servicosEncontrados = [];
    foreach ($stmtServicos->fetchAll() as $servico) {
        $servicosEncontrados[(int) $servico['id']] = $servico;
    }
    if (count($servicosEncontrados) !== count($servicoIds)) {
        responderJson(['ok' => false, 'erro' => 'Um ou mais serviços não pertencem a esta empresa.'], 400);
    }
    $servicosSelecionados = [];
    foreach ($servicoIds as $selecionadoId) {
        $servico = $servicosEncontrados[$selecionadoId];
        if ((int) $servico['duracao_min'] < 1) {
            responderJson(['ok' => false, 'erro' => 'Um dos serviços tem duração inválida.'], 400);
        }
        if ($servico['status'] !== 'ativo') {
            $stmtServicoUsado = $pdo->prepare('
                SELECT id FROM agendamentos a
                LEFT JOIN agendamento_servicos ags ON ags.agendamento_id = a.id
                WHERE a.id = ? AND a.company_id = ?
                  AND (a.servico_id = ? OR ags.servico_id = ?)
                LIMIT 1
            ');
            $stmtServicoUsado->execute([$id, $companyId, $selecionadoId, $selecionadoId]);
            if ($id === 0 || !$stmtServicoUsado->fetchColumn()) {
                responderJson(['ok' => false, 'erro' => 'Um dos serviços selecionados está inativo.'], 400);
            }
        }
        $servicosSelecionados[] = $servico;
    }
    $duracao = array_sum(array_map(static fn (array $servico): int => (int) $servico['duracao_min'], $servicosSelecionados));

    $stmtProfissional = $pdo->prepare('
        SELECT id FROM profissionais
        WHERE id = ? AND company_id = ? AND status = "ativo"
    ');
    $stmtProfissional->execute([$profissionalId, $companyId]);
    if (!$stmtProfissional->fetchColumn()) {
        responderJson(['ok' => false, 'erro' => 'Profissional inválido ou inativo.'], 400);
    }

    $inicio = new DateTimeImmutable($data . ' ' . $horaInicio);
    if ($horaFimInformada !== '') {
        $fim = new DateTimeImmutable($data . ' ' . $horaFimInformada);
        if ($fim <= $inicio) {
            responderJson(['ok' => false, 'erro' => 'O horário de término deve ser posterior ao horário de início.'], 400);
        }
    } else {
        $fim = $inicio->modify('+' . $duracao . ' minutes');
    }
    if ($fim->format('Y-m-d') !== $data) {
        responderJson(['ok' => false, 'erro' => 'O horário de término deve ser no mesmo dia do agendamento.'], 400);
    }
    $inicioBanco = $inicio->format('Y-m-d H:i:s');
    $fimBanco = $fim->format('Y-m-d H:i:s');
    $duracaoAgendamento = (int) (($fim->getTimestamp() - $inicio->getTimestamp()) / 60);

    try {
        $pdo->beginTransaction();

        if ($id > 0) {
            $stmtAtual = $pdo->prepare('SELECT id FROM agendamentos WHERE id = ? AND company_id = ? FOR UPDATE');
            $stmtAtual->execute([$id, $companyId]);
            if (!$stmtAtual->fetchColumn()) {
                $pdo->rollBack();
                responderJson(['ok' => false, 'erro' => 'Agendamento não encontrado.'], 404);
            }
        }

        if ($clienteIdSelecionado > 0) {
            $stmtCliente = $pdo->prepare('
                SELECT id FROM clientes
                WHERE id = ? AND company_id = ?
                FOR UPDATE
            ');
            $stmtCliente->execute([$clienteIdSelecionado, $companyId]);
            $clienteId = (int) $stmtCliente->fetchColumn();
            if ($clienteId === 0) {
                $pdo->rollBack();
                responderJson(['ok' => false, 'erro' => 'O cliente selecionado não pertence a esta empresa. Busque e selecione novamente.'], 400);
            }
        } else {
            $whatsapp = preg_replace('/\s+/', '', $whatsapp);
            $stmtCliente = $pdo->prepare('
                SELECT id FROM clientes
                WHERE company_id = ? AND whatsapp = ?
                FOR UPDATE
            ');
            $stmtCliente->execute([$companyId, $whatsapp]);
            $clienteId = (int) $stmtCliente->fetchColumn();

            if ($clienteId === 0) {
                $codigoCliente = proximoCodigoCadastro($pdo, 'clientes');
                $stmtCliente = $pdo->prepare('
                    INSERT INTO clientes (codigo, company_id, whatsapp, nome_completo, data_nascimento, cadastro_completo)
                    VALUES (?, ?, ?, ?, ?, 1)
                ');
                $stmtCliente->execute([$codigoCliente, $companyId, $whatsapp, $nomeCliente, $nascimento !== '' ? $nascimento : null]);
                $clienteId = (int) $pdo->lastInsertId();
            }
        }

        if ($id > 0) {
            if (!dentroHorarioEmpresa($pdo, $companyId, $inicio, $fim)) {
                $pdo->rollBack();
                responderJson(['ok' => false, 'erro' => 'O horário informado está fora do horário de funcionamento da empresa.'], 409);
            }
            if (!$encaixeForcado && existeConflito($pdo, $companyId, $profissionalId, $inicioBanco, $fimBanco, $id)) {
                $pdo->rollBack();
                responderJson(['ok' => false, 'erro' => 'Conflito de horário: já existe um agendamento que se sobrepõe a este período para o profissional selecionado.'], 409);
            }
            if (existeBloqueio($pdo, $companyId, $profissionalId, $inicioBanco, $fimBanco)) {
                $pdo->rollBack();
                responderJson(['ok' => false, 'erro' => 'O período informado está bloqueado na agenda.'], 409);
            }
            $stmt = $pdo->prepare('
                UPDATE agendamentos SET
                    servico_id = ?, profissional_id = ?, cliente_id = ?,
                    data_hora_inicio = ?, data_hora_fim = ?,
                    observacoes = ?, tipo_agendamento = ?,
                    encaixe_forcado = ?,
                    atualizado_por_tipo = ?, atualizado_por_id = ?, atualizado_por_nome = ?, atualizado_em = NOW()
                WHERE id = ? AND company_id = ?
            ');
            $stmt->execute([
                $servicoId, $profissionalId, $clienteId, $inicioBanco, $fimBanco, $observacoes !== '' ? $observacoes : null, $tipoAgendamento, (int) $encaixeForcado,
                $tipoUsuario, $usuarioId, $usuarioNome, $id, $companyId,
            ]);
            $stmt = $pdo->prepare('DELETE FROM agendamento_servicos WHERE agendamento_id = ?');
            $stmt->execute([$id]);
            gravarServicosAgendamento($pdo, $id, $profissionalId, $inicio, $servicosSelecionados, $fim);
            $mensagem = 'Agendamento atualizado com sucesso.';
        } else {
            $recurrenceId = null;
            if ($frequencia !== 'nenhuma') {
                $stmt = $pdo->prepare('
                    INSERT INTO appointment_recurrences
                        (codigo, company_id, frequencia, data_inicio, data_fim, criado_por_tipo, criado_por_id)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ');
                $stmt->execute([
                    proximoCodigoCadastro($pdo, 'appointment_recurrences'),
                    $companyId,
                    $frequencia,
                    $data,
                    $repetirAte,
                    $tipoUsuario,
                    $usuarioId,
                ]);
                $recurrenceId = (int) $pdo->lastInsertId();
            }

            $stmt = $pdo->prepare('
                INSERT INTO agendamentos
                    (codigo, company_id, profissional_id, servico_id, cliente_id, data_hora_inicio, data_hora_fim,
                     observacoes, status, tipo_agendamento, criado_por_tipo, criado_por_id, criado_por_nome, recurrence_id, encaixe_forcado)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, "agendado", ?, ?, ?, ?, ?, ?)
            ');
            $criados = 0;
            $codigosAgendamento = [];
            foreach ($datasAgendamento as $dataItem) {
                $inicioItem = new DateTimeImmutable($dataItem . ' ' . $horaInicio);
                $fimItem = $inicioItem->modify('+' . $duracaoAgendamento . ' minutes');
                $inicioItemBanco = $inicioItem->format('Y-m-d H:i:s');
                $fimItemBanco = $fimItem->format('Y-m-d H:i:s');
                if ($fimItem->format('Y-m-d') !== $dataItem) {
                    $pdo->rollBack();
                    responderJson(['ok' => false, 'erro' => 'O horário de término deve permanecer no mesmo dia. Nenhum agendamento foi criado.'], 409);
                }
                if (!dentroHorarioEmpresa($pdo, $companyId, $inicioItem, $fimItem)) {
                    $pdo->rollBack();
                    responderJson(['ok' => false, 'erro' => 'Um dos horários está fora do horário de funcionamento da empresa. Nenhum agendamento foi criado.'], 409);
                }
                if (!$encaixeForcado && existeConflito($pdo, $companyId, $profissionalId, $inicioItemBanco, $fimItemBanco)) {
                    $pdo->rollBack();
                    responderJson(['ok' => false, 'erro' => 'Conflito de horário: já existe um agendamento que se sobrepõe ao período informado. Nenhum agendamento foi criado.'], 409);
                }
                if (existeBloqueio($pdo, $companyId, $profissionalId, $inicioItemBanco, $fimItemBanco)) {
                    $pdo->rollBack();
                    responderJson(['ok' => false, 'erro' => 'Um dos horários está bloqueado na agenda. Nenhum agendamento foi criado.'], 409);
                }
                $codigoAgendamento = proximoCodigoCadastro($pdo, 'agendamentos');
                $stmt->execute([
                    $codigoAgendamento,
                    $companyId, $profissionalId, $servicoId, $clienteId,
                    $inicioItemBanco, $fimItemBanco, $observacoes !== '' ? $observacoes : null, $tipoAgendamento, $tipoUsuario, $usuarioId,
                    $usuarioNome, $recurrenceId, (int) $encaixeForcado,
                ]);
                $codigosAgendamento[] = $codigoAgendamento;
                gravarServicosAgendamento($pdo, (int) $pdo->lastInsertId(), $profissionalId, $inicioItem, $servicosSelecionados, $fimItem);
                $criados++;
            }
            $mensagem = $criados > 1
                ? $criados . ' agendamentos recorrentes criados. Códigos: ' . implode(', ', $codigosAgendamento) . '.'
                : 'Agendamento criado com sucesso. Código: ' . $codigosAgendamento[0] . '.';
        }

        $pdo->commit();
        responderJson(['ok' => true, 'mensagem' => $mensagem]);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Erro ao salvar agendamento: ' . $e->getMessage());
        responderJson([
            'ok' => false,
            'erro' => $e instanceof CadastroCodigoException
                ? $e->getMessage()
                : 'Erro ao salvar. Tente novamente.',
        ], 500);
    }
}

if (isset($_GET['acao']) && $_GET['acao'] === 'detalhe') {
    $id = (int) ($_GET['id'] ?? 0);
    $stmt = $pdo->prepare('
        SELECT a.*,
               COALESCE((SELECT GROUP_CONCAT(s2.nome ORDER BY ags.ordem SEPARATOR " + ")
                         FROM agendamento_servicos ags
                         JOIN servicos s2 ON s2.id = ags.servico_id AND s2.company_id = a.company_id
                         WHERE ags.agendamento_id = a.id), s.nome) AS servico_nome,
               COALESCE((SELECT SUM(ags.duracao_min) FROM agendamento_servicos ags
                         WHERE ags.agendamento_id = a.id), s.duracao_min) AS duracao_min,
               COALESCE((SELECT SUM(ags.valor) FROM agendamento_servicos ags
                         WHERE ags.agendamento_id = a.id), s.preco) AS valor,
               DATE_FORMAT(a.data_hora_inicio, "%Y-%m-%d") AS data_atendimento,
               DATE_FORMAT(a.data_hora_inicio, "%H:%i") AS hora_inicio,
               DATE_FORMAT(a.data_hora_fim, "%H:%i") AS hora_fim,
               c.nome_completo AS cliente_nome, c.whatsapp AS cliente_whatsapp, c.codigo AS cliente_codigo,
               c.data_nascimento AS cliente_nascimento,
               COALESCE((
                   SELECT COUNT(DISTINCT cp.id)
                   FROM comanda_pagamentos cp
                   JOIN comandas cmd ON cmd.id = cp.comanda_id
                   WHERE cmd.company_id = a.company_id
                     AND cmd.status <> "cancelada"
                     AND EXISTS (
                         SELECT 1 FROM comanda_itens ci
                         WHERE ci.comanda_id = cmd.id AND ci.agendamento_id = a.id
                     )
               ), 0) AS pagamentos_quantidade,
               COALESCE((
                   SELECT SUM(cp.valor)
                   FROM comanda_pagamentos cp
                   JOIN comandas cmd ON cmd.id = cp.comanda_id
                   WHERE cmd.company_id = a.company_id
                     AND cmd.status <> "cancelada"
                     AND EXISTS (
                         SELECT 1 FROM comanda_itens ci
                         WHERE ci.comanda_id = cmd.id AND ci.agendamento_id = a.id
                     )
               ), 0) AS pagamentos_valor
        FROM agendamentos a
        JOIN servicos s ON s.id = a.servico_id AND s.company_id = a.company_id
        JOIN clientes c ON c.id = a.cliente_id AND c.company_id = a.company_id
        WHERE a.id = ? AND a.company_id = ?
    ');
    $stmt->execute([$id, $companyId]);
    $agendamento = $stmt->fetch();
    if ($agendamento) {
        $stmt = $pdo->prepare('
            SELECT servico_id FROM agendamento_servicos
            WHERE agendamento_id = ? ORDER BY ordem
        ');
        $stmt->execute([$id]);
        $agendamento['servico_ids'] = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        if (!$agendamento['servico_ids']) {
            $agendamento['servico_ids'] = [(int) $agendamento['servico_id']];
        }
    }
    responderJson(['ok' => (bool) $agendamento, 'agendamento' => $agendamento], $agendamento ? 200 : 404);
}

// ===================== PÁGINA HTML =====================
header('Content-Type: text/html; charset=utf-8');
$appCurrentPage = 'agenda';
$appPageTitle = 'Agenda';
$appPageSubtitle = 'Organize atendimentos e acompanhe os horários da equipe.';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>">
<title>Agenda · UPLY</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>">
<style>:root{<?= luxThemeVariablesForCompany($companyId) ?>}</style>
</head>
<body class="app-theme app-owner bg-gray-50 min-h-screen">
<?php require __DIR__ . '/../includes/app_navigation.php'; ?>
<main class="app-agenda-layout mx-auto flex max-w-[1600px] flex-col gap-4 p-3 sm:p-5">
  <section class="app-agenda-content min-w-0 space-y-4">
    <header class="agenda-page-header">
      <h2>Agenda</h2>
      <div class="agenda-view-switch" role="group" aria-label="Visualização da agenda">
        <button type="button" data-view="day" class="modoAgenda" aria-pressed="true">Dia</button>
        <button type="button" data-view="week" class="modoAgenda" aria-pressed="false">Semana</button>
        <button type="button" data-view="month" class="modoAgenda" aria-pressed="false">Mês</button>
      </div>
      <div class="agenda-page-actions">
        <button id="toggleLegenda" class="agenda-icon-button" type="button" aria-expanded="false" aria-controls="legendaAgenda" aria-label="Mostrar legenda" title="Mostrar legenda">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.8"/><path d="M12 11v5m0-8h.01" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </button>
        <button id="abrirConfiguracaoAgenda" class="agenda-icon-button" type="button" aria-label="Configurações de visualização da agenda" title="Configurações de visualização">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/><circle cx="9" cy="6" r="2" fill="white" stroke="currentColor" stroke-width="1.7"/><circle cx="15" cy="12" r="2" fill="white" stroke="currentColor" stroke-width="1.7"/><circle cx="10" cy="18" r="2" fill="white" stroke="currentColor" stroke-width="1.7"/></svg>
        </button>
      </div>
    </header>

    <section id="legendaAgenda" class="agenda-legend-panel hidden" aria-labelledby="tituloLegenda">
      <div class="agenda-legend-heading">
        <span class="ag-icon-tile" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.8"/><path d="M12 11v5m0-8h.01" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        </span>
        <h2 id="tituloLegenda">Legenda</h2>
      </div>
      <div class="agenda-legend-content">
        <div>
          <h3>Cores da agenda</h3>
          <div class="agenda-legend-list">
            <span><i class="agenda-legend-swatch agenda-legend-swatch--scheduled"></i>Agendado</span>
            <span><i class="agenda-legend-swatch agenda-legend-swatch--done"></i>Concluído</span>
            <span><i class="agenda-legend-swatch agenda-legend-swatch--absent"></i>Ausente</span>
            <span><i class="agenda-legend-swatch agenda-legend-swatch--cancelled"></i>Cancelado</span>
            <span><i class="agenda-legend-swatch agenda-legend-swatch--blocked"></i>Bloqueado</span>
          </div>
        </div>
        <div>
          <h3>Ícones da agenda</h3>
          <div class="agenda-legend-list">
            <span><i class="agenda-legend-tag">ENCAIXE</i>Agendamento com encaixe autorizado</span>
            <span><i class="agenda-legend-lock" aria-hidden="true">▣</i>Horário bloqueado</span>
          </div>
        </div>
      </div>
      <div class="agenda-hours">
        <h3>Horário de funcionamento</h3>
        <div id="horariosConteudo"><p class="text-sm text-gray-500">Carregando horários...</p></div>
      </div>
    </section>

    <section class="agenda-calendar-card" aria-label="Calendário de atendimentos">
      <div class="agenda-toolbar">
        <div class="agenda-toolbar-actions">
          <button onclick="abrirModalNovo('09:00')" type="button" class="agenda-primary-button">
            <span aria-hidden="true">+</span> Novo agendamento
          </button>
          <button id="bloquearHorario" type="button" class="agenda-danger-button">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2" stroke="currentColor" stroke-width="1.7"/><path d="M8 10V7a4 4 0 1 1 8 0v3" stroke="currentColor" stroke-width="1.7"/></svg>
            Bloquear horário
          </button>
          <button id="listarBloqueios" type="button" class="agenda-secondary-link">Horários bloqueados</button>
          <?php if ($tipoUsuario === 'owner'): ?>
            <a href="/owner/servicos.php" class="agenda-secondary-link">Serviços</a>
            <a href="/owner/financeiro.php" class="agenda-secondary-link">Comandas</a>
          <?php endif; ?>
        </div>
        <div class="agenda-toolbar-tools">
          <button id="atualizarAgenda" class="agenda-icon-button" type="button" aria-label="Atualizar agenda" title="Atualizar agenda">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 7v5h-5M4 17v-5h5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M5.6 9a7 7 0 0 1 11.6-2L20 12M4 12l2.8 5a7 7 0 0 0 11.6-2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </button>
          <div class="agenda-professional-filter">
            <button id="toggleProfissionais" class="agenda-professional-toggle" type="button" aria-expanded="false" aria-controls="painelProfissionais">
              <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="9" cy="8" r="3.5" stroke="currentColor" stroke-width="1.6"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0m3-11a3 3 0 0 1 0 6m1 1a4.5 4.5 0 0 1 2 4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
              Mostrar profissionais <span id="contadorProfissionais" class="agenda-filter-count">0</span>
              <svg class="agenda-chevron" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m7 10 5 5 5-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </button>
            <div id="painelProfissionais" class="agenda-professional-panel" hidden>
              <div id="filtrosProfissionais" class="agenda-professional-options">
                <p class="text-xs text-gray-400">Carregando equipe...</p>
              </div>
            </div>
          </div>
        </div>
      </div>

      <div class="agenda-date-toolbar">
        <div class="agenda-date-current">
          <span class="agenda-date-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><rect x="3.5" y="5" width="17" height="16" rx="2" stroke="currentColor" stroke-width="1.7"/><path d="M16 3v4M8 3v4M4 10h16" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
          </span>
          <div>
            <h2 id="tituloPeriodo" class="agenda-date-title"></h2>
            <label class="agenda-date-picker">
              <span class="sr-only">Escolher data da agenda</span>
              <input type="date" id="filtroData">
            </label>
          </div>
        </div>
        <div class="agenda-period-navigation" aria-label="Navegar pelo período">
          <button id="hoje" type="button" class="agenda-today-button">Hoje</button>
          <button id="dataAnterior" type="button" class="agenda-icon-button" aria-label="Período anterior">‹</button>
          <span id="labelModoPeriodo">Dia</span>
          <button id="dataProxima" type="button" class="agenda-icon-button" aria-label="Próximo período">›</button>
        </div>
      </div>

      <div class="agenda-date-strip-heading">
        <span id="mesReferencia"></span>
        <div class="agenda-month-navigation">
          <button id="mesAnterior" type="button" aria-label="Mês anterior">‹</button>
          <button id="mesProximo" type="button" aria-label="Próximo mês">›</button>
        </div>
      </div>
      <div id="miniCalendario" class="agenda-date-strip" role="group" aria-label="Dias do mês"></div>

      <div class="agenda-search-row">
        <label class="agenda-appointment-search">
          <span class="sr-only">Buscar cliente, serviço ou telefone</span>
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8" stroke="currentColor" stroke-width="1.7"/><path d="m16 16 4.5 4.5" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
          <input id="buscaAgenda" type="search" placeholder="Buscar cliente, serviço ou telefone...">
        </label>
      </div>

      <p id="statusBloqueio" class="px-4 text-sm text-green-700" role="status" aria-live="polite"></p>
      <div id="gradeHorarios" class="app-agenda-grid">
        <p class="p-6 text-sm text-gray-400">Carregando agenda...</p>
      </div>
    </section>
  </section>
</main>

<div id="modalConfiguracaoAgenda" class="agenda-modal-overlay hidden" aria-hidden="true">
  <form id="formConfiguracaoAgenda" class="agenda-settings-modal" role="dialog" aria-modal="true" aria-labelledby="tituloConfiguracaoAgenda">
    <div class="agenda-modal-heading">
      <h2 id="tituloConfiguracaoAgenda">Configurações de visualização da agenda</h2>
      <button id="fecharConfiguracaoAgenda" type="button" class="agenda-modal-close" aria-label="Fechar configurações">×</button>
    </div>
    <label for="duracaoSlotAgenda">Duração do slot:</label>
    <select id="duracaoSlotAgenda" name="duracao_slot">
      <?php foreach ([5, 10, 15, 20, 30, 60] as $minutos): ?>
        <option value="<?= $minutos ?>"><?= $minutos ?> minutos</option>
      <?php endforeach; ?>
    </select>
    <p class="agenda-settings-help">Preferência visual salva neste dispositivo e para este perfil; não altera as configurações gerais da empresa.</p>
    <p id="erroConfiguracaoAgenda" class="agenda-settings-error" role="alert" hidden></p>
    <button type="submit" class="agenda-primary-button agenda-settings-save">Salvar</button>
  </form>
</div>

<div id="modalListaBloqueios" class="agenda-modal-overlay hidden" aria-hidden="true">
  <section class="agenda-settings-modal agenda-block-list-modal" role="dialog" aria-modal="true" aria-labelledby="tituloListaBloqueios">
    <div class="agenda-modal-heading">
      <h2 id="tituloListaBloqueios">Horários bloqueados</h2>
      <button id="fecharListaBloqueios" type="button" class="agenda-modal-close" aria-label="Fechar lista de horários bloqueados">×</button>
    </div>
    <p class="agenda-settings-help">Bloqueios do período exibido na agenda.</p>
    <div id="conteudoListaBloqueios" class="agenda-block-list" aria-live="polite"></div>
  </section>
</div>

<div id="modalBloqueio" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4" aria-hidden="true">
  <form id="formBloqueio" class="w-full max-w-md space-y-4 rounded-xl bg-white p-5 shadow-xl" role="dialog" aria-modal="true" aria-labelledby="tituloBloqueio">
    <div class="flex items-center justify-between"><h2 id="tituloBloqueio" class="font-semibold">Bloquear horário</h2><button type="button" onclick="fecharBloqueio()" class="text-gray-500" aria-label="Fechar">×</button></div>
    <label class="block text-sm">Profissional<select id="bloqueioProfissional" name="profissional_id" class="mt-1 w-full rounded-lg border px-3 py-2"></select></label>
    <label class="block text-sm">Data<input id="bloqueioData" name="data" type="date" required class="mt-1 w-full rounded-lg border px-3 py-2"></label>
    <label id="campoBloqueioDataFim" class="hidden text-sm">Data de término<input id="bloqueioDataFim" type="date" name="data_fim" disabled class="mt-1 w-full rounded-lg border px-3 py-2"></label>
    <div class="grid grid-cols-2 gap-3"><label class="text-sm">Início<input name="hora_inicio" type="text" required maxlength="5" pattern="([01][0-9]|2[0-3]):[0-5][0-9]" placeholder="HH:MM" inputmode="numeric" data-horario-24 class="mt-1 w-full rounded-lg border px-3 py-2"></label><label class="text-sm">Fim<input name="hora_fim" type="text" required maxlength="5" pattern="([01][0-9]|2[0-3]):[0-5][0-9]" placeholder="HH:MM" inputmode="numeric" data-horario-24 class="mt-1 w-full rounded-lg border px-3 py-2"></label></div>
    <label class="block text-sm">Motivo (opcional)<input name="motivo" maxlength="255" class="mt-1 w-full rounded-lg border px-3 py-2"></label>
    <p id="erroBloqueio" class="hidden text-sm text-red-600" role="alert"></p>
    <div class="flex flex-wrap justify-end gap-2">
      <button id="excluirBloqueio" type="button" class="agenda-danger-button hidden">Excluir bloqueio</button>
      <button type="button" onclick="fecharBloqueio()" class="rounded-lg border px-4 py-2 text-sm">Cancelar</button>
      <button id="salvarBloqueio" class="rounded-lg bg-purple-600 px-4 py-2 text-sm font-medium text-white">Bloquear</button>
    </div>
  </form>
</div>

<!-- Modal de criação/edição -->
<div id="modalAgendamento" class="fixed inset-0 bg-black/50 hidden items-center justify-center z-50">
  <div class="agenda-create-modal">
    <div class="agenda-create-header">
      <h2 id="modalTitulo">Criar Agendamento</h2>
      <button type="button" onclick="fecharModal()" class="agenda-create-close" aria-label="Fechar">×</button>
    </div>

    <div id="modalEtapaForm" class="agenda-create-body">
      <div class="agenda-field">
        <label for="campoTipoAgendamento">Tipo de Agendamento: *</label>
        <select id="campoTipoAgendamento">
          <option value="agendamento">Agendamento</option>
          <option value="encaixe">Encaixe</option>
        </select>
      </div>
      <div class="agenda-field">
        <span id="listaServicosLabel" class="agenda-field-label">Serviços: *</span>
        <div id="seletorServicos" class="agenda-service-select">
          <button type="button" id="abrirSeletorServicos" class="agenda-service-select__trigger" aria-expanded="false" aria-controls="listaServicos" aria-labelledby="listaServicosLabel rotuloServicosSelecionados">
            <span id="rotuloServicosSelecionados">Selecione os serviços</span>
            <svg viewBox="0 0 16 16" aria-hidden="true"><path d="m3.5 6 4.5 4 4.5-4" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"/></svg>
          </button>
          <div id="listaServicos" class="agenda-service-list hidden" role="group" aria-labelledby="listaServicosLabel" aria-describedby="listaServicosAjuda"></div>
        </div>
        <small id="listaServicosAjuda">Selecione um ou mais serviços. A duração e o valor são somados.</small>
      </div>
      <div class="agenda-field">
        <label for="campoProfissional">Profissional: *</label>
        <select id="campoProfissional"></select>
      </div>
      <div class="agenda-field">
        <label for="campoData">Data: *</label>
        <input type="date" id="campoData">
      </div>

      <button type="button" id="escolherHorario" class="agenda-dashed-button" onclick="alternarHorariosDisponiveis()">
        <span aria-hidden="true">◷</span> Mostrar horários disponíveis
      </button>
      <div id="painelHorariosDisponiveis" class="agenda-slot-panel hidden" aria-live="polite">
        <p class="agenda-slot-loading">Selecione data, profissional e duração.</p>
      </div>

      <div class="agenda-time-grid">
        <div class="agenda-field">
            <label for="campoHoraInicio">Hora de início: *</label>
            <input type="text" id="campoHoraInicio" value="08:00" inputmode="numeric" data-horario-24 autocomplete="off" maxlength="5" pattern="([01][0-9]|2[0-3]):[0-5][0-9]" placeholder="HH:MM" aria-describedby="horarioFormatoAjuda">
        </div>
        <div class="agenda-field">
          <label for="campoHoraFim">Hora de término: *</label>
            <input type="text" id="campoHoraFim" inputmode="numeric" data-horario-24 autocomplete="off" maxlength="5" pattern="([01][0-9]|2[0-3]):[0-5][0-9]" placeholder="HH:MM" aria-describedby="horarioFormatoAjuda">
        </div>
      </div>
      <p id="horarioFormatoAjuda" class="text-xs text-slate-500">Formato de 24 horas: HH:MM (ex.: 09:30).</p>

      <div class="agenda-field">
        <label for="campoDuracao">Duração (min)</label>
        <input type="number" id="campoDuracao" readonly>
      </div>
      <input type="hidden" id="campoValor">

      <div class="agenda-field agenda-recurrence-field">
        <label>Repetir agendamento:</label>
        <button type="button" id="definirRecorrencia" class="agenda-dashed-button" onclick="alternarCamposRecorrencia()">
          <span aria-hidden="true">↻</span> Definir recorrência
        </button>
      </div>
      <div id="recorrenciaCampos" class="agenda-recurrence-grid hidden">
        <label>Repetir
          <select id="campoRecorrencia">
            <option value="nenhuma">Não repetir</option>
            <option value="diaria">Diariamente</option>
            <option value="semanal">Semanalmente</option>
            <option value="quinzenal">A cada 2 semanas</option>
            <option value="mensal">Mensalmente</option>
          </select>
        </label>
        <label id="repetirAteCampo" class="hidden">Repetir até
          <input type="date" id="campoRepetirAte">
        </label>
      </div>
      <?php if ($podeGerenciarTudo): ?>
        <label class="agenda-fit-check">
          <input id="campoEncaixeForcado" type="checkbox">
          Permitir encaixe com sobreposição
        </label>
      <?php endif; ?>

      <div class="agenda-field">
        <label for="campoObservacoes">Observações:</label>
        <textarea id="campoObservacoes" rows="3" maxlength="1000" placeholder="Opcional. Digite aqui o que será usado com esse campo"></textarea>
      </div>

      <section class="agenda-client-section">
        <h3><span aria-hidden="true">♙</span> Dados do Cliente</h3>
        <div class="agenda-field">
          <label for="buscaClienteExistente" class="agenda-search-label">Buscar cliente</label>
          <input type="search" id="buscaClienteExistente" maxlength="100" autocomplete="off" aria-controls="resultadosBuscaCliente" aria-expanded="false" placeholder="Nome, WhatsApp ou código do cliente">
        </div>
        <p id="estadoBuscaCliente" class="agenda-client-search-status" role="status" aria-live="polite" hidden></p>
        <div id="resultadosBuscaCliente" class="agenda-client-search-results" role="group" aria-label="Resultados da busca de clientes" hidden></div>
        <p id="clienteSelecionadoInfo" class="agenda-client-selection" role="status" aria-live="polite" hidden></p>
        <input type="hidden" id="campoClienteId" name="cliente_id" value="0">
        <div class="agenda-field">
          <label for="campoClienteNome">Nome: *</label>
          <input type="text" id="campoClienteNome" maxlength="150" placeholder="Nome do Cliente" required>
        </div>
        <div class="agenda-field">
          <label for="campoClienteWhatsapp">Telefone: *</label>
          <input type="tel" id="campoClienteWhatsapp" maxlength="20" autocomplete="tel" inputmode="tel" placeholder="(11) 99999-9999" required>
        </div>
        <div class="agenda-field">
          <label for="campoClienteNascimento">Data de nascimento:</label>
          <input type="date" id="campoClienteNascimento" placeholder="DD/MM/AAAA">
        </div>
      </section>

      <section id="areaStatusAgendamento" class="hidden space-y-3 rounded-lg border border-slate-200 bg-slate-50 p-3">
        <div class="flex items-center justify-between gap-3 text-sm">
          <h3 class="font-semibold text-slate-800">Status do atendimento</h3>
          <span id="statusAtualAgendamento" class="rounded-full bg-white px-2.5 py-1 text-xs font-medium text-slate-700"></span>
        </div>
        <p id="erroStatusAgendamento" class="hidden text-sm text-red-700" role="alert"></p>
      </section>
      <?php if ($tipoUsuario === 'owner'): ?>
        <section id="areaInserirPagamento" class="agenda-payment-section hidden">
          <h3><span aria-hidden="true">$</span> Pagamento</h3>
          <button type="button" id="mostrarPagamento" class="agenda-dashed-button">
            <span aria-hidden="true">▣</span> Inserir pagamento
          </button>
          <div id="areaPagamentoAgendamento" class="agenda-payment-fields hidden">
            <div class="agenda-field">
              <label for="campoFormaPagamento">Forma de pagamento: *</label>
              <select id="campoFormaPagamento">
                <option value="">Selecione</option>
                <option value="dinheiro">Dinheiro</option>
                <option value="cartao_debito">Cartão de débito</option>
                <option value="cartao_credito">Cartão de crédito</option>
                <option value="pix">PIX</option>
                <option value="outro">Outro</option>
              </select>
            </div>
            <div class="agenda-field">
              <label for="campoValorRecebido">Valor recebido: *</label>
              <input type="number" id="campoValorRecebido" step="0.01" min="0.01" placeholder="R$ 0,00">
            </div>
            <p id="erroPagamentoAgendamento" class="hidden text-sm text-red-700" role="alert"></p>
            <button type="button" id="iniciarConclusaoAgendamento" class="agenda-conclude-button hidden">Concluir atendimento</button>
          </div>
        </section>
      <?php endif; ?>
      <p id="modalErro" class="text-sm text-red-600 hidden"></p>

      <section id="areaCancelamentoAgendamento" class="hidden space-y-2 rounded-lg border border-red-200 bg-red-50 p-3">
        <label for="motivoCancelamentoAgendamento" class="block text-xs font-semibold text-red-800">Motivo do cancelamento *</label>
        <textarea id="motivoCancelamentoAgendamento" rows="3" maxlength="1000" class="w-full rounded border border-red-200 bg-white px-3 py-2 text-sm" required></textarea>
        <p id="erroCancelamentoAgendamento" class="hidden text-sm text-red-700" role="alert"></p>
        <button id="confirmarCancelamentoAgendamento" type="button" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700">Confirmar cancelamento</button>
      </section>

      <p id="erroExclusaoAgendamento" class="hidden text-sm text-red-700" role="alert"></p>
      <div class="agenda-edit-actions">
        <button id="excluirAgendamento" type="button" class="hidden agenda-delete-button">Excluir agendamento</button>
        <button id="marcarAusenteAgendamento" type="button" class="hidden agenda-absent-button">Marcar como ausente</button>
        <button id="iniciarCancelamentoAgendamento" type="button" class="hidden agenda-cancel-button">Cancelar agendamento</button>
      </div>
    </div>
    <div id="modalEtapaConfirmacao" class="hidden"></div>
    <div id="agendaModalFooter" class="agenda-modal-footer">
      <button type="button" onclick="confirmarSalvar()" id="botaoAgendar" class="agenda-save-button">Agendar</button>
      <button type="button" onclick="fecharModal()" class="agenda-close-button">Fechar</button>
    </div>
  </div>
</div>

<script src="<?= htmlspecialchars(urlRecursoVersionado('/assets/js/agenda-horarios-input.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script>
const BASE = window.location.pathname;
let servicosDisponiveis = [];
let profissionaisDisponiveis = [];
let agendamentosAtuais = [];
let bloqueiosAtuais = [];
let estadoBloqueios = 'carregando';
let erroCarregarBloqueios = '';
let sequenciaAgenda = 0;
let bloqueioEmEdicaoId = 0;
let salvandoBloqueio = false;
let profissionaisSelecionados = new Set();
let modoAgenda = 'day';
let intervaloAgenda = 30;
const intervalosSlot = [5, 10, 15, 20, 30, 60];
const chavePreferenciaIntervalo = ['agenda-slot', <?= (int) $companyId ?>, <?= json_encode($tipoUsuario) ?>, <?= (int) $usuarioId ?>].join(':');
let erroLeituraPreferenciaIntervalo = '';
let podeGerenciarTudo = <?= $podeGerenciarTudo ? 'true' : 'false' ?>;
let meuProfissionalId = <?= $meuProfissionalId !== null ? (int) $meuProfissionalId : 'null' ?>;
let agendamentoEmEdicaoId = 0;
let csrfToken = '';
let buscaClientesTimeout = null;
let buscaClientesSequencia = 0;
let clientesEncontrados = [];
let horarioFinalManual = false;
let pagamentoRegistradoAgendamento = 0;

const partesHojeBrasil = new Intl.DateTimeFormat('pt-BR', {
  timeZone: 'America/Sao_Paulo',
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
}).formatToParts(new Date()).reduce((partes, parte) => {
  partes[parte.type] = parte.value;
  return partes;
}, {});
document.getElementById('filtroData').value = `${partesHojeBrasil.year}-${partesHojeBrasil.month}-${partesHojeBrasil.day}`;

function escaparHtml(valor) {
  return String(valor).replace(/[&<>"']/g, caractere => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#039;'
  })[caractere]);
}

function formatarWhatsapp(valor) {
  const textoOriginal = String(valor ?? '');
  let digitos = textoOriginal.replace(/\D/g, '');
  let prefixoPais = '';
  if (digitos.length >= 12 && digitos.length <= 13 && digitos.startsWith('55')) {
    prefixoPais = '+55 ';
    digitos = digitos.slice(2);
  }
  if (digitos.length > 11) return textoOriginal;
  if (digitos.length === 0) return prefixoPais.trim();
  if (digitos.length < 3) return digitos;

  const ddd = digitos.slice(0, 2);
  const numero = digitos.slice(2);
  if (numero.length <= 4) return `${prefixoPais}(${ddd}) ${numero}`;
  const prefixoNumero = numero.length > 8 ? 5 : 4;
  return `${prefixoPais}(${ddd}) ${numero.slice(0, prefixoNumero)}-${numero.slice(prefixoNumero)}`;
}

function atualizarFormatoWhatsapp(event) {
  const campo = event.currentTarget;
  const posicaoAtual = campo.selectionStart ?? campo.value.length;
  const digitosAntes = campo.value.slice(0, posicaoAtual).replace(/\D/g, '').length;
  campo.value = formatarWhatsapp(campo.value);
  if (campo.value === '') return;

  let digitosEncontrados = 0;
  let novaPosicao = digitosAntes === 0 ? 0 : campo.value.length;
  for (let indice = 0; indice < campo.value.length; indice++) {
    if (/\d/.test(campo.value[indice])) {
      digitosEncontrados++;
      if (digitosEncontrados === digitosAntes) {
        novaPosicao = indice + 1;
        break;
      }
    }
  }
  campo.setSelectionRange(novaPosicao, novaPosicao);
}

async function carregarOpcoes() {
  const res = await fetch(BASE + '?acao=opcoes');
  const json = await res.json();
  if (!res.ok || !json.ok) throw new Error(json.erro || 'Não foi possível carregar as opções.');
  servicosDisponiveis = json.servicos;
  profissionaisDisponiveis = json.profissionais;
  csrfToken = json.csrfToken;
  intervaloAgenda = Number(json.intervaloAgenda) || 30;
  try {
    const preferenciaSalva = Number(window.localStorage.getItem(chavePreferenciaIntervalo));
    if (intervalosSlot.includes(preferenciaSalva)) intervaloAgenda = preferenciaSalva;
  } catch {
    erroLeituraPreferenciaIntervalo = 'Não foi possível acessar as preferências salvas neste dispositivo.';
  }

  renderizarListaServicos();

  const selProf = document.getElementById('campoProfissional');
  selProf.innerHTML = profissionaisDisponiveis.map(p =>
    `<option value="${Number(p.id)}" ${(!podeGerenciarTudo && Number(p.id) !== Number(meuProfissionalId)) ? 'disabled' : ''}>${escaparHtml(p.nome)}${(!podeGerenciarTudo && Number(p.id) !== Number(meuProfissionalId)) ? ' (sem permissão)' : ''}</option>`
  ).join('');
  profissionaisSelecionados = new Set(profissionaisDisponiveis.filter(p => Number(p.possui_agenda) === 1).map(p => Number(p.id)));
  renderizarFiltrosProfissionais();
}

function definirEstadoBuscaCliente(mensagem, erro = false) {
  const estado = document.getElementById('estadoBuscaCliente');
  estado.textContent = mensagem;
  estado.hidden = mensagem === '';
  estado.classList.toggle('is-error', erro);
}

function resetarBuscaClientes() {
  if (buscaClientesTimeout !== null) {
    window.clearTimeout(buscaClientesTimeout);
    buscaClientesTimeout = null;
  }
  buscaClientesSequencia++;
  clientesEncontrados = [];
  document.getElementById('buscaClienteExistente').value = '';
  document.getElementById('buscaClienteExistente').setAttribute('aria-expanded', 'false');
  document.getElementById('resultadosBuscaCliente').innerHTML = '';
  document.getElementById('resultadosBuscaCliente').hidden = true;
  document.getElementById('campoClienteId').value = '0';
  document.getElementById('clienteSelecionadoInfo').textContent = '';
  document.getElementById('clienteSelecionadoInfo').hidden = true;
  definirEstadoBuscaCliente('');
}

function selecionarCliente(cliente) {
  const clienteId = Number(cliente.id);
  if (!Number.isSafeInteger(clienteId) || clienteId < 1) return;
  if (buscaClientesTimeout !== null) {
    window.clearTimeout(buscaClientesTimeout);
    buscaClientesTimeout = null;
  }
  buscaClientesSequencia++;
  clientesEncontrados = [];
  document.getElementById('campoClienteId').value = String(clienteId);
  document.getElementById('campoClienteNome').value = cliente.nome_completo;
  document.getElementById('campoClienteWhatsapp').value = formatarWhatsapp(cliente.whatsapp);
  document.getElementById('campoClienteNascimento').value = cliente.data_nascimento || '';
  document.getElementById('buscaClienteExistente').value = '';
  document.getElementById('buscaClienteExistente').setAttribute('aria-expanded', 'false');
  document.getElementById('resultadosBuscaCliente').innerHTML = '';
  document.getElementById('resultadosBuscaCliente').hidden = true;
  document.getElementById('clienteSelecionadoInfo').textContent = `Cliente ${cliente.codigo || ''}: ${cliente.nome_completo}`;
  document.getElementById('clienteSelecionadoInfo').hidden = false;
  definirEstadoBuscaCliente('');
}

function invalidarClienteSelecionado() {
  const clienteId = document.getElementById('campoClienteId');
  if (clienteId.value === '0') return;
  clienteId.value = '0';
  const selecionado = document.getElementById('clienteSelecionadoInfo');
  selecionado.textContent = '';
  selecionado.hidden = true;
}

function agendarBuscaClientes() {
  if (buscaClientesTimeout !== null) {
    window.clearTimeout(buscaClientesTimeout);
    buscaClientesTimeout = null;
  }
  const campo = document.getElementById('buscaClienteExistente');
  const resultados = document.getElementById('resultadosBuscaCliente');
  const termo = campo.value.trim();
  const sequencia = ++buscaClientesSequencia;
  clientesEncontrados = [];
  resultados.innerHTML = '';
  resultados.hidden = true;
  campo.setAttribute('aria-expanded', 'false');

  if (termo.length < 2) {
    definirEstadoBuscaCliente(termo === '' ? '' : 'Digite pelo menos 2 caracteres para buscar.');
    return;
  }

  definirEstadoBuscaCliente('Buscando clientes...');
  buscaClientesTimeout = window.setTimeout(() => executarBuscaClientes(termo, sequencia), 250);
}

async function executarBuscaClientes(termo, sequencia) {
  buscaClientesTimeout = null;
  try {
    const resposta = await fetch(`${BASE}?acao=buscar_clientes&termo=${encodeURIComponent(termo)}`);
    let json;
    try {
      json = await resposta.json();
    } catch {
      throw new Error('A resposta da busca de clientes é inválida.');
    }
    if (!resposta.ok || !json.ok) {
      throw new Error(json.erro || 'Não foi possível buscar clientes.');
    }
    if (!Array.isArray(json.clientes)) {
      throw new Error('A resposta da busca de clientes é inválida.');
    }
    if (sequencia !== buscaClientesSequencia) return;

    clientesEncontrados = json.clientes;
    if (clientesEncontrados.length === 0) {
      definirEstadoBuscaCliente('Nenhum cliente encontrado. Preencha os dados abaixo para cadastrar um novo cliente.');
      return;
    }

    document.getElementById('resultadosBuscaCliente').innerHTML = clientesEncontrados.map((cliente, indice) => {
      const nome = escaparHtml(cliente.nome_completo);
      const whatsapp = formatarWhatsapp(cliente.whatsapp);
      const codigo = escaparHtml(cliente.codigo);
      return `<button type="button" data-cliente-indice="${indice}" aria-label="Selecionar cliente ${codigo}, ${nome}, WhatsApp ${escaparHtml(whatsapp)}">
        <span><span class="font-mono">${codigo}</span> · ${nome}</span><span>${escaparHtml(whatsapp)}</span>
      </button>`;
    }).join('');
    document.getElementById('resultadosBuscaCliente').hidden = false;
    document.getElementById('buscaClienteExistente').setAttribute('aria-expanded', 'true');
    definirEstadoBuscaCliente('');
  } catch (falha) {
    if (sequencia !== buscaClientesSequencia) return;
    const mensagem = falha instanceof TypeError
      ? 'Não foi possível conectar à busca de clientes. Verifique a conexão e tente novamente.'
      : (falha.message || 'Não foi possível buscar clientes. Tente novamente.');
    definirEstadoBuscaCliente(mensagem, true);
  }
}

function servicosMarcados() {
  return Array.from(document.querySelectorAll('#listaServicos input[data-servico-id]:checked'))
    .map(campo => Number(campo.value))
    .filter(id => Number.isSafeInteger(id) && id > 0);
}

function renderizarListaServicos(selecionados = []) {
  const selecionadosValidos = selecionados.map(Number).filter(Boolean);
  const lista = document.getElementById('listaServicos');
  const botao = document.getElementById('abrirSeletorServicos');
  const rotulo = document.getElementById('rotuloServicosSelecionados');
  lista.classList.add('hidden');
  botao.setAttribute('aria-expanded', 'false');
  botao.disabled = servicosDisponiveis.length === 0;
  if (!servicosDisponiveis.length) {
    rotulo.textContent = 'Nenhum serviço disponível';
    lista.innerHTML = '<p class="agenda-service-empty">Nenhum serviço disponível.</p>';
    return;
  }
  lista.innerHTML = '<p class="agenda-service-heading">Todos os serviços</p>' + servicosDisponiveis.map(servico => {
    const id = Number(servico.id);
    const inativo = servico.status !== 'ativo';
    const permiteInativo = inativo && selecionadosValidos.includes(id);
    const descricao = String(servico.descricao ?? '').trim();
    return `<label class="agenda-service-option${inativo && !permiteInativo ? ' is-disabled' : ''}">
      <input type="checkbox" data-servico-id value="${id}" ${selecionadosValidos.includes(id) ? 'checked' : ''} ${inativo && !permiteInativo ? 'disabled' : ''}>
      <span class="agenda-service-option__content">
        <span class="agenda-service-option__details">
          <span class="agenda-service-option__name">${escaparHtml(servico.nome)}${inativo ? ' (inativo)' : ''}</span>
          <span class="agenda-service-option__description">${descricao ? escaparHtml(descricao) : 'Sem descrição cadastrada.'}</span>
        </span>
        <span class="agenda-service-option__price">R$ ${Number(servico.preco).toFixed(2).replace('.', ',')}</span>
      </span>
    </label>`;
  }).join('');
  lista.onchange = () => {
    const escolhidos = servicosDisponiveis.filter(servico => servicosMarcados().includes(Number(servico.id)));
    rotulo.textContent = escolhidos.length === 0
      ? 'Selecione os serviços'
      : (escolhidos.length === 1 ? escolhidos[0].nome : `${escolhidos.length} serviços selecionados`);
    recalcularDuracaoEValor();
  };
  const escolhidos = servicosDisponiveis.filter(servico => selecionadosValidos.includes(Number(servico.id)));
  rotulo.textContent = escolhidos.length === 0
    ? 'Selecione os serviços'
    : (escolhidos.length === 1 ? escolhidos[0].nome : `${escolhidos.length} serviços selecionados`);
}

function fecharSeletorServicos(devolverFoco = false) {
  const botao = document.getElementById('abrirSeletorServicos');
  document.getElementById('listaServicos').classList.add('hidden');
  botao.setAttribute('aria-expanded', 'false');
  if (devolverFoco) botao.focus();
}

function duracaoEntreHorarios(inicio, fim) {
  const padraoHorario = /^([01][0-9]|2[0-3]):([0-5][0-9])$/;
  const inicioValido = inicio.match(padraoHorario);
  const fimValido = fim.match(padraoHorario);
  if (!inicioValido || !fimValido) return null;

  const inicioMinutos = Number(inicioValido[1]) * 60 + Number(inicioValido[2]);
  const fimMinutos = Number(fimValido[1]) * 60 + Number(fimValido[2]);
  const duracao = fimMinutos - inicioMinutos;
  return duracao > 0 ? duracao : null;
}

function calcularDuracaoServicosSelecionados() {
  const ids = new Set(servicosMarcados());
  return servicosDisponiveis
    .filter(servico => ids.has(Number(servico.id)))
    .reduce((soma, servico) => soma + Number(servico.duracao_min), 0);
}

function recalcularDuracaoEValor(forcarRecalculoFim = true) {
  const ids = new Set(servicosMarcados());
  const escolhidos = servicosDisponiveis.filter(servico => ids.has(Number(servico.id)));
  const duracaoServicos = calcularDuracaoServicosSelecionados();
  const duracaoHorario = !forcarRecalculoFim && horarioFinalManual
    ? duracaoEntreHorarios(
      document.getElementById('campoHoraInicio').value,
      document.getElementById('campoHoraFim').value
    )
    : null;
  const duracao = duracaoHorario ?? duracaoServicos;
  const valor = escolhidos.reduce((soma, servico) => soma + Number(servico.preco), 0);
  document.getElementById('campoDuracao').value = duracao || '';
  document.getElementById('campoValor').value = escolhidos.length ? valor.toFixed(2) : '';
  const exibido = document.getElementById('campoValorExibido');
  if (exibido) exibido.value = `R$ ${escolhidos.length ? valor.toFixed(2).replace('.', ',') : '0,00'}`;
  if (forcarRecalculoFim) horarioFinalManual = false;
  recalcularHoraFim(forcarRecalculoFim);
  if (!document.getElementById('painelHorariosDisponiveis').classList.contains('hidden')) {
    window.setTimeout(carregarHorariosDisponiveis, 0);
  }
}

function alternarCamposRecorrencia() {
  const campos = document.getElementById('recorrenciaCampos');
  campos.classList.toggle('hidden');
  if (!campos.classList.contains('hidden')) document.getElementById('campoRecorrencia').focus();
}

function alternarPagamento() {
  const area = document.getElementById('areaPagamentoAgendamento');
  area.classList.toggle('hidden');
  const conclui = document.getElementById('iniciarConclusaoAgendamento');
  if (conclui) conclui.classList.toggle('hidden', area.classList.contains('hidden'));
  if (!area.classList.contains('hidden')) {
    document.getElementById('campoFormaPagamento').focus();
  }
}

let carregamentoHorarios = 0;

async function carregarHorariosDisponiveis() {
  const painel = document.getElementById('painelHorariosDisponiveis');
  const data = document.getElementById('campoData').value;
  const profissionalId = document.getElementById('campoProfissional').value;
  const servicoIds = servicosMarcados();
  painel.classList.remove('hidden');
  document.getElementById('escolherHorario').textContent = 'Atualizar horários disponíveis';

  if (!data || !profissionalId || !servicoIds.length) {
    painel.innerHTML = '<p class="agenda-slot-empty">Selecione data, profissional e pelo menos um serviço.</p>';
    return;
  }

  const requisicao = ++carregamentoHorarios;
  painel.innerHTML = '<p class="agenda-slot-loading">Carregando horários livres...</p>';
  try {
    const params = new URLSearchParams({
      acao: 'horarios_disponiveis',
      data,
      profissional_id: profissionalId,
    });
    servicoIds.forEach(id => params.append('servico_ids[]', String(id)));
    if (agendamentoEmEdicaoId) params.set('ignorar_id', String(agendamentoEmEdicaoId));
    const resposta = await fetch(`${BASE}?${params}`);
    const json = await resposta.json();
    if (!resposta.ok || !json.ok) throw new Error(json.erro || 'Não foi possível carregar os horários disponíveis.');
    if (requisicao !== carregamentoHorarios) return;

    if (!Array.isArray(json.horarios) || json.horarios.length === 0) {
      painel.innerHTML = '<p class="agenda-slot-empty">Nenhum horário livre está disponível para esta data e duração.</p>';
      return;
    }

    painel.innerHTML = `<div class="agenda-slot-list" role="list" aria-label="Horários disponíveis">
      ${json.horarios.map(hora => `<button type="button" role="listitem" data-hora-livre="${escaparHtml(hora)}">${escaparHtml(hora)}</button>`).join('')}
    </div>`;
    painel.querySelectorAll('[data-hora-livre]').forEach(botao => {
      botao.addEventListener('click', () => {
        horarioFinalManual = false;
        document.getElementById('campoHoraInicio').value = botao.dataset.horaLivre;
        document.getElementById('campoDuracao').value = calcularDuracaoServicosSelecionados() || '';
        recalcularHoraFim(true);
        painel.classList.add('hidden');
        document.getElementById('escolherHorario').textContent = 'Mostrar horários disponíveis';
      });
    });
  } catch (falha) {
    if (requisicao === carregamentoHorarios) {
      painel.innerHTML = `<p class="agenda-slot-error">${escaparHtml(falha.message || 'Erro ao carregar os horários.')}</p>`;
    }
  }
}

function alternarHorariosDisponiveis() {
  const painel = document.getElementById('painelHorariosDisponiveis');
  if (!painel.classList.contains('hidden')) {
    painel.classList.add('hidden');
    document.getElementById('escolherHorario').textContent = 'Mostrar horários disponíveis';
    return;
  }
  carregarHorariosDisponiveis();
}

function recalcularHoraFim(forcarRecalculoFim = true) {
  if (horarioFinalManual && !forcarRecalculoFim) return;
  const inicio = document.getElementById('campoHoraInicio').value;
  const duracao = parseInt(document.getElementById('campoDuracao').value || '0', 10);
  if (!/^([01][0-9]|2[0-3]):[0-5][0-9]$/.test(inicio) || !duracao) return;
  const [h, m] = inicio.split(':').map(Number);
  const totalMin = h * 60 + m + duracao;
  const hFim = String(Math.floor(totalMin / 60)).padStart(2, '0');
  const mFim = String(totalMin % 60).padStart(2, '0');
  document.getElementById('campoHoraFim').value = `${hFim}:${mFim}`;
}

document.getElementById('campoHoraInicio').addEventListener('change', () => {
  horarioFinalManual = false;
  document.getElementById('campoDuracao').value = calcularDuracaoServicosSelecionados() || '';
  recalcularHoraFim(true);
});
const seletorServicos = document.getElementById('seletorServicos');
const abrirSeletorServicos = document.getElementById('abrirSeletorServicos');
abrirSeletorServicos.addEventListener('click', () => {
  const lista = document.getElementById('listaServicos');
  const abrir = lista.classList.contains('hidden');
  lista.classList.toggle('hidden', !abrir);
  abrirSeletorServicos.setAttribute('aria-expanded', String(abrir));
  if (abrir) lista.querySelector('input:not(:disabled)')?.focus();
});
document.addEventListener('pointerdown', event => {
  if (!seletorServicos.contains(event.target)) fecharSeletorServicos();
});
document.addEventListener('keydown', event => {
  if (event.key === 'Escape' && abrirSeletorServicos.getAttribute('aria-expanded') === 'true') {
    fecharSeletorServicos(true);
  }
});
function validarHorarioInicioFim() {
  const inicio = document.getElementById('campoHoraInicio').value;
  const fim = document.getElementById('campoHoraFim').value;
  if (!inicio || !fim) return true;
  const duracao = duracaoEntreHorarios(inicio, fim);
  if (duracao === null) {
    document.getElementById('modalErro').textContent = 'Informe os horários no formato de 24 horas (HH:MM).';
    if (/^([01][0-9]|2[0-3]):[0-5][0-9]$/.test(inicio) && /^([01][0-9]|2[0-3]):[0-5][0-9]$/.test(fim)) {
      document.getElementById('modalErro').textContent = 'O horário de término deve ser posterior ao horário de início.';
    }
    document.getElementById('modalErro').classList.remove('hidden');
    horarioFinalManual = false;
    return false;
  }
  horarioFinalManual = true;
  document.getElementById('modalErro').classList.add('hidden');
  return true;
}
function atualizarDuracaoDoHorario() {
  const inicio = document.getElementById('campoHoraInicio').value;
  const fim = document.getElementById('campoHoraFim').value;
  if (!inicio || !fim) {
    horarioFinalManual = false;
    document.getElementById('campoDuracao').value = '';
    return;
  }
  validarHorarioInicioFim();
  const duracao = duracaoEntreHorarios(inicio, fim);
  document.getElementById('campoDuracao').value = duracao ?? '';
}
document.getElementById('campoHoraInicio').addEventListener('input', validarHorarioInicioFim);
document.getElementById('campoHoraFim').addEventListener('input', atualizarDuracaoDoHorario);
document.getElementById('campoHoraFim').addEventListener('change', atualizarDuracaoDoHorario);
document.getElementById('campoData').addEventListener('change', () => {
  if (!document.getElementById('painelHorariosDisponiveis').classList.contains('hidden')) carregarHorariosDisponiveis();
});
document.getElementById('campoProfissional').addEventListener('change', () => {
  if (!document.getElementById('painelHorariosDisponiveis').classList.contains('hidden')) carregarHorariosDisponiveis();
});
document.getElementById('campoClienteWhatsapp').addEventListener('input', atualizarFormatoWhatsapp);
document.getElementById('campoClienteNome').addEventListener('input', invalidarClienteSelecionado);
document.getElementById('campoClienteWhatsapp').addEventListener('input', invalidarClienteSelecionado);
document.getElementById('buscaClienteExistente').addEventListener('input', agendarBuscaClientes);
document.getElementById('resultadosBuscaCliente').addEventListener('click', event => {
  const botao = event.target.closest('button[data-cliente-indice]');
  if (!botao) return;
  const cliente = clientesEncontrados[Number(botao.dataset.clienteIndice)];
  if (cliente) selecionarCliente(cliente);
});
document.getElementById('iniciarCancelamentoAgendamento').addEventListener('click', iniciarCancelamentoAgendamento);
document.getElementById('confirmarCancelamentoAgendamento').addEventListener('click', confirmarCancelamentoAgendamento);
document.getElementById('excluirAgendamento').addEventListener('click', excluirAgendamento);
document.getElementById('marcarAusenteAgendamento').addEventListener('click', marcarAusenteAgendamento);
<?php if ($tipoUsuario === 'owner'): ?>
document.getElementById('iniciarConclusaoAgendamento').addEventListener('click', iniciarConclusaoAgendamento);
document.getElementById('mostrarPagamento').addEventListener('click', alternarPagamento);
<?php endif; ?>
document.getElementById('campoRecorrencia').addEventListener('change', () => {
  document.getElementById('repetirAteCampo').classList.toggle('hidden', document.getElementById('campoRecorrencia').value === 'nenhuma');
});

function abrirModalNovo(horaSugerida, profissionalIdSugerido) {
  resetarBuscaClientes();
  agendamentoEmEdicaoId = 0;
  horarioFinalManual = false;
  document.getElementById('modalTitulo').textContent = 'Criar Agendamento';
  document.getElementById('botaoAgendar').textContent = 'Agendar';
  pagamentoRegistradoAgendamento = 0;
  document.getElementById('recorrenciaCampos').classList.add('hidden');
  document.getElementById('campoRecorrencia').value = 'nenhuma';
  document.getElementById('campoRepetirAte').value = '';
  document.getElementById('repetirAteCampo').classList.add('hidden');
  document.getElementById('campoObservacoes').value = '';
  document.getElementById('campoTipoAgendamento').value = 'agendamento';
  document.getElementById('areaPagamentoAgendamento').classList.add('hidden');
  document.getElementById('campoFormaPagamento').value = '';
  document.getElementById('campoValorRecebido').value = '';
  const campoEncaixe = document.getElementById('campoEncaixeForcado');
  if (campoEncaixe) campoEncaixe.checked = false;
  renderizarListaServicos();
  document.getElementById('campoData').value = document.getElementById('filtroData').value;
  document.getElementById('campoHoraInicio').value = horaSugerida || '';
  document.getElementById('campoClienteNome').value = '';
  document.getElementById('campoClienteWhatsapp').value = '';
  document.getElementById('campoClienteNascimento').value = '';
  document.getElementById('campoObservacoes').value = '';
  document.getElementById('iniciarCancelamentoAgendamento').classList.add('hidden');
  document.getElementById('marcarAusenteAgendamento').classList.add('hidden');
  document.getElementById('areaCancelamentoAgendamento').classList.add('hidden');
  document.getElementById('motivoCancelamentoAgendamento').value = '';
  document.getElementById('erroCancelamentoAgendamento').classList.add('hidden');
  document.getElementById('areaStatusAgendamento').classList.add('hidden');
  if (document.getElementById('areaInserirPagamento')) document.getElementById('areaInserirPagamento').classList.add('hidden');
  document.getElementById('erroStatusAgendamento').classList.add('hidden');
  document.getElementById('excluirAgendamento').classList.add('hidden');
  document.getElementById('erroExclusaoAgendamento').classList.add('hidden');
  if (profissionalIdSugerido) document.getElementById('campoProfissional').value = profissionalIdSugerido;
  recalcularDuracaoEValor();
  mostrarEtapaForm();
  document.getElementById('modalAgendamento').classList.remove('hidden');
  document.getElementById('modalAgendamento').classList.add('flex');
}

async function abrirModalEdicao(id) {
  resetarBuscaClientes();
  const res = await fetch(BASE + '?acao=detalhe&id=' + id);
  const json = await res.json();
  if (!json.ok) return alert('Agendamento não encontrado.');
  const ag = json.agendamento;

  agendamentoEmEdicaoId = ag.id;
  document.getElementById('modalTitulo').textContent = `Editar Agendamento`;
  document.getElementById('botaoAgendar').textContent = 'Salvar';
  const observacoes = String(ag.observacoes || '').trim();
  document.getElementById('campoObservacoes').value = observacoes;
  document.getElementById('iniciarCancelamentoAgendamento').classList.toggle('hidden', ag.status !== 'agendado');
  document.getElementById('marcarAusenteAgendamento').classList.toggle('hidden', ag.status !== 'agendado');
  document.getElementById('areaStatusAgendamento').classList.remove('hidden');
  document.getElementById('statusAtualAgendamento').textContent = nomeStatusAgendamento(ag);
  document.getElementById('erroStatusAgendamento').classList.add('hidden');
  if (document.getElementById('areaInserirPagamento')) {
    document.getElementById('areaInserirPagamento').classList.toggle('hidden', ag.status === 'cancelado');
  }
  document.getElementById('areaPagamentoAgendamento').classList.add('hidden');
  pagamentoRegistradoAgendamento = Number(ag.pagamentos_quantidade || 0) > 0 ? 1 : 0;
  if (document.getElementById('iniciarConclusaoAgendamento')) {
    document.getElementById('iniciarConclusaoAgendamento').classList.add('hidden');
  }
  document.getElementById('campoFormaPagamento').value = '';
  document.getElementById('campoValorRecebido').value = '';
  document.getElementById('areaCancelamentoAgendamento').classList.add('hidden');
  document.getElementById('motivoCancelamentoAgendamento').value = '';
  document.getElementById('erroCancelamentoAgendamento').classList.add('hidden');
  document.getElementById('excluirAgendamento').classList.remove('hidden');
  document.getElementById('erroExclusaoAgendamento').classList.add('hidden');
  document.getElementById('recorrenciaCampos').classList.add('hidden');
  const campoEncaixe = document.getElementById('campoEncaixeForcado');
  if (campoEncaixe) campoEncaixe.checked = Number(ag.encaixe_forcado) === 1;
  document.getElementById('campoTipoAgendamento').value = ag.tipo_agendamento || (Number(ag.encaixe_forcado) === 1 ? 'encaixe' : 'agendamento');
  renderizarListaServicos((ag.servico_ids || [ag.servico_id]).map(Number));
  document.getElementById('campoProfissional').value = ag.profissional_id;
  document.getElementById('campoData').value = ag.data_atendimento;
  document.getElementById('campoHoraInicio').value = ag.hora_inicio;
  document.getElementById('campoHoraFim').value = ag.hora_fim;
  horarioFinalManual = true;
  recalcularDuracaoEValor(false);
  selecionarCliente({
    id: ag.cliente_id,
    codigo: ag.cliente_codigo,
    nome_completo: ag.cliente_nome,
    whatsapp: ag.cliente_whatsapp,
    data_nascimento: ag.cliente_nascimento,
  });

  mostrarEtapaForm();
  document.getElementById('modalAgendamento').classList.remove('hidden');
  document.getElementById('modalAgendamento').classList.add('flex');
}

function calcularDuracaoMin(inicio, fim) {
  const [h1, m1] = inicio.split(':').map(Number);
  const [h2, m2] = fim.split(':').map(Number);
  return (h2 * 60 + m2) - (h1 * 60 + m1);
}

function fecharModal() {
  resetarBuscaClientes();
  document.getElementById('modalAgendamento').classList.add('hidden');
  document.getElementById('modalAgendamento').classList.remove('flex');
}

function iniciarCancelamentoAgendamento() {
  document.getElementById('areaCancelamentoAgendamento').classList.remove('hidden');
  document.getElementById('erroCancelamentoAgendamento').classList.add('hidden');
  document.getElementById('motivoCancelamentoAgendamento').focus();
}

function iniciarConclusaoAgendamento() {
  concluirAgendamento();
}

async function marcarAusenteAgendamento() {
  if (!agendamentoEmEdicaoId || !window.confirm('Marcar este atendimento como Ausente? Essa alteração não poderá ser desfeita.')) return;
  const erro = document.getElementById('erroStatusAgendamento');
  const botao = document.getElementById('marcarAusenteAgendamento');
  botao.disabled = true;
  erro.classList.add('hidden');
  try {
    const body = new URLSearchParams({
      acao: 'atualizar_status',
      id: String(agendamentoEmEdicaoId),
      status: 'no_show',
      csrf_token: csrfToken,
    });
    const resposta = await fetch(BASE, { method: 'POST', body });
    const json = await resposta.json();
    if (!resposta.ok || !json.ok) throw new Error(json.erro || 'Não foi possível alterar o status.');
    fecharModal();
    await carregarAgenda();
    window.alert(json.mensagem || 'Agendamento marcado como ausente.');
  } catch (falha) {
    erro.textContent = falha.message || 'Falha ao alterar o status do agendamento.';
    erro.classList.remove('hidden');
  } finally {
    botao.disabled = false;
  }
}

async function concluirAgendamento() {
  if (!agendamentoEmEdicaoId) return;
  const erro = document.getElementById('erroStatusAgendamento');
  const botao = document.getElementById('iniciarConclusaoAgendamento');
  botao.disabled = true;
  erro.classList.add('hidden');
  try {
    const formaPagamento = document.getElementById('campoFormaPagamento').value;
    const valorRecebido = Number(document.getElementById('campoValorRecebido').value);
    const body = new URLSearchParams({
      acao: 'concluir',
      id: String(agendamentoEmEdicaoId),
      csrf_token: csrfToken,
    });
    if (!pagamentoRegistradoAgendamento) {
      if (!formaPagamento || !Number.isFinite(valorRecebido) || valorRecebido <= 0) {
        throw new Error('Informe o pagamento antes de concluir o atendimento.');
      }
      body.set('forma_pagamento', formaPagamento);
      body.set('valor_recebido', valorRecebido.toFixed(2));
    }
    const resposta = await fetch(BASE, { method: 'POST', body });
    const json = await resposta.json();
    if (!resposta.ok || !json.ok) throw new Error(json.erro || 'Não foi possível concluir o atendimento.');
    fecharModal();
    await carregarAgenda();
    window.alert(json.mensagem || 'Atendimento concluído.');
  } catch (falha) {
    erro.textContent = falha.message || 'Falha ao concluir o atendimento.';
    erro.classList.remove('hidden');
  } finally {
    botao.disabled = false;
  }
}

async function confirmarCancelamentoAgendamento() {
  const motivo = document.getElementById('motivoCancelamentoAgendamento').value.trim();
  const erro = document.getElementById('erroCancelamentoAgendamento');
  const botao = document.getElementById('confirmarCancelamentoAgendamento');
  if (!agendamentoEmEdicaoId || motivo === '') {
    erro.textContent = 'Informe o motivo do cancelamento.';
    erro.classList.remove('hidden');
    return;
  }

  botao.disabled = true;
  try {
    const body = new URLSearchParams({
      acao: 'cancelar',
      id: String(agendamentoEmEdicaoId),
      motivo,
      csrf_token: csrfToken,
    });
    const resposta = await fetch(BASE, { method: 'POST', body });
    const json = await resposta.json();
    if (!resposta.ok || !json.ok) throw new Error(json.erro || 'Não foi possível cancelar o agendamento.');
    fecharModal();
    await carregarAgenda();
  } catch (falha) {
    erro.textContent = falha.message || 'Falha ao cancelar o agendamento.';
    erro.classList.remove('hidden');
  } finally {
    botao.disabled = false;
  }
}

async function excluirAgendamento() {
  if (!agendamentoEmEdicaoId) return;
  const cliente = document.getElementById('campoClienteNome').value.trim();
  const data = formatarDataBR(document.getElementById('campoData').value);
  const hora = document.getElementById('campoHoraInicio').value;
  const confirmado = window.confirm(
    `Excluir permanentemente o agendamento de ${cliente} em ${data} às ${hora}?\n\nItens de comanda associados serão preservados e desvinculados do agendamento; pagamentos continuarão vinculados às comandas. Esta ação não pode ser desfeita.`
  );
  if (!confirmado) return;

  const erro = document.getElementById('erroExclusaoAgendamento');
  const botao = document.getElementById('excluirAgendamento');
  botao.disabled = true;
  try {
    const body = new URLSearchParams({
      acao: 'excluir',
      id: String(agendamentoEmEdicaoId),
      csrf_token: csrfToken,
    });
    const resposta = await fetch(BASE, { method: 'POST', body });
    const json = await resposta.json();
    if (!resposta.ok || !json.ok) throw new Error(json.erro || 'Não foi possível excluir o agendamento.');
    fecharModal();
    await carregarAgenda();
  } catch (falha) {
    erro.textContent = falha.message || 'Falha ao excluir o agendamento.';
    erro.classList.remove('hidden');
  } finally {
    botao.disabled = false;
  }
}

function mostrarEtapaForm() {
  document.getElementById('modalEtapaForm').classList.remove('hidden');
  document.getElementById('modalEtapaConfirmacao').classList.add('hidden');
  document.getElementById('modalErro').classList.add('hidden');
}

function irParaConfirmacao() {
  const idsServicos = servicosMarcados();
  const profissionalId = document.getElementById('campoProfissional').value;
  const data = document.getElementById('campoData').value;
  const horaInicio = document.getElementById('campoHoraInicio').value;
  const horaFim = document.getElementById('campoHoraFim').value;
  const valor = document.getElementById('campoValor').value;
  const clienteNome = document.getElementById('campoClienteNome').value.trim();
  const clienteWhatsapp = document.getElementById('campoClienteWhatsapp').value.trim();
  const clienteNascimento = document.getElementById('campoClienteNascimento').value;
  const clienteId = document.getElementById('campoClienteId').value;
  const hojeIso = dataIso(new Date());
  const padraoHorario = /^([01][0-9]|2[0-3]):[0-5][0-9]$/;

  const frequencia = document.getElementById('campoRecorrencia').value;
  const repetirAte = document.getElementById('campoRepetirAte').value;
  if (!idsServicos.length || !profissionalId || !data || !horaInicio || !horaFim
      || !padraoHorario.test(horaInicio) || !padraoHorario.test(horaFim) || horaFim <= horaInicio || !valor
      || !clienteNome || !clienteWhatsapp
      || (clienteId !== '0' && (!/^\d+$/.test(clienteId) || Number(clienteId) < 1))
      || (clienteNascimento && (Number.isNaN(Date.parse(clienteNascimento)) || clienteNascimento > hojeIso))) {
    const erro = document.getElementById('modalErro');
    erro.textContent = !padraoHorario.test(horaInicio) || !padraoHorario.test(horaFim)
      ? 'Informe os horários no formato de 24 horas (HH:MM).'
      : (!horaFim || horaFim <= horaInicio
        ? 'O horário de término deve ser posterior ao horário de início.'
        : (clienteNascimento && clienteNascimento > hojeIso
          ? 'A data de nascimento não pode ser futura.'
          : 'Preencha todos os campos obrigatórios e confira a data de nascimento.'));
    erro.classList.remove('hidden');
    return;
  }
  if (frequencia !== 'nenhuma' && (!repetirAte || repetirAte <= data)) {
    const erro = document.getElementById('modalErro');
    erro.textContent = 'Informe uma data final posterior à data do primeiro agendamento.';
    erro.classList.remove('hidden');
    return;
  }

  const nomesServicos = servicosDisponiveis
    .filter(servico => idsServicos.includes(Number(servico.id)))
    .map(servico => servico.nome)
    .join(' + ');
  const profNome = document.getElementById('campoProfissional').selectedOptions[0].textContent;

  document.getElementById('resumoServico').textContent = nomesServicos;
  document.getElementById('resumoCliente').textContent = clienteNome;
  document.getElementById('resumoProfissional').textContent = profNome;
  document.getElementById('resumoData').textContent = formatarDataBR(data);
  document.getElementById('resumoHorario').textContent = `${horaInicio} às ${horaFim}`;
  document.getElementById('resumoValor').textContent = 'R$ ' + parseFloat(valor).toFixed(2).replace('.', ',');
  document.getElementById('resumoRecorrenciaLinha').classList.toggle('hidden', frequencia === 'nenhuma');
  document.getElementById('resumoRecorrencia').textContent = frequencia === 'nenhuma'
    ? ''
    : `${document.getElementById('campoRecorrencia').selectedOptions[0].textContent}, até ${formatarDataBR(repetirAte)}`;
  const linhaEncaixe = document.getElementById('resumoEncaixeLinha');
  const campoEncaixe = document.getElementById('campoEncaixeForcado');
  if (linhaEncaixe) linhaEncaixe.classList.toggle('hidden', !campoEncaixe || !campoEncaixe.checked);

  document.getElementById('modalEtapaForm').classList.add('hidden');
  document.getElementById('modalEtapaConfirmacao').classList.remove('hidden');
}

function voltarParaForm() {
  mostrarEtapaForm();
}

function formatarDataBR(data) {
  const [ano, mes, dia] = data.split('-');
  return `${dia}/${mes}/${ano}`;
}

async function confirmarSalvar() {
  const ids = servicosMarcados();
  const nomeCliente = document.getElementById('campoClienteNome').value.trim();
  const whatsappCliente = document.getElementById('campoClienteWhatsapp').value.trim();
  const data = document.getElementById('campoData').value;
  const hora = document.getElementById('campoHoraInicio').value;
  const horaFim = document.getElementById('campoHoraFim').value;
  const frequencia = document.getElementById('campoRecorrencia').value;
  const repetirAte = document.getElementById('campoRepetirAte').value;
  const padraoHorario = /^([01][0-9]|2[0-3]):[0-5][0-9]$/;
  if (!padraoHorario.test(hora) || !padraoHorario.test(horaFim) || !ids.length || !nomeCliente || !whatsappCliente || !data || horaFim <= hora
      || (frequencia !== 'nenhuma' && (!repetirAte || repetirAte <= data))) {
    const erro = document.getElementById('modalErro');
    erro.textContent = !padraoHorario.test(hora) || !padraoHorario.test(horaFim)
      ? 'Informe os horários no formato de 24 horas (HH:MM).'
      : (horaFim <= hora
        ? 'O horário de término deve ser posterior ao horário de início.'
        : 'Preencha os campos obrigatórios e confira a recorrência.');
    erro.classList.remove('hidden');
    return;
  }
  const body = new URLSearchParams({
    acao: 'salvar',
    id: agendamentoEmEdicaoId,
    tipo_agendamento: document.getElementById('campoTipoAgendamento').value,
    profissional_id: document.getElementById('campoProfissional').value,
    cliente_id: document.getElementById('campoClienteId').value,
    data_atendimento: document.getElementById('campoData').value,
    hora_inicio: document.getElementById('campoHoraInicio').value,
    hora_fim: document.getElementById('campoHoraFim').value,
    cliente_nome: document.getElementById('campoClienteNome').value.trim(),
    cliente_whatsapp: document.getElementById('campoClienteWhatsapp').value.trim(),
    cliente_nascimento: document.getElementById('campoClienteNascimento').value,
    observacoes: document.getElementById('campoObservacoes').value.trim(),
    csrf_token: csrfToken,
  });
  servicosMarcados().forEach(id => body.append('servico_ids[]', String(id)));
  body.set('recorrencia', document.getElementById('campoRecorrencia').value);
  body.set('repetir_ate', document.getElementById('campoRepetirAte').value);
  const campoEncaixe = document.getElementById('campoEncaixeForcado');
  if (campoEncaixe && campoEncaixe.checked) body.set('encaixe_forcado', '1');

  const botaoSalvar = document.getElementById('botaoAgendar');
  const textoBotao = botaoSalvar.textContent;
  botaoSalvar.disabled = true;
  botaoSalvar.textContent = 'Salvando...';
  const erro = document.getElementById('modalErro');
  erro.classList.add('hidden');
  try {
    const res = await fetch(BASE, { method: 'POST', body });
    const json = await res.json();
    if (!res.ok || !json.ok) throw new Error(json.erro || 'Não foi possível salvar o agendamento.');
    fecharModal();
    carregarAgenda();
  } catch (falha) {
    erro.textContent = falha.message || 'Falha ao salvar o agendamento.';
    erro.classList.remove('hidden');
  } finally {
    botaoSalvar.disabled = false;
    botaoSalvar.textContent = textoBotao;
  }
}

function dataLocal(iso) {
  const [ano, mes, dia] = iso.split('-').map(Number);
  return new Date(ano, mes - 1, dia);
}

function dataIso(data) {
  return `${data.getFullYear()}-${String(data.getMonth() + 1).padStart(2, '0')}-${String(data.getDate()).padStart(2, '0')}`;
}

function somarDias(data, quantidade) {
  const resultado = new Date(data);
  resultado.setDate(resultado.getDate() + quantidade);
  return resultado;
}

function moverMes(data, quantidade) {
  const dia = data.getDate();
  const resultado = new Date(data.getFullYear(), data.getMonth() + quantidade, 1);
  const ultimoDia = new Date(resultado.getFullYear(), resultado.getMonth() + 1, 0).getDate();
  resultado.setDate(Math.min(dia, ultimoDia));
  return resultado;
}

function periodoAtual() {
  const selecionada = dataLocal(document.getElementById('filtroData').value);
  if (modoAgenda === 'day') return { inicio: selecionada, fim: somarDias(selecionada, 1) };
  if (modoAgenda === 'week') {
    const inicio = somarDias(selecionada, -selecionada.getDay());
    return { inicio, fim: somarDias(inicio, 7) };
  }
  const inicio = new Date(selecionada.getFullYear(), selecionada.getMonth(), 1);
  return { inicio, fim: new Date(selecionada.getFullYear(), selecionada.getMonth() + 1, 1) };
}

function textoData(data, opcoes) {
  return new Intl.DateTimeFormat('pt-BR', opcoes).format(data);
}

function atualizarTituloPeriodo() {
  const { inicio, fim } = periodoAtual();
  let titulo;
  if (modoAgenda === 'day') {
    const mes = textoData(inicio, { month: 'short' }).replace(/\./g, '');
    titulo = `${String(inicio.getDate()).padStart(2, '0')} ${mes.charAt(0).toLocaleUpperCase('pt-BR') + mes.slice(1)} ${inicio.getFullYear()}`;
  } else if (modoAgenda === 'week') {
    titulo = `${textoData(inicio, { day: 'numeric', month: 'short' })} – ${textoData(somarDias(fim, -1), { day: 'numeric', month: 'short', year: 'numeric' })}`;
  } else {
    titulo = textoData(inicio, { month: 'long', year: 'numeric' });
  }
  const tituloElemento = document.getElementById('tituloPeriodo');
  tituloElemento.textContent = titulo;
  tituloElemento.classList.toggle('is-date-only', modoAgenda === 'day');
  document.getElementById('labelModoPeriodo').textContent = { day: 'Dia', week: 'Semana', month: 'Mês' }[modoAgenda];
}

function renderizarMiniCalendario() {
  const selecionada = dataLocal(document.getElementById('filtroData').value);
  const diasNoMes = new Date(selecionada.getFullYear(), selecionada.getMonth() + 1, 0).getDate();
  const mesAtual = new Date(selecionada.getFullYear(), selecionada.getMonth(), 1);
  const diaHoje = dataIso(new Date());
  document.getElementById('mesReferencia').textContent = textoData(mesAtual, { month: 'long', year: 'numeric' });
  let html = '';
  for (let dia = 1; dia <= diasNoMes; dia++) {
    const iso = dataIso(new Date(selecionada.getFullYear(), selecionada.getMonth(), dia));
    const ativo = iso === document.getElementById('filtroData').value;
    const dataDia = new Date(selecionada.getFullYear(), selecionada.getMonth(), dia);
    const nomeDia = textoData(dataDia, { weekday: 'short' }).replace('.', '');
    const nomeCompleto = textoData(dataDia, { weekday: 'long', day: 'numeric', month: 'long' });
    html += `<button type="button" data-mini-date="${iso}" class="agenda-date-choice${ativo ? ' is-selected' : ''}${iso === diaHoje ? ' is-today' : ''}" aria-label="${escaparHtml(nomeCompleto)}" aria-pressed="${ativo}">
      <span>${escaparHtml(nomeDia)}</span><strong>${dia}</strong>
    </button>`;
  }
  const faixa = document.getElementById('miniCalendario');
  faixa.innerHTML = html;
  const dataAtiva = faixa.querySelector('.agenda-date-choice.is-selected');
  if (dataAtiva) {
    const deslocamentoAtivo = dataAtiva.getBoundingClientRect().left - faixa.getBoundingClientRect().left;
    faixa.scrollLeft = Math.max(0, faixa.scrollLeft + deslocamentoAtivo - (faixa.clientWidth - dataAtiva.offsetWidth) / 2);
  }
  faixa.querySelectorAll('[data-mini-date]').forEach(botao => {
    botao.addEventListener('click', () => {
      document.getElementById('filtroData').value = botao.dataset.miniDate;
      carregarAgenda();
    });
  });
}

function renderizarFiltrosProfissionais() {
  const profissionais = profissionaisDisponiveis;
  const container = document.getElementById('filtrosProfissionais');
  container.innerHTML = profissionais.length ? profissionais.map(p => `
    <label class="flex cursor-pointer items-center gap-2 rounded px-1 py-1 hover:bg-gray-50">
      <input type="checkbox" data-profissional="${Number(p.id)}" ${profissionaisSelecionados.has(Number(p.id)) ? 'checked' : ''}>
      <span class="h-3 w-3 rounded-sm" style="background-color:${/^#[0-9a-f]{6}$/i.test(p.cor_agenda || '') ? p.cor_agenda : '#0369a1'}"></span>
      <span>${escaparHtml(p.nome)}</span>
    </label>
  `).join('') : '<p class="text-xs text-gray-400">Nenhum profissional disponível.</p>';
  container.querySelectorAll('[data-profissional]').forEach(checkbox => {
    checkbox.addEventListener('change', () => {
      const id = Number(checkbox.dataset.profissional);
      if (checkbox.checked) profissionaisSelecionados.add(id);
      else profissionaisSelecionados.delete(id);
      document.getElementById('contadorProfissionais').textContent = `${profissionaisSelecionados.size}/${profissionaisDisponiveis.length}`;
      renderizarAgenda();
    });
  });
  document.getElementById('contadorProfissionais').textContent = `${profissionaisSelecionados.size}/${profissionaisDisponiveis.length}`;

  preencherProfissionaisBloqueio();
}

function preencherProfissionaisBloqueio() {
  const bloqueioSelect = document.getElementById('bloqueioProfissional');
  const permitidos = profissionaisDisponiveis.filter(p => podeGerenciarTudo || Number(p.id) === Number(meuProfissionalId));
  bloqueioSelect.innerHTML = (podeGerenciarTudo ? '<option value="0">Todos os profissionais</option>' : '')
    + permitidos.map(p => `<option value="${Number(p.id)}">${escaparHtml(p.nome)}</option>`).join('');
}

function podeGerenciarBloqueio(bloqueio) {
  return podeGerenciarTudo || (bloqueio.profissional_id !== null && Number(bloqueio.profissional_id) === Number(meuProfissionalId));
}

function botaoBloqueio(bloqueio, classes, texto, estilo = '') {
  const titulo = escaparHtml(bloqueio.motivo || 'Horário bloqueado');
  if (!podeGerenciarBloqueio(bloqueio)) {
    return `<span title="${titulo}" class="${classes}"${estilo}>${texto}</span>`;
  }
  return `<button type="button" data-bloqueio-id="${Number(bloqueio.id)}" title="${titulo}" aria-label="${escaparHtml(`Editar bloqueio: ${bloqueio.motivo || 'Horário bloqueado'}`)}" class="${classes} agenda-block-edit"${estilo}>${texto}</button>`;
}

function eventosFiltrados() {
  const termo = document.getElementById('buscaAgenda').value.trim().toLocaleLowerCase('pt-BR');
  return agendamentosAtuais.filter(a =>
    profissionaisSelecionados.has(Number(a.profissional_id))
    && `${a.cliente_nome} ${a.cliente_whatsapp} ${a.servico_nome} ${a.profissional_nome}`.toLocaleLowerCase('pt-BR').includes(termo)
  );
}

function colorProfissional(id) {
  const profissional = profissionaisDisponiveis.find(p => Number(p.id) === Number(id));
  return profissional && /^#[0-9a-f]{6}$/i.test(profissional.cor_agenda || '') ? profissional.cor_agenda : '#0f8b80';
}

function classeStatusAgendamento(agendamento) {
  if (agendamento.status === 'concluido') return 'agenda-appointment--done';
  if (agendamento.status === 'no_show') return 'agenda-appointment--absent';
  if (agendamento.status === 'cancelado') return 'agenda-appointment--cancelled';
  return 'agenda-appointment--scheduled';
}

function nomeStatusAgendamento(agendamento) {
  if (agendamento.status === 'concluido') return 'Concluído';
  if (agendamento.status === 'no_show') return 'Ausente';
  if (agendamento.status === 'cancelado') return 'Cancelado';
  return 'Agendado';
}

function linkWhatsAppAgendamento(agendamento, compacto = false) {
  const numero = String(agendamento.cliente_whatsapp || '').replace(/\D/g, '');
  const telefone = numero.length === 10 || numero.length === 11 ? `55${numero}` : numero;
  if (!telefone) return '';

  const data = formatarDataBR(String(agendamento.data_atendimento || ''));
  const mensagem = `Olá, ${agendamento.cliente_nome}! Passando para confirmar seu agendamento de ${agendamento.servico_nome} para ${data} às ${agendamento.hora_inicio}.`;
  const label = `Abrir WhatsApp para confirmar o agendamento ${agendamento.codigo} com ${agendamento.cliente_nome}`;
  const classe = compacto ? ' agenda-month-whatsapp' : ' agenda-appointment__whatsapp';
  return `<a class="${classe.trim()}" href="https://wa.me/${telefone}?text=${encodeURIComponent(mensagem)}" target="_blank" rel="noopener noreferrer" aria-label="${escaparHtml(label)}" title="Confirmar pelo WhatsApp">
    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20.5 11.7a8.6 8.6 0 0 1-12.7 7.5L3 20.5l1.3-4.6A8.6 8.6 0 1 1 20.5 11.7Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M8.2 7.8c.2-.4.4-.4.7-.4h.5c.2 0 .4.1.5.4l.7 1.7c.1.2 0 .4-.1.6l-.5.6c-.2.2-.2.4 0 .6.5.8 1.1 1.4 1.9 1.9.2.1.4.1.6-.1l.7-.8c.2-.2.4-.2.6-.1l1.6.8c.3.1.4.3.3.6-.1.5-.3 1-.7 1.3-.4.4-1 .6-1.6.5-1.2-.2-2.7-1-4-2.3-1.2-1.2-2.1-2.8-2.2-3.9-.1-.6.2-1.1.6-1.4Z" fill="currentColor"/></svg>
  </a>`;
}

function cartaoAgendamento(agendamento, compacto) {
  const cor = colorProfissional(agendamento.profissional_id);
  const resumo = compacto
    ? `${agendamento.hora_inicio} · ${agendamento.cliente_nome}`
    : `${agendamento.hora_inicio} ${agendamento.cliente_nome} · ${agendamento.servico_nome}`;
  const encaixe = agendamento.tipo_agendamento === 'encaixe' || Number(agendamento.encaixe_forcado) === 1;
  const status = nomeStatusAgendamento(agendamento);
  return `<div class="agenda-appointment-wrap" style="--agenda-professional-color:${cor}">
    <button type="button" onclick="abrirModalEdicao(${Number(agendamento.id)})" aria-label="${escaparHtml(`Agendamento ${agendamento.codigo}, ${agendamento.hora_inicio}–${agendamento.hora_fim}, ${agendamento.cliente_nome}, ${agendamento.servico_nome}, ${status}${encaixe ? ', encaixe' : ''}`)}" title="${escaparHtml(`Agendamento ${agendamento.codigo} · ${agendamento.hora_inicio}–${agendamento.hora_fim} · ${agendamento.cliente_nome} · ${agendamento.servico_nome} · ${agendamento.profissional_nome} · ${status}${encaixe ? ' · Encaixe' : ''}`)}" class="agenda-appointment ${classeStatusAgendamento(agendamento)}${encaixe ? ' is-encaixe' : ''}">
      <span class="agenda-appointment__heading"><span class="agenda-appointment__title">${escaparHtml(resumo)}</span><span class="agenda-appointment__meta"><span class="agenda-appointment__code">${escaparHtml(agendamento.codigo)}</span>${encaixe ? '<span class="agenda-appointment__encaixe">Encaixe</span>' : ''}</span></span>
      ${compacto ? '' : `<span class="block truncate">${escaparHtml(agendamento.profissional_nome)}</span><span class="block truncate">${escaparHtml(agendamento.servico_nome)}</span>`}
    </button>
    ${linkWhatsAppAgendamento(agendamento)}
  </div>`;
}

function renderizarDia() {
  const eventos = eventosFiltrados();
  const data = document.getElementById('filtroData').value;
  const inicioMinutos = eventos.map(a => Number(a.hora_inicio.slice(0, 2)) * 60 + Number(a.hora_inicio.slice(3, 5)));
  const fimMinutos = eventos.map(a => Number(a.hora_fim.slice(0, 2)) * 60 + Number(a.hora_fim.slice(3, 5)));
  const bloqueiosDia = bloqueiosAtuais.filter(b => b.data_hora_inicio.slice(0, 10) === data);
  const minutosBloqueados = bloqueiosDia.flatMap(b => [
    Number(String(b.data_hora_inicio).slice(11, 13)) * 60 + Number(String(b.data_hora_inicio).slice(14, 16)),
    Number(String(b.data_hora_fim).slice(11, 13)) * 60 + Number(String(b.data_hora_fim).slice(14, 16)),
  ]);
  const horaInicial = Math.min(8, ...inicioMinutos.concat(minutosBloqueados).map(m => Math.floor(m / 60)));
  const horaFinal = Math.max(20, ...fimMinutos.concat(minutosBloqueados).map(m => Math.ceil(m / 60)));
  const pixelsPorHora = 68;
  const altura = Math.max(600, (horaFinal - horaInicial) * pixelsPorHora);
  const profissionais = profissionaisDisponiveis.filter(p => profissionaisSelecionados.has(Number(p.id)));
  const horas = Array.from({ length: horaFinal - horaInicial + 1 }, (_, i) => horaInicial + i);
  const passoMinutos = intervalosSlot.includes(Number(intervaloAgenda)) ? Number(intervaloAgenda) : 30;
  const quantidadeSlots = Math.floor((horaFinal - horaInicial) * 60 / passoMinutos);

  if (!profissionais.length) {
    document.getElementById('gradeHorarios').innerHTML = '<p class="p-8 text-center text-sm text-gray-500">Selecione ao menos um profissional para visualizar a agenda.</p>';
    return;
  }

  const colunas = `64px repeat(${profissionais.length}, minmax(190px, 1fr))`;
  const cabecalho = `<div class="agenda-day-header sticky top-0 z-10 grid border-b bg-white" style="grid-template-columns:${colunas}">
    <div class="border-r p-2 text-xs text-gray-400">${eventos.length} atend.</div>
    ${profissionais.map(p => `<div class="border-r p-2 text-center"><span class="mx-auto mb-1 block h-3 w-3 rounded-full" style="background-color:${colorProfissional(p.id)}"></span><span class="text-xs font-semibold">${escaparHtml(p.nome)}</span></div>`).join('')}
  </div>`;
  const colunasProfissionais = profissionais.map(profissional => {
      const eventosProfissional = eventos.filter(a => Number(a.profissional_id) === Number(profissional.id));
      const bloqueiosProfissional = bloqueiosDia.filter(b => !b.profissional_id || Number(b.profissional_id) === Number(profissional.id));
      const eventosHtml = eventosProfissional.map(a => {
        const [hora, minuto] = a.hora_inicio.split(':').map(Number);
        const [fimHora, fimMinuto] = a.hora_fim.split(':').map(Number);
        const top = ((hora * 60 + minuto) - horaInicial * 60) * pixelsPorHora / 60;
        const alturaEvento = Math.max(34, ((fimHora * 60 + fimMinuto) - (hora * 60 + minuto)) * pixelsPorHora / 60);
        return `<div class="absolute left-1 right-1 z-[2]" style="top:${top}px;height:${alturaEvento}px">${cartaoAgendamento(a, false)}</div>`;
      }).join('');
      const bloqueiosHtml = bloqueiosProfissional.map(b => {
        const inicio = new Date(String(b.data_hora_inicio).replace(' ', 'T'));
        const fim = new Date(String(b.data_hora_fim).replace(' ', 'T'));
        const top = ((inicio.getHours() * 60 + inicio.getMinutes()) - horaInicial * 60) * pixelsPorHora / 60;
        const alturaBloqueio = Math.max(26, ((fim.getHours() * 60 + fim.getMinutes()) - (inicio.getHours() * 60 + inicio.getMinutes())) * pixelsPorHora / 60);
        return botaoBloqueio(b, 'calendar-blocked absolute left-1 right-1 z-[1] overflow-hidden rounded-md p-2 text-[11px]', `${escaparHtml(String(b.data_hora_inicio).slice(11, 16))}–${escaparHtml(String(b.data_hora_fim).slice(11, 16))} Bloqueado${b.motivo ? ` · ${escaparHtml(b.motivo)}` : ''}`, ` style="top:${top}px;height:${alturaBloqueio}px"`);
      }).join('');
      return `<div data-calendar-prof="${Number(profissional.id)}" class="agenda-day-professional-column relative border-r bg-white" style="--agenda-column-height:${altura}px;height:${altura}px">
        <div class="agenda-day-professional-name"><span class="agenda-day-professional-dot" style="background-color:${colorProfissional(profissional.id)}"></span>${escaparHtml(profissional.nome)}</div>
        <div class="agenda-day-mobile-hours" aria-hidden="true">${horas.map(hora => `<span class="agenda-day-mobile-hour" style="top:${(hora - horaInicial) * pixelsPorHora}px">${String(hora).padStart(2, '0')}:00</span>`).join('')}</div>
        ${Array.from({ length: quantidadeSlots + 1 }, (_, indice) => {
          const minutos = indice * passoMinutos;
          const horaCheia = minutos % 60 === 0;
          return `<div class="agenda-slot-line${horaCheia ? ' agenda-slot-line--hour' : ''}" style="top:${minutos * pixelsPorHora / 60}px"></div>`;
        }).join('')}
        ${eventosHtml}${bloqueiosHtml}
      </div>`;
    }).join('');
  const corpo = `<div class="agenda-day-grid relative grid" style="grid-template-columns:${colunas};height:${altura}px">
    <div class="agenda-day-time-column relative border-r bg-white">${horas.map(hora => `<span class="absolute right-2 -translate-y-1/2 text-[11px] text-gray-500" style="top:${(hora - horaInicial) * pixelsPorHora}px">${String(hora).padStart(2, '0')}:00</span>`).join('')}</div>
    ${colunasProfissionais}
  </div>`;
  const container = document.getElementById('gradeHorarios');
  container.innerHTML = `<div class="agenda-day-scroll overflow-auto"><div class="min-w-max">${cabecalho}${corpo}</div></div>`;
  container.querySelectorAll('[data-calendar-prof]').forEach(coluna => {
    coluna.addEventListener('click', event => {
      if (event.target.closest('button, a') || event.target.closest('.calendar-blocked') || event.target.closest('.agenda-day-professional-name')) return;
      const rect = coluna.getBoundingClientRect();
      const alturaCabecalho = coluna.querySelector('.agenda-day-professional-name').offsetHeight;
      const minutoNoDia = horaInicial * 60 + Math.max(0, event.clientY - rect.top - alturaCabecalho) * 60 / pixelsPorHora;
      const inicioSlot = Math.floor(minutoNoDia / intervaloAgenda) * intervaloAgenda;
      if (inicioSlot >= 24 * 60) return;
      const hora = `${String(Math.floor(inicioSlot / 60)).padStart(2, '0')}:${String(inicioSlot % 60).padStart(2, '0')}`;
      abrirModalNovo(hora, Number(coluna.dataset.calendarProf));
    });
  });
}

function renderizarSemana() {
  const inicio = periodoAtual().inicio;
  const eventos = eventosFiltrados();
  const dias = Array.from({ length: 7 }, (_, i) => somarDias(inicio, i));
  const cabecalho = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
  document.getElementById('gradeHorarios').innerHTML = `<div class="agenda-week-grid grid min-w-[980px] grid-cols-7 divide-x">
    ${dias.map((dia, indice) => {
      const iso = dataIso(dia);
      const eventosDia = eventos.filter(a => a.data_atendimento === iso);
      const bloqueiosDia = bloqueiosAtuais.filter(b => b.data_hora_inicio.slice(0, 10) === iso);
      return `<section class="agenda-week-day min-h-[520px]"><button type="button" data-mini-date="${iso}" class="block w-full border-b bg-gray-50 p-3 text-center hover:bg-purple-50"><span class="block text-xs text-gray-500">${cabecalho[indice]}</span><span class="mt-1 inline-flex h-8 w-8 items-center justify-center rounded-full ${iso === document.getElementById('filtroData').value ? 'bg-purple-600 text-white' : ''}">${dia.getDate()}</span></button>
        <div class="space-y-2 p-2">${eventosDia.map(a => cartaoAgendamento(a, true)).join('')}
        ${bloqueiosDia.map(b => botaoBloqueio(b, 'calendar-blocked rounded p-2 text-xs', `${escaparHtml(String(b.data_hora_inicio).slice(11, 16))} Bloqueado`)).join('')}
        ${!eventosDia.length && !bloqueiosDia.length ? '<p class="py-5 text-center text-xs text-gray-400">Sem agendamentos</p>' : ''}</div>
      </section>`;
    }).join('')}
  </div>`;
  document.getElementById('gradeHorarios').querySelectorAll('[data-mini-date]').forEach(botao => botao.addEventListener('click', () => {
    document.getElementById('filtroData').value = botao.dataset.miniDate;
    carregarAgenda();
  }));
}

function renderizarMes() {
  const selecionada = dataLocal(document.getElementById('filtroData').value);
  const primeiroDia = new Date(selecionada.getFullYear(), selecionada.getMonth(), 1);
  const quantidadeDias = new Date(selecionada.getFullYear(), selecionada.getMonth() + 1, 0).getDate();
  const eventos = eventosFiltrados();
  const nomesDias = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];
  let html = `<div class="agenda-month-weekdays grid min-w-[840px] grid-cols-7 border-b bg-gray-50 text-center text-xs font-medium text-gray-500">${nomesDias.map(dia => `<div class="p-2">${dia}</div>`).join('')}</div><div class="agenda-month-days grid min-w-[840px] grid-cols-7">`;
  for (let i = 0; i < primeiroDia.getDay(); i++) html += '<div class="agenda-month-empty-day min-h-28 border-b border-r bg-gray-50/60"></div>';
  for (let dia = 1; dia <= quantidadeDias; dia++) {
    const dataDia = new Date(selecionada.getFullYear(), selecionada.getMonth(), dia);
    const iso = dataIso(dataDia);
    const nomeDia = nomesDias[dataDia.getDay()];
    const eventosDia = eventos.filter(a => a.data_atendimento === iso);
    const bloqueiosDia = bloqueiosAtuais.filter(b => b.data_hora_inicio.slice(0, 10) === iso);
    const itensDia = [
      ...eventosDia.map(a => {
        const encaixe = a.tipo_agendamento === 'encaixe' || Number(a.encaixe_forcado) === 1;
        const title = `${a.hora_inicio} · ${a.cliente_nome} · ${a.servico_nome} · ${a.codigo} · ${nomeStatusAgendamento(a)}${encaixe ? ' · Encaixe' : ''}`;
        return `<div class="agenda-month-event-row">
          <span class="agenda-month-event ${classeStatusAgendamento(a)}${encaixe ? ' is-encaixe' : ''}" style="--agenda-professional-color:${colorProfissional(a.profissional_id)}" title="${escaparHtml(title)}">${encaixe ? '<strong class="agenda-month-encaixe">ENCAIXE</strong> · ' : ''}${escaparHtml(a.hora_inicio)} ${escaparHtml(a.cliente_nome)} · ${escaparHtml(a.codigo)}</span>
          ${linkWhatsAppAgendamento(a, true)}
        </div>`;
      }),
      ...bloqueiosDia.map(b => botaoBloqueio(b, 'agenda-month-event agenda-month-blocked', `${escaparHtml(String(b.data_hora_inicio).slice(11, 16))} Bloqueado`)),
    ];
    html += `<div data-mini-date="${iso}" class="agenda-month-day min-h-28 overflow-hidden border-b border-r p-2 text-left align-top"><button type="button" class="agenda-month-day-label w-full text-left" aria-label="Abrir agenda de ${nomeDia}, ${dia}"><span class="agenda-month-day-number ${iso === document.getElementById('filtroData').value ? 'text-purple-700' : 'text-gray-700'}">${dia}</span><span class="agenda-month-day-name">${nomeDia}</span></button>${itensDia.slice(0, 3).join('')}${itensDia.length > 3 ? `<span class="text-[10px] text-gray-500">+${itensDia.length - 3} mais</span>` : ''}</div>`;
  }
  html += '</div>';
  document.getElementById('gradeHorarios').innerHTML = `<div class="overflow-x-auto">${html}</div>`;
  document.getElementById('gradeHorarios').querySelectorAll('[data-mini-date]').forEach(celula => celula.addEventListener('click', event => {
    if (event.target.closest('a.agenda-month-whatsapp, [data-bloqueio-id]')) return;
    document.getElementById('filtroData').value = celula.dataset.miniDate;
    modoAgenda = 'day';
    atualizarBotoesModo();
    carregarAgenda();
  }));
}

function renderizarAgenda() {
  if (estadoBloqueios !== 'pronto') return;
  if (modoAgenda === 'day') renderizarDia();
  else if (modoAgenda === 'week') renderizarSemana();
  else renderizarMes();
}

function atualizarBotoesModo() {
  document.querySelectorAll('.modoAgenda').forEach(botao => {
    const ativo = botao.dataset.view === modoAgenda;
    botao.classList.toggle('is-active', ativo);
    botao.setAttribute('aria-pressed', String(ativo));
  });
}

async function carregarAgenda() {
  const sequencia = ++sequenciaAgenda;
  const { inicio, fim } = periodoAtual();
  const container = document.getElementById('gradeHorarios');
  atualizarTituloPeriodo();
  renderizarMiniCalendario();
  container.innerHTML = '<p class="p-6 text-sm text-gray-400">Carregando agenda...</p>';
  estadoBloqueios = 'carregando';
  renderizarListaBloqueios();
  try {
    const res = await fetch(`${BASE}?acao=listar_periodo&inicio=${dataIso(inicio)}&fim=${dataIso(fim)}`);
    const json = await res.json();
    if (!res.ok || !json.ok) throw new Error(json.erro || 'Não foi possível carregar a agenda.');
    if (sequencia !== sequenciaAgenda) return;
    agendamentosAtuais = json.agendamentos;
    bloqueiosAtuais = json.bloqueios;
    estadoBloqueios = 'pronto';
    renderizarListaBloqueios();
    renderizarAgenda();
  } catch (erro) {
    if (sequencia !== sequenciaAgenda) return;
    estadoBloqueios = 'erro';
    erroCarregarBloqueios = erro.message || 'Falha ao carregar agenda.';
    renderizarListaBloqueios();
    container.innerHTML = `<p role="alert" class="p-6 text-sm text-red-700">${escaparHtml(erro.message || 'Falha ao carregar agenda.')}</p>`;
  }
}

document.getElementById('filtroData').addEventListener('change', carregarAgenda);
document.getElementById('buscaAgenda').addEventListener('input', renderizarAgenda);
document.querySelectorAll('.modoAgenda').forEach(botao => botao.addEventListener('click', () => {
  modoAgenda = botao.dataset.view;
  atualizarBotoesModo();
  carregarAgenda();
}));
document.getElementById('hoje').addEventListener('click', () => {
  const agora = new Date();
  document.getElementById('filtroData').value = dataIso(agora);
  carregarAgenda();
});
document.getElementById('dataAnterior').addEventListener('click', () => {
  let data = dataLocal(document.getElementById('filtroData').value);
  const deslocamento = modoAgenda === 'day' ? -1 : modoAgenda === 'week' ? -7 : 0;
  if (modoAgenda === 'month') data = moverMes(data, -1);
  else data.setDate(data.getDate() + deslocamento);
  document.getElementById('filtroData').value = dataIso(data);
  carregarAgenda();
});
document.getElementById('dataProxima').addEventListener('click', () => {
  let data = dataLocal(document.getElementById('filtroData').value);
  const deslocamento = modoAgenda === 'day' ? 1 : modoAgenda === 'week' ? 7 : 0;
  if (modoAgenda === 'month') data = moverMes(data, 1);
  else data.setDate(data.getDate() + deslocamento);
  document.getElementById('filtroData').value = dataIso(data);
  carregarAgenda();
});
document.getElementById('mesAnterior').addEventListener('click', () => {
  const data = dataLocal(document.getElementById('filtroData').value);
  const novoMes = moverMes(data, -1);
  document.getElementById('filtroData').value = dataIso(novoMes);
  carregarAgenda();
});
document.getElementById('mesProximo').addEventListener('click', () => {
  const data = dataLocal(document.getElementById('filtroData').value);
  const novoMes = moverMes(data, 1);
  document.getElementById('filtroData').value = dataIso(novoMes);
  carregarAgenda();
});

const modalConfiguracaoAgenda = document.getElementById('modalConfiguracaoAgenda');
const botaoAbrirConfiguracaoAgenda = document.getElementById('abrirConfiguracaoAgenda');

function mostrarErroConfiguracaoAgenda(mensagem) {
  const erro = document.getElementById('erroConfiguracaoAgenda');
  erro.textContent = mensagem;
  erro.hidden = !mensagem;
}

function abrirConfiguracaoAgenda() {
  document.getElementById('duracaoSlotAgenda').value = String(intervaloAgenda);
  mostrarErroConfiguracaoAgenda(erroLeituraPreferenciaIntervalo);
  modalConfiguracaoAgenda.classList.remove('hidden');
  modalConfiguracaoAgenda.classList.add('flex');
  modalConfiguracaoAgenda.setAttribute('aria-hidden', 'false');
  document.getElementById('duracaoSlotAgenda').focus();
}

function fecharConfiguracaoAgenda() {
  modalConfiguracaoAgenda.classList.add('hidden');
  modalConfiguracaoAgenda.classList.remove('flex');
  modalConfiguracaoAgenda.setAttribute('aria-hidden', 'true');
  botaoAbrirConfiguracaoAgenda.focus();
}

botaoAbrirConfiguracaoAgenda.addEventListener('click', abrirConfiguracaoAgenda);
document.getElementById('fecharConfiguracaoAgenda').addEventListener('click', fecharConfiguracaoAgenda);
modalConfiguracaoAgenda.addEventListener('click', evento => {
  if (evento.target === modalConfiguracaoAgenda) fecharConfiguracaoAgenda();
});
document.getElementById('formConfiguracaoAgenda').addEventListener('submit', evento => {
  evento.preventDefault();
  const valor = Number(document.getElementById('duracaoSlotAgenda').value);
  if (!intervalosSlot.includes(valor)) {
    mostrarErroConfiguracaoAgenda('Selecione uma duração de slot válida.');
    return;
  }
  try {
    window.localStorage.setItem(chavePreferenciaIntervalo, String(valor));
  } catch {
    mostrarErroConfiguracaoAgenda('Não foi possível salvar a preferência neste dispositivo. Verifique as permissões de armazenamento do navegador.');
    return;
  }
  intervaloAgenda = valor;
  erroLeituraPreferenciaIntervalo = '';
  renderizarAgenda();
  fecharConfiguracaoAgenda();
});

const botaoToggleProfissionais = document.getElementById('toggleProfissionais');
const painelProfissionais = document.getElementById('painelProfissionais');
function fecharPainelProfissionais() {
  painelProfissionais.hidden = true;
  botaoToggleProfissionais.setAttribute('aria-expanded', 'false');
}
botaoToggleProfissionais.addEventListener('click', () => {
  const aberto = botaoToggleProfissionais.getAttribute('aria-expanded') === 'true';
  painelProfissionais.hidden = aberto;
  botaoToggleProfissionais.setAttribute('aria-expanded', String(!aberto));
});
document.addEventListener('click', evento => {
  if (!evento.target.closest('.agenda-professional-filter')) fecharPainelProfissionais();
});
document.addEventListener('keydown', evento => {
  if (evento.key === 'Escape') {
    if (!modalConfiguracaoAgenda.classList.contains('hidden')) fecharConfiguracaoAgenda();
    if (!document.getElementById('modalListaBloqueios').classList.contains('hidden')) fecharListaBloqueios();
    else if (!document.getElementById('modalBloqueio').classList.contains('hidden')) fecharBloqueio();
    fecharPainelProfissionais();
  }
});
document.getElementById('toggleLegenda').addEventListener('click', evento => {
  const botao = evento.currentTarget;
  const legenda = document.getElementById('legendaAgenda');
  const aberta = botao.getAttribute('aria-expanded') === 'true';
  botao.setAttribute('aria-expanded', String(!aberta));
  botao.setAttribute('aria-label', aberta ? 'Mostrar legenda' : 'Ocultar legenda');
  botao.title = aberta ? 'Mostrar legenda' : 'Ocultar legenda';
  legenda.classList.toggle('hidden', aberta);
});
document.getElementById('atualizarAgenda').addEventListener('click', carregarAgenda);

function renderizarListaBloqueios() {
  const conteudo = document.getElementById('conteudoListaBloqueios');
  if (estadoBloqueios === 'carregando') {
    conteudo.textContent = 'Carregando horários bloqueados...';
    return;
  }
  if (estadoBloqueios === 'erro') {
    conteudo.innerHTML = `<p role="alert">${escaparHtml(erroCarregarBloqueios)}</p><button type="button" id="tentarCarregarBloqueios" class="agenda-secondary-link">Tentar novamente</button>`;
    return;
  }
  if (!bloqueiosAtuais.length) {
    conteudo.textContent = 'Nenhum horário bloqueado neste período.';
    return;
  }
  conteudo.innerHTML = bloqueiosAtuais.map(b => {
    const inicio = String(b.data_hora_inicio);
    const fim = String(b.data_hora_fim);
    const dataFim = fim.slice(0, 10) !== inicio.slice(0, 10) ? `${formatarDataBR(fim.slice(0, 10))} ` : '';
    const profissional = b.profissional_id ? (b.profissional_nome || 'Profissional indisponível') : 'Todos os profissionais';
    return `<article class="agenda-block-list-item">
      <div><strong>${escaparHtml(formatarDataBR(inicio.slice(0, 10)))} · ${escaparHtml(inicio.slice(11, 16))}–${escaparHtml(dataFim)}${escaparHtml(fim.slice(11, 16))}</strong>
      <span>${escaparHtml(profissional)}</span><span>${escaparHtml(b.motivo || 'Sem motivo informado')}</span></div>
      ${podeGerenciarBloqueio(b) ? `<button type="button" class="agenda-secondary-link" data-bloqueio-id="${Number(b.id)}">Editar</button>` : '<span>Somente leitura</span>'}
    </article>`;
  }).join('');
}

function fecharListaBloqueios() {
  const modal = document.getElementById('modalListaBloqueios');
  modal.classList.add('hidden');
  modal.classList.remove('flex');
  modal.setAttribute('aria-hidden', 'true');
}

function abrirListaBloqueios() {
  renderizarListaBloqueios();
  const modal = document.getElementById('modalListaBloqueios');
  modal.classList.remove('hidden');
  modal.classList.add('flex');
  modal.setAttribute('aria-hidden', 'false');
  document.getElementById('fecharListaBloqueios').focus();
}

function abrirBloqueio(bloqueio = null) {
  const form = document.getElementById('formBloqueio');
  form.reset();
  preencherProfissionaisBloqueio();
  bloqueioEmEdicaoId = bloqueio ? Number(bloqueio.id) : 0;
  const seletor = document.getElementById('bloqueioProfissional');
  if (bloqueio) {
    const profissionalId = String(bloqueio.profissional_id || 0);
    if (![...seletor.options].some(opcao => opcao.value === profissionalId)) {
      seletor.add(new Option(`${bloqueio.profissional_nome || 'Profissional indisponível'} (inativo)`, profissionalId));
    }
    seletor.value = profissionalId;
    form.elements.data.value = String(bloqueio.data_hora_inicio).slice(0, 10);
    form.elements.hora_inicio.value = String(bloqueio.data_hora_inicio).slice(11, 16);
    form.elements.hora_fim.value = String(bloqueio.data_hora_fim).slice(11, 16);
    form.elements.motivo.value = bloqueio.motivo || '';
  } else {
    form.elements.data.value = document.getElementById('filtroData').value;
  }
  const dataFim = document.getElementById('bloqueioDataFim');
  const variosDias = bloqueio && String(bloqueio.data_hora_inicio).slice(0, 10) !== String(bloqueio.data_hora_fim).slice(0, 10);
  dataFim.disabled = !variosDias;
  dataFim.required = Boolean(variosDias);
  dataFim.value = variosDias ? String(bloqueio.data_hora_fim).slice(0, 10) : '';
  document.getElementById('campoBloqueioDataFim').classList.toggle('hidden', !variosDias);
  document.getElementById('campoBloqueioDataFim').classList.toggle('block', Boolean(variosDias));
  document.getElementById('tituloBloqueio').textContent = bloqueio ? 'Editar horário bloqueado' : 'Bloquear horário';
  document.getElementById('salvarBloqueio').textContent = bloqueio ? 'Salvar alterações' : 'Bloquear';
  document.getElementById('excluirBloqueio').classList.toggle('hidden', !bloqueio);
  document.getElementById('erroBloqueio').classList.add('hidden');
  document.getElementById('statusBloqueio').textContent = '';
  fecharListaBloqueios();
  const modal = document.getElementById('modalBloqueio');
  modal.classList.remove('hidden');
  modal.classList.add('flex');
  modal.setAttribute('aria-hidden', 'false');
  seletor.focus();
}
function fecharBloqueio() {
  if (salvandoBloqueio) return;
  const modal = document.getElementById('modalBloqueio');
  modal.classList.add('hidden');
  modal.classList.remove('flex');
  modal.setAttribute('aria-hidden', 'true');
}

async function enviarBloqueio(dados) {
  if (salvandoBloqueio) return;
  salvandoBloqueio = true;
  const salvar = document.getElementById('salvarBloqueio');
  const excluir = document.getElementById('excluirBloqueio');
  salvar.disabled = excluir.disabled = true;
  const erro = document.getElementById('erroBloqueio');
  erro.classList.add('hidden');
  dados.set('csrf_token', csrfToken);
  try {
    const resposta = await fetch(BASE, { method: 'POST', body: dados });
    const json = await resposta.json();
    if (!resposta.ok || !json.ok) throw new Error(json.erro || 'Não foi possível salvar o bloqueio.');
    salvandoBloqueio = false;
    fecharBloqueio();
    document.getElementById('statusBloqueio').textContent = json.mensagem;
    await carregarAgenda();
  } catch (falha) {
    erro.textContent = falha.message || 'Não foi possível salvar ou excluir o bloqueio.';
    erro.classList.remove('hidden');
  } finally {
    salvandoBloqueio = false;
    salvar.disabled = excluir.disabled = false;
  }
}

document.getElementById('bloquearHorario').addEventListener('click', () => abrirBloqueio());
document.getElementById('listarBloqueios').addEventListener('click', abrirListaBloqueios);
document.getElementById('fecharListaBloqueios').addEventListener('click', fecharListaBloqueios);
document.getElementById('modalListaBloqueios').addEventListener('click', async event => {
  const botao = event.target.closest('[data-bloqueio-id]');
  if (botao) {
    const bloqueio = bloqueiosAtuais.find(b => Number(b.id) === Number(botao.dataset.bloqueioId));
    if (bloqueio && podeGerenciarBloqueio(bloqueio)) abrirBloqueio(bloqueio);
  } else if (event.target.closest('#tentarCarregarBloqueios')) {
    estadoBloqueios = 'carregando';
    renderizarListaBloqueios();
    try {
      await carregarOpcoes();
      await carregarAgenda();
    } catch (erro) {
      estadoBloqueios = 'erro';
      erroCarregarBloqueios = erro.message || 'Não foi possível carregar a agenda.';
      renderizarListaBloqueios();
    }
  }
});
document.getElementById('gradeHorarios').addEventListener('click', event => {
  const botao = event.target.closest('[data-bloqueio-id]');
  if (!botao) return;
  const bloqueio = bloqueiosAtuais.find(b => Number(b.id) === Number(botao.dataset.bloqueioId));
  if (bloqueio && podeGerenciarBloqueio(bloqueio)) abrirBloqueio(bloqueio);
});
document.getElementById('formBloqueio').addEventListener('submit', event => {
  event.preventDefault();
  const dados = new URLSearchParams(new FormData(event.currentTarget));
  dados.set('acao', bloqueioEmEdicaoId ? 'editar_bloqueio' : 'bloquear');
  if (bloqueioEmEdicaoId) dados.set('id', String(bloqueioEmEdicaoId));
  enviarBloqueio(dados);
});
document.getElementById('excluirBloqueio').addEventListener('click', () => {
  if (!bloqueioEmEdicaoId || salvandoBloqueio || !window.confirm('Deseja excluir este horário bloqueado?')) return;
  enviarBloqueio(new URLSearchParams({ acao: 'excluir_bloqueio', id: String(bloqueioEmEdicaoId) }));
});

async function carregarHorarios() {
  const res = await fetch(BASE + '?acao=horarios');
  const json = await res.json();

  if (!res.ok || !json.ok) {
    document.getElementById('horariosConteudo').innerHTML = '<p class="text-sm text-gray-500">Erro ao carregar horário.</p>';
    return;
  }

  const horarios = json.horarios;
  let html = '';

  if (Array.isArray(horarios) && horarios.length > 0) {
    html = `
      <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
        ${horarios.map(horario => `
          <div class="flex items-center justify-between gap-3 rounded-lg bg-gray-50 px-3 py-2 text-sm">
            <span class="font-medium text-gray-700">${escaparHtml(horario.dia)}</span>
            <span class="whitespace-nowrap text-gray-600">${escaparHtml(horario.abertura)} às ${escaparHtml(horario.fechamento)}</span>
          </div>
        `).join('')}
      </div>
    `;
  } else {
    html = '<p class="text-sm text-gray-500">Horário não configurado.</p>';
  }

  document.getElementById('horariosConteudo').innerHTML = html;
}

atualizarBotoesModo();
const abrirNovoAgendamento = new URLSearchParams(window.location.search).get('novo') === '1';
carregarOpcoes().then(() => {
  return Promise.all([carregarAgenda(), carregarHorarios()]);
}).then(() => {
  if (!abrirNovoAgendamento) return;
  abrirModalNovo('09:00');
  const parametros = new URLSearchParams(window.location.search);
  parametros.delete('novo');
  const consulta = parametros.toString();
  window.history.replaceState(null, '', `${window.location.pathname}${consulta ? `?${consulta}` : ''}${window.location.hash}`);
}).catch(erro => {
  document.getElementById('gradeHorarios').textContent = erro.message;
  document.getElementById('horariosConteudo').textContent = erro.message;
  estadoBloqueios = 'erro';
  erroCarregarBloqueios = erro.message || 'Não foi possível carregar a agenda.';
  renderizarListaBloqueios();
});
</script>

</body>
</html>
