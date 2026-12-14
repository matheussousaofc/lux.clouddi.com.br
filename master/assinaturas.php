<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/cadastro_codigos.php';
require_once __DIR__ . '/../includes/master_assinaturas.php';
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

    if ($acao === 'precos_plano') {
        $planId = filter_var($_POST['plan_id'] ?? null, FILTER_VALIDATE_INT);
        $mensal = $_POST['valor_mensal'] ?? null;
        $anual = $_POST['valor_anual'] ?? null;
        if (!$planId || !masterValorPlanoValido($mensal) || !is_string($anual) || ($anual !== '' && !masterValorPlanoValido($anual))) {
            $erro = 'Informe preços válidos com até duas casas decimais.';
        } else {
            try {
                $stmt = $pdo->prepare('UPDATE subscription_plans SET valor_mensal = ?, valor_anual = ?, atualizado_em = NOW() WHERE id = ? AND duracao_dias IS NULL');
                $stmt->execute([$mensal, $anual === '' ? null : $anual, $planId]);
                if ($stmt->rowCount() === 0) {
                    $stmt = $pdo->prepare('SELECT id FROM subscription_plans WHERE id = ? AND duracao_dias IS NULL');
                    $stmt->execute([$planId]);
                    if (!$stmt->fetchColumn()) {
                        throw new RuntimeException('Plano não encontrado ou não elegível para preços recorrentes.');
                    }
                }
                $sucesso = 'Preços do plano atualizados. Assinaturas existentes não foram cobradas ou alteradas.';
            } catch (Throwable $e) {
                error_log('Erro ao atualizar preços de plano: ' . $e->getMessage());
                $erro = $e instanceof RuntimeException && !($e instanceof PDOException)
                    ? $e->getMessage() : 'Não foi possível atualizar os preços.';
            }
        }
    } elseif ($acao === 'vencimento') {
        $subscriptionId = filter_var($_POST['subscription_id'] ?? null, FILTER_VALIDATE_INT);
        $vencimento = is_string($_POST['vencimento'] ?? null) ? $_POST['vencimento'] : null;
        if (!$subscriptionId || $subscriptionId < 1 || !masterVencimentoValido($vencimento)) {
            $erro = 'Informe uma data de vencimento válida.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('SELECT cs.status, sp.duracao_dias FROM company_subscriptions cs JOIN subscription_plans sp ON sp.id = cs.plan_id WHERE cs.id = ? FOR UPDATE');
                $stmt->execute([$subscriptionId]);
                $assinatura = $stmt->fetch();
                if (!$assinatura || $assinatura['duracao_dias'] !== null) {
                    throw new RuntimeException('Assinatura não encontrada ou prazo de teste não editável.');
                }
                $stmt = $pdo->prepare('UPDATE company_subscriptions SET proxima_cobranca = ?, atualizado_em = NOW() WHERE id = ?');
                $stmt->execute([$vencimento === '' ? null : $vencimento, $subscriptionId]);
                $stmt = $pdo->prepare('INSERT INTO subscription_events (codigo, subscription_id, tipo_evento, status_anterior, status_novo) VALUES (?, ?, "vencimento_atualizado_manualmente", ?, ?)');
                $stmt->execute([proximoCodigoCadastro($pdo, 'subscription_events'), $subscriptionId, $assinatura['status'], $assinatura['status']]);
                $pdo->commit();
                $sucesso = 'Vencimento atualizado manualmente. Nenhuma cobrança ou renovação foi processada.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Erro ao atualizar vencimento: ' . $e->getMessage());
                $erro = $e instanceof RuntimeException && !($e instanceof PDOException)
                    ? $e->getMessage() : 'Não foi possível atualizar o vencimento.';
            }
        }
    } elseif (in_array($acao, ['criar_plano', 'editar_plano', 'excluir_plano', 'status_plano'], true)) {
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
        $ciclo = (string) ($_POST['ciclo'] ?? 'mensal');
        $vencimento = $_POST['vencimento'] ?? '';
        if ($companyId < 1 || $planId < 1 || !in_array($ciclo, ['mensal', 'anual'], true) || !in_array($status, ['pendente', 'ativa', 'atrasada', 'suspensa', 'cancelada'], true)
            || !masterVencimentoValido($vencimento)) {
            $erro = 'Selecione uma empresa, um plano e um status válidos.';
        } else {
            $stmt = $pdo->prepare('SELECT nome, valor_mensal, valor_anual, duracao_dias FROM subscription_plans WHERE id = ? AND ativo = 1');
            $stmt->execute([$planId]);
            $plano = $stmt->fetch();
            $stmt = $pdo->prepare('SELECT id FROM companies WHERE id = ?');
            $stmt->execute([$companyId]);
            if (!$plano || !$stmt->fetchColumn()) {
                $erro = 'Empresa ou plano não encontrado.';
            } elseif (!masterCicloDisponivel($ciclo, $plano)) {
                $erro = 'O ciclo anual não está configurado para este plano.';
            } else {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare('
                        SELECT id, status, plan_id, ciclo FROM company_subscriptions WHERE company_id = ? FOR UPDATE
                    ');
                    $stmt->execute([$companyId]);
                    $atual = $stmt->fetch();
                    if ($atual) {
                        $stmt = $pdo->prepare('
                            UPDATE company_subscriptions
                            SET plan_id = ?, ciclo = ?, valor_ciclo = ?,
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
                            $planId, $ciclo, $ciclo === 'anual' ? $plano['valor_anual'] : $plano['valor_mensal'], $status, 'ativa', 'ativa',
                            $plano['duracao_dias'], $status, 'ativa', (int) ($plano['duracao_dias'] ?? 0),
                            $status, 'cancelada',
                            $status, $atual['id'],
                        ]);
                        $subscriptionId = (int) $atual['id'];
                        $anterior = $atual['status'];
                    } else {
                        $stmt = $pdo->prepare('
                            INSERT INTO company_subscriptions
                                (codigo, company_id, plan_id, status, ciclo, valor_ciclo, inicio_vigencia, proxima_cobranca)
                            VALUES (?, ?, ?, ?, ?, ?, IF(? = ?, CURRENT_DATE, NULL),
                                    IF(? IS NOT NULL AND ? = ?, DATE_ADD(CURRENT_DATE, INTERVAL ? DAY), NULL))
                        ');
                        $stmt->execute([
                            proximoCodigoCadastro($pdo, 'company_subscriptions'),
                            $companyId,
                            $planId,
                            $status,
                            $ciclo,
                            $ciclo === 'anual' ? $plano['valor_anual'] : $plano['valor_mensal'],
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

                    if ($plano['duracao_dias'] === null && ($vencimento !== '' || ($atual && ((int) $atual['plan_id'] !== $planId || $atual['ciclo'] !== $ciclo)))) {
                        $stmt = $pdo->prepare('UPDATE company_subscriptions SET proxima_cobranca = ? WHERE id = ?');
                        $stmt->execute([$vencimento === '' ? null : $vencimento, $subscriptionId]);
                    }

                    $statusEmpresa = $status === 'pendente' ? 'atrasada' : $status;
                    $stmt = $pdo->prepare('
                        UPDATE companies SET plano = ?, valor_mensalidade = ?, status_mensalidade = ?
                        WHERE id = ?
                    ');
                    $valorMensal = $ciclo === 'anual' ? number_format((float) $plano['valor_anual'] / 12, 2, '.', '') : $plano['valor_mensal'];
                    $stmt->execute([$plano['nome'], $valorMensal, $statusEmpresa, $companyId]);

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
    SELECT cs.id, cs.codigo, cs.company_id, cs.plan_id, cs.status, cs.ciclo, cs.valor_ciclo, cs.provedor, cs.proxima_cobranca,
           c.codigo AS empresa_codigo, c.nome_fantasia, c.valor_mensalidade, sp.nome AS plano_nome,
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
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>"><title>Assinaturas · Master</title><script src="https://cdn.tailwindcss.com"></script><link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>"></head>
<body class="app-theme app-master min-h-screen bg-slate-50 text-slate-800">
<?php require __DIR__ . '/../includes/master_navigation.php'; ?>
<main class="app-master-dashboard mx-auto max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">
  <div role="note" class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">Gestão manual: Mercado Pago ainda não está integrado. Alterar o status libera ou suspende acesso, mas não gera cobrança nem confirma pagamentos. Vencimentos são informativos.</div>
  <?php if ($erro): ?><p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700"><?= h($erro) ?></p><?php endif; ?>
  <?php if ($sucesso): ?><p role="status" class="rounded-lg bg-green-50 p-3 text-sm text-green-700"><?= h($sucesso) ?></p><?php endif; ?>

  <section class="overflow-hidden rounded-xl border bg-white shadow-sm">
    <div class="border-b px-5 py-4">
      <h2 class="font-semibold">Planos (<?= count($planos) ?>)</h2>
      <p class="mt-1 text-sm text-gray-500">Configure preços para novas atribuições. Valores existentes não são alterados; nome, limite e disponibilidade permanecem fixos.</p>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full min-w-[680px] text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Plano</th><th class="px-5 py-3">Código</th><th class="px-5 py-3">Valor mensal</th><th class="px-5 py-3">Limite</th><th class="px-5 py-3">Disponibilidade</th></tr></thead>
        <tbody class="divide-y">
        <?php foreach ($planos as $plano): ?>
          <tr><td class="px-5 py-3"><strong><?= h($plano['nome']) ?></strong><span class="block text-xs text-gray-500"><?= h($plano['descricao']) ?></span></td><td class="px-5 py-3 font-mono"><?= h($plano['codigo']) ?></td><td class="px-5 py-3">
            <?php if ($plano['duracao_dias'] === null): ?>
              <form method="post" class="grid min-w-48 gap-2" onsubmit="return confirm('Alterar os preços para novas atribuições?')">
                <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="precos_plano"><input type="hidden" name="plan_id" value="<?= (int) $plano['id'] ?>">
                <label>Mensal (R$)<input aria-label="Preço mensal de <?= h($plano['nome']) ?>" type="number" min="0" max="99999999.99" step="0.01" required name="valor_mensal" value="<?= h($plano['valor_mensal']) ?>" class="mt-1 w-full rounded border px-2 py-1"></label>
                <label>Anual (R$, opcional)<input aria-label="Preço anual de <?= h($plano['nome']) ?>" type="number" min="0" max="99999999.99" step="0.01" name="valor_anual" value="<?= h($plano['valor_anual']) ?>" class="mt-1 w-full rounded border px-2 py-1"></label>
                <button class="rounded bg-indigo-800 px-3 py-2 text-white">Salvar preços</button>
              </form>
            <?php else: ?>R$ <?= number_format((float) $plano['valor_mensal'], 2, ',', '.') ?> · teste<?php endif; ?>
          </td><td class="px-5 py-3"><?= $plano['limite_profissionais'] ? (int) $plano['limite_profissionais'] : 'Sem limite' ?></td><td class="px-5 py-3"><span class="rounded-full px-3 py-1 text-xs <?= $plano['ativo'] ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-600' ?>"><?= $plano['ativo'] ? 'Ativo' : 'Inativo' ?></span></td></tr>
        <?php endforeach; ?>
        <?php if (!$planos): ?><tr><td colspan="5" class="px-5 py-8 text-center text-gray-500">Cadastre ao menos um plano para associá-lo a uma empresa.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

  <section class="rounded-xl border bg-white p-5 shadow-sm">
    <h2 class="mb-4 font-semibold">Atribuir plano e acesso manualmente</h2>
    <form method="post" class="grid gap-4 md:grid-cols-3" onsubmit="return confirm('Atribuir este plano e alterar o acesso da empresa? Nenhuma cobrança será gerada.')">
      <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="atribuir">
      <label class="text-sm">Empresa<select required name="company_id" class="mt-1 w-full rounded-lg border px-3 py-2"><option value="">Selecione</option><?php foreach ($empresas as $empresa): ?><option value="<?= (int) $empresa['id'] ?>"><?= h($empresa['codigo'] . ' · ' . $empresa['nome_fantasia'] . ' — ' . ($empresa['plano_atual'] ?? 'sem plano') . ', ' . ($empresa['status_atual'] ?? 'sem assinatura')) ?></option><?php endforeach; ?></select></label>
      <label class="text-sm">Plano<select required name="plan_id" class="mt-1 w-full rounded-lg border px-3 py-2"><option value="">Selecione</option><?php foreach ($planos as $plano): if ($plano['ativo']): ?><option value="<?= (int) $plano['id'] ?>"><?= h($plano['nome']) ?> · R$ <?= number_format((float) $plano['valor_mensal'], 2, ',', '.') ?>/mês<?= $plano['valor_anual'] !== null ? ' · R$ ' . number_format((float) $plano['valor_anual'], 2, ',', '.') . '/ano' : '' ?></option><?php endif; endforeach; ?></select></label>
      <label class="text-sm">Ciclo<select name="ciclo" class="mt-1 w-full rounded-lg border px-3 py-2"><option value="mensal">Mensal / teste</option><option value="anual">Anual (se configurado)</option></select></label>
      <label class="text-sm">Próximo vencimento (opcional)<input type="date" name="vencimento" class="mt-1 w-full rounded-lg border px-3 py-2"><span class="block text-xs text-slate-600">Informativo; testes usam prazo automático.</span></label>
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
        <tr><td class="px-5 py-3 font-mono text-slate-800"><?= h($assinatura['codigo']) ?></td><td class="px-5 py-3 text-slate-900"><?= h($assinatura['empresa_codigo'] . ' · ' . $assinatura['nome_fantasia']) ?></td><td class="px-5 py-3 text-slate-800"><?= h($assinatura['plano_nome']) ?></td><td class="px-5 py-3 text-slate-800"><?php $valor = $assinatura['valor_ciclo'] ?? $assinatura['valor_mensalidade']; ?><?= $valor !== null ? 'R$ ' . number_format((float) $valor, 2, ',', '.') . ($assinatura['ciclo'] === 'anual' ? '/ano' : '/mês') : 'Não informado' ?></td><td class="px-5 py-3 text-slate-700"><?= $assinatura['duracao_dias'] ? 'Teste' : h(ucfirst($assinatura['ciclo'])) ?><span class="block text-xs"><?= !empty($assinatura['proxima_cobranca']) ? 'Vencimento: ' . date('d/m/Y', strtotime($assinatura['proxima_cobranca'])) : 'Sem vencimento informado' ?></span>
          <?php if ($assinatura['duracao_dias'] === null): ?><form method="post" class="mt-2 grid gap-1" onsubmit="return confirm('Atualizar o vencimento informativo? Nenhuma cobrança será gerada.')"><input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="vencimento"><input type="hidden" name="subscription_id" value="<?= (int) $assinatura['id'] ?>"><label class="text-xs">Editar vencimento<input type="date" name="vencimento" value="<?= h($assinatura['proxima_cobranca']) ?>" class="block rounded border px-2 py-1"></label><button class="rounded border px-2 py-1 text-xs">Salvar data</button></form><?php endif; ?>
        </td><td class="px-5 py-3 text-slate-700"><?= h($assinatura['provedor'] ?: 'Não configurado') ?></td><td class="px-5 py-3"><form method="post" class="flex items-center gap-2" onsubmit="return confirm('Alterar o status e o acesso desta empresa? Nenhum pagamento será processado.')"><input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="status_assinatura"><input type="hidden" name="subscription_id" value="<?= (int) $assinatura['id'] ?>"><select name="status" aria-label="Status de <?= h($assinatura['empresa_codigo'] . ' ' . $assinatura['nome_fantasia']) ?>" class="rounded border border-slate-300 px-2 py-1 text-xs text-slate-900"><?php foreach (['pendente', 'ativa', 'atrasada', 'suspensa', 'cancelada'] as $status): ?><option value="<?= h($status) ?>" <?= $assinatura['status'] === $status ? 'selected' : '' ?>><?= h(ucfirst($status)) ?></option><?php endforeach; ?></select><button class="rounded bg-indigo-800 px-2 py-1 text-xs font-semibold text-white hover:bg-indigo-900">Salvar</button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$assinaturas): ?><tr><td colspan="7" class="px-5 py-8 text-center text-gray-600">Nenhuma empresa vinculada a um plano.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
</main>
</body>
</html>
