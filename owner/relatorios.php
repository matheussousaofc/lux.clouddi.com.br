<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/theme.php';
require_once __DIR__ . '/../includes/comanda_pagamentos.php';
exigirOwner();

$pdo = getDB();
$companyId = companyIdDoOwner();
$erro = '';
$inicio = (string) ($_GET['inicio'] ?? date('Y-m-01'));
$fim = (string) ($_GET['fim'] ?? date('Y-m-d'));

function hRelatorio(string|null $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function dataRelatorioValida(string $value): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
        return false;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d') === $value;
}

$validPeriod = dataRelatorioValida($inicio)
    && dataRelatorioValida($fim)
    && $fim >= $inicio
    && (int) (new DateTimeImmutable($inicio))->diff(new DateTimeImmutable($fim))->days <= 365;
if (!$validPeriod) {
    $erro = 'Informe um período válido de até 366 dias.';
}

$relatorioDisponivel = false;
$linhasProfissionais = [];
$resumoProfissionais = [];
$movimentacoes = [];
$totalEntradas = 0.0;
$totalSaidas = 0.0;
$saldoInicialCaixas = 0.0;
$saldoFinalCaixas = 0.0;
$valorComissoes = 0.0;
$sincronizacaoCaixaDisponivel = comandaPagamentoCashSyncDisponivel($pdo);
$formasPagamentoLabels = [
    'dinheiro' => 'Dinheiro',
    'cartao_debito' => 'Cartão de débito',
    'cartao_credito' => 'Cartão de crédito',
    'pix' => 'PIX',
    'outro' => 'Outro',
];

