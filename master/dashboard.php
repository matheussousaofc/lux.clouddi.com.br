<?php
require_once __DIR__ . '/../includes/auth.php';
exigirMaster();

$pdo = getDB();

$totalEmpresas = (int) $pdo->query('SELECT COUNT(*) FROM companies')->fetchColumn();
$ativas    = (int) $pdo->query("SELECT COUNT(*) FROM companies WHERE status_mensalidade = 'ativa'")->fetchColumn();
$atrasadas = (int) $pdo->query("SELECT COUNT(*) FROM companies WHERE status_mensalidade = 'atrasada'")->fetchColumn();
$suspensas = (int) $pdo->query("SELECT COUNT(*) FROM companies WHERE status_mensalidade = 'suspensa'")->fetchColumn();
$canceladas = (int) $pdo->query("SELECT COUNT(*) FROM companies WHERE status_mensalidade = 'cancelada'")->fetchColumn();

$receitaPrevista = (float) $pdo->query("SELECT COALESCE(SUM(valor_mensalidade),0) FROM companies WHERE status_mensalidade = 'ativa'")->fetchColumn();
$receitaEmRisco  = (float) $pdo->query("SELECT COALESCE(SUM(valor_mensalidade),0) FROM companies WHERE status_mensalidade IN ('atrasada','suspensa')")->fetchColumn();

$totalServicos = (int) $pdo->query('SELECT COUNT(*) FROM servicos')->fetchColumn();

