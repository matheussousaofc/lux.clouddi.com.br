<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/theme.php';
exigirOwner();

$pdo = getDB();
$companyId = companyIdDoOwner();
$usuarioId = (int) ($_SESSION['owner_id'] ?? 0);
$usuarioNome = (string) ($_SESSION['nome'] ?? '');
$erro = '';
$sucesso = '';

$stmt = $pdo->prepare('
    SELECT COUNT(*) FROM information_schema.columns
    WHERE table_schema = DATABASE()
      AND table_name = "comanda_pagamentos"
      AND column_name = "cash_transaction_id"
');
$stmt->execute();
$comandaCashSyncEnabled = (int) $stmt->fetchColumn() === 1;

function h(string|null $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function normalizarValorCaixa(mixed $valor, bool $zeroPermitido = false): ?string
{
    if (!is_string($valor) && !is_int($valor) && !is_float($valor)) {
        return null;
    }

    $valor = trim($valor);
    if (!preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $valor)) {
        return null;
    }

    $valorNumerico = (float) $valor;
    if ((!$zeroPermitido && $valorNumerico <= 0) || $valorNumerico > 99999999.99) {
        return null;
    }

    return number_format($valorNumerico, 2, '.', '');
}

function dataIsoValida(mixed $valor): ?string
{
    if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valor)) {
        return null;
    }

    $data = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
    $erros = DateTimeImmutable::getLastErrors();
    if (!$data || ($erros !== false && ($erros['warning_count'] > 0 || $erros['error_count'] > 0))) {
        return null;
    }

    return $data->format('Y-m-d') === $valor ? $valor : null;
}

$formasPagamentoLabels = [
    'dinheiro' => 'Dinheiro',
    'cartao_debito' => 'Débito',
    'cartao_credito' => 'Crédito',
    'pix' => 'Pix',
    'outro' => 'Outro',
];