if ($validPeriod) {
    $stmt = $pdo->prepare('
        SELECT
            SUM(table_name = "agendamentos" AND column_name = "concluido_em") AS tem_concluido_em,
            SUM(table_name = "agendamento_servicos" AND column_name = "comissao_percentual") AS tem_comissao
        FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND ((table_name = "agendamentos" AND column_name = "concluido_em")
            OR (table_name = "agendamento_servicos" AND column_name = "comissao_percentual"))
    ');
    $stmt->execute();
    $colunasRelatorio = $stmt->fetch();
    if ((int) $colunasRelatorio['tem_concluido_em'] !== 1 || (int) $colunasRelatorio['tem_comissao'] !== 1) {
        $erro = 'Aplique a migração de dados de agendamento e comissão antes de consultar os relatórios.';
    } else {
        $relatorioDisponivel = true;
    }
}

if ($relatorioDisponivel) {
    $inicioSql = $inicio . ' 00:00:00';
    $fimSql = date('Y-m-d 00:00:00', strtotime($fim . ' +1 day'));

    $stmt = $pdo->prepare('
        SELECT a.id AS agendamento_id, a.codigo AS agendamento_codigo, a.concluido_em,
               ags.ordem, ags.valor,
               p.id AS profissional_id, p.nome AS profissional_nome,
               c.nome_completo AS cliente_nome, s.nome AS servico_nome,
               COALESCE(ags.comissao_percentual, NULLIF(ps.comissao_percentual, 0), p.comissao_percentual, 0)
                   AS comissao_percentual,
               ROUND(ags.valor * COALESCE(
                   ags.comissao_percentual, NULLIF(ps.comissao_percentual, 0), p.comissao_percentual, 0
               ) / 100, 2) AS comissao_valor
        FROM agendamentos a
        JOIN agendamento_servicos ags ON ags.agendamento_id = a.id
        JOIN profissionais p ON p.id = ags.profissional_id AND p.company_id = a.company_id
        JOIN clientes c ON c.id = a.cliente_id AND c.company_id = a.company_id
        JOIN servicos s ON s.id = ags.servico_id AND s.company_id = a.company_id
        LEFT JOIN profissional_servicos ps
          ON ps.profissional_id = ags.profissional_id AND ps.servico_id = ags.servico_id
        WHERE a.company_id = ? AND a.status = "concluido"
          AND a.concluido_em >= ? AND a.concluido_em < ?
        ORDER BY p.nome, a.concluido_em, a.codigo, ags.ordem
    ');
    $stmt->execute([$companyId, $inicioSql, $fimSql]);
    $linhasProfissionais = $stmt->fetchAll();

    foreach ($linhasProfissionais as $linha) {
        $profissionalId = (int) $linha['profissional_id'];
        if (!isset($resumoProfissionais[$profissionalId])) {
            $resumoProfissionais[$profissionalId] = [
                'nome' => (string) $linha['profissional_nome'],
                'agendamentos' => [],
                'valor_servicos' => 0.0,
                'comissao' => 0.0,
            ];
        }
        $resumoProfissionais[$profissionalId]['agendamentos'][(int) $linha['agendamento_id']] = true;
        $resumoProfissionais[$profissionalId]['valor_servicos'] += (float) $linha['valor'];
        $resumoProfissionais[$profissionalId]['comissao'] += (float) $linha['comissao_valor'];
        $valorComissoes += (float) $linha['comissao_valor'];
    }

    $metodoSelect = $sincronizacaoCaixaDisponivel
        ? 'cp.forma_pagamento'
        : 'NULL AS forma_pagamento';
    $pagamentoJoin = $sincronizacaoCaixaDisponivel
        ? 'LEFT JOIN comanda_pagamentos cp ON cp.cash_transaction_id = ct.id'
        : 'LEFT JOIN comanda_pagamentos cp ON 1 = 0';
    $stmt = $pdo->prepare('
        SELECT ct.codigo, ct.criado_em, ct.tipo, ct.valor, ct.descricao, ct.categoria,
               ' . $metodoSelect . ',
               c.codigo AS comanda_codigo, cli.nome_completo AS cliente_nome
        FROM cash_transactions ct
        JOIN cash_registers cr ON cr.id = ct.cash_register_id AND cr.company_id = ?
        ' . $pagamentoJoin . '
        LEFT JOIN comandas c ON c.id = cp.comanda_id AND c.company_id = cr.company_id
        LEFT JOIN clientes cli ON cli.id = c.cliente_id AND cli.company_id = c.company_id
        WHERE cr.company_id = ? AND ct.criado_em >= ? AND ct.criado_em < ?
        ORDER BY ct.criado_em DESC, ct.id DESC
    ');
    $stmt->execute([$companyId, $companyId, $inicioSql, $fimSql]);
    $movimentacoes = $stmt->fetchAll();
    foreach ($movimentacoes as $movimentacao) {
        if ($movimentacao['tipo'] === 'entrada') {
            $totalEntradas += (float) $movimentacao['valor'];
        } else {
            $totalSaidas += (float) $movimentacao['valor'];
        }
    }

    $stmt = $pdo->prepare('
        SELECT COALESCE(SUM(saldo_inicial), 0) AS saldo_inicial,
               COALESCE(SUM(COALESCE(saldo_final_calculado, saldo_final_informado)), 0) AS saldo_final
        FROM cash_registers
        WHERE company_id = ? AND data_abertura >= ? AND data_abertura < ?
    ');
    $stmt->execute([$companyId, $inicioSql, $fimSql]);
    $saldosCaixa = $stmt->fetch();
    $saldoInicialCaixas = (float) $saldosCaixa['saldo_inicial'];
    $saldoFinalCaixas = (float) $saldosCaixa['saldo_final'];
}

?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>">
<title>Relatórios · UPLY</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>">
<style>:root{<?= luxThemeVariablesForCompany($companyId) ?>}</style>
</head>
<body class="app-theme app-owner min-h-screen bg-gray-50 text-gray-800">
<?php
$appCurrentPage = 'relatorios';
$appPageTitle = 'Relatórios';
$appPageSubtitle = 'Confira os serviços por profissional e as movimentações consolidadas do caixa.';
require __DIR__ . '/../includes/app_navigation.php';
?>
<main class="mx-auto max-w-7xl space-y-5 p-4 sm:p-6">
  <?php if ($erro !== ''): ?><p role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"><?= hRelatorio($erro) ?></p><?php endif; ?>
  <form method="get" class="grid gap-3 rounded-xl border bg-white p-4 shadow-sm sm:grid-cols-[1fr_1fr_auto] sm:items-end">
    <label class="text-sm font-medium text-gray-700">Data inicial
      <input type="date" name="inicio" value="<?= hRelatorio($inicio) ?>" required class="mt-1 w-full rounded-lg border px-3 py-2">
    </label>
    <label class="text-sm font-medium text-gray-700">Data final
      <input type="date" name="fim" value="<?= hRelatorio($fim) ?>" required class="mt-1 w-full rounded-lg border px-3 py-2">
    </label>
    <button class="rounded-lg bg-purple-600 px-4 py-2 text-sm font-semibold text-white hover:bg-purple-700">Gerar relatórios</button>
  </form>

  <?php if ($relatorioDisponivel): ?>
    <section class="space-y-4 rounded-xl border bg-white p-5 shadow-sm">
      <div>
        <h2 class="font-semibold">Atendimentos e comissões por profissional</h2>
        <p class="mt-1 text-sm text-gray-500">A comissão usa a taxa salva no atendimento no momento da conclusão. Os valores são apurados, não significam que já foram pagos.</p>
      </div>
      <?php if (!$linhasProfissionais): ?>
        <p class="rounded-lg bg-gray-50 p-4 text-sm text-gray-600">Nenhum atendimento concluído no período selecionado.</p>
      <?php else: ?>
        <?php foreach ($resumoProfissionais as $profissionalId => $resumo): ?>
          <article class="overflow-hidden rounded-lg border">
            <header class="flex flex-col gap-2 bg-gray-50 p-4 sm:flex-row sm:items-center sm:justify-between">
              <div>
                <h3 class="font-semibold"><?= hRelatorio($resumo['nome']) ?></h3>
                <p class="text-xs text-gray-500"><?= count($resumo['agendamentos']) ?> atendimento(s) · Serviços: R$ <?= number_format($resumo['valor_servicos'], 2, ',', '.') ?></p>
              </div>
              <p class="text-sm font-semibold text-emerald-800">Comissão apurada: R$ <?= number_format($resumo['comissao'], 2, ',', '.') ?></p>
            </header>
            <div class="overflow-x-auto">
              <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="text-xs uppercase text-gray-500">
                  <tr><th class="px-4 py-3">Conclusão</th><th class="px-4 py-3">Atendimento / cliente</th><th class="px-4 py-3">Serviço</th><th class="px-4 py-3 text-right">Valor</th><th class="px-4 py-3 text-right">Comissão</th></tr>
                </thead>
                <tbody class="divide-y">
                  <?php foreach ($linhasProfissionais as $linha): if ((int) $linha['profissional_id'] !== (int) $profissionalId) continue; ?>
                    <tr>
                      <td class="whitespace-nowrap px-4 py-3"><?= hRelatorio((new DateTimeImmutable($linha['concluido_em']))->format('d/m/Y H:i')) ?></td>
                      <td class="px-4 py-3"><?= hRelatorio($linha['agendamento_codigo']) ?> · <?= hRelatorio($linha['cliente_nome']) ?></td>
                      <td class="px-4 py-3"><?= hRelatorio($linha['servico_nome']) ?></td>
                      <td class="whitespace-nowrap px-4 py-3 text-right">R$ <?= number_format((float) $linha['valor'], 2, ',', '.') ?></td>
                      <td class="whitespace-nowrap px-4 py-3 text-right">R$ <?= number_format((float) $linha['comissao_valor'], 2, ',', '.') ?> <span class="text-xs text-gray-500">(<?= number_format((float) $linha['comissao_percentual'], 2, ',', '.') ?>%)</span></td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>

    <section class="space-y-4 rounded-xl border bg-white p-5 shadow-sm">
      <div>
        <h2 class="font-semibold">Consolidado do caixa</h2>
        <p class="mt-1 text-sm text-gray-500">Cada movimento do caixa aparece uma vez; recebimentos de comandas não são somados novamente pela tabela de pagamentos.</p>
      </div>
      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <article class="rounded-lg bg-emerald-50 p-3"><p class="text-xs text-emerald-800">Entradas</p><p class="mt-1 font-semibold text-emerald-900">R$ <?= number_format($totalEntradas, 2, ',', '.') ?></p></article>
        <article class="rounded-lg bg-rose-50 p-3"><p class="text-xs text-rose-800">Saídas</p><p class="mt-1 font-semibold text-rose-900">R$ <?= number_format($totalSaidas, 2, ',', '.') ?></p></article>
        <article class="rounded-lg bg-gray-50 p-3"><p class="text-xs text-gray-600">Variação líquida</p><p class="mt-1 font-semibold">R$ <?= number_format($totalEntradas - $totalSaidas, 2, ',', '.') ?></p></article>
        <article class="rounded-lg bg-gray-50 p-3"><p class="text-xs text-gray-600">Saldo inicial dos caixas abertos no período</p><p class="mt-1 font-semibold">R$ <?= number_format($saldoInicialCaixas, 2, ',', '.') ?></p></article>
        <article class="rounded-lg bg-amber-50 p-3"><p class="text-xs text-amber-800">Comissões apuradas (a pagar)</p><p class="mt-1 font-semibold text-amber-900">R$ <?= number_format($valorComissoes, 2, ',', '.') ?></p></article>
      </div>
      <?php if ($saldoFinalCaixas > 0): ?><p class="text-xs text-gray-500">Saldo final calculado/declarado dos caixas abertos no período: R$ <?= number_format($saldoFinalCaixas, 2, ',', '.') ?>. Esse saldo é informativo e não é somado novamente às movimentações.</p><?php endif; ?>
      <?php if (!$sincronizacaoCaixaDisponivel): ?><p role="status" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">A forma de pagamento só ficará disponível nos recebimentos após aplicar a migração de sincronização do caixa. Os movimentos existentes continuam sendo listados uma vez.</p><?php endif; ?>
      <?php if (!$movimentacoes): ?>
        <p class="rounded-lg bg-gray-50 p-4 text-sm text-gray-600">Nenhuma movimentação no período selecionado.</p>
      <?php else: ?>
        <div class="overflow-x-auto rounded-lg border">
          <table class="w-full min-w-[760px] text-left text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500">
              <tr><th class="px-4 py-3">Data</th><th class="px-4 py-3">Movimentação</th><th class="px-4 py-3">Categoria / forma</th><th class="px-4 py-3 text-right">Valor</th></tr>
            </thead>
            <tbody class="divide-y">
              <?php foreach ($movimentacoes as $movimentacao): ?>
                <tr>
                  <td class="whitespace-nowrap px-4 py-3"><?= hRelatorio((new DateTimeImmutable($movimentacao['criado_em']))->format('d/m/Y H:i')) ?></td>
                  <td class="px-4 py-3">
                    <span class="font-medium"><?= hRelatorio($movimentacao['codigo']) ?> · <?= hRelatorio($movimentacao['descricao']) ?></span>
                    <?php if ($movimentacao['comanda_codigo']): ?><span class="block text-xs text-gray-500">Comanda <?= hRelatorio($movimentacao['comanda_codigo']) ?><?= $movimentacao['cliente_nome'] ? ' · ' . hRelatorio($movimentacao['cliente_nome']) : '' ?></span><?php endif; ?>
                  </td>
                  <td class="px-4 py-3"><?= hRelatorio($movimentacao['categoria'] ?? '—') ?><?= $movimentacao['forma_pagamento'] ? ' · ' . hRelatorio($formasPagamentoLabels[$movimentacao['forma_pagamento']] ?? $movimentacao['forma_pagamento']) : '' ?></td>
                  <td class="whitespace-nowrap px-4 py-3 text-right <?= $movimentacao['tipo'] === 'entrada' ? 'text-emerald-700' : 'text-rose-700' ?>"><?= $movimentacao['tipo'] === 'entrada' ? '+' : '−' ?> R$ <?= number_format((float) $movimentacao['valor'], 2, ',', '.') ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</main>
</body>
</html>
