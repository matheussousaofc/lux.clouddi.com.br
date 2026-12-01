<?php
require_once __DIR__ . '/../includes/auth.php';

iniciarSessao();
$tipoUsuario = (string) ($_SESSION['tipo'] ?? '');
$companyId = (int) ($_SESSION['company_id'] ?? 0);

if ($tipoUsuario === 'owner') {
    exigirOwner();
    $companyId = companyIdDoOwner();
} elseif ($tipoUsuario === 'profissional') {
    if ($companyId < 1) {
        header('Location: /profissional/login.php');
        exit;
    }
    if (!empresaTemAcessoAtivo($companyId)) {
        header('Location: /owner/assinatura.php');
        exit;
    }
    $stmt = getDB()->prepare('
        SELECT id FROM profissionais
        WHERE id = ? AND company_id = ? AND status = "ativo"
        LIMIT 1
    ');
    $stmt->execute([(int) ($_SESSION['profissional_id'] ?? 0), $companyId]);
    if (!$stmt->fetchColumn()) {
        $_SESSION = [];
        header('Location: /profissional/login.php');
        exit;
    }
} else {
    header('Location: /owner/login.php');
    exit;
}

$pdo = getDB();
$stmt = $pdo->prepare('
    SELECT id, nome_fantasia, plano, status_mensalidade
    FROM companies
    WHERE id = ? AND ativo = 1
');
$stmt->execute([$companyId]);
$empresa = $stmt->fetch();
if (!$empresa) {
    http_response_code(404);
    exit('Empresa não encontrada.');
}

$mesAtual = new DateTimeImmutable('first day of this month 00:00:00');
$mesAnterior = $mesAtual->modify('-1 month');
$proximoMes = $mesAtual->modify('+1 month');
$inicioMesAtual = $mesAtual->format('Y-m-d H:i:s');
$inicioMesAnterior = $mesAnterior->format('Y-m-d H:i:s');
$inicioProximoMes = $proximoMes->format('Y-m-d H:i:s');
$inicioHoje = (new DateTimeImmutable('today'))->format('Y-m-d H:i:s');
$inicioAmanha = (new DateTimeImmutable('tomorrow'))->format('Y-m-d H:i:s');

$stmt = $pdo->prepare('
    SELECT COUNT(*), COALESCE(SUM(status = "concluido"), 0)
    FROM agendamentos
    WHERE company_id = ? AND data_hora_inicio >= ? AND data_hora_inicio < ? AND status <> "cancelado"
');
$stmt->execute([$companyId, $inicioMesAtual, $inicioProximoMes]);
[$agendamentosMes, $atendimentosConcluidosMes] = array_map('intval', $stmt->fetch(PDO::FETCH_NUM));
$stmt->execute([$companyId, $inicioMesAnterior, $inicioMesAtual]);
$agendamentosMesAnterior = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('
    SELECT COUNT(*) FROM agendamentos
    WHERE company_id = ? AND data_hora_inicio >= ? AND data_hora_inicio < ? AND status <> "cancelado"
');
$stmt->execute([$companyId, $inicioHoje, $inicioAmanha]);
$agendamentosHoje = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM clientes WHERE company_id = ?');
$stmt->execute([$companyId]);
$totalClientes = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM clientes WHERE company_id = ? AND criado_em >= ? AND criado_em < ?');
$stmt->execute([$companyId, $inicioMesAtual, $inicioProximoMes]);
$clientesNovosMes = (int) $stmt->fetchColumn();
$stmt->execute([$companyId, $inicioMesAnterior, $inicioMesAtual]);
$clientesNovosMesAnterior = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM servicos WHERE company_id = ? AND status = "ativo"');
$stmt->execute([$companyId]);
$totalServicosAtivos = (int) $stmt->fetchColumn();
$stmt = $pdo->prepare('SELECT COUNT(*) FROM profissionais WHERE company_id = ? AND status = "ativo"');
$stmt->execute([$companyId]);
$totalProfissionaisAtivos = (int) $stmt->fetchColumn();

$inicioGrafico = $mesAtual->modify('-5 months');
$inicioGraficoSql = $inicioGrafico->format('Y-m-d H:i:s');
$stmt = $pdo->prepare('
    SELECT DATE_FORMAT(t.criado_em, "%Y-%m") AS mes,
           SUM(CASE WHEN t.tipo = "entrada" THEN t.valor ELSE 0 END) AS entradas,
           SUM(CASE WHEN t.tipo = "saida" THEN t.valor ELSE 0 END) AS saidas
    FROM cash_transactions t
    JOIN cash_registers r ON r.id = t.cash_register_id AND r.company_id = ?
    WHERE t.criado_em >= ? AND t.criado_em < ?
    GROUP BY DATE_FORMAT(t.criado_em, "%Y-%m")
    ORDER BY mes
');
$stmt->execute([$companyId, $inicioGraficoSql, $inicioProximoMes]);
$financeiroPorMes = [];
foreach ($stmt->fetchAll() as $linha) {
    $financeiroPorMes[$linha['mes']] = [
        'entradas' => (float) $linha['entradas'],
        'saidas' => (float) $linha['saidas'],
    ];
}

$serieFinanceira = [];
for ($indice = 0; $indice < 6; $indice++) {
    $mes = $inicioGrafico->modify('+' . $indice . ' months');
    $chave = $mes->format('Y-m');
    $serieFinanceira[] = [
        'chave' => $chave,
        'rotulo' => $mes->format('m/y'),
        'entradas' => $financeiroPorMes[$chave]['entradas'] ?? 0.0,
        'saidas' => $financeiroPorMes[$chave]['saidas'] ?? 0.0,
    ];
}
$financeiroAtual = $financeiroPorMes[$mesAtual->format('Y-m')] ?? ['entradas' => 0.0, 'saidas' => 0.0];
$saldoMes = $financeiroAtual['entradas'] - $financeiroAtual['saidas'];
$stmt = $pdo->prepare('
    SELECT COUNT(*) FROM information_schema.tables
    WHERE table_schema = DATABASE() AND table_name IN (?, ?)
');
$stmt->execute(['comandas', 'comanda_pagamentos']);
$recebimentosComandasMes = null;
if ((int) $stmt->fetchColumn() === 2) {
    $stmt = $pdo->prepare('
        SELECT COALESCE(SUM(p.valor), 0)
        FROM comanda_pagamentos p
        JOIN comandas c ON c.id = p.comanda_id AND c.company_id = ?
        WHERE c.status = "finalizada" AND p.recebido_em >= ? AND p.recebido_em < ?
    ');
    $stmt->execute([$companyId, $inicioMesAtual, $inicioProximoMes]);
    $recebimentosComandasMes = (float) $stmt->fetchColumn();
}
$maiorBarra = 0.0;
foreach ($serieFinanceira as $mesFinanceiro) {
    $maiorBarra = max($maiorBarra, $mesFinanceiro['entradas'], $mesFinanceiro['saidas']);
}

$agendamentoServicosExiste = (int) $pdo->query("
    SELECT COUNT(*) FROM information_schema.tables
    WHERE table_schema = DATABASE() AND table_name = 'agendamento_servicos'
")->fetchColumn() > 0;
$servicoSelect = $agendamentoServicosExiste
    ? 'COALESCE((SELECT GROUP_CONCAT(s2.nome ORDER BY ags.ordem SEPARATOR " + ")
                FROM agendamento_servicos ags
                JOIN servicos s2 ON s2.id = ags.servico_id AND s2.company_id = a.company_id
                WHERE ags.agendamento_id = a.id), s.nome)'
    : 's.nome';
$stmt = $pdo->prepare("
    SELECT a.id, a.data_hora_inicio, a.status, c.nome_completo AS cliente_nome,
           $servicoSelect AS servico_nome, p.nome AS profissional_nome
    FROM agendamentos a
    JOIN clientes c ON c.id = a.cliente_id AND c.company_id = a.company_id
    JOIN servicos s ON s.id = a.servico_id AND s.company_id = a.company_id
    JOIN profissionais p ON p.id = a.profissional_id AND p.company_id = a.company_id
    WHERE a.company_id = ? AND a.status <> 'cancelado'
      AND a.data_hora_inicio >= NOW()
      AND a.data_hora_inicio < DATE_ADD(NOW(), INTERVAL 7 DAY)
    ORDER BY a.data_hora_inicio
    LIMIT 8
");
$stmt->execute([$companyId]);
$proximosAgendamentos = $stmt->fetchAll();

function h(string|null $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function moeda(float $valor): string
{
    return 'R$ ' . number_format($valor, 2, ',', '.');
}

function percentualVariacao(int $atual, int $anterior): ?float
{
    return $anterior > 0 ? (($atual - $anterior) / $anterior) * 100 : null;
}

function textoVariacao(int $atual, int $anterior): string
{
    $variacao = percentualVariacao($atual, $anterior);
    if ($variacao === null) {
        return $atual > 0 ? 'Há atividade; sem base no mês anterior' : 'Sem registros nos períodos comparados';
    }

    return ($variacao > 0 ? '+' : '') . number_format($variacao, 1, ',', '.') . '% em relação ao mês anterior';
}

function classeVariacao(int $atual, int $anterior): string
{
    $variacao = percentualVariacao($atual, $anterior);
    if ($variacao === null || $variacao === 0.0) {
        return 'text-slate-500';
    }

    return $variacao > 0 ? 'text-emerald-700' : 'text-amber-700';
}

$nomeUsuario = (string) ($_SESSION['nome'] ?? '');
$ehOwner = $tipoUsuario === 'owner';
$statusLabel = [
    'agendado' => 'Agendado',
    'concluido' => 'Concluído',
    'no_show' => 'Não compareceu',
];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard · <?= h($empresa['nome_fantasia']) ?></title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
  body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; }
  ::-webkit-scrollbar { width: 6px; height: 6px; }
  ::-webkit-scrollbar-thumb { background: #e5e7eb; border-radius: 3px; }
</style>
<link rel="stylesheet" href="/assets/css/lux-theme.css">
</head>
<body class="app-theme app-owner min-h-screen bg-slate-50 text-slate-800">
<div class="flex min-h-screen flex-col lg:flex-row">
  <aside class="hidden w-64 shrink-0 flex-col border-r border-slate-200 bg-white lg:flex">
    <div class="flex h-16 items-center gap-2 border-b border-slate-200 px-6">
      <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-600 text-sm font-bold text-white">L</div>
      <span class="truncate text-sm font-semibold text-slate-900">Lux ERP · <?= h($empresa['nome_fantasia']) ?></span>
    </div>
    <nav class="flex-1 space-y-1 px-3 py-4">
      <a href="/owner/dashboard.php" aria-current="page" class="flex items-center rounded-lg bg-indigo-50 px-3 py-2 text-sm font-medium text-indigo-700">Dashboard</a>
      <a href="/owner/agenda.php" class="flex items-center rounded-lg px-3 py-2 text-sm text-slate-600 transition hover:bg-slate-50 hover:text-slate-900">Agenda</a>
      <?php if ($ehOwner): ?>
        <a href="/owner/financeiro.php" class="flex items-center rounded-lg px-3 py-2 text-sm text-slate-600 transition hover:bg-slate-50 hover:text-slate-900">Financeiro</a>
        <a href="/owner/servicos.php" class="flex items-center rounded-lg px-3 py-2 text-sm text-slate-600 transition hover:bg-slate-50 hover:text-slate-900">Serviços</a>
        <a href="/owner/profissionais.php" class="flex items-center rounded-lg px-3 py-2 text-sm text-slate-600 transition hover:bg-slate-50 hover:text-slate-900">Profissionais</a>
        <a href="/owner/configuracoes.php" class="flex items-center rounded-lg px-3 py-2 text-sm text-slate-600 transition hover:bg-slate-50 hover:text-slate-900">Configurações da empresa</a>
      <?php else: ?>
        <a href="/profissional/perfil.php" class="flex items-center rounded-lg px-3 py-2 text-sm text-slate-600 transition hover:bg-slate-50 hover:text-slate-900">Meu perfil</a>
      <?php endif; ?>
    </nav>
    <div class="border-t border-slate-200 p-3">
      <div class="flex items-center gap-3 px-3 py-2">
        <div class="flex h-8 w-8 items-center justify-center rounded-full bg-slate-200 text-xs font-semibold text-slate-600"><?= h(function_exists('mb_substr') ? mb_substr($nomeUsuario, 0, 1) : substr($nomeUsuario, 0, 1)) ?></div>
        <div class="min-w-0 flex-1">
          <p class="truncate text-sm font-medium text-slate-800"><?= h($nomeUsuario) ?></p>
          <p class="text-xs text-slate-400"><?= $ehOwner ? 'Empresário' : 'Profissional' ?></p>
        </div>
      </div>
      <a href="/includes/logout.php" class="mt-1 flex items-center rounded-lg px-3 py-2 text-sm font-medium text-red-600 transition hover:bg-red-50">Sair</a>
    </div>
  </aside>

  <div class="min-w-0 flex-1">
    <header class="border-b border-slate-200 bg-white px-4 py-4 sm:px-6 lg:h-16 lg:px-8">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <p class="text-xs font-semibold uppercase tracking-wide text-indigo-600"><?= h($empresa['nome_fantasia']) ?></p>
          <h1 class="text-lg font-semibold text-slate-900">Dashboard</h1>
        </div>
        <div class="flex items-center gap-3 text-sm">
          <span class="text-slate-500">Olá, <?= h($nomeUsuario) ?></span>
          <a href="/includes/logout.php" class="font-medium text-red-600 hover:underline">Sair</a>
        </div>
      </div>
      <nav class="mt-3 flex gap-2 overflow-x-auto text-sm lg:hidden" aria-label="Navegação principal">
        <a href="/owner/dashboard.php" class="whitespace-nowrap rounded-lg bg-indigo-50 px-3 py-2 font-medium text-indigo-700">Dashboard</a>
        <a href="/owner/agenda.php" class="whitespace-nowrap rounded-lg px-3 py-2 text-slate-600 hover:bg-slate-50">Agenda</a>
        <?php if ($ehOwner): ?>
          <a href="/owner/financeiro.php" class="whitespace-nowrap rounded-lg px-3 py-2 text-slate-600 hover:bg-slate-50">Financeiro</a>
          <a href="/owner/servicos.php" class="whitespace-nowrap rounded-lg px-3 py-2 text-slate-600 hover:bg-slate-50">Serviços</a>
          <a href="/owner/profissionais.php" class="whitespace-nowrap rounded-lg px-3 py-2 text-slate-600 hover:bg-slate-50">Equipe</a>
          <a href="/owner/configuracoes.php" class="whitespace-nowrap rounded-lg px-3 py-2 text-slate-600 hover:bg-slate-50">Configurações</a>
        <?php else: ?>
          <a href="/profissional/perfil.php" class="whitespace-nowrap rounded-lg px-3 py-2 text-slate-600 hover:bg-slate-50">Meu perfil</a>
        <?php endif; ?>
      </nav>
    </header>

    <main class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">
      <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Indicadores principais">
        <article class="rounded-xl border border-slate-200 bg-white p-5">
          <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Entradas de caixa · mês</p>
          <p class="mt-2 text-2xl font-semibold text-emerald-700"><?= moeda($financeiroAtual['entradas']) ?></p>
          <p class="mt-1 text-xs text-slate-400">Movimentações financeiras lançadas</p>
        </article>
        <article class="rounded-xl border border-slate-200 bg-white p-5">
          <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Saídas de caixa · mês</p>
          <p class="mt-2 text-2xl font-semibold text-amber-700"><?= moeda($financeiroAtual['saidas']) ?></p>
          <p class="mt-1 text-xs text-slate-400">Movimentações financeiras lançadas</p>
        </article>
        <article class="rounded-xl border border-slate-200 bg-white p-5">
          <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Saldo líquido registrado</p>
          <p class="mt-2 text-2xl font-semibold <?= $saldoMes >= 0 ? 'text-slate-900' : 'text-red-700' ?>"><?= moeda($saldoMes) ?></p>
          <p class="mt-1 text-xs text-slate-400">Entradas menos saídas neste mês</p>
        </article>
        <article class="rounded-xl border border-slate-200 bg-white p-5">
          <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Clientes cadastrados</p>
          <p class="mt-2 text-2xl font-semibold text-slate-900"><?= $totalClientes ?></p>
          <p class="mt-1 text-xs text-slate-400"><?= $clientesNovosMes ?> novos neste mês</p>
        </article>
      </section>

      <section class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <article class="rounded-xl border border-slate-200 bg-white p-5 lg:col-span-2">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h2 class="text-sm font-semibold text-slate-900">Movimentação financeira</h2>
              <p class="mt-1 text-xs text-slate-400">Entradas e saídas lançadas no caixa · últimos seis meses</p>
            </div>
            <?php if ($ehOwner): ?><a href="/owner/financeiro.php" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">Abrir financeiro →</a><?php endif; ?>
          </div>
          <div class="mt-5 grid grid-cols-6 gap-2 sm:gap-4">
            <?php foreach ($serieFinanceira as $mesFinanceiro):
                $alturaEntrada = $maiorBarra > 0 ? max($mesFinanceiro['entradas'] > 0 ? 4 : 0, (int) round($mesFinanceiro['entradas'] / $maiorBarra * 100)) : 0;
                $alturaSaida = $maiorBarra > 0 ? max($mesFinanceiro['saidas'] > 0 ? 4 : 0, (int) round($mesFinanceiro['saidas'] / $maiorBarra * 100)) : 0;
            ?>
              <div class="min-w-0 text-center" aria-label="<?= h($mesFinanceiro['rotulo']) ?>: entradas <?= h(moeda($mesFinanceiro['entradas'])) ?>; saídas <?= h(moeda($mesFinanceiro['saidas'])) ?>">
                <div class="flex h-36 items-end justify-center gap-1 border-b border-slate-100 pb-1">
                  <div class="w-3 rounded-t bg-indigo-500 sm:w-5" title="Entradas: <?= h(moeda($mesFinanceiro['entradas'])) ?>" style="height: <?= $alturaEntrada ?>%"></div>
                  <div class="w-3 rounded-t bg-amber-400 sm:w-5" title="Saídas: <?= h(moeda($mesFinanceiro['saidas'])) ?>" style="height: <?= $alturaSaida ?>%"></div>
                </div>
                <p class="mt-2 text-[10px] text-slate-500 sm:text-xs"><?= h($mesFinanceiro['rotulo']) ?></p>
              </div>
            <?php endforeach; ?>
          </div>
          <?php if ($maiorBarra === 0.0): ?><p class="mt-3 text-center text-xs text-slate-400">Ainda não há movimentações de caixa registradas neste período.</p><?php endif; ?>
          <div class="mt-4 flex justify-center gap-5 text-xs text-slate-500">
            <span class="flex items-center gap-2"><i class="h-2.5 w-2.5 rounded-sm bg-indigo-500"></i>Entradas</span>
            <span class="flex items-center gap-2"><i class="h-2.5 w-2.5 rounded-sm bg-amber-400"></i>Saídas</span>
          </div>
        </article>

        <article class="rounded-xl border border-slate-200 bg-white p-5">
          <h2 class="text-sm font-semibold text-slate-900">Resumo da agenda</h2>
          <p class="mt-1 text-xs text-slate-400">Atividade não cancelada</p>
          <div class="mt-5 space-y-4">
            <div class="flex items-end justify-between border-b border-slate-100 pb-3">
              <span class="text-sm text-slate-600">Hoje</span><strong class="text-2xl text-slate-900"><?= $agendamentosHoje ?></strong>
            </div>
            <div class="flex items-end justify-between border-b border-slate-100 pb-3">
              <span class="text-sm text-slate-600">Neste mês</span><strong class="text-2xl text-slate-900"><?= $agendamentosMes ?></strong>
            </div>
            <div class="flex items-end justify-between pb-1">
              <span class="text-sm text-slate-600">Concluídos no mês</span><strong class="text-2xl text-emerald-700"><?= $atendimentosConcluidosMes ?></strong>
            </div>
          </div>
          <a href="/owner/agenda.php" class="mt-4 inline-flex text-xs font-medium text-indigo-600 hover:text-indigo-700">Ver agenda completa →</a>
        </article>
      </section>

      <section class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <article class="rounded-xl border border-slate-200 bg-white p-5">
          <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Crescimento de clientes</p>
          <div class="mt-2 flex items-baseline gap-2"><strong class="text-2xl text-slate-900"><?= $clientesNovosMes ?></strong><span class="text-sm text-slate-500">novos neste mês</span></div>
          <p class="mt-2 text-xs <?= classeVariacao($clientesNovosMes, $clientesNovosMesAnterior) ?>"><?= h(textoVariacao($clientesNovosMes, $clientesNovosMesAnterior)) ?></p>
        </article>
        <article class="rounded-xl border border-slate-200 bg-white p-5">
          <p class="text-xs font-medium uppercase tracking-wide text-slate-400">Crescimento de atendimentos</p>
          <div class="mt-2 flex items-baseline gap-2"><strong class="text-2xl text-slate-900"><?= $agendamentosMes ?></strong><span class="text-sm text-slate-500">agendamentos neste mês</span></div>
          <p class="mt-2 text-xs <?= classeVariacao($agendamentosMes, $agendamentosMesAnterior) ?>"><?= h(textoVariacao($agendamentosMes, $agendamentosMesAnterior)) ?></p>
        </article>
      </section>

      <section class="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <article class="overflow-hidden rounded-xl border border-slate-200 bg-white lg:col-span-2">
          <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
            <div><h2 class="text-sm font-semibold text-slate-900">Próximos atendimentos</h2><p class="mt-1 text-xs text-slate-400">Agenda dos próximos sete dias</p></div>
            <a href="/owner/agenda.php" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">Abrir agenda →</a>
          </div>
          <?php if (!$proximosAgendamentos): ?>
            <p class="px-5 py-10 text-center text-sm text-slate-400">Nenhum atendimento futuro registrado para os próximos sete dias.</p>
          <?php else: ?>
            <div class="overflow-x-auto">
              <table class="w-full min-w-[620px] text-left text-sm">
                <thead class="bg-slate-50 text-xs text-slate-500"><tr><th class="px-5 py-3 font-medium">Data e hora</th><th class="px-5 py-3 font-medium">Cliente</th><th class="px-5 py-3 font-medium">Serviço</th><th class="px-5 py-3 font-medium">Profissional</th><th class="px-5 py-3 font-medium">Status</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                  <?php foreach ($proximosAgendamentos as $agendamento): ?>
                    <tr class="hover:bg-slate-50">
                      <td class="whitespace-nowrap px-5 py-3 text-slate-600"><?= h((new DateTimeImmutable($agendamento['data_hora_inicio']))->format('d/m H:i')) ?></td>
                      <td class="px-5 py-3 font-medium text-slate-800"><?= h($agendamento['cliente_nome']) ?></td>
                      <td class="px-5 py-3 text-slate-600"><?= h($agendamento['servico_nome']) ?></td>
                      <td class="px-5 py-3 text-slate-600"><?= h($agendamento['profissional_nome']) ?></td>
                      <td class="px-5 py-3"><span class="rounded-full bg-indigo-50 px-2.5 py-1 text-xs text-indigo-700"><?= h($statusLabel[$agendamento['status']] ?? ucfirst($agendamento['status'])) ?></span></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </article>

        <article class="rounded-xl border border-slate-200 bg-white p-5">
          <h2 class="text-sm font-semibold text-slate-900">Visão da empresa</h2>
          <p class="mt-1 text-xs text-slate-400">Indicadores operacionais atuais</p>
          <dl class="mt-5 space-y-4">
            <div class="flex items-center justify-between"><dt class="text-sm text-slate-600">Serviços ativos</dt><dd class="font-semibold text-slate-900"><?= $totalServicosAtivos ?></dd></div>
            <div class="flex items-center justify-between"><dt class="text-sm text-slate-600">Profissionais ativos</dt><dd class="font-semibold text-slate-900"><?= $totalProfissionaisAtivos ?></dd></div>
            <div class="flex items-center justify-between gap-3"><dt class="text-sm text-slate-600">Recebimentos de comandas · mês</dt><dd class="text-right font-semibold text-slate-900"><?= $recebimentosComandasMes === null ? 'Não disponível' : h(moeda($recebimentosComandasMes)) ?></dd></div>
            <div class="flex items-center justify-between"><dt class="text-sm text-slate-600">Plano cadastrado</dt><dd class="max-w-[55%] truncate font-semibold text-slate-900"><?= h($empresa['plano'] ?: 'Não definido') ?></dd></div>
          </dl>
          <?php if ($ehOwner): ?>
            <div class="mt-5 flex flex-wrap gap-2 border-t border-slate-100 pt-4">
              <a href="/owner/servicos.php" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Gerenciar serviços</a>
              <a href="/owner/profissionais.php" class="rounded-lg border border-slate-200 px-3 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">Gerenciar equipe</a>
            </div>
          <?php else: ?>
            <a href="/profissional/perfil.php" class="mt-5 inline-flex border-t border-slate-100 pt-4 text-xs font-medium text-indigo-600 hover:text-indigo-700">Acessar meu perfil →</a>
          <?php endif; ?>
        </article>
      </section>
    </main>
  </div>
</div>
</body>
</html>
