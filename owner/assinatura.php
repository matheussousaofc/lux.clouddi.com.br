<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/theme.php';
iniciarSessao();

$tipo = (string) ($_SESSION['tipo'] ?? '');
$companyId = (int) ($_SESSION['company_id'] ?? 0);
if (!in_array($tipo, ['owner', 'profissional'], true) || $companyId < 1) {
    header('Location: /owner/login.php');
    exit;
}

$stmt = getDB()->prepare('
    SELECT nome_fantasia, status_mensalidade, plano, valor_mensalidade
    FROM companies
    WHERE id = ?
');
$stmt->execute([$companyId]);
$empresa = $stmt->fetch();
if (!$empresa) {
    http_response_code(404);
    exit('Empresa não encontrada.');
}

$ativa = empresaTemAcessoAtivo($companyId);
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="/assets/img/favicon.png"><title>Acesso da assinatura · AgendAÍ</title><script src="https://cdn.tailwindcss.com"></script><link rel="stylesheet" href="/assets/css/lux-theme.css"><style>:root{<?= luxThemeVariablesForCompany($companyId) ?>}</style></head>
<body class="app-theme app-auth flex min-h-screen items-center justify-center bg-slate-50 p-4 text-slate-800">
<main class="w-full max-w-lg rounded-2xl border bg-white p-6 shadow-sm sm:p-8">
  <div class="mb-2">
    <img class="auth-brand__logo" src="/assets/img/logo.png" alt="AgendAÍ">
    <p class="mt-2 text-sm font-semibold text-sky-800"><?= htmlspecialchars($empresa['nome_fantasia'], ENT_QUOTES, 'UTF-8') ?></p>
  </div>
  <h1 class="mt-2 text-xl font-bold"><?= $ativa ? 'Assinatura ativa' : 'Acesso indisponível' ?></h1>
  <p class="mt-3 text-sm leading-6 text-slate-600">
    Status atual: <strong><?= htmlspecialchars(ucfirst($empresa['status_mensalidade']), ENT_QUOTES, 'UTF-8') ?></strong>.
    <?php if (!$ativa): ?>Fale com o suporte ou com o administrador do sistema para regularizar o acesso.<?php else: ?>O acesso da empresa está liberado.<?php endif; ?>
  </p>
  <div class="mt-5 rounded-lg bg-slate-50 p-4 text-sm">
    <p><span class="text-slate-500">Plano:</span> <?= htmlspecialchars($empresa['plano'] ?: 'Não definido', ENT_QUOTES, 'UTF-8') ?></p>
    <p class="mt-1"><span class="text-slate-500">Mensalidade cadastrada:</span>
      <?= $empresa['valor_mensalidade'] !== null ? 'R$ ' . number_format((float) $empresa['valor_mensalidade'], 2, ',', '.') : 'Não definida' ?>
    </p>
  </div>
  <p class="mt-4 text-xs leading-5 text-amber-800">O sistema ainda não possui gateway de pagamento configurado. Esta tela informa o status gerenciado manualmente; não há cobrança ou confirmação automática.</p>
  <div class="mt-6 flex flex-wrap gap-3">
    <?php if ($ativa): ?><a href="<?= $tipo === 'profissional' ? '/owner/agenda.php' : '/owner/dashboard.php' ?>" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white">Voltar ao sistema</a><?php endif; ?>
    <a href="/includes/logout.php" class="rounded-lg border px-4 py-2 text-sm font-medium text-slate-700">Sair</a>
  </div>
</main>
</body>
</html>
