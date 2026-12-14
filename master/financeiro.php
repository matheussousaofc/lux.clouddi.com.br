<?php
require_once __DIR__ . '/../includes/auth.php';
exigirMaster();

$masterCurrentPage = 'financeiro';
$masterPageTitle = 'Financeiro';
$masterPageSubtitle = 'Acompanhe vencimentos e atividades administrativas das assinaturas.';
$erro = '';
$vencimentos = [];
$eventos = [];
try {
    $pdo = getDB();
    $vencimentos = $pdo->query("
        SELECT c.nome_fantasia, c.codigo, cs.status, cs.ciclo, cs.proxima_cobranca, sp.duracao_dias
        FROM company_subscriptions cs
        JOIN companies c ON c.id = cs.company_id
        JOIN subscription_plans sp ON sp.id = cs.plan_id
        WHERE cs.proxima_cobranca IS NOT NULL AND cs.status IN ('ativa', 'pendente', 'atrasada')
        ORDER BY cs.proxima_cobranca, c.nome_fantasia
        LIMIT 50
    ")->fetchAll();
    $eventos = $pdo->query("
        SELECT e.tipo_evento, e.status_anterior, e.status_novo, e.criado_em, c.nome_fantasia, c.codigo
        FROM subscription_events e
        JOIN company_subscriptions cs ON cs.id = e.subscription_id
        JOIN companies c ON c.id = cs.company_id
        ORDER BY e.criado_em DESC, e.id DESC LIMIT 50
    ")->fetchAll();
} catch (PDOException $e) {
    error_log('Erro ao carregar financeiro Master: ' . $e->getMessage());
    $erro = 'Não foi possível carregar os dados financeiros. Tente novamente mais tarde.';
}
function financeiroH(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>"><title>Financeiro · Master</title><script src="https://cdn.tailwindcss.com"></script><link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>"></head>
<body class="app-theme app-master min-h-screen bg-slate-50 text-slate-800">
<?php require __DIR__ . '/../includes/master_navigation.php'; ?>
<main class="app-master-dashboard mx-auto max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">
  <?php if ($erro): ?><p role="alert" class="rounded-lg border border-red-300 bg-red-50 p-4 text-red-900"><?= financeiroH($erro) ?></p><?php endif; ?>
  <section class="rounded-xl border border-amber-300 bg-amber-50 p-5 text-amber-950">
    <h2 class="font-semibold">Cobranças, pagamentos e transações indisponíveis</h2>
    <p class="mt-2 text-sm">Ainda não existe integração de cobrança de assinaturas. Status e datas abaixo são administrativos, não comprovam pagamento nem representam cobranças geradas.</p>
    <a class="mt-3 inline-block text-sm font-semibold underline" href="/master/pagamentos.php">Ver configuração do Mercado Pago</a>
  </section>
  <?php if (!$erro): ?>
    <section class="overflow-hidden rounded-xl border bg-white shadow-sm">
      <header class="border-b p-5"><h2 class="font-semibold">Próximos vencimentos informados</h2><p class="mt-1 text-sm text-slate-600">Até 50 assinaturas; inclui datas passadas e prazos de teste. Não há renovação automática.</p></header>
      <?php if (!$vencimentos): ?><p class="p-6 text-sm text-slate-600">Nenhum vencimento informado.</p><?php else: ?>
      <div class="overflow-x-auto"><table class="w-full min-w-[600px] text-left text-sm"><thead class="bg-slate-100"><tr><th class="p-3" scope="col">Empresa</th><th class="p-3" scope="col">Ciclo</th><th class="p-3" scope="col">Data</th><th class="p-3" scope="col">Status manual</th></tr></thead><tbody class="divide-y">
      <?php foreach ($vencimentos as $v): ?><tr><td class="p-3"><?= financeiroH($v['codigo'] . ' · ' . $v['nome_fantasia']) ?></td><td class="p-3"><?= $v['duracao_dias'] !== null ? 'Teste' : financeiroH(ucfirst($v['ciclo'])) ?></td><td class="p-3"><?= date('d/m/Y', strtotime($v['proxima_cobranca'])) ?></td><td class="p-3"><?= financeiroH(ucfirst($v['status'])) ?></td></tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?>
    </section>
    <section class="overflow-hidden rounded-xl border bg-white shadow-sm">
      <header class="border-b p-5"><h2 class="font-semibold">Histórico administrativo</h2><p class="mt-1 text-sm text-slate-600">Últimos 50 eventos de assinatura. Não é histórico de transações.</p></header>
      <?php if (!$eventos): ?><p class="p-6 text-sm text-slate-600">Nenhum evento registrado.</p><?php else: ?>
      <div class="overflow-x-auto"><table class="w-full min-w-[650px] text-left text-sm"><thead class="bg-slate-100"><tr><th scope="col" class="p-3">Data</th><th scope="col" class="p-3">Empresa</th><th scope="col" class="p-3">Evento</th><th scope="col" class="p-3">Status anterior → novo</th></tr></thead><tbody class="divide-y">
      <?php foreach ($eventos as $evento): ?><tr><td class="p-3"><?= date('d/m/Y H:i', strtotime($evento['criado_em'])) ?></td><td class="p-3"><?= financeiroH($evento['codigo'] . ' · ' . $evento['nome_fantasia']) ?></td><td class="p-3"><?= financeiroH(str_replace('_', ' ', $evento['tipo_evento'])) ?></td><td class="p-3"><?= financeiroH($evento['status_anterior'] ?: '—') ?> → <?= financeiroH($evento['status_novo'] ?: '—') ?></td></tr><?php endforeach; ?>
      </tbody></table></div><?php endif; ?>
    </section>
  <?php endif; ?>
</main>
</body>
</html>
