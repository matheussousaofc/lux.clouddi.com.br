<?php
require_once __DIR__ . '/../includes/auth.php';
exigirOwner();

$pdo = getDB();
$companyId = companyIdDoOwner();
$usuarioId = (int) ($_SESSION['owner_id'] ?? 0);
$usuarioNome = (string) ($_SESSION['nome'] ?? '');
$erro = '';
$sucesso = '';

function h(string|null $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

$imprimirId = filter_input(INPUT_GET, 'imprimir', FILTER_VALIDATE_INT);
if ($imprimirId) {
    $stmt = $pdo->prepare('
        SELECT c.id, c.aberta_em, c.observacao, c.total, cli.nome_completo AS cliente_nome,
               cli.whatsapp, ci.descricao, ci.quantidade, ci.valor_unitario, ci.total AS item_total
        FROM comandas c
        JOIN clientes cli ON cli.id = c.cliente_id AND cli.company_id = c.company_id
        LEFT JOIN comanda_itens ci ON ci.comanda_id = c.id
        WHERE c.id = ? AND c.company_id = ?
        ORDER BY ci.id
    ');
    $stmt->execute([$imprimirId, $companyId]);
    $linhas = $stmt->fetchAll();
    if (!$linhas) {
        http_response_code(404);
        exit('Comanda não encontrada.');
    }
    ?>
    <!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Comanda #<?= (int) $linhas[0]['id'] ?></title>
    <style>body{font:14px Arial,sans-serif;max-width:620px;margin:32px auto;color:#222}h1{font-size:20px}.linha{display:flex;justify-content:space-between;border-bottom:1px solid #ddd;padding:8px 0}.total{font-weight:bold;font-size:18px;margin-top:12px;text-align:right}.acoes{margin:20px 0}@media print{.acoes{display:none}body{margin:0 auto}}</style></head>
    <body><div class="acoes"><button onclick="window.print()">Imprimir / salvar PDF</button></div><h1>Comanda #<?= (int) $linhas[0]['id'] ?></h1>
    <p>Cliente: <?= h($linhas[0]['cliente_nome']) ?><br>WhatsApp: <?= h($linhas[0]['whatsapp']) ?><br>Aberta em: <?= h($linhas[0]['aberta_em']) ?></p>
    <?php foreach ($linhas as $linha): if ($linha['descricao'] !== null): ?><div class="linha"><span><?= h($linha['descricao']) ?> × <?= h((string) $linha['quantidade']) ?></span><span>R$ <?= number_format((float) $linha['item_total'], 2, ',', '.') ?></span></div><?php endif; endforeach; ?>
    <?php if ($linhas[0]['observacao']): ?><p>Observação: <?= h($linhas[0]['observacao']) ?></p><?php endif; ?>
    <p class="total">Total: R$ <?= number_format((float) $linhas[0]['total'], 2, ',', '.') ?></p></body></html>
    <?php
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirTokenCsrf();
    $acao = (string) ($_POST['acao'] ?? '');

    if ($acao === 'abrir') {
        $agendamentoId = filter_var($_POST['agendamento_id'] ?? null, FILTER_VALIDATE_INT);
        if ($agendamentoId === false || $agendamentoId < 1) {
            $erro = 'Selecione um agendamento válido para abrir a comanda.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('
                    SELECT a.id, a.company_id, a.cliente_id, a.servico_id, s.nome AS servico_nome,
                           s.preco, c.nome_completo AS cliente_nome
                    FROM agendamentos a
                    JOIN servicos s ON s.id = a.servico_id AND s.company_id = a.company_id
                    JOIN clientes c ON c.id = a.cliente_id AND c.company_id = a.company_id
                    WHERE a.id = ? AND a.company_id = ? AND a.status <> "cancelado"
                    FOR UPDATE
                ');
                $stmt->execute([$agendamentoId, $companyId]);
                $agendamento = $stmt->fetch();
                if (!$agendamento) {
                    throw new RuntimeException('Agendamento não encontrado ou cancelado.');
                }

                $stmt = $pdo->prepare('
                    SELECT c.id FROM comandas c
                    JOIN comanda_itens ci ON ci.comanda_id = c.id
                    WHERE c.company_id = ? AND ci.agendamento_id = ? AND c.status <> "cancelada"
                    LIMIT 1
                ');
                $stmt->execute([$companyId, $agendamentoId]);
                if ($stmt->fetchColumn()) {
                    throw new RuntimeException('Este agendamento já está vinculado a uma comanda.');
                }

                $stmt = $pdo->prepare('
                    SELECT ags.servico_id, s.nome AS servico_nome, ags.valor AS preco
                    FROM agendamento_servicos ags
                    JOIN servicos s ON s.id = ags.servico_id
                    WHERE ags.agendamento_id = ?
                    ORDER BY ags.ordem
                ');
                $stmt->execute([$agendamentoId]);
                $itensServico = $stmt->fetchAll();
                if (!$itensServico) {
                    $itensServico[] = [
                        'servico_id' => $agendamento['servico_id'],
                        'servico_nome' => $agendamento['servico_nome'],
                        'preco' => $agendamento['preco'],
                    ];
                }
                $valor = array_sum(array_map(static fn (array $item): float => (float) $item['preco'], $itensServico));
                $stmt = $pdo->prepare('
                    INSERT INTO comandas
                        (company_id, cliente_id, status, total, criada_por_tipo, criada_por_id, criada_por_nome)
                    VALUES (?, ?, "aberta", ?, "owner", ?, ?)
                ');
                $stmt->execute([$companyId, $agendamento['cliente_id'], $valor, $usuarioId, $usuarioNome]);
                $comandaId = (int) $pdo->lastInsertId();

                $stmt = $pdo->prepare('
                    INSERT INTO comanda_itens (comanda_id, agendamento_id, servico_id, descricao, quantidade, valor_unitario, total)
                    VALUES (?, ?, ?, ?, 1, ?, ?)
                ');
                foreach ($itensServico as $item) {
                    $preco = (float) $item['preco'];
                    $stmt->execute([
                        $comandaId, $agendamentoId, $item['servico_id'],
                        $item['servico_nome'], $preco, $preco,
                    ]);
                }
                $pdo->commit();
                $sucesso = 'Comanda aberta para ' . $agendamento['cliente_nome'] . '.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e instanceof RuntimeException) {
                    $erro = $e->getMessage();
                } else {
                    error_log('Erro ao abrir comanda: ' . $e->getMessage());
                    $erro = 'Não foi possível abrir a comanda.';
                }
            }
        }
    } elseif ($acao === 'editar') {
        $comandaId = (int) ($_POST['comanda_id'] ?? 0);
        $observacao = trim((string) ($_POST['observacao'] ?? ''));
        if ($comandaId < 1 || strlen($observacao) > 255) {
            $erro = 'Informe uma observação válida (até 255 caracteres).';
        } else {
            $stmt = $pdo->prepare('UPDATE comandas SET observacao = ? WHERE id = ? AND company_id = ? AND status = "aberta"');
            $stmt->execute([$observacao ?: null, $comandaId, $companyId]);
            $sucesso = 'Observação da comanda atualizada.';
        }
    } elseif ($acao === 'finalizar') {
        $comandaId = (int) ($_POST['comanda_id'] ?? 0);
        $formaPagamento = (string) ($_POST['forma_pagamento'] ?? '');
        $formasValidas = ['dinheiro', 'cartao_debito', 'cartao_credito', 'pix', 'outro'];
        if ($comandaId < 1 || !in_array($formaPagamento, $formasValidas, true)) {
            $erro = 'Selecione uma forma de pagamento válida.';
        } else {
            $pdo->beginTransaction();
            try {
                $stmt = $pdo->prepare('
                    SELECT total FROM comandas
                    WHERE id = ? AND company_id = ? AND status = "aberta"
                    FOR UPDATE
                ');
                $stmt->execute([$comandaId, $companyId]);
                $comanda = $stmt->fetch();
                if (!$comanda) {
                    throw new RuntimeException('Comanda não encontrada ou já finalizada.');
                }
                $stmt = $pdo->prepare('SELECT COALESCE(SUM(valor), 0) FROM comanda_pagamentos WHERE comanda_id = ?');
                $stmt->execute([$comandaId]);
                $pago = (float) $stmt->fetchColumn();
                $saldo = round((float) $comanda['total'] - $pago, 2);
                if ($saldo < 0) {
                    throw new RuntimeException('O valor recebido excede o total da comanda; confira os pagamentos.');
                }
                if ($saldo > 0) {
                    $stmt = $pdo->prepare('
                        INSERT INTO comanda_pagamentos (comanda_id, forma_pagamento, valor, recebido_por)
                        VALUES (?, ?, ?, ?)
                    ');
                    $stmt->execute([$comandaId, $formaPagamento, $saldo, $usuarioId]);
                }
                $stmt = $pdo->prepare('
                    UPDATE comandas SET status = "finalizada", finalizada_em = NOW()
                    WHERE id = ? AND company_id = ? AND status = "aberta"
                ');
                $stmt->execute([$comandaId, $companyId]);
                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('A comanda mudou de estado; atualize a página e tente novamente.');
                }
                $pdo->commit();
                $sucesso = $saldo > 0
                    ? 'Pagamento registrado e comanda finalizada.'
                    : 'Comanda sem saldo pendente finalizada.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e instanceof RuntimeException) {
                    $erro = $e->getMessage();
                } else {
                    error_log('Erro ao finalizar comanda: ' . $e->getMessage());
                    $erro = 'Não foi possível finalizar a comanda.';
                }
            }
        }
    } elseif ($acao === 'cancelar') {
        $comandaId = (int) ($_POST['comanda_id'] ?? 0);
        $stmt = $pdo->prepare('UPDATE comandas SET status = "cancelada" WHERE id = ? AND company_id = ? AND status = "aberta"');
        $stmt->execute([$comandaId, $companyId]);
        $sucesso = $stmt->rowCount() ? 'Comanda cancelada; os registros foram preservados.' : '';
        $erro = $stmt->rowCount() ? '' : 'A comanda não está aberta ou não foi encontrada.';
    }
}

$editarId = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);
$comandaEdicao = null;
if ($editarId) {
    $stmt = $pdo->prepare('SELECT id, observacao FROM comandas WHERE id = ? AND company_id = ? AND status = "aberta"');
    $stmt->execute([$editarId, $companyId]);
    $comandaEdicao = $stmt->fetch() ?: null;
}

$stmt = $pdo->prepare('
    SELECT c.id, c.aberta_em, c.total, c.observacao, cli.nome_completo AS cliente_nome,
           COUNT(ci.id) AS quantidade_itens,
           GROUP_CONCAT(ci.descricao ORDER BY ci.id SEPARATOR ", ") AS itens
    FROM comandas c
    JOIN clientes cli ON cli.id = c.cliente_id AND cli.company_id = c.company_id
    LEFT JOIN comanda_itens ci ON ci.comanda_id = c.id
    WHERE c.company_id = ? AND c.status = "aberta"
    GROUP BY c.id, c.aberta_em, c.total, c.observacao, cli.nome_completo
    ORDER BY c.aberta_em DESC
');
$stmt->execute([$companyId]);
$comandas = $stmt->fetchAll();

$stmt = $pdo->prepare('
    SELECT a.id, DATE_FORMAT(a.data_hora_inicio, "%d/%m/%Y %H:%i") AS data_hora,
           c.nome_completo AS cliente,
           COALESCE((SELECT GROUP_CONCAT(s2.nome ORDER BY ags.ordem SEPARATOR " + ")
                     FROM agendamento_servicos ags
                     JOIN servicos s2 ON s2.id = ags.servico_id
                     WHERE ags.agendamento_id = a.id), s.nome) AS servico,
           COALESCE((SELECT SUM(ags.valor) FROM agendamento_servicos ags
                     WHERE ags.agendamento_id = a.id), s.preco) AS preco
    FROM agendamentos a
    JOIN clientes c ON c.id = a.cliente_id AND c.company_id = a.company_id
    JOIN servicos s ON s.id = a.servico_id AND s.company_id = a.company_id
    LEFT JOIN comanda_itens ci ON ci.agendamento_id = a.id
    LEFT JOIN comandas co ON co.id = ci.comanda_id AND co.status <> "cancelada"
    WHERE a.company_id = ? AND a.status <> "cancelado" AND co.id IS NULL
    ORDER BY a.data_hora_inicio DESC
    LIMIT 200
');
$stmt->execute([$companyId]);
$agendamentosSemComanda = $stmt->fetchAll();

if (isset($_GET['exportar']) && $_GET['exportar'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="comandas-abertas.csv"');
    $saida = fopen('php://output', 'wb');
    fwrite($saida, "\xEF\xBB\xBF");
    fputcsv($saida, ['Comanda', 'Cliente', 'Abertura', 'Itens', 'Total', 'Observação'], ';');
    foreach ($comandas as $comanda) {
        fputcsv($saida, [
            $comanda['id'], $comanda['cliente_nome'], $comanda['aberta_em'],
            $comanda['itens'], number_format((float) $comanda['total'], 2, ',', '.'),
            $comanda['observacao'],
        ], ';');
    }
    fclose($saida);
    exit;
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Financeiro · Comandas abertas</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/assets/css/lux-theme.css">
</head>
<body class="app-theme app-owner min-h-screen bg-gray-50 text-gray-800">
<header class="border-b bg-white">
  <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-6">
    <div><p class="text-xs font-semibold uppercase tracking-wide text-purple-600">Clouddi ERP</p><h1 class="text-lg font-bold">Financeiro</h1></div>
    <div class="flex items-center gap-4 text-sm"><a href="/owner/dashboard.php" class="text-purple-700 hover:underline">Painel</a><span class="text-gray-500"><?= h($usuarioNome) ?></span><a href="/includes/logout.php" class="text-red-600 hover:underline">Sair</a></div>
  </div>
  <nav class="mx-auto flex max-w-7xl gap-2 overflow-x-auto px-4 pb-3 text-sm sm:px-6">
    <a href="#comandas" class="whitespace-nowrap rounded-lg bg-purple-100 px-3 py-2 font-medium text-purple-800">Comandas Abertas</a>
    <a href="/owner/agenda.php" class="whitespace-nowrap rounded-lg px-3 py-2 text-gray-600 hover:bg-purple-50">Agenda</a>
    <a href="/owner/configuracoes.php" class="whitespace-nowrap rounded-lg px-3 py-2 text-gray-600 hover:bg-purple-50">Configurações</a>
  </nav>
</header>
<main class="mx-auto max-w-7xl space-y-5 p-4 sm:p-6">
  <?php if ($erro): ?><p role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"><?= h($erro) ?></p><?php endif; ?>
  <?php if ($sucesso): ?><p role="status" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-700"><?= h($sucesso) ?></p><?php endif; ?>

  <?php if ($comandaEdicao): ?>
    <section class="rounded-xl border bg-white p-5 shadow-sm">
      <h2 class="mb-3 font-semibold">Editar observação da comanda #<?= (int) $comandaEdicao['id'] ?></h2>
      <form method="post" class="flex flex-col gap-3 sm:flex-row">
        <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="editar"><input type="hidden" name="comanda_id" value="<?= (int) $comandaEdicao['id'] ?>">
        <input maxlength="255" name="observacao" value="<?= h($comandaEdicao['observacao']) ?>" placeholder="Observação (opcional)" class="min-w-0 flex-1 rounded-lg border px-3 py-2 text-sm">
        <button class="rounded-lg bg-purple-600 px-4 py-2 text-sm font-medium text-white">Salvar</button>
        <a href="/owner/financeiro.php#comandas" class="rounded-lg border px-4 py-2 text-center text-sm">Cancelar</a>
      </form>
    </section>
  <?php endif; ?>

  <section class="rounded-xl border bg-white p-5 shadow-sm">
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
      <div><h2 class="font-semibold">Abrir comanda</h2><p class="mt-1 text-sm text-gray-500">Selecione um atendimento sem comanda vinculada.</p></div>
      <span class="rounded-full bg-cyan-50 px-3 py-1 text-xs font-medium text-cyan-800"><?= count($comandas) ?> abertas</span>
    </div>
    <form method="post" class="mt-4 flex flex-col gap-3 sm:flex-row">
      <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="abrir">
      <select required name="agendamento_id" class="min-w-0 flex-1 rounded-lg border px-3 py-2 text-sm">
        <option value="">Selecione cliente e atendimento</option>
        <?php foreach ($agendamentosSemComanda as $agendamento): ?>
          <option value="<?= (int) $agendamento['id'] ?>"><?= h($agendamento['data_hora'] . ' · ' . $agendamento['cliente'] . ' · ' . $agendamento['servico'] . ' · R$ ' . number_format((float) $agendamento['preco'], 2, ',', '.')) ?></option>
        <?php endforeach; ?>
      </select>
      <button <?= !$agendamentosSemComanda ? 'disabled' : '' ?> class="rounded-lg bg-cyan-600 px-4 py-2 text-sm font-semibold text-white hover:bg-cyan-700 disabled:cursor-not-allowed disabled:opacity-50">Abrir Comanda</button>
    </form>
  </section>

  <section id="comandas" class="overflow-hidden rounded-xl border bg-white shadow-sm">
    <div class="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
      <div><h2 class="font-semibold">Comandas Abertas</h2><p class="mt-1 text-sm text-gray-500">Registros reais da empresa, ordenados pela abertura.</p></div>
      <div class="flex flex-wrap gap-2"><button onclick="window.print()" class="rounded-lg border px-3 py-2 text-sm hover:bg-gray-50">Imprimir</button><a href="?exportar=csv" class="rounded-lg border px-3 py-2 text-sm hover:bg-gray-50">Exportar CSV / Excel</a><button type="button" onclick="window.print()" class="rounded-lg border px-3 py-2 text-sm hover:bg-gray-50">Salvar em PDF</button></div>
    </div>
    <div class="flex flex-col gap-3 border-b p-4 sm:flex-row sm:items-center sm:justify-between">
      <label class="text-sm text-gray-600">Mostrar
        <select id="pageSize" class="mx-1 rounded border px-2 py-1"><option>10</option><option>25</option><option>50</option></select>
        por página
      </label>
      <label class="text-sm text-gray-600">Buscar <input id="busca" type="search" class="ml-1 rounded border px-3 py-1.5" placeholder="Comanda ou cliente"></label>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full min-w-[820px] text-left text-sm">
        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Comanda</th><th class="px-4 py-3">Cliente</th><th class="px-4 py-3">Abertura</th><th class="px-4 py-3">Itens</th><th class="px-4 py-3">Valor</th><th class="px-4 py-3">Ações</th></tr></thead>
        <tbody id="linhasComandas" class="divide-y divide-gray-100">
          <?php foreach ($comandas as $comanda): ?>
            <tr data-row class="hover:bg-purple-50/50">
              <td class="whitespace-nowrap px-4 py-3 font-medium">Nº <?= str_pad((string) $comanda['id'], 4, '0', STR_PAD_LEFT) ?></td>
              <td class="px-4 py-3"><?= h($comanda['cliente_nome']) ?></td>
              <td class="whitespace-nowrap px-4 py-3 text-gray-600"><?= h($comanda['aberta_em']) ?></td>
              <td class="px-4 py-3 text-gray-600"><?= h($comanda['itens'] ?: 'Sem itens') ?></td>
              <td class="whitespace-nowrap px-4 py-3 font-medium">R$ <?= number_format((float) $comanda['total'], 2, ',', '.') ?></td>
              <td class="px-4 py-3"><div class="flex gap-2">
                <form method="post" class="flex items-center gap-1" onsubmit="return confirm('Registrar o recebimento do valor total e finalizar a comanda?')">
                  <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="finalizar"><input type="hidden" name="comanda_id" value="<?= (int) $comanda['id'] ?>">
                  <select name="forma_pagamento" aria-label="Forma de pagamento" class="max-w-28 rounded border px-1 py-1 text-xs"><option value="dinheiro">Dinheiro</option><option value="cartao_debito">Débito</option><option value="cartao_credito">Crédito</option><option value="pix">Pix</option><option value="outro">Outro</option></select>
                  <button class="whitespace-nowrap rounded bg-emerald-600 px-2 py-1 text-xs font-medium text-white hover:bg-emerald-700">Receber</button>
                </form>
                <a aria-label="Editar comanda" title="Editar observação" href="?editar=<?= (int) $comanda['id'] ?>#comandas" class="rounded border px-2 py-1 hover:bg-gray-100">✎</a>
                <form method="post" onsubmit="return confirm('Cancelar esta comanda? Os dados serão preservados.')"><input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="cancelar"><input type="hidden" name="comanda_id" value="<?= (int) $comanda['id'] ?>"><button aria-label="Cancelar comanda" title="Cancelar comanda" class="rounded border border-red-200 px-2 py-1 text-red-600 hover:bg-red-50">▣</button></form>
                <a aria-label="Imprimir comanda" title="Imprimir comanda" href="?imprimir=<?= (int) $comanda['id'] ?>" target="_blank" rel="noopener" class="rounded border px-2 py-1 hover:bg-gray-100">⎙</a>
              </div></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$comandas): ?><tr id="semComandas"><td colspan="6" class="px-4 py-12 text-center text-sm text-gray-500">Nenhuma comanda aberta no momento.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <div id="paginacao" class="flex flex-wrap items-center justify-between gap-3 border-t p-4 text-sm text-gray-600"></div>
  </section>
</main>
<script>
const busca = document.getElementById('busca');
const pageSize = document.getElementById('pageSize');
const linhas = Array.from(document.querySelectorAll('[data-row]'));
let paginaAtual = 1;
function renderizarComandas() {
  const termo = busca.value.trim().toLocaleLowerCase('pt-BR');
  const filtradas = linhas.filter(linha => linha.textContent.toLocaleLowerCase('pt-BR').includes(termo));
  const porPagina = Number(pageSize.value);
  const totalPaginas = Math.max(1, Math.ceil(filtradas.length / porPagina));
  paginaAtual = Math.min(paginaAtual, totalPaginas);
  linhas.forEach(linha => linha.hidden = true);
  filtradas.slice((paginaAtual - 1) * porPagina, paginaAtual * porPagina).forEach(linha => linha.hidden = false);
  const paginacao = document.getElementById('paginacao');
  paginacao.innerHTML = `<span>Exibindo ${filtradas.length ? (paginaAtual - 1) * porPagina + 1 : 0}–${Math.min(paginaAtual * porPagina, filtradas.length)} de ${filtradas.length}</span>
    <div class="flex gap-2"><button id="anterior" class="rounded border px-3 py-1.5 disabled:opacity-40" ${paginaAtual === 1 ? 'disabled' : ''}>Anterior</button><span class="px-2 py-1.5">${paginaAtual} / ${totalPaginas}</span><button id="proxima" class="rounded border px-3 py-1.5 disabled:opacity-40" ${paginaAtual === totalPaginas ? 'disabled' : ''}>Próxima</button></div>`;
  document.getElementById('anterior').addEventListener('click', () => { paginaAtual--; renderizarComandas(); });
  document.getElementById('proxima').addEventListener('click', () => { paginaAtual++; renderizarComandas(); });
}
busca.addEventListener('input', () => { paginaAtual = 1; renderizarComandas(); });
pageSize.addEventListener('change', () => { paginaAtual = 1; renderizarComandas(); });
renderizarComandas();
</script>
</body>
</html>