if (isset($_SESSION['financeiro_flash']) && is_array($_SESSION['financeiro_flash'])) {
    $sucesso = (string) ($_SESSION['financeiro_flash']['mensagem'] ?? '');
    unset($_SESSION['financeiro_flash']);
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
    $stmt = $pdo->prepare('
        SELECT forma_pagamento, valor, recebido_em
        FROM comanda_pagamentos
        WHERE comanda_id = ?
        ORDER BY recebido_em, id
    ');
    $stmt->execute([$imprimirId]);
    $pagamentosImpressao = $stmt->fetchAll();
    ?>
    <!DOCTYPE html><html lang="pt-BR"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="icon" type="image/png" href="/assets/img/favicon.png"><title>Comanda #<?= (int) $linhas[0]['id'] ?></title>
    <style>body{font:14px Arial,sans-serif;max-width:620px;margin:32px auto;color:#222}h1{font-size:20px}.linha{display:flex;justify-content:space-between;border-bottom:1px solid #ddd;padding:8px 0}.total{font-weight:bold;font-size:18px;margin-top:12px;text-align:right}.acoes{margin:20px 0}@media print{.acoes{display:none}body{margin:0 auto}}</style></head>
    <body><div class="acoes"><button onclick="window.print()">Imprimir / salvar PDF</button></div><h1>Comanda #<?= (int) $linhas[0]['id'] ?></h1>
    <p>Cliente: <?= h($linhas[0]['cliente_nome']) ?><br>WhatsApp: <?= h($linhas[0]['whatsapp']) ?><br>Aberta em: <?= h($linhas[0]['aberta_em']) ?></p>
    <?php foreach ($linhas as $linha): if ($linha['descricao'] !== null): ?><div class="linha"><span><?= h($linha['descricao']) ?> × <?= h((string) $linha['quantidade']) ?></span><span>R$ <?= number_format((float) $linha['item_total'], 2, ',', '.') ?></span></div><?php endif; endforeach; ?>
    <?php if ($pagamentosImpressao): ?><h2>Pagamentos</h2><?php foreach ($pagamentosImpressao as $pagamento): ?><div class="linha"><span><?= h($formasPagamentoLabels[$pagamento['forma_pagamento']] ?? $pagamento['forma_pagamento']) ?> · <?= h((new DateTimeImmutable($pagamento['recebido_em']))->format('d/m/Y H:i')) ?></span><span>R$ <?= number_format((float) $pagamento['valor'], 2, ',', '.') ?></span></div><?php endforeach; ?><?php endif; ?>
    <?php if ($linhas[0]['observacao']): ?><p>Observação: <?= h($linhas[0]['observacao']) ?></p><?php endif; ?>
    <p class="total">Total: R$ <?= number_format((float) $linhas[0]['total'], 2, ',', '.') ?></p></body></html>
    <?php
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirTokenCsrf();
    $acaoPost = $_POST['acao'] ?? '';
    $acao = is_string($acaoPost) ? $acaoPost : '';

    if ($acao === 'abrir_caixa') {
        $saldoInicial = normalizarValorCaixa($_POST['saldo_inicial'] ?? null, true);
        $observacaoPost = $_POST['observacao_caixa'] ?? '';
        $observacaoValida = is_string($observacaoPost);
        $observacao = $observacaoValida ? trim($observacaoPost) : '';
        $tamanhoObservacao = function_exists('mb_strlen') ? mb_strlen($observacao, 'UTF-8') : strlen($observacao);
        if ($saldoInicial === null || !$observacaoValida || $tamanhoObservacao > 1000) {
            $erro = 'Informe um saldo inicial válido e uma observação de até 1.000 caracteres.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('SELECT id FROM companies WHERE id = ? FOR UPDATE');
                $stmt->execute([$companyId]);
                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException('Empresa não encontrada.');
                }

                $stmt = $pdo->prepare('SELECT id FROM owner_users WHERE id = ? AND company_id = ? AND ativo = 1 LIMIT 1');
                $stmt->execute([$usuarioId, $companyId]);
                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException('Usuário sem permissão para abrir o caixa.');
                }

                $stmt = $pdo->prepare('SELECT id FROM cash_registers WHERE company_id = ? AND status = "aberto" LIMIT 1 FOR UPDATE');
                $stmt->execute([$companyId]);
                if ($stmt->fetchColumn()) {
                    throw new RuntimeException('Já existe um caixa aberto para esta empresa.');
                }

                $stmt = $pdo->prepare('
                    INSERT INTO cash_registers
                        (company_id, aberto_por, data_abertura, saldo_inicial, status, observacao)
                    VALUES (?, ?, NOW(), ?, "aberto", ?)
                ');
                $stmt->execute([$companyId, $usuarioId, $saldoInicial, $observacao ?: null]);
                $pdo->commit();
                $_SESSION['financeiro_flash'] = ['mensagem' => 'Caixa aberto com sucesso.'];
                header('Location: /owner/financeiro.php#caixa');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e instanceof RuntimeException) {
                    $erro = $e->getMessage();
                } else {
                    error_log('Erro ao abrir caixa: ' . $e->getMessage());
                    $erro = 'Não foi possível abrir o caixa.';
                }
            }
        }
    } elseif ($acao === 'lancar_movimentacao') {
        $tipoPost = $_POST['tipo'] ?? '';
        $descricaoPost = $_POST['descricao'] ?? '';
        $categoriaPost = $_POST['categoria'] ?? '';
        $tipoMovimentacao = is_string($tipoPost) ? $tipoPost : '';
        $valor = normalizarValorCaixa($_POST['valor'] ?? null);
        $descricao = is_string($descricaoPost) ? trim($descricaoPost) : '';
        $categoria = is_string($categoriaPost) ? trim($categoriaPost) : '';
        $tamanhoDescricao = function_exists('mb_strlen') ? mb_strlen($descricao, 'UTF-8') : strlen($descricao);
        $tamanhoCategoria = function_exists('mb_strlen') ? mb_strlen($categoria, 'UTF-8') : strlen($categoria);

        if (!in_array($tipoMovimentacao, ['entrada', 'saida'], true)
            || $valor === null
            || $descricao === ''
            || $tamanhoDescricao > 255
            || $tamanhoCategoria > 80) {
            $erro = 'Informe tipo, valor positivo, descrição (até 255 caracteres) e categoria válida (até 80 caracteres).';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('
                    SELECT id FROM cash_registers
                    WHERE company_id = ? AND status = "aberto"
                    ORDER BY data_abertura DESC, id DESC
                    LIMIT 1 FOR UPDATE
                ');
                $stmt->execute([$companyId]);
                $caixaId = (int) $stmt->fetchColumn();
                if ($caixaId < 1) {
                    throw new RuntimeException('Abra um caixa antes de registrar movimentações.');
                }

                $stmt = $pdo->prepare('SELECT id FROM owner_users WHERE id = ? AND company_id = ? AND ativo = 1 LIMIT 1');
                $stmt->execute([$usuarioId, $companyId]);
                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException('Usuário sem permissão para registrar movimentações.');
                }

                $stmt = $pdo->prepare('
                    INSERT INTO cash_transactions
                        (cash_register_id, tipo, origem, valor, descricao, categoria, criado_por)
                    VALUES (?, ?, "manual", ?, ?, ?, ?)
                ');
                $stmt->execute([$caixaId, $tipoMovimentacao, $valor, $descricao, $categoria ?: null, $usuarioId]);
                $pdo->commit();
                $_SESSION['financeiro_flash'] = ['mensagem' => 'Movimentação registrada no caixa.'];
                header('Location: /owner/financeiro.php#movimentacoes');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e instanceof RuntimeException) {
                    $erro = $e->getMessage();
                } else {
                    error_log('Erro ao registrar movimentação de caixa: ' . $e->getMessage());
                    $erro = 'Não foi possível registrar a movimentação.';
                }
            }
        }
    } elseif ($acao === 'fechar_caixa') {
        $caixaId = filter_var($_POST['cash_register_id'] ?? null, FILTER_VALIDATE_INT);
        $saldoFinalInformado = normalizarValorCaixa($_POST['saldo_final'] ?? null, true);
        if ($caixaId === false || $caixaId < 1 || $saldoFinalInformado === null) {
            $erro = 'Informe um caixa válido e o saldo contado.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('SELECT id FROM owner_users WHERE id = ? AND company_id = ? AND ativo = 1 LIMIT 1');
                $stmt->execute([$usuarioId, $companyId]);
                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException('Usuário sem permissão para fechar o caixa.');
                }

                $stmt = $pdo->prepare('
                    SELECT id, saldo_inicial FROM cash_registers
                    WHERE id = ? AND company_id = ? AND status = "aberto"
                    FOR UPDATE
                ');
                $stmt->execute([$caixaId, $companyId]);
                $caixa = $stmt->fetch();
                if (!$caixa) {
                    throw new RuntimeException('Este caixa não está aberto ou não pertence à empresa.');
                }

                $stmt = $pdo->prepare('
                    SELECT
                        COALESCE(SUM(CASE WHEN tipo = "entrada" THEN valor ELSE 0 END), 0) AS entradas,
                        COALESCE(SUM(CASE WHEN tipo = "saida" THEN valor ELSE 0 END), 0) AS saidas
                    FROM cash_transactions
                    WHERE cash_register_id = ?
                ');
                $stmt->execute([$caixaId]);
                $movimentacoesCaixa = $stmt->fetch();
                $saldoCalculado = round(
                    (float) $caixa['saldo_inicial']
                    + (float) $movimentacoesCaixa['entradas']
                    - (float) $movimentacoesCaixa['saidas'],
                    2
                );
                $diferenca = round((float) $saldoFinalInformado - $saldoCalculado, 2);

                $stmt = $pdo->prepare('
                    UPDATE cash_registers
                    SET data_fechamento = NOW(), saldo_final_informado = ?,
                        saldo_final_calculado = ?, diferenca = ?, status = "fechado"
                    WHERE id = ? AND company_id = ? AND status = "aberto"
                ');
                $stmt->execute([
                    $saldoFinalInformado,
                    number_format($saldoCalculado, 2, '.', ''),
                    number_format($diferenca, 2, '.', ''),
                    $caixaId,
                    $companyId,
                ]);
                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('O caixa mudou de estado; atualize a página e tente novamente.');
                }

                $pdo->commit();
                $_SESSION['financeiro_flash'] = ['mensagem' => 'Caixa fechado. A diferença entre o saldo contado e o calculado foi registrada.'];
                header('Location: /owner/financeiro.php#caixa');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e instanceof RuntimeException) {
                    $erro = $e->getMessage();
                } else {
                    error_log('Erro ao fechar caixa: ' . $e->getMessage());
                    $erro = 'Não foi possível fechar o caixa.';
                }
            }
        }
    } elseif ($acao === 'abrir') {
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
        $formaPagamentoPost = $_POST['forma_pagamento'] ?? '';
        $formaPagamento = is_string($formaPagamentoPost) ? $formaPagamentoPost : '';
        $formasValidas = ['dinheiro', 'cartao_debito', 'cartao_credito', 'pix', 'outro'];
        if (!$comandaCashSyncEnabled) {
            $erro = 'Aplique a migração de sincronização do caixa antes de receber comandas.';
        } elseif ($comandaId < 1 || !in_array($formaPagamento, $formasValidas, true)) {
            $erro = 'Selecione uma forma de pagamento válida.';
        } else {
            try {
                $pdo->beginTransaction();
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
                        SELECT id FROM cash_registers
                        WHERE company_id = ? AND status = "aberto"
                        ORDER BY data_abertura DESC, id DESC
                        LIMIT 1 FOR UPDATE
                    ');
                    $stmt->execute([$companyId]);
                    $caixaId = (int) $stmt->fetchColumn();
                    if ($caixaId < 1) {
                        throw new RuntimeException('Abra um caixa antes de receber o pagamento da comanda.');
                    }

                    $stmt = $pdo->prepare('
                        INSERT INTO cash_transactions
                            (cash_register_id, tipo, origem, valor, descricao, categoria, criado_por)
                        VALUES (?, "entrada", "sugerido_atendimento", ?, ?, "Comandas", ?)
                    ');
                    $stmt->execute([
                        $caixaId,
                        number_format($saldo, 2, '.', ''),
                        'Recebimento da comanda #' . $comandaId,
                        $usuarioId,
                    ]);
                    $cashTransactionId = (int) $pdo->lastInsertId();

                    $stmt = $pdo->prepare('
                        INSERT INTO comanda_pagamentos
                            (comanda_id, forma_pagamento, valor, recebido_por, cash_transaction_id)
                        VALUES (?, ?, ?, ?, ?)
                    ');
                    $stmt->execute([$comandaId, $formaPagamento, $saldo, $usuarioId, $cashTransactionId]);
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
        if ($comandaId < 1) {
            $erro = 'Comanda inválida.';
        } else {
            try {
                $pdo->beginTransaction();
                $stmt = $pdo->prepare('
                    SELECT id FROM comandas
                    WHERE id = ? AND company_id = ? AND status = "aberta"
                    FOR UPDATE
                ');
                $stmt->execute([$comandaId, $companyId]);
                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException('A comanda não está aberta ou não foi encontrada.');
                }

                $stmt = $pdo->prepare('SELECT COALESCE(SUM(valor), 0) FROM comanda_pagamentos WHERE comanda_id = ?');
                $stmt->execute([$comandaId]);
                if ((float) $stmt->fetchColumn() > 0) {
                    throw new RuntimeException('Esta comanda possui pagamentos e não pode ser cancelada pelo fluxo atual.');
                }

                $stmt = $pdo->prepare('
                    UPDATE comandas SET status = "cancelada"
                    WHERE id = ? AND company_id = ? AND status = "aberta"
                ');
                $stmt->execute([$comandaId, $companyId]);
                if ($stmt->rowCount() !== 1) {
                    throw new RuntimeException('A comanda mudou de estado; atualize a página e tente novamente.');
                }

                $pdo->commit();
                $sucesso = 'Comanda cancelada; os dados foram preservados.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e instanceof RuntimeException) {
                    $erro = $e->getMessage();
                } else {
                    error_log('Erro ao cancelar comanda: ' . $e->getMessage());
                    $erro = 'Não foi possível cancelar a comanda.';
                }
            }
        }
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
    SELECT c.id, c.aberta_em, c.finalizada_em, c.status, c.total, c.observacao,
           cli.nome_completo AS cliente_nome,
           COALESCE(itens.quantidade_itens, 0) AS quantidade_itens,
           COALESCE(itens.itens, "") AS itens,
           COALESCE(pagamentos.total_pago, 0) AS total_pago,
           COALESCE(pagamentos.formas_pagamento, "") AS formas_pagamento
    FROM comandas c
    JOIN clientes cli ON cli.id = c.cliente_id AND cli.company_id = c.company_id
    LEFT JOIN (
        SELECT comanda_id, COUNT(*) AS quantidade_itens,
               GROUP_CONCAT(
                   CONCAT(descricao, " × ", CAST(quantidade AS CHAR), " (R$ ", CAST(total AS CHAR), ")")
                   ORDER BY id SEPARATOR ", "
               ) AS itens
        FROM comanda_itens
        GROUP BY comanda_id
    ) itens ON itens.comanda_id = c.id
    LEFT JOIN (
        SELECT comanda_id, SUM(valor) AS total_pago,
               GROUP_CONCAT(DISTINCT forma_pagamento ORDER BY forma_pagamento SEPARATOR ",") AS formas_pagamento
        FROM comanda_pagamentos
        GROUP BY comanda_id
    ) pagamentos ON pagamentos.comanda_id = c.id
    WHERE c.company_id = ?
    ORDER BY c.aberta_em DESC
');
$stmt->execute([$companyId]);
$comandas = $stmt->fetchAll();
$comandasAbertas = count(array_filter(
    $comandas,
    static fn (array $comanda): bool => $comanda['status'] === 'aberta'
));
$statusComandaLabels = [
    'aberta' => 'Aberta',
    'finalizada' => 'Finalizada',
    'cancelada' => 'Cancelada',
];
$statusComandaClasses = [
    'aberta' => 'bg-amber-50 text-amber-800',
    'finalizada' => 'bg-emerald-50 text-emerald-800',
    'cancelada' => 'bg-gray-100 text-gray-700',
];

if ($comandaCashSyncEnabled) {
    $stmt = $pdo->prepare('
        SELECT COUNT(*), COALESCE(SUM(p.valor), 0)
        FROM comanda_pagamentos p
        JOIN comandas c ON c.id = p.comanda_id AND c.company_id = ?
        WHERE p.cash_transaction_id IS NULL
    ');
    $stmt->execute([$companyId]);
    [$pagamentosLegadosSemCaixa, $valorPagamentosLegadosSemCaixa] = $stmt->fetch(PDO::FETCH_NUM);
    $pagamentosLegadosSemCaixa = (int) $pagamentosLegadosSemCaixa;
    $valorPagamentosLegadosSemCaixa = (float) $valorPagamentosLegadosSemCaixa;
} else {
    $pagamentosLegadosSemCaixa = 0;
    $valorPagamentosLegadosSemCaixa = 0.0;
}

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

$hojeFiltro = new DateTimeImmutable('today');
$inicioPadrao = $hojeFiltro->modify('first day of this month')->format('Y-m-d');
$fimPadrao = $hojeFiltro->format('Y-m-d');
$inicioSolicitado = $_GET['data_inicio'] ?? null;
$fimSolicitado = $_GET['data_fim'] ?? null;
$dataInicio = $inicioSolicitado === null ? $inicioPadrao : dataIsoValida($inicioSolicitado);
$dataFim = $fimSolicitado === null ? $fimPadrao : dataIsoValida($fimSolicitado);
if ($dataInicio === null || $dataFim === null || $dataInicio > $dataFim) {
    $erro = 'O período informado é inválido. Selecione datas válidas e confira a ordem do intervalo.';
    $dataInicio = $inicioPadrao;
    $dataFim = $fimPadrao;
}
$tipoFiltro = $_GET['tipo'] ?? '';
if (!is_string($tipoFiltro) || !in_array($tipoFiltro, ['', 'entrada', 'saida'], true)) {
    $tipoFiltro = '';
    $erro = 'O tipo de movimentação selecionado é inválido.';
}
$inicioPeriodoSql = $dataInicio . ' 00:00:00';
$fimPeriodoSql = (new DateTimeImmutable($dataFim))->modify('+1 day')->format('Y-m-d') . ' 00:00:00';

$stmt = $pdo->prepare('
    SELECT r.id, r.data_abertura, r.saldo_inicial, r.observacao,
           COALESCE(SUM(CASE WHEN t.tipo = "entrada" THEN t.valor ELSE 0 END), 0) AS entradas,
           COALESCE(SUM(CASE WHEN t.tipo = "saida" THEN t.valor ELSE 0 END), 0) AS saidas
    FROM cash_registers r
    LEFT JOIN cash_transactions t ON t.cash_register_id = r.id
    WHERE r.company_id = ? AND r.status = "aberto"
    GROUP BY r.id, r.data_abertura, r.saldo_inicial, r.observacao
    ORDER BY r.data_abertura DESC, r.id DESC
');
$stmt->execute([$companyId]);
$caixasAbertos = $stmt->fetchAll();

$stmt = $pdo->prepare('
    SELECT
        COALESCE(SUM(CASE WHEN t.tipo = "entrada" THEN t.valor ELSE 0 END), 0) AS entradas,
        COALESCE(SUM(CASE WHEN t.tipo = "saida" THEN t.valor ELSE 0 END), 0) AS saidas
    FROM cash_transactions t
    JOIN cash_registers r ON r.id = t.cash_register_id AND r.company_id = ?
    WHERE t.criado_em >= ? AND t.criado_em < ?
');
$stmt->execute([$companyId, $inicioPeriodoSql, $fimPeriodoSql]);
$totaisMovimentacoes = $stmt->fetch();

$referenciaComandaSelect = $comandaCashSyncEnabled
    ? 'c.id AS comanda_id, cp.forma_pagamento'
    : 'NULL AS comanda_id, NULL AS forma_pagamento';
$referenciaComandaJoins = $comandaCashSyncEnabled
    ? '
        LEFT JOIN comanda_pagamentos cp ON cp.cash_transaction_id = t.id
        LEFT JOIN comandas c ON c.id = cp.comanda_id AND c.company_id = r.company_id
    '
    : '';
$sqlMovimentacoes = '
    SELECT t.id, t.tipo, t.origem, t.valor, t.descricao, t.categoria, t.criado_em,
           r.id AS caixa_id, u.nome AS responsavel,
           ' . $referenciaComandaSelect . '
    FROM cash_transactions t
    JOIN cash_registers r ON r.id = t.cash_register_id AND r.company_id = ?
    LEFT JOIN owner_users u ON u.id = t.criado_por AND u.company_id = r.company_id
    ' . $referenciaComandaJoins . '
    WHERE t.criado_em >= ? AND t.criado_em < ?
';
$parametrosMovimentacoes = [$companyId, $inicioPeriodoSql, $fimPeriodoSql];
if ($tipoFiltro !== '') {
    $sqlMovimentacoes .= ' AND t.tipo = ?';
    $parametrosMovimentacoes[] = $tipoFiltro;
}
$sqlMovimentacoes .= ' ORDER BY t.criado_em DESC, t.id DESC';
$stmt = $pdo->prepare($sqlMovimentacoes);
$stmt->execute($parametrosMovimentacoes);
$movimentacoes = $stmt->fetchAll();

if (isset($_GET['exportar']) && $_GET['exportar'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="comandas.csv"');
    $saida = fopen('php://output', 'wb');
    fwrite($saida, "\xEF\xBB\xBF");
    fputcsv($saida, ['Comanda', 'Cliente', 'Abertura', 'Situação', 'Itens', 'Total', 'Recebido', 'Forma(s) de pagamento', 'Observação'], ';');
    foreach ($comandas as $comanda) {
        $formasExportacao = array_filter(explode(',', (string) $comanda['formas_pagamento']));
        $formasExportacao = array_map(
            static fn (string $forma): string => $formasPagamentoLabels[$forma] ?? $forma,
            $formasExportacao
        );
        fputcsv($saida, [
            $comanda['id'], $comanda['cliente_nome'], $comanda['aberta_em'],
            $statusComandaLabels[$comanda['status']] ?? $comanda['status'],
            $comanda['itens'], number_format((float) $comanda['total'], 2, ',', '.'),
            number_format((float) $comanda['total_pago'], 2, ',', '.'),
            implode(', ', $formasExportacao),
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
<link rel="icon" type="image/png" href="/assets/img/favicon.png">
<title>Financeiro · Caixa e comandas</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/assets/css/lux-theme.css">
<style>:root{<?= luxThemeVariablesForCompany($companyId) ?>}</style>
</head>
<body class="app-theme app-owner min-h-screen bg-gray-50 text-gray-800">
<?php
$appCurrentPage = 'financeiro';
$appPageTitle = 'Financeiro';
$appPageSubtitle = 'Gerencie o caixa, as movimentações e as comandas do estabelecimento.';
require __DIR__ . '/../includes/app_navigation.php';
?>
<main class="mx-auto max-w-7xl space-y-5 p-4 sm:p-6">
  <?php if ($erro): ?><p role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"><?= h($erro) ?></p><?php endif; ?>
  <?php if ($sucesso): ?><p role="status" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-700"><?= h($sucesso) ?></p><?php endif; ?>
  <?php if (!$comandaCashSyncEnabled): ?>
    <p role="status" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">A sincronização de recebimentos está desativada até aplicar <code>database/migrations/2026-12-02-comanda-cash-sync.sql</code>. Os lançamentos manuais do caixa continuam disponíveis.</p>
  <?php endif; ?>
  <?php if ($pagamentosLegadosSemCaixa > 0): ?>
    <p role="status" class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
      <?= $pagamentosLegadosSemCaixa ?> pagamento(s) histórico(s) de comanda, totalizando R$ <?= number_format($valorPagamentosLegadosSemCaixa, 2, ',', '.') ?>, ainda não têm vínculo com o caixa. Eles não foram importados automaticamente para evitar duplicidades; confira as formas e valores na lista de comandas.
    </p>
  <?php endif; ?>

  <section id="caixa" class="rounded-xl border bg-white p-5 shadow-sm">
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
      <div>
        <h2 class="font-semibold">Caixa</h2>
        <p class="mt-1 text-sm text-gray-500">Abra um caixa para registrar entradas e saídas. O saldo esperado considera o saldo inicial e as movimentações lançadas.</p>
      </div>
      <?php if ($caixasAbertos): ?><span class="w-fit rounded-full bg-emerald-50 px-3 py-1 text-xs font-medium text-emerald-800"><?= count($caixasAbertos) ?> caixa(s) aberto(s)</span><?php else: ?><span class="w-fit rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-700">Caixa fechado</span><?php endif; ?>
    </div>

    <?php if (count($caixasAbertos) > 1): ?>
      <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">Há mais de um caixa aberto. Novos lançamentos serão associados ao mais recente; feche os caixas restantes para voltar ao fluxo normal.</p>
    <?php endif; ?>

    <?php if ($caixasAbertos): ?>
      <div class="mt-4 grid gap-4 lg:grid-cols-2">
        <?php foreach ($caixasAbertos as $caixa):
          $saldoCaixaCalculado = (float) $caixa['saldo_inicial'] + (float) $caixa['entradas'] - (float) $caixa['saidas'];
        ?>
          <article class="rounded-lg border border-gray-200 p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div>
                <h3 class="font-medium">Caixa #<?= (int) $caixa['id'] ?></h3>
                <p class="mt-1 text-xs text-gray-500">Aberto em <?= h((new DateTimeImmutable($caixa['data_abertura']))->format('d/m/Y H:i')) ?></p>
              </div>
              <strong class="text-lg <?= $saldoCaixaCalculado >= 0 ? 'text-emerald-700' : 'text-red-700' ?>">R$ <?= number_format($saldoCaixaCalculado, 2, ',', '.') ?></strong>
            </div>
            <p class="mt-3 text-xs text-gray-500">Inicial: R$ <?= number_format((float) $caixa['saldo_inicial'], 2, ',', '.') ?> · Entradas: R$ <?= number_format((float) $caixa['entradas'], 2, ',', '.') ?> · Saídas: R$ <?= number_format((float) $caixa['saidas'], 2, ',', '.') ?></p>
            <form method="post" class="mt-4 flex flex-col gap-2 sm:flex-row sm:items-end" onsubmit="return confirm('Fechar este caixa e registrar a diferença de saldo?')">
              <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>">
              <input type="hidden" name="acao" value="fechar_caixa">
              <input type="hidden" name="cash_register_id" value="<?= (int) $caixa['id'] ?>">
              <label class="min-w-0 flex-1 text-xs font-medium text-gray-600">Saldo contado (R$)
                <input required name="saldo_final" type="number" min="0" max="99999999.99" step="0.01" inputmode="decimal" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm" placeholder="0,00">
              </label>
              <button class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium hover:bg-gray-50">Fechar caixa</button>
            </form>
          </article>
        <?php endforeach; ?>
      </div>
    <?php else: ?>
      <form method="post" class="mt-4 grid gap-3 sm:grid-cols-2">
        <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>">
        <input type="hidden" name="acao" value="abrir_caixa">
        <label class="text-sm font-medium text-gray-700">Saldo inicial (R$)
          <input required name="saldo_inicial" type="number" min="0" max="99999999.99" step="0.01" inputmode="decimal" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm" value="0.00">
        </label>
        <label class="text-sm font-medium text-gray-700">Observação (opcional)
          <input maxlength="1000" name="observacao_caixa" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm" placeholder="Ex.: abertura do turno da manhã">
        </label>
        <div class="sm:col-span-2"><button class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Abrir caixa</button></div>
      </form>
    <?php endif; ?>
  </section>

  <section id="lancamento" class="rounded-xl border bg-white p-5 shadow-sm">
    <h2 class="font-semibold">Novo lançamento</h2>
    <p class="mt-1 text-sm text-gray-500">Registre uma entrada ou saída manual no caixa aberto.</p>
    <?php if ($caixasAbertos): ?>
      <form method="post" class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>">
        <input type="hidden" name="acao" value="lancar_movimentacao">
        <label class="text-sm font-medium text-gray-700">Tipo
          <select required name="tipo" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm">
            <option value="entrada">Entrada</option>
            <option value="saida">Saída</option>
          </select>
        </label>
        <label class="text-sm font-medium text-gray-700">Valor (R$)
          <input required name="valor" type="number" min="0.01" max="99999999.99" step="0.01" inputmode="decimal" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm" placeholder="0,00">
        </label>
        <label class="text-sm font-medium text-gray-700">Categoria (opcional)
          <input name="categoria" maxlength="80" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm" placeholder="Ex.: materiais">
        </label>
        <label class="text-sm font-medium text-gray-700">Descrição
          <input required name="descricao" maxlength="255" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm" placeholder="Descreva a movimentação">
        </label>
        <div class="sm:col-span-2 lg:col-span-4"><button class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Registrar movimentação</button></div>
      </form>
    <?php else: ?>
      <p class="mt-4 rounded-lg bg-gray-50 p-3 text-sm text-gray-600">Abra o caixa acima antes de registrar uma movimentação.</p>
    <?php endif; ?>
  </section>

  <section id="movimentacoes" class="overflow-hidden rounded-xl border bg-white shadow-sm">
    <div class="border-b p-4 sm:px-6">
      <h2 class="font-semibold">Entradas e saídas</h2>
      <p class="mt-1 text-sm text-gray-500">Movimentações de caixa no período selecionado. Recebimentos de comandas permanecem na seção de comandas.</p>
      <div class="mt-4 grid gap-3 sm:grid-cols-3">
        <div class="rounded-lg bg-emerald-50 p-3"><p class="text-xs font-medium text-emerald-800">Entradas no período</p><p class="mt-1 font-semibold text-emerald-900">R$ <?= number_format((float) $totaisMovimentacoes['entradas'], 2, ',', '.') ?></p></div>
        <div class="rounded-lg bg-amber-50 p-3"><p class="text-xs font-medium text-amber-800">Saídas no período</p><p class="mt-1 font-semibold text-amber-900">R$ <?= number_format((float) $totaisMovimentacoes['saidas'], 2, ',', '.') ?></p></div>
        <?php $saldoPeriodo = (float) $totaisMovimentacoes['entradas'] - (float) $totaisMovimentacoes['saidas']; ?>
        <div class="rounded-lg bg-gray-50 p-3"><p class="text-xs font-medium text-gray-600">Saldo líquido no período</p><p class="mt-1 font-semibold <?= $saldoPeriodo >= 0 ? 'text-gray-900' : 'text-red-700' ?>">R$ <?= number_format($saldoPeriodo, 2, ',', '.') ?></p></div>
      </div>
    </div>
    <form method="get" class="grid gap-3 border-b p-4 sm:grid-cols-2 lg:grid-cols-4">
      <label class="text-sm text-gray-600">De
        <input required type="date" name="data_inicio" value="<?= h($dataInicio) ?>" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm">
      </label>
      <label class="text-sm text-gray-600">Até
        <input required type="date" name="data_fim" value="<?= h($dataFim) ?>" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm">
      </label>
      <label class="text-sm text-gray-600">Tipo
        <select name="tipo" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm">
          <option value="" <?= $tipoFiltro === '' ? 'selected' : '' ?>>Todos</option>
          <option value="entrada" <?= $tipoFiltro === 'entrada' ? 'selected' : '' ?>>Entradas</option>
          <option value="saida" <?= $tipoFiltro === 'saida' ? 'selected' : '' ?>>Saídas</option>
        </select>
      </label>
      <div class="flex items-end"><button class="w-full rounded-lg border px-4 py-2 text-sm font-medium hover:bg-gray-50">Filtrar</button></div>
    </form>
    <div class="overflow-x-auto">
      <table class="w-full min-w-[840px] text-left text-sm">
        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Data</th><th class="px-4 py-3">Tipo</th><th class="px-4 py-3">Origem</th><th class="px-4 py-3">Descrição</th><th class="px-4 py-3">Categoria</th><th class="px-4 py-3">Responsável</th><th class="px-4 py-3">Caixa</th><th class="px-4 py-3 text-right">Valor</th></tr></thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($movimentacoes as $movimentacao): ?>
            <tr class="hover:bg-gray-50">
              <td class="whitespace-nowrap px-4 py-3 text-gray-600"><?= h((new DateTimeImmutable($movimentacao['criado_em']))->format('d/m/Y H:i')) ?></td>
              <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-medium <?= $movimentacao['tipo'] === 'entrada' ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-800' ?>"><?= $movimentacao['tipo'] === 'entrada' ? 'Entrada' : 'Saída' ?></span></td>
              <td class="px-4 py-3 text-gray-600">
                <?php if (!empty($movimentacao['comanda_id'])): ?>
                  Comanda #<?= (int) $movimentacao['comanda_id'] ?><?= !empty($movimentacao['forma_pagamento']) ? ' · ' . h($formasPagamentoLabels[$movimentacao['forma_pagamento']] ?? $movimentacao['forma_pagamento']) : '' ?>
                <?php elseif (($movimentacao['origem'] ?? '') === 'sugerido_atendimento'): ?>
                  Atendimento
                <?php else: ?>
                  Manual
                <?php endif; ?>
              </td>
              <td class="px-4 py-3 font-medium text-gray-800"><?= h($movimentacao['descricao']) ?></td>
              <td class="px-4 py-3 text-gray-600"><?= h($movimentacao['categoria'] ?: '—') ?></td>
              <td class="px-4 py-3 text-gray-600"><?= h($movimentacao['responsavel'] ?: '—') ?></td>
              <td class="px-4 py-3 text-gray-600">#<?= (int) $movimentacao['caixa_id'] ?></td>
              <td class="whitespace-nowrap px-4 py-3 text-right font-semibold <?= $movimentacao['tipo'] === 'entrada' ? 'text-emerald-700' : 'text-amber-700' ?>"><?= $movimentacao['tipo'] === 'saida' ? '− ' : '+ ' ?>R$ <?= number_format((float) $movimentacao['valor'], 2, ',', '.') ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$movimentacoes): ?><tr><td colspan="8" class="px-4 py-12 text-center text-sm text-gray-500">Nenhuma movimentação encontrada para os filtros selecionados.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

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
      <span class="rounded-full bg-cyan-50 px-3 py-1 text-xs font-medium text-cyan-800"><?= $comandasAbertas ?> abertas</span>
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
      <div><h2 class="font-semibold">Comandas e recebimentos</h2><p class="mt-1 text-sm text-gray-500">Histórico completo da empresa, com situação, itens, pagamentos e valores.</p></div>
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
      <table class="w-full min-w-[1180px] text-left text-sm">
        <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr><th class="px-4 py-3">Comanda</th><th class="px-4 py-3">Cliente</th><th class="px-4 py-3">Abertura</th><th class="px-4 py-3">Itens</th><th class="px-4 py-3">Total</th><th class="px-4 py-3">Recebido / pendente</th><th class="px-4 py-3">Forma(s) de pagamento</th><th class="px-4 py-3">Situação</th><th class="px-4 py-3">Ações</th></tr></thead>
        <tbody id="linhasComandas" class="divide-y divide-gray-100">
          <?php foreach ($comandas as $comanda):
            $saldoComanda = round((float) $comanda['total'] - (float) $comanda['total_pago'], 2);
            $formasComanda = array_filter(explode(',', (string) $comanda['formas_pagamento']));
            $formasComanda = array_map(
                static fn (string $forma): string => $formasPagamentoLabels[$forma] ?? $forma,
                $formasComanda
            );
          ?>
            <tr data-row class="hover:bg-purple-50/50">
              <td class="whitespace-nowrap px-4 py-3 font-medium">Nº <?= str_pad((string) $comanda['id'], 4, '0', STR_PAD_LEFT) ?></td>
              <td class="px-4 py-3"><?= h($comanda['cliente_nome']) ?></td>
              <td class="whitespace-nowrap px-4 py-3 text-gray-600"><?= h((new DateTimeImmutable($comanda['aberta_em']))->format('d/m/Y H:i')) ?></td>
              <td class="max-w-xs px-4 py-3 text-gray-600"><?= h($comanda['itens'] ?: 'Sem itens') ?></td>
              <td class="whitespace-nowrap px-4 py-3 font-medium">R$ <?= number_format((float) $comanda['total'], 2, ',', '.') ?></td>
              <td class="whitespace-nowrap px-4 py-3">
                <span class="font-medium">R$ <?= number_format((float) $comanda['total_pago'], 2, ',', '.') ?></span>
                <?php if ($saldoComanda > 0): ?><span class="block text-xs text-amber-700">Pendente R$ <?= number_format($saldoComanda, 2, ',', '.') ?></span>
                <?php elseif ($saldoComanda < 0): ?><span class="block text-xs text-red-700">Excedente R$ <?= number_format(abs($saldoComanda), 2, ',', '.') ?></span>
                <?php else: ?><span class="block text-xs text-emerald-700">Quitada</span><?php endif; ?>
              </td>
              <td class="px-4 py-3 text-gray-600"><?= h($formasComanda ? implode(', ', $formasComanda) : '—') ?></td>
              <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-medium <?= h($statusComandaClasses[$comanda['status']] ?? 'bg-gray-100 text-gray-700') ?>"><?= h($statusComandaLabels[$comanda['status']] ?? $comanda['status']) ?></span></td>
              <td class="px-4 py-3"><div class="flex gap-2">
                <?php if ($comanda['status'] === 'aberta'): ?>
                  <?php if ($saldoComanda < 0): ?>
                    <span class="whitespace-nowrap rounded border border-red-200 px-2 py-1 text-xs text-red-700">Revisar pagamento</span>
                  <?php elseif ($saldoComanda > 0 && !$comandaCashSyncEnabled): ?>
                    <span class="whitespace-nowrap rounded border border-amber-200 px-2 py-1 text-xs text-amber-800">Atualize o schema para receber</span>
                  <?php elseif ($saldoComanda > 0 && !$caixasAbertos): ?>
                    <span class="whitespace-nowrap rounded border border-amber-200 px-2 py-1 text-xs text-amber-800">Abra o caixa para receber</span>
                  <?php else: ?>
                    <form method="post" class="flex items-center gap-1" onsubmit="return confirm('Registrar o recebimento do saldo pendente e finalizar a comanda?')">
                      <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="finalizar"><input type="hidden" name="comanda_id" value="<?= (int) $comanda['id'] ?>">
                      <select name="forma_pagamento" aria-label="Forma de pagamento" class="max-w-28 rounded border px-1 py-1 text-xs"><option value="dinheiro">Dinheiro</option><option value="cartao_debito">Débito</option><option value="cartao_credito">Crédito</option><option value="pix">Pix</option><option value="outro">Outro</option></select>
                      <button class="whitespace-nowrap rounded bg-emerald-600 px-2 py-1 text-xs font-medium text-white hover:bg-emerald-700"><?= $saldoComanda > 0 ? 'Receber' : 'Finalizar' ?></button>
                    </form>
                  <?php endif; ?>
                  <a aria-label="Editar comanda" title="Editar observação" href="?editar=<?= (int) $comanda['id'] ?>#comandas" class="rounded border px-2 py-1 hover:bg-gray-100">✎</a>
                  <?php if ((float) $comanda['total_pago'] <= 0): ?>
                    <form method="post" onsubmit="return confirm('Cancelar esta comanda? Os dados serão preservados.')"><input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="cancelar"><input type="hidden" name="comanda_id" value="<?= (int) $comanda['id'] ?>"><button aria-label="Cancelar comanda" title="Cancelar comanda" class="rounded border border-red-200 px-2 py-1 text-red-600 hover:bg-red-50">▣</button></form>
                  <?php else: ?>
                    <span title="O fluxo atual não cancela comandas com pagamentos registrados." class="whitespace-nowrap rounded border border-amber-200 px-2 py-1 text-xs text-amber-700">Com pagamento</span>
                  <?php endif; ?>
                <?php endif; ?>
                <a aria-label="Imprimir comanda" title="Imprimir comanda" href="?imprimir=<?= (int) $comanda['id'] ?>" target="_blank" rel="noopener" class="rounded border px-2 py-1 hover:bg-gray-100">⎙</a>
              </div></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$comandas): ?><tr id="semComandas"><td colspan="9" class="px-4 py-12 text-center text-sm text-gray-500">Nenhuma comanda encontrada.</td></tr><?php endif; ?>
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