$ultimasEmpresas = $pdo->query('
    SELECT id, nome_fantasia, plano, valor_mensalidade, status_mensalidade, criado_em
    FROM companies
    ORDER BY criado_em DESC
    LIMIT 6
')->fetchAll();

function badge(string $status): string
{
    $map = [
        'ativa'     => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'atrasada'  => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        'suspensa'  => 'bg-orange-50 text-orange-700 ring-orange-600/20',
        'cancelada' => 'bg-red-50 text-red-700 ring-red-600/20',
    ];
    $cls = $map[$status] ?? 'bg-gray-50 text-gray-700 ring-gray-600/20';
    return '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium ring-1 ring-inset ' . $cls . '">' . ucfirst(htmlspecialchars($status)) . '</span>';
}

function moeda(?float $v): string
{
    return $v !== null ? 'R$ ' . number_format($v, 2, ',', '.') : '—';
}
$masterCurrentPage = 'dashboard';
$masterPageTitle = 'Visão geral';
$masterPageSubtitle = 'Acompanhe empresas, assinaturas e indicadores do sistema.';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="/assets/img/favicon.png">
<title>Dashboard — Painel Master</title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
  body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; }
  ::-webkit-scrollbar { width: 6px; height: 6px; }
  ::-webkit-scrollbar-thumb { background: #e5e7eb; border-radius: 3px; }
</style>
<link rel="stylesheet" href="/assets/css/lux-theme.css">
</head>
<body class="app-theme app-master bg-slate-50 text-slate-800 min-h-screen">
<?php require __DIR__ . '/../includes/master_navigation.php'; ?>
<main class="app-master-dashboard mx-auto max-w-7xl space-y-8 p-4 sm:p-6 lg:p-8">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <p class="text-sm text-slate-500">Indicadores consolidados e atividade recente.</p>
        <a href="/master/empresas.php" class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 transition">Nova empresa</a>
      </div>

      <!-- KPIs -->
      <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-5">
          <p class="text-xs font-medium text-slate-400 uppercase tracking-wide">Empresas ativas</p>
          <p class="mt-2 text-2xl font-semibold text-slate-900"><?= $ativas ?></p>
          <p class="mt-1 text-xs text-slate-400">de <?= $totalEmpresas ?> cadastradas</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-5">
          <p class="text-xs font-medium text-slate-400 uppercase tracking-wide">Receita mensal prevista</p>
          <p class="mt-2 text-2xl font-semibold text-emerald-600"><?= moeda($receitaPrevista) ?></p>
          <p class="mt-1 text-xs text-slate-400">mensalidades ativas</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-5">
          <p class="text-xs font-medium text-slate-400 uppercase tracking-wide">Receita em risco</p>
          <p class="mt-2 text-2xl font-semibold text-amber-600"><?= moeda($receitaEmRisco) ?></p>
          <p class="mt-1 text-xs text-slate-400"><?= $atrasadas ?> atrasada(s) · <?= $suspensas ?> suspensa(s)</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-5">
          <p class="text-xs font-medium text-slate-400 uppercase tracking-wide">Serviços cadastrados</p>
          <p class="mt-2 text-2xl font-semibold text-slate-900"><?= $totalServicos ?></p>
          <p class="mt-1 text-xs text-slate-400">em todas as empresas</p>
        </div>
      </section>

      <!-- Status breakdown -->
      <section class="bg-white rounded-xl border border-slate-200 p-6">
        <h2 class="text-sm font-semibold text-slate-900 mb-4">Distribuição por status</h2>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
          <div class="flex items-center gap-3">
            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
            <div>
              <p class="text-sm font-medium text-slate-800"><?= $ativas ?></p>
              <p class="text-xs text-slate-400">Ativas</p>
            </div>
          </div>
          <div class="flex items-center gap-3">
            <span class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
            <div>
              <p class="text-sm font-medium text-slate-800"><?= $atrasadas ?></p>
              <p class="text-xs text-slate-400">Atrasadas</p>
            </div>
          </div>
          <div class="flex items-center gap-3">
            <span class="w-2.5 h-2.5 rounded-full bg-orange-500"></span>
            <div>
              <p class="text-sm font-medium text-slate-800"><?= $suspensas ?></p>
              <p class="text-xs text-slate-400">Suspensas</p>
            </div>
          </div>
          <div class="flex items-center gap-3">
            <span class="w-2.5 h-2.5 rounded-full bg-red-500"></span>
            <div>
              <p class="text-sm font-medium text-slate-800"><?= $canceladas ?></p>
              <p class="text-xs text-slate-400">Canceladas</p>
            </div>
          </div>
        </div>
      </section>

      <!-- Últimas empresas -->
      <section class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="flex items-center justify-between px-6 py-4 border-b border-slate-200">
          <h2 class="text-sm font-semibold text-slate-900">Empresas recentes</h2>
          <a href="/master/empresas.php" class="text-xs font-medium text-indigo-600 hover:text-indigo-700">Ver todas →</a>
        </div>

        <?php if (empty($ultimasEmpresas)): ?>
          <p class="text-sm text-slate-400 px-6 py-8 text-center">Nenhuma empresa cadastrada ainda.</p>
        <?php else: ?>
          <table class="w-full text-sm">
            <thead>
              <tr class="text-left text-slate-400 bg-slate-50 border-b border-slate-200">
                <th class="py-3 px-6 font-medium">Empresa</th>
                <th class="py-3 px-6 font-medium">Plano</th>
                <th class="py-3 px-6 font-medium">Mensalidade</th>
                <th class="py-3 px-6 font-medium">Status</th>
                <th class="py-3 px-6 font-medium">Cadastrada em</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($ultimasEmpresas as $e): ?>
                <tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50/60 transition">
                  <td class="py-3 px-6 font-medium text-slate-800"><?= htmlspecialchars($e['nome_fantasia']) ?></td>
                  <td class="py-3 px-6 text-slate-500"><?= htmlspecialchars($e['plano'] ?? '—') ?></td>
                  <td class="py-3 px-6 text-slate-500"><?= moeda($e['valor_mensalidade'] !== null ? (float) $e['valor_mensalidade'] : null) ?></td>
                  <td class="py-3 px-6"><?= badge($e['status_mensalidade']) ?></td>
                  <td class="py-3 px-6 text-slate-400"><?= date('d/m/Y', strtotime($e['criado_em'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </section>

    </main>

</body>
</html>
