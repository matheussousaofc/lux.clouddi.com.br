<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/cadastro_codigos.php';
exigirMaster();

$pdo = getDB();
$erro = '';
$sucesso = '';

function h(string|null $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirTokenCsrf();
    $acao = (string) ($_POST['acao'] ?? '');

    if (in_array($acao, ['criar_plano', 'editar_plano', 'excluir_plano', 'status_plano'], true)) {
        http_response_code(403);
        $erro = 'Os planos são fixos e só podem ser alterados no código-fonte.';
    } elseif ($acao === 'status_assinatura') {
        $subscriptionId = (int) ($_POST['subscription_id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        if ($subscriptionId < 1 || !in_array($status, ['pendente', 'ativa', 'atrasada', 'suspensa', 'cancelada'], true)) {
            $erro = 'Informe um status válido para a assinatura.';
        } else {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('
                    SELECT id, company_id, status FROM company_subscriptions WHERE id = ? FOR UPDATE
                ');
                $stmt->execute([$subscriptionId]);
                $assinatura = $stmt->fetch();
                if (!$assinatura) {
                    throw new RuntimeException('Assinatura não encontrada.');
                }

                $stmt = $pdo->prepare('
                    UPDATE company_subscriptions cs
                    INNER JOIN subscription_plans sp ON sp.id = cs.plan_id
                    SET cs.inicio_vigencia = IF(? = ? AND cs.status <> ?, CURRENT_DATE, cs.inicio_vigencia),
                        cs.proxima_cobranca = CASE
                            WHEN ? = ? AND cs.status <> ? AND sp.duracao_dias IS NOT NULL
                                THEN DATE_ADD(CURRENT_DATE, INTERVAL sp.duracao_dias DAY)
                            ELSE cs.proxima_cobranca
                        END,
                        cs.cancelada_em = IF(? = ?, NOW(), NULL),
                        cs.status = ?,
                        cs.atualizado_em = NOW()
                    WHERE cs.id = ?
                ');
                $stmt->execute([
                    $status, 'ativa', 'ativa',
                    $status, 'ativa', 'ativa',
                    $status, 'cancelada', $status, $subscriptionId,
                ]);
                $statusEmpresa = $status === 'pendente' ? 'atrasada' : $status;
                $stmt = $pdo->prepare('UPDATE companies SET status_mensalidade = ? WHERE id = ?');
                $stmt->execute([$statusEmpresa, $assinatura['company_id']]);
                $stmt = $pdo->prepare('
                    INSERT INTO subscription_events (codigo, subscription_id, tipo_evento, status_anterior, status_novo)
                    VALUES (?, ?, "status_atualizado_manualmente", ?, ?)
                ');
                $stmt->execute([
                    proximoCodigoCadastro($pdo, 'subscription_events'),
                    $subscriptionId,
                    $assinatura['status'],
                    $status,
                ]);
                $pdo->commit();
                $sucesso = 'Status atualizado manualmente. Nenhum pagamento foi processado.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e instanceof RuntimeException) {
                    $erro = $e->getMessage();
                } else {
                    error_log('Erro ao alterar status da assinatura: ' . $e->getMessage());
                    $erro = 'Não foi possível atualizar o status.';
                }
            }
        }
    } elseif ($acao === 'atribuir') {
        $companyId = (int) ($_POST['company_id'] ?? 0);
        $planId = (int) ($_POST['plan_id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        if ($companyId < 1 || $planId < 1 || !in_array($status, ['pendente', 'ativa', 'atrasada', 'suspensa', 'cancelada'], true)) {
            $erro = 'Selecione uma empresa, um plano e um status válidos.';
        } else {
            $stmt = $pdo->prepare('SELECT nome, valor_mensal, duracao_dias FROM subscription_plans WHERE id = ? AND ativo = 1');
            $stmt->execute([$planId]);
            $plano = $stmt->fetch();
            $stmt = $pdo->prepare('SELECT id FROM companies WHERE id = ?');
            $stmt->execute([$companyId]);
            if (!$plano || !$stmt->fetchColumn()) {
                $erro = 'Empresa ou plano não encontrado.';
            } else {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare('
                        SELECT id, status FROM company_subscriptions WHERE company_id = ? FOR UPDATE
                    ');
                    $stmt->execute([$companyId]);
                    $atual = $stmt->fetch();
                    if ($atual) {
                        $stmt = $pdo->prepare('
                            UPDATE company_subscriptions
                            SET plan_id = ?,
                                inicio_vigencia = IF(? = ? AND status <> ?, CURRENT_DATE, inicio_vigencia),
                                proxima_cobranca = CASE
                                    WHEN ? IS NULL THEN proxima_cobranca
                                    WHEN ? = ? THEN DATE_ADD(CURRENT_DATE, INTERVAL ? DAY)
                                    ELSE NULL
                                END,
                                cancelada_em = IF(? = ?, NOW(), NULL),
                                status = ?, atualizado_em = NOW()
                            WHERE id = ?
                        ');
                        $stmt->execute([
                            $planId, $status, 'ativa', 'ativa',
                            $plano['duracao_dias'], $status, 'ativa', (int) ($plano['duracao_dias'] ?? 0),
                            $status, 'cancelada',
                            $status, $atual['id'],
                        ]);
                        $subscriptionId = (int) $atual['id'];
                        $anterior = $atual['status'];
                    } else {
                        $stmt = $pdo->prepare('
                            INSERT INTO company_subscriptions
                                (codigo, company_id, plan_id, status, inicio_vigencia, proxima_cobranca)
                            VALUES (?, ?, ?, ?, IF(? = ?, CURRENT_DATE, NULL),
                                    IF(? IS NOT NULL AND ? = ?, DATE_ADD(CURRENT_DATE, INTERVAL ? DAY), NULL))
                        ');
                        $stmt->execute([
                            proximoCodigoCadastro($pdo, 'company_subscriptions'),
                            $companyId,
                            $planId,
                            $status,
                            $status,
                            'ativa',
                            $plano['duracao_dias'],
                            $plano['duracao_dias'],
                            'ativa',
                            (int) ($plano['duracao_dias'] ?? 0),
                        ]);
                        $subscriptionId = (int) $pdo->lastInsertId();
                        $anterior = null;
                    }

                    $statusEmpresa = $status === 'pendente' ? 'atrasada' : $status;
                    $stmt = $pdo->prepare('
                        UPDATE companies SET plano = ?, valor_mensalidade = ?, status_mensalidade = ?
                        WHERE id = ?
                    ');
                    $stmt->execute([$plano['nome'], $plano['valor_mensal'], $statusEmpresa, $companyId]);

                    $stmt = $pdo->prepare('
                        INSERT INTO subscription_events (codigo, subscription_id, tipo_evento, status_anterior, status_novo)
                        VALUES (?, ?, "status_atualizado_manualmente", ?, ?)
                    ');
                    $stmt->execute([
                        proximoCodigoCadastro($pdo, 'subscription_events'),
                        $subscriptionId,
                        $anterior,
                        $status,
                    ]);
                    $pdo->commit();
                    $sucesso = 'Plano e acesso da empresa atualizados manualmente.';
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Erro ao atribuir assinatura: ' . $e->getMessage());
                    $erro = $e instanceof CadastroCodigoException
                        ? $e->getMessage()
                        : 'Não foi possível atualizar a assinatura.';
                }
            }
        }
    }
}

$planos = $pdo->query('SELECT * FROM subscription_plans ORDER BY ativo DESC, valor_mensal, nome')->fetchAll();
$empresas = $pdo->query('
    SELECT c.id, c.codigo, c.nome_fantasia, sp.nome AS plano_atual, cs.status AS status_atual
    FROM companies c
    LEFT JOIN company_subscriptions cs ON cs.company_id = c.id
    LEFT JOIN subscription_plans sp ON sp.id = cs.plan_id
    WHERE c.ativo = 1
    ORDER BY c.nome_fantasia
')->fetchAll();
$assinaturas = $pdo->query('
    SELECT cs.id, cs.codigo, cs.company_id, cs.plan_id, cs.status, cs.provedor, cs.proxima_cobranca,
           c.codigo AS empresa_codigo, c.nome_fantasia, sp.nome AS plano_nome, sp.valor_mensal,
           sp.duracao_dias
    FROM company_subscriptions cs
    JOIN companies c ON c.id = cs.company_id
    JOIN subscription_plans sp ON sp.id = cs.plan_id
    ORDER BY cs.atualizado_em DESC, cs.criado_em DESC
')->fetchAll();
$masterCurrentPage = 'assinaturas';
$masterPageTitle = 'Planos e assinaturas';
$masterPageSubtitle = 'Gerencie planos e liberação manual de acesso.';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="/assets/img/favicon.png"><title>Assinaturas · Master</title><script src="https://cdn.tailwindcss.com"></script><link rel="stylesheet" href="/assets/css/lux-theme.css"></head>
<body class="app-theme app-master min-h-screen bg-slate-50 text-slate-800">
<?php require __DIR__ . '/../includes/master_navigation.php'; ?>
<main class="app-master-dashboard mx-auto max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">
  <div role="note" class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">Modo de preparação manual: nenhum gateway foi escolhido. Alterar o status aqui libera ou suspende acesso manualmente, mas não gera cobrança recorrente nem confirma pagamentos.</div>
  <?php if ($erro): ?><p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700"><?= h($erro) ?></p><?php endif; ?>
  <?php if ($sucesso): ?><p role="status" class="rounded-lg bg-green-50 p-3 text-sm text-green-700"><?= h($sucesso) ?></p><?php endif; ?>

  <section class="overflow-hidden rounded-xl border bg-white shadow-sm">
    <div class="border-b px-5 py-4">
      <h2 class="font-semibold">Planos fixos (<?= count($planos) ?>)</h2>
      <p class="mt-1 text-sm text-gray-500">Nome, preço, limite e disponibilidade são definidos no código-fonte. Para alterá-los, atualize a migração de planos e o dump-base.</p>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full min-w-[680px] text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Plano</th><th class="px-5 py-3">Código</th><th class="px-5 py-3">Valor mensal</th><th class="px-5 py-3">Limite</th><th class="px-5 py-3">Disponibilidade</th></tr></thead>
        <tbody class="divide-y">
        <?php foreach ($planos as $plano): ?>
          <tr><td class="px-5 py-3"><strong><?= h($plano['nome']) ?></strong><span class="block text-xs text-gray-500"><?= h($plano['descricao']) ?></span></td><td class="px-5 py-3 font-mono"><?= h($plano['codigo']) ?></td><td class="px-5 py-3">R$ <?= number_format((float) $plano['valor_mensal'], 2, ',', '.') ?></td><td class="px-5 py-3"><?= $plano['limite_profissionais'] ? (int) $plano['limite_profissionais'] : 'Sem limite' ?></td><td class="px-5 py-3"><span class="rounded-full px-3 py-1 text-xs <?= $plano['ativo'] ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-600' ?>"><?= $plano['ativo'] ? 'Ativo' : 'Inativo' ?></span></td></tr>
        <?php endforeach; ?>
        <?php if (!$planos): ?><tr><td colspan="5" class="px-5 py-8 text-center text-gray-500">Cadastre ao menos um plano para associá-lo a uma empresa.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="rounded-xl border bg-white p-5 shadow-sm">
    <h2 class="mb-4 font-semibold">Atribuir plano e acesso manualmente</h2>
    <form method="post" class="grid gap-4 md:grid-cols-4">
      <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="atribuir">
      <label class="text-sm">Empresa<select required name="company_id" class="mt-1 w-full rounded-lg border px-3 py-2"><option value="">Selecione</option><?php foreach ($empresas as $empresa): ?><option value="<?= (int) $empresa['id'] ?>"><?= h($empresa['codigo'] . ' · ' . $empresa['nome_fantasia'] . ' — ' . ($empresa['plano_atual'] ?? 'sem plano') . ', ' . ($empresa['status_atual'] ?? 'sem assinatura')) ?></option><?php endforeach; ?></select></label>
      <label class="text-sm">Plano<select required name="plan_id" class="mt-1 w-full rounded-lg border px-3 py-2"><option value="">Selecione</option><?php foreach ($planos as $plano): if ($plano['ativo']): ?><option value="<?= (int) $plano['id'] ?>"><?= h($plano['nome']) ?> · R$ <?= number_format((float) $plano['valor_mensal'], 2, ',', '.') ?>/mês</option><?php endif; endforeach; ?></select></label>
      <label class="text-sm">Status<select name="status" class="mt-1 w-full rounded-lg border px-3 py-2"><option value="pendente">Pendente</option><option value="ativa">Ativa (liberar acesso manualmente)</option><option value="atrasada">Atrasada</option><option value="suspensa">Suspensa</option><option value="cancelada">Cancelada</option></select></label>
      <button <?= !$empresas || !$planos ? 'disabled' : '' ?> class="self-end rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50">Atribuir</button>
    </form>
  </section>

  <section class="overflow-hidden rounded-xl border bg-white shadow-sm">
    <h2 class="border-b px-5 py-4 font-semibold">Assinaturas (<?= count($assinaturas) ?>)</h2>
    <div class="overflow-x-auto"><table class="w-full min-w-[1100px] text-left text-sm">
      <thead class="bg-slate-100 text-xs uppercase text-slate-700"><tr><th class="px-5 py-3">Código</th><th class="px-5 py-3">Empresa</th><th class="px-5 py-3">Plano</th><th class="px-5 py-3">Valor</th><th class="px-5 py-3">Vigência</th><th class="px-5 py-3">Provedor</th><th class="px-5 py-3">Status manual</th></tr></thead>
      <tbody class="divide-y">
      <?php foreach ($assinaturas as $assinatura): ?>
        <tr><td class="px-5 py-3 font-mono text-slate-800"><?= h($assinatura['codigo']) ?></td><td class="px-5 py-3 text-slate-900"><?= h($assinatura['empresa_codigo'] . ' · ' . $assinatura['nome_fantasia']) ?></td><td class="px-5 py-3 text-slate-800"><?= h($assinatura['plano_nome']) ?></td><td class="px-5 py-3 text-slate-800">R$ <?= number_format((float) $assinatura['valor_mensal'], 2, ',', '.') ?></td><td class="px-5 py-3 text-slate-700"><?php if ($assinatura['duracao_dias']): ?><?= !empty($assinatura['proxima_cobranca']) ? 'Até ' . date('d/m/Y', strtotime($assinatura['proxima_cobranca'])) : (int) $assinatura['duracao_dias'] . ' dias' ?><?php else: ?>Mensal<?php endif; ?></td><td class="px-5 py-3 text-slate-700"><?= h($assinatura['provedor'] ?: 'Não configurado') ?></td><td class="px-5 py-3"><form method="post" class="flex items-center gap-2"><input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="status_assinatura"><input type="hidden" name="subscription_id" value="<?= (int) $assinatura['id'] ?>"><select name="status" aria-label="Status de <?= h($assinatura['empresa_codigo'] . ' ' . $assinatura['nome_fantasia']) ?>" class="rounded border border-slate-300 px-2 py-1 text-xs text-slate-900"><?php foreach (['pendente', 'ativa', 'atrasada', 'suspensa', 'cancelada'] as $status): ?><option value="<?= h($status) ?>" <?= $assinatura['status'] === $status ? 'selected' : '' ?>><?= h(ucfirst($status)) ?></option><?php endforeach; ?></select><button class="rounded bg-indigo-800 px-2 py-1 text-xs font-semibold text-white hover:bg-indigo-900">Salvar</button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$assinaturas): ?><tr><td colspan="7" class="px-5 py-8 text-center text-gray-600">Nenhuma empresa vinculada a um plano.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
</main>
</body>
</html>
