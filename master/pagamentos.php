<?php
require_once __DIR__ . '/../includes/auth.php';
exigirMaster();
$masterCurrentPage = 'pagamentos';
$masterPageTitle = 'Configuração de pagamento';
$masterPageSubtitle = 'Preparação para a futura integração com Mercado Pago.';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>"><title>Pagamento · Master</title><script src="https://cdn.tailwindcss.com"></script><link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>"></head>
<body class="app-theme app-master min-h-screen bg-slate-50 text-slate-800">
<?php require __DIR__ . '/../includes/master_navigation.php'; ?>
<main class="app-master-dashboard mx-auto max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">
  <section class="rounded-xl border border-amber-300 bg-amber-50 p-5">
    <h2 class="text-lg font-semibold">Mercado Pago · integração pendente</h2>
    <p class="mt-2 text-sm">O provedor foi escolhido, mas não está conectado. Não informe credenciais nesta tela: o armazenamento seguro e a validação ainda precisam ser implementados.</p>
  </section>
  <section class="grid gap-4 md:grid-cols-2" aria-label="Etapas da integração">
    <article class="rounded-xl border bg-white p-5 shadow-sm"><h2 class="font-semibold">Credenciais e ambiente</h2><p class="mt-2 text-sm text-slate-600">A futura integração deverá usar segredos fora da raiz pública e separar testes de produção. Nenhuma credencial é coletada ou exibida aqui.</p></article>
    <article class="rounded-xl border bg-white p-5 shadow-sm"><h2 class="font-semibold">Planos e recorrência</h2><p class="mt-2 text-sm text-slate-600">Os preços mensais e anuais são configurados no cadastro de planos. Sua vinculação ao provedor e as renovações automáticas ainda não estão disponíveis.</p><a class="mt-3 inline-block text-sm font-semibold text-indigo-800 underline" href="/master/assinaturas.php">Gerenciar planos</a></article>
    <article class="rounded-xl border bg-white p-5 shadow-sm"><h2 class="font-semibold">Confirmação de pagamentos</h2><p class="mt-2 text-sm text-slate-600">Será necessário validar notificações do provedor, registrar transações de forma idempotente e reconciliar os estados antes de liberar acesso automaticamente.</p></article>
    <article class="rounded-xl border bg-white p-5 shadow-sm"><h2 class="font-semibold">Falhas e cancelamentos</h2><p class="mt-2 text-sm text-slate-600">O tratamento de falhas, retentativas, cancelamentos no provedor e monitoramento ainda dependem da integração.</p></article>
  </section>
</main>
</body>
</html>
