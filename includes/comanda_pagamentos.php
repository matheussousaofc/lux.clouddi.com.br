<?php

require_once __DIR__ . '/cadastro_codigos.php';

function comandaPagamentoCashSyncDisponivel(PDO $pdo): bool
{
    $stmt = $pdo->prepare('
        SELECT COUNT(*) FROM information_schema.columns
        WHERE table_schema = DATABASE()
          AND table_name = "comanda_pagamentos"
          AND column_name = "cash_transaction_id"
    ');
    $stmt->execute();
    return (int) $stmt->fetchColumn() === 1;
}

function abrirComandaParaAgendamento(
    PDO $pdo,
    int $companyId,
    int $agendamentoId,
    int $usuarioId,
    string $usuarioNome
): array {
    if (!$pdo->inTransaction()) {
        throw new LogicException('A abertura de comanda exige uma transação ativa.');
    }

    $stmt = $pdo->prepare('
        SELECT a.id, a.status, a.cliente_id, a.servico_id, s.nome AS servico_nome, s.preco
        FROM agendamentos a
        JOIN servicos s ON s.id = a.servico_id AND s.company_id = a.company_id
        WHERE a.id = ? AND a.company_id = ? AND a.status <> "cancelado"
        FOR UPDATE
    ');
    $stmt->execute([$agendamentoId, $companyId]);
    $agendamento = $stmt->fetch();
    if (!$agendamento) {
        throw new RuntimeException('Agendamento não encontrado ou cancelado.');
    }

    $stmt = $pdo->prepare('
        SELECT c.id
        FROM comandas c
        JOIN comanda_itens ci ON ci.comanda_id = c.id
        WHERE c.company_id = ? AND ci.agendamento_id = ? AND c.status <> "cancelada"
        LIMIT 1
        FOR UPDATE
    ');
    $stmt->execute([$companyId, $agendamentoId]);
    if ($stmt->fetchColumn()) {
        throw new RuntimeException('Este agendamento já está vinculado a uma comanda.');
    }

    $stmt = $pdo->prepare('
        SELECT ags.servico_id, s.nome AS servico_nome, ags.valor AS preco
        FROM agendamento_servicos ags
        JOIN servicos s ON s.id = ags.servico_id AND s.company_id = ?
        WHERE ags.agendamento_id = ?
        ORDER BY ags.ordem
        FOR UPDATE
    ');
    $stmt->execute([$companyId, $agendamentoId]);
    $itensServico = $stmt->fetchAll();
    if (!$itensServico) {
        $itensServico[] = [
            'servico_id' => $agendamento['servico_id'],
            'servico_nome' => $agendamento['servico_nome'],
            'preco' => $agendamento['preco'],
        ];
    }

    $valorTotal = round(array_sum(array_map(
        static fn (array $item): float => (float) $item['preco'],
        $itensServico
    )), 2);
    $stmt = $pdo->prepare('
        INSERT INTO comandas
            (codigo, company_id, cliente_id, status, total, criada_por_tipo, criada_por_id, criada_por_nome)
        VALUES (?, ?, ?, "aberta", ?, "owner", ?, ?)
    ');
    $codigoComanda = proximoCodigoCadastro($pdo, 'comandas');
    $stmt->execute([
        $codigoComanda,
        $companyId,
        $agendamento['cliente_id'],
        number_format($valorTotal, 2, '.', ''),
        $usuarioId,
        $usuarioNome,
    ]);
    $comandaId = (int) $pdo->lastInsertId();

    $stmt = $pdo->prepare('
        INSERT INTO comanda_itens
            (codigo, comanda_id, agendamento_id, servico_id, descricao, quantidade, valor_unitario, total)
        VALUES (?, ?, ?, ?, ?, 1, ?, ?)
    ');
    foreach ($itensServico as $item) {
        $preco = number_format((float) $item['preco'], 2, '.', '');
        $stmt->execute([
            proximoCodigoCadastro($pdo, 'comanda_itens'),
            $comandaId,
            $agendamentoId,
            $item['servico_id'],
            $item['servico_nome'],
            $preco,
            $preco,
        ]);
    }

    return [
        'id' => $comandaId,
        'codigo' => $codigoComanda,
        'total' => $valorTotal,
    ];
}

function registrarPagamentoEFinalizarComanda(
    PDO $pdo,
    int $companyId,
    int $comandaId,
    string $formaPagamento,
    int $usuarioId,
    bool $exigirPagamento = false,
    bool $exigirCaixaAberto = false,
    ?float $valorRecebimento = null,
    bool $finalizarComanda = true
): array {
    if (!$pdo->inTransaction()) {
        throw new LogicException('O recebimento da comanda exige uma transação ativa.');
    }
    if (!comandaPagamentoCashSyncDisponivel($pdo)) {
        throw new RuntimeException('Aplique a migração de sincronização do caixa antes de receber comandas.');
    }

    $stmt = $pdo->prepare('
        SELECT id, codigo, total, status
        FROM comandas
        WHERE id = ? AND company_id = ?
        FOR UPDATE
    ');
    $stmt->execute([$comandaId, $companyId]);
    $comanda = $stmt->fetch();
    if (!$comanda || $comanda['status'] === 'cancelada') {
        throw new RuntimeException('Comanda não encontrada ou cancelada.');
    }

    $stmt = $pdo->prepare('
        SELECT COUNT(*)
        FROM comanda_pagamentos
        WHERE comanda_id = ? AND cash_transaction_id IS NULL
    ');
    $stmt->execute([$comandaId]);
    if ((int) $stmt->fetchColumn() > 0) {
        throw new RuntimeException('Há pagamentos desta comanda sem vínculo ao caixa. Regularize-os antes de finalizar.');
    }

    $caixaId = 0;
    if ($exigirCaixaAberto) {
        $stmt = $pdo->prepare('
            SELECT id FROM cash_registers
            WHERE company_id = ? AND status = "aberto"
            ORDER BY data_abertura DESC, id DESC
            LIMIT 1 FOR UPDATE
        ');
        $stmt->execute([$companyId]);
        $caixaId = (int) $stmt->fetchColumn();
        if ($caixaId < 1) {
            throw new RuntimeException('Abra o caixa antes de concluir o atendimento.');
        }
    }

    $stmt = $pdo->prepare('
        SELECT COUNT(*), COALESCE(SUM(valor), 0)
        FROM comanda_pagamentos
        WHERE comanda_id = ?
    ');
    $stmt->execute([$comandaId]);
    [$quantidadePagamentos, $valorPago] = $stmt->fetch(PDO::FETCH_NUM);
    $quantidadePagamentos = (int) $quantidadePagamentos;
    $valorPago = (float) $valorPago;
    $saldo = round((float) $comanda['total'] - $valorPago, 2);
    if ($saldo < 0) {
        throw new RuntimeException('O valor recebido excede o total da comanda; confira os pagamentos.');
    }
    $valorRecebido = 0.0;
    if ($comanda['status'] === 'finalizada') {
        if ($saldo !== 0.0 || ($exigirPagamento && ($quantidadePagamentos < 1 || $valorPago <= 0))) {
            throw new RuntimeException('A comanda finalizada não está quitada; confira os pagamentos antes de concluir.');
        }
        return [
            'valor_pago' => $valorPago,
            'valor_recebido' => 0.0,
            'pagamentos_existentes' => $quantidadePagamentos,
        ];
    }

    if ($saldo > 0) {
        $formasValidas = ['dinheiro', 'cartao_debito', 'cartao_credito', 'pix', 'outro'];
        if (!in_array($formaPagamento, $formasValidas, true)) {
            throw new RuntimeException('Selecione uma forma de pagamento válida.');
        }
        $valorRecebido = $valorRecebimento === null
            ? $saldo
            : round($valorRecebimento, 2);
        if ($valorRecebido <= 0) {
            throw new RuntimeException('Informe um valor recebido maior que zero.');
        }
        if ($valorRecebido > $saldo) {
            throw new RuntimeException('O valor recebido não pode exceder o saldo da comanda.');
        }

        if ($caixaId < 1) {
            $stmt = $pdo->prepare('
                SELECT id FROM cash_registers
                WHERE company_id = ? AND status = "aberto"
                ORDER BY data_abertura DESC, id DESC
                LIMIT 1 FOR UPDATE
            ');
            $stmt->execute([$companyId]);
            $caixaId = (int) $stmt->fetchColumn();
        }
        if ($caixaId < 1) {
            throw new RuntimeException('Abra o caixa antes de receber o pagamento da comanda.');
        }

        $stmt = $pdo->prepare('
            INSERT INTO cash_transactions
                (codigo, cash_register_id, tipo, origem, valor, descricao, categoria, criado_por)
            VALUES (?, ?, "entrada", "sugerido_atendimento", ?, ?, "Comandas", ?)
        ');
        $stmt->execute([
            proximoCodigoCadastro($pdo, 'cash_transactions'),
            $caixaId,
            number_format($valorRecebido, 2, '.', ''),
            'Recebimento da comanda ' . $comanda['codigo'],
            $usuarioId,
        ]);
        $cashTransactionId = (int) $pdo->lastInsertId();

        $stmt = $pdo->prepare('
            INSERT INTO comanda_pagamentos
                (codigo, comanda_id, forma_pagamento, valor, recebido_por, cash_transaction_id)
            VALUES (?, ?, ?, ?, ?, ?)
        ');
        $stmt->execute([
            proximoCodigoCadastro($pdo, 'comanda_pagamentos'),
            $comandaId,
            $formaPagamento,
            number_format($valorRecebido, 2, '.', ''),
            $usuarioId,
            $cashTransactionId,
        ]);
        $valorPago += $valorRecebido;
    } elseif ($exigirPagamento && ($quantidadePagamentos < 1 || $valorPago <= 0)) {
        throw new RuntimeException('O atendimento não tem um valor pago. Confira o preço antes de concluir.');
    }

    if ($finalizarComanda) {
        $stmt = $pdo->prepare('
            UPDATE comandas
            SET status = "finalizada", finalizada_em = NOW()
            WHERE id = ? AND company_id = ? AND status = "aberta"
        ');
        $stmt->execute([$comandaId, $companyId]);
        if ($stmt->rowCount() !== 1) {
            throw new RuntimeException('A comanda mudou de estado; atualize a página e tente novamente.');
        }
    }

    return [
        'valor_pago' => $valorPago,
        'valor_recebido' => $valorRecebido ?? 0.0,
        'pagamentos_existentes' => $quantidadePagamentos,
    ];
}
