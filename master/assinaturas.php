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

    if ($acao === 'criar_plano') {
        $nome = trim((string) ($_POST['nome'] ?? ''));
        $descricao = trim((string) ($_POST['descricao'] ?? ''));
        $preco = filter_var($_POST['valor_mensal'] ?? null, FILTER_VALIDATE_FLOAT);
        $limiteInformado = trim((string) ($_POST['limite_profissionais'] ?? ''));
        $limite = $limiteInformado === '' ? null : filter_var($limiteInformado, FILTER_VALIDATE_INT);
        if ($nome === '' || strlen($nome) > 80 || strlen($descricao) > 255 || $preco === false || $preco < 0
            || ($limiteInformado !== '' && ($limite === false || $limite < 1))) {
            $erro = 'Confira o nome, valor mensal e limite do plano.';
        } else {
            try {
                $codigo = proximoCodigoCadastro($pdo, 'subscription_plans');
                $stmt = $pdo->prepare('
                    INSERT INTO subscription_plans (codigo, nome, descricao, valor_mensal, limite_profissionais)
                    VALUES (?, ?, ?, ?, ?)
                ');
                $stmt->execute([$codigo, $nome, $descricao ?: null, $preco, $limite]);
                $sucesso = 'Plano mensal criado. Código: ' . $codigo . '.';
            } catch (CadastroCodigoException $e) {
                $erro = $e->getMessage();
            } catch (PDOException $e) {
                if ($e->getCode() === '23000') {
                    $erro = 'Já existe um plano com esse nome.';
                } else {
                    error_log('Erro ao criar plano: ' . $e->getMessage());
                    $erro = 'Não foi possível criar o plano.';
                }
            }
        }
    } elseif ($acao === 'status_plano') {
        $planoId = (int) ($_POST['plano_id'] ?? 0);
        $ativo = (int) ($_POST['ativo'] ?? 0);
        if ($planoId > 0 && in_array($ativo, [0, 1], true)) {
            $stmt = $pdo->prepare('UPDATE subscription_plans SET ativo = ?, atualizado_em = NOW() WHERE id = ?');
            $stmt->execute([$ativo, $planoId]);
            $sucesso = 'Disponibilidade do plano atualizada.';
        }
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
                    UPDATE company_subscriptions
                    SET inicio_vigencia = IF(? = ? AND status <> ?, CURRENT_DATE, inicio_vigencia),
                        cancelada_em = IF(? = ?, NOW(), NULL),
                        status = ?,
                        atualizado_em = NOW()
                    WHERE id = ?
                ');
                $stmt->execute([$status, 'ativa', 'ativa', $status, 'cancelada', $status, $subscriptionId]);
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
            $stmt = $pdo->prepare('SELECT nome, valor_mensal FROM subscription_plans WHERE id = ? AND ativo = 1');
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
                                cancelada_em = IF(? = ?, NOW(), NULL),
                                status = ?, atualizado_em = NOW()
                            WHERE id = ?
                        ');
                        $stmt->execute([
                            $planId, $status, 'ativa', 'ativa', $status, 'cancelada',
                            $status, $atual['id'],
                        ]);
                        $subscriptionId = (int) $atual['id'];
                        $anterior = $atual['status'];
                    } else {
                        $stmt = $pdo->prepare('
                            INSERT INTO company_subscriptions (codigo, company_id, plan_id, status, inicio_vigencia)
                            VALUES (?, ?, ?, ?, IF(? = ?, CURRENT_DATE, NULL))
                        ');
                        $stmt->execute([
                            proximoCodigoCadastro($pdo, 'company_subscriptions'),
                            $companyId,
                            $planId,
                            $status,
                            $status,
                            'ativa',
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
$empresas = $pdo->query('SELECT id, codigo, nome_fantasia FROM companies WHERE ativo = 1 ORDER BY nome_fantasia')->fetchAll();
$assinaturas = $pdo->query('
    SELECT cs.id, cs.codigo, cs.company_id, cs.plan_id, cs.status, cs.provedor, cs.proxima_cobranca,
           c.codigo AS empresa_codigo, c.nome_fantasia, sp.nome AS plano_nome, sp.valor_mensal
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

  <section class="rounded-xl border bg-white p-5 shadow-sm">
    <h2 class="mb-4 font-semibold">Criar plano mensal</h2>
    <form method="post" class="grid gap-4 md:grid-cols-4">
      <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="criar_plano">
      <label class="text-sm">Nome do plano *<input required maxlength="80" name="nome" class="mt-1 w-full rounded-lg border px-3 py-2"></label>
      <label class="text-sm">Valor mensal (R$) *<input required type="number" min="0" step="0.01" name="valor_mensal" class="mt-1 w-full rounded-lg border px-3 py-2"></label>
      <label class="text-sm">Limite de profissionais<input type="number" min="1" name="limite_profissionais" class="mt-1 w-full rounded-lg border px-3 py-2" placeholder="Sem limite"></label>
      <label class="text-sm">Descrição<input maxlength="255" name="descricao" class="mt-1 w-full rounded-lg border px-3 py-2"></label>
      <button class="w-fit rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 md:col-span-4">Salvar plano</button>
    </form>
  </section>

  <section class="overflow-hidden rounded-xl border bg-white shadow-sm">
    <h2 class="border-b px-5 py-4 font-semibold">Planos disponíveis (<?= count($planos) ?>)</h2>
    <div class="overflow-x-auto">
      <table class="w-full min-w-[680px] text-left text-sm">
        <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Plano</th><th class="px-5 py-3">Código</th><th class="px-5 py-3">Valor mensal</th><th class="px-5 py-3">Limite</th><th class="px-5 py-3">Status</th></tr></thead>
        <tbody class="divide-y">
        <?php foreach ($planos as $plano): ?>
          <tr><td class="px-5 py-3"><strong><?= h($plano['nome']) ?></strong><span class="block text-xs text-gray-500"><?= h($plano['descricao']) ?></span></td><td class="px-5 py-3 font-mono"><?= h($plano['codigo']) ?></td><td class="px-5 py-3">R$ <?= number_format((float) $plano['valor_mensal'], 2, ',', '.') ?></td><td class="px-5 py-3"><?= $plano['limite_profissionais'] ? (int) $plano['limite_profissionais'] : 'Sem limite' ?></td><td class="px-5 py-3"><form method="post"><input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="status_plano"><input type="hidden" name="plano_id" value="<?= (int) $plano['id'] ?>"><input type="hidden" name="ativo" value="<?= $plano['ativo'] ? 0 : 1 ?>"><button class="rounded-full px-3 py-1 text-xs <?= $plano['ativo'] ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-600' ?>"><?= $plano['ativo'] ? 'Ativo · desativar' : 'Inativo · ativar' ?></button></form></td></tr>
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
      <label class="text-sm">Empresa<select required name="company_id" class="mt-1 w-full rounded-lg border px-3 py-2"><option value="">Selecione</option><?php foreach ($empresas as $empresa): ?><option value="<?= (int) $empresa['id'] ?>"><?= h($empresa['codigo'] . ' · ' . $empresa['nome_fantasia']) ?></option><?php endforeach; ?></select></label>
      <label class="text-sm">Plano<select required name="plan_id" class="mt-1 w-full rounded-lg border px-3 py-2"><option value="">Selecione</option><?php foreach ($planos as $plano): if ($plano['ativo']): ?><option value="<?= (int) $plano['id'] ?>"><?= h($plano['nome']) ?> · R$ <?= number_format((float) $plano['valor_mensal'], 2, ',', '.') ?>/mês</option><?php endif; endforeach; ?></select></label>
      <label class="text-sm">Status<select name="status" class="mt-1 w-full rounded-lg border px-3 py-2"><option value="pendente">Pendente</option><option value="ativa">Ativa (liberar acesso manualmente)</option><option value="atrasada">Atrasada</option><option value="suspensa">Suspensa</option><option value="cancelada">Cancelada</option></select></label>
      <button <?= !$empresas || !$planos ? 'disabled' : '' ?> class="self-end rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50">Atribuir</button>
    </form>
  </section>

  <section class="overflow-hidden rounded-xl border bg-white shadow-sm">
    <h2 class="border-b px-5 py-4 font-semibold">Assinaturas (<?= count($assinaturas) ?>)</h2>
    <div class="overflow-x-auto"><table class="w-full min-w-[1000px] text-left text-sm">
      <thead class="bg-slate-50 text-xs uppercase text-slate-500"><tr><th class="px-5 py-3">Código</th><th class="px-5 py-3">Empresa</th><th class="px-5 py-3">Plano</th><th class="px-5 py-3">Valor</th><th class="px-5 py-3">Provedor</th><th class="px-5 py-3">Status manual</th></tr></thead>
      <tbody class="divide-y">
      <?php foreach ($assinaturas as $assinatura): ?>
        <tr><td class="px-5 py-3 font-mono"><?= h($assinatura['codigo']) ?></td><td class="px-5 py-3"><?= h($assinatura['empresa_codigo'] . ' · ' . $assinatura['nome_fantasia']) ?></td><td class="px-5 py-3"><?= h($assinatura['plano_nome']) ?></td><td class="px-5 py-3">R$ <?= number_format((float) $assinatura['valor_mensal'], 2, ',', '.') ?></td><td class="px-5 py-3"><?= h($assinatura['provedor'] ?: 'Não configurado') ?></td><td class="px-5 py-3"><form method="post" class="flex items-center gap-2"><input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="status_assinatura"><input type="hidden" name="subscription_id" value="<?= (int) $assinatura['id'] ?>"><select name="status" class="rounded border px-2 py-1 text-xs"><?php foreach (['pendente', 'ativa', 'atrasada', 'suspensa', 'cancelada'] as $status): ?><option value="<?= h($status) ?>" <?= $assinatura['status'] === $status ? 'selected' : '' ?>><?= h(ucfirst($status)) ?></option><?php endforeach; ?></select><button class="rounded bg-indigo-600 px-2 py-1 text-xs text-white">Salvar</button></form></td></tr>
      <?php endforeach; ?>
      <?php if (!$assinaturas): ?><tr><td colspan="6" class="px-5 py-8 text-center text-gray-500">Nenhuma empresa vinculada a um plano.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
</main>
</body>
</html>
