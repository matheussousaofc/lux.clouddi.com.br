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
$assinaturasAtivas = (int) $pdo->query("SELECT COUNT(*) FROM company_subscriptions WHERE status = 'ativa'")->fetchColumn();
$assinaturasPendentes = (int) $pdo->query("SELECT COUNT(*) FROM company_subscriptions WHERE status IN ('pendente','atrasada')")->fetchColumn();
$nomeMaster = trim((string) ($_SESSION['nome'] ?? ''));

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
$statusEmpresas = [
    ['label' => 'Ativas', 'total' => $ativas, 'classe' => 'is-active'],
    ['label' => 'Atrasadas', 'total' => $atrasadas, 'classe' => 'is-late'],
    ['label' => 'Suspensas', 'total' => $suspensas, 'classe' => 'is-suspended'],
    ['label' => 'Canceladas', 'total' => $canceladas, 'classe' => 'is-cancelled'],
];
$totalEmpresasParaBarra = max(1, $totalEmpresas);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>">
<title>Visão geral · UPLY</title>
<script src="https://cdn.tailwindcss.com"></script>
<style>
  body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; }
  ::-webkit-scrollbar { width: 6px; height: 6px; }
  ::-webkit-scrollbar-thumb { background: #e5e7eb; border-radius: 3px; }
</style>
<link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="app-theme app-master bg-slate-50 text-slate-800 min-h-screen">
<?php require __DIR__ . '/../includes/master_navigation.php'; ?>
<main class="app-master-dashboard master-dashboard mx-auto max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">
  <section class="dashboard-welcome" aria-labelledby="master-welcome-title">
    <div class="dashboard-welcome__copy">
      <p class="dashboard-eyebrow">Visão da plataforma</p>
      <h2 id="master-welcome-title">Olá, <?= htmlspecialchars($nomeMaster !== '' ? $nomeMaster : 'Master', ENT_QUOTES, 'UTF-8') ?>.</h2>
      <p>Gerencie empresas, acompanhe assinaturas e consulte os principais indicadores do UPLY em um só lugar.</p>
    </div>
    <div class="dashboard-welcome__actions">
      <a href="/master/empresas.php" class="dashboard-action dashboard-action--primary">Cadastrar empresa</a>
      <a href="/master/assinaturas.php" class="dashboard-action dashboard-action--secondary">Planos e assinaturas</a>
    </div>
  </section>

  <section class="grid gap-4 md:grid-cols-3" aria-label="Resumo de assinaturas e cobranças">
    <article class="rounded-xl border bg-white p-5 shadow-sm"><h2 class="text-sm font-semibold">Assinaturas ativas</h2><p class="mt-2 text-2xl font-bold"><?= $assinaturasAtivas ?></p><a class="mt-2 inline-block text-sm text-indigo-800 underline" href="/master/assinaturas.php">Ver assinaturas</a></article>
    <article class="rounded-xl border bg-white p-5 shadow-sm"><h2 class="text-sm font-semibold">Assinaturas pendentes ou atrasadas</h2><p class="mt-2 text-2xl font-bold"><?= $assinaturasPendentes ?></p><p class="mt-2 text-xs text-slate-600">Status manual, não confirma pagamento.</p></article>
    <article class="rounded-xl border bg-white p-5 shadow-sm"><h2 class="text-sm font-semibold">Cobranças recentes</h2><p class="mt-2 text-sm text-slate-600">Indisponíveis: ainda não há gateway integrado.</p><a class="mt-2 inline-block text-sm text-indigo-800 underline" href="/master/financeiro.php">Abrir financeiro</a></article>
  </section>

  <section class="master-metric-grid" aria-label="Indicadores da plataforma">
    <article class="master-metric-card">
      <div class="master-metric-card__heading">
        <p class="master-metric-card__label">Empresas ativas</p>
        <span class="master-metric-icon is-primary" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21h18M5 21V7l8-4v18M19 21V11l-6-4M9 9v.01M9 12v.01M9 15v.01M9 18v.01M15 14v.01M15 17v.01"/></svg>
        </span>
      </div>
      <p class="master-metric-card__value"><?= $ativas ?></p>
      <p class="master-metric-card__note">de <?= $totalEmpresas ?> empresas cadastradas</p>
    </article>
    <article class="master-metric-card">
      <div class="master-metric-card__heading">
        <p class="master-metric-card__label">Receita mensal prevista</p>
        <span class="master-metric-icon is-success" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
        </span>
      </div>
      <p class="master-metric-card__value is-success"><?= moeda($receitaPrevista) ?></p>
      <p class="master-metric-card__note">equivalente mensal de empresas ativas; não é pagamento recebido</p>
    </article>
    <article class="master-metric-card">
      <div class="master-metric-card__heading">
        <p class="master-metric-card__label">Receita em risco</p>
        <span class="master-metric-icon is-warning" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4m0 4h.01M10.3 3.9 1.8 18.5A1.7 1.7 0 0 0 3.3 21h17.4a1.7 1.7 0 0 0 1.5-2.5L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
        </span>
      </div>
      <p class="master-metric-card__value is-warning"><?= moeda($receitaEmRisco) ?></p>
      <p class="master-metric-card__note"><?= $atrasadas ?> atrasada(s) · <?= $suspensas ?> suspensa(s)</p>
    </article>
    <article class="master-metric-card">
      <div class="master-metric-card__heading">
        <p class="master-metric-card__label">Serviços cadastrados</p>
        <span class="master-metric-icon is-neutral" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16M4 12h16M4 19h16M8 5v.01M8 12v.01M8 19v.01"/></svg>
        </span>
      </div>
      <p class="master-metric-card__value"><?= $totalServicos ?></p>
      <p class="master-metric-card__note">somando todas as empresas</p>
    </article>
  </section>

  <section class="master-dashboard-grid" aria-label="Resumo e empresas recentes">
    <article class="master-dashboard-card master-status-card">
      <header class="master-dashboard-card__header">
        <div>
          <p class="dashboard-eyebrow">Acompanhamento</p>
          <h2>Empresas por status</h2>
        </div>
        <a href="/master/empresas.php" class="master-dashboard-card__link">Ver empresas</a>
      </header>
      <p class="master-status-total"><strong><?= $totalEmpresas ?></strong><span>empresas cadastradas</span></p>
      <div class="master-status-bar" role="img" aria-label="Distribuição das <?= $totalEmpresas ?> empresas por status">
        <?php foreach ($statusEmpresas as $item): ?>
          <span class="master-status-bar__segment <?= $item['classe'] ?>" style="width: <?= number_format(($item['total'] / $totalEmpresasParaBarra) * 100, 2, '.', '') ?>%"></span>
        <?php endforeach; ?>
      </div>
      <ul class="master-status-list">
        <?php foreach ($statusEmpresas as $item): ?>
          <li>
            <span class="master-status-list__label"><span class="master-status-dot <?= $item['classe'] ?>" aria-hidden="true"></span><?= $item['label'] ?></span>
            <strong><?= $item['total'] ?></strong>
          </li>
        <?php endforeach; ?>
      </ul>
    </article>

    <article class="master-dashboard-card master-recent-card">
      <header class="master-dashboard-card__header">
        <div>
          <p class="dashboard-eyebrow">Atividade</p>
          <h2>Empresas recentes</h2>
        </div>
        <a href="/master/empresas.php" class="master-dashboard-card__link">Ver todas</a>
      </header>
      <?php if (empty($ultimasEmpresas)): ?>
        <p class="master-empty-state">Nenhuma empresa cadastrada ainda.</p>
      <?php else: ?>
        <div class="master-recent-table-scroll">
          <table class="master-recent-table">
            <thead>
              <tr>
                <th scope="col">Empresa</th>
                <th scope="col">Plano</th>
                <th scope="col">Mensalidade</th>
                <th scope="col">Status</th>
                <th scope="col">Cadastro</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($ultimasEmpresas as $e): ?>
                <tr>
                  <td class="master-recent-table__company"><?= htmlspecialchars($e['nome_fantasia'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td><?= htmlspecialchars($e['plano'] ?? '—', ENT_QUOTES, 'UTF-8') ?></td>
                  <td><?= moeda($e['valor_mensalidade'] !== null ? (float) $e['valor_mensalidade'] : null) ?></td>
                  <td><?= badge($e['status_mensalidade']) ?></td>
                  <td><?= date('d/m/Y', strtotime($e['criado_em'])) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </article>
  </section>
</main>

</body>
</html>
