<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/theme.php';
require_once __DIR__ . '/../includes/cadastro_codigos.php';
require_once __DIR__ . '/../includes/catalog_uploads.php';
exigirOwner();

$pdo = getDB();
$companyId = companyIdDoOwner();
$erro = '';
$sucesso = '';

if (isset($_SESSION['catalogo_servicos_flash'])) {
    $sucesso = (string) $_SESSION['catalogo_servicos_flash'];
    unset($_SESSION['catalogo_servicos_flash']);
}

$editarId = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);
$servicoEdicao = null;
if ($editarId !== null && $editarId !== false) {
    $stmt = $pdo->prepare('SELECT * FROM servicos WHERE id = ? AND company_id = ?');
    $stmt->execute([$editarId, $companyId]);
    $servicoEdicao = $stmt->fetch() ?: null;
    if (!$servicoEdicao) {
        http_response_code(404);
        exit('Serviço não encontrado.');
    }
}

$stmt = $pdo->prepare('SELECT id, nome, status FROM profissionais WHERE company_id = ? ORDER BY status, nome');
$stmt->execute([$companyId]);
$profissionais = $stmt->fetchAll();
$profissionaisSelecionados = [];
if ($servicoEdicao) {
    $stmt = $pdo->prepare('SELECT profissional_id FROM profissional_servicos WHERE servico_id = ?');
    $stmt->execute([$servicoEdicao['id']]);
    $profissionaisSelecionados = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

$valores = $servicoEdicao ?: [
    'id' => 0,
    'codigo' => '',
    'nome' => '',
    'descricao' => '',
    'duracao_min' => 30,
    'preco' => '0.00',
    'preco_sob_consulta' => 0,
    'preco_a_partir' => 0,
    'foto_url' => null,
    'observacoes' => '',
    'categoria' => '',
    'categoria_id' => null,
    'status' => 'ativo',
    'visivel_clientes' => 1,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['acao'] ?? '', ['criar', 'editar'], true)) {
    exigirTokenCsrf();
    $acao = (string) ($_POST['acao'] ?? '');
    $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
    $nome = trim((string) ($_POST['nome'] ?? ''));
    $descricao = trim((string) ($_POST['descricao'] ?? ''));
    $observacoes = trim((string) ($_POST['observacoes'] ?? ''));
    $categoriaTexto = trim((string) ($_POST['categoria'] ?? ''));
    $categoriaIdPostada = trim((string) ($_POST['categoria_id'] ?? ''));
    $duracao = filter_var($_POST['duracao_min'] ?? null, FILTER_VALIDATE_INT);
    $precoInformado = trim((string) ($_POST['preco'] ?? '0'));
    $preco = filter_var($precoInformado, FILTER_VALIDATE_FLOAT);
    $tamanhoNome = catalogoComprimentoUtf8($nome);
    $tamanhoDescricao = catalogoComprimentoUtf8($descricao);
    $tamanhoObservacoes = catalogoComprimentoUtf8($observacoes);
    $tamanhoCategoria = catalogoComprimentoUtf8($categoriaTexto);
    $status = (string) ($_POST['status'] ?? ($servicoEdicao['status'] ?? 'ativo'));
    $descricaoSobConsulta = isset($_POST['preco_sob_consulta']) ? 1 : 0;
    $precoAPartir = isset($_POST['preco_a_partir']) ? 1 : 0;
    $visivelClientes = isset($_POST['visibilidade_enviada'])
        ? (isset($_POST['visivel_clientes']) ? 1 : 0)
        : (int) ($servicoEdicao['visivel_clientes'] ?? 1);
    $valores = [
        'id' => $id ?: 0,
        'codigo' => (string) ($servicoEdicao['codigo'] ?? ''),
        'nome' => $nome,
        'descricao' => $descricao,
        'duracao_min' => $_POST['duracao_min'] ?? '',
        'preco' => $precoInformado,
        'preco_sob_consulta' => $descricaoSobConsulta,
        'preco_a_partir' => $precoAPartir,
        'foto_url' => $servicoEdicao['foto_url'] ?? null,
        'observacoes' => $observacoes,
        'categoria' => $categoriaTexto,
        'categoria_id' => $categoriaIdPostada !== '' ? $categoriaIdPostada : ($servicoEdicao['categoria_id'] ?? null),
        'status' => $status,
        'visivel_clientes' => $visivelClientes,
    ];

    if (!in_array($acao, ['criar', 'editar'], true) || $id === false || ($acao === 'editar' && $id < 1)) {
        $erro = 'A ação solicitada para o serviço é inválida.';
    } elseif (
        $nome === ''
        || $tamanhoNome === false
        || $tamanhoDescricao === false
        || $tamanhoObservacoes === false
        || $tamanhoCategoria === false
        || $tamanhoNome > 150
        || $duracao === false
        || $duracao < 1
        || $preco === false
        || $preco < 0
        || $tamanhoDescricao > 4000
        || $tamanhoObservacoes > 4000
        || $tamanhoCategoria > 100
        || !in_array($status, ['ativo', 'inativo'], true)
    ) {
        $erro = 'Confira o nome, a duração, o preço, a categoria e o status informados.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM servicos WHERE id = ? AND company_id = ?');
        $stmt->execute([$id, $companyId]);
        $servicoAnterior = $acao === 'editar' ? ($stmt->fetch() ?: null) : null;
        if ($acao === 'editar' && !$servicoAnterior) {
            http_response_code(404);
            exit('Serviço não encontrado.');
        }

        $fotoAnterior = $servicoAnterior['foto_url'] ?? null;
        $fotoUrl = $fotoAnterior;
        $fotoNova = null;
        $arquivoEnviado = isset($_FILES['foto']) && ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (isset($_POST['remover_foto']) && $_POST['remover_foto'] === '1') {
            $fotoUrl = null;
        }

        try {
            $pdo->beginTransaction();
            $categoriaId = null;
            $categoriaNome = null;
            if ($categoriaIdPostada !== '' && $categoriaIdPostada !== '0') {
                $categoriaId = filter_var($categoriaIdPostada, FILTER_VALIDATE_INT);
                if ($categoriaId === false || $categoriaId < 1) {
                    throw new InvalidArgumentException('Selecione uma categoria válida.');
                }
                $stmt = $pdo->prepare('SELECT id, nome, status FROM categorias_servicos WHERE id = ? AND company_id = ?');
                $stmt->execute([$categoriaId, $companyId]);
                $categoria = $stmt->fetch();
                if (!$categoria) {
                    throw new InvalidArgumentException('A categoria selecionada não pertence a esta empresa.');
                }
                if (
                    $categoria['status'] !== 'ativo'
                    && ($acao !== 'editar' || (int) $servicoAnterior['categoria_id'] !== $categoriaId)
                ) {
                    throw new InvalidArgumentException('Não é possível vincular o serviço a uma categoria inativa.');
                }
                $categoriaNome = (string) $categoria['nome'];
            } elseif ($categoriaTexto !== '') {
                $stmt = $pdo->prepare('SELECT id, nome FROM categorias_servicos WHERE company_id = ? AND nome = ?');
                $stmt->execute([$companyId, $categoriaTexto]);
                $categoria = $stmt->fetch();
                if ($categoria) {
                    $categoriaId = (int) $categoria['id'];
                    $categoriaNome = (string) $categoria['nome'];
                } else {
                    $codigoCategoria = proximoCodigoCadastro($pdo, 'categorias_servicos');
                    $stmt = $pdo->prepare('
                        INSERT INTO categorias_servicos (codigo, company_id, nome)
                        VALUES (?, ?, ?)
                    ');
                    $stmt->execute([$codigoCategoria, $companyId, $categoriaTexto]);
                    $categoriaId = (int) $pdo->lastInsertId();
                    $categoriaNome = $categoriaTexto;
                }
            }

            if ($arquivoEnviado) {
                $fotoNova = salvarImagemCatalogo($_FILES['foto'], 'servicos', $companyId);
                $fotoUrl = $fotoNova;
            }

            if ($acao === 'criar') {
                $codigo = proximoCodigoCadastro($pdo, 'servicos');
                $stmt = $pdo->prepare('
                    INSERT INTO servicos
                        (codigo, company_id, nome, descricao, duracao_min, preco, preco_sob_consulta,
                         preco_a_partir, foto_url, observacoes, categoria, categoria_id, status, visivel_clientes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $stmt->execute([
                    $codigo,
                    $companyId,
                    $nome,
                    $descricao !== '' ? $descricao : null,
                    $duracao,
                    number_format((float) $preco, 2, '.', ''),
                    $descricaoSobConsulta,
                    $precoAPartir,
                    $fotoUrl,
                    $valores['observacoes'] !== '' ? $valores['observacoes'] : null,
                    $categoriaNome,
                    $categoriaId,
                    $status,
                    $visivelClientes,
                ]);
                $servicoId = (int) $pdo->lastInsertId();
                $mensagem = 'Serviço cadastrado. Código: ' . $codigo . '.';
            } else {
                $stmt = $pdo->prepare('
                    UPDATE servicos
                    SET nome = ?, descricao = ?, duracao_min = ?, preco = ?, preco_sob_consulta = ?,
                        preco_a_partir = ?, foto_url = ?, observacoes = ?, categoria = ?, categoria_id = ?,
                        status = ?, visivel_clientes = ?
                    WHERE id = ? AND company_id = ?
                ');
                $stmt->execute([
                    $nome,
                    $descricao !== '' ? $descricao : null,
                    $duracao,
                    number_format((float) $preco, 2, '.', ''),
                    $descricaoSobConsulta,
                    $precoAPartir,
                    $fotoUrl,
                    $valores['observacoes'] !== '' ? $valores['observacoes'] : null,
                    $categoriaNome,
                    $categoriaId,
                    $status,
                    $visivelClientes,
                    $id,
                    $companyId,
                ]);
                $servicoId = $id;
                $mensagem = 'Serviço atualizado. Código: ' . $servicoAnterior['codigo'] . '.';
            }

            if (isset($_POST['profissionais_present'])) {
                $selecionados = $_POST['profissionais'] ?? [];
                if (!is_array($selecionados)) {
                    throw new InvalidArgumentException('A seleção de profissionais é inválida.');
                }
                $idsProfissionais = [];
                foreach ($selecionados as $valorId) {
                    $profissionalId = filter_var($valorId, FILTER_VALIDATE_INT);
                    if ($profissionalId === false || $profissionalId < 1) {
                        throw new InvalidArgumentException('A seleção de profissionais é inválida.');
                    }
                    $idsProfissionais[$profissionalId] = $profissionalId;
                }
                if ($idsProfissionais) {
                    $placeholders = implode(',', array_fill(0, count($idsProfissionais), '?'));
                    $stmt = $pdo->prepare('
                        SELECT id, comissao_percentual FROM profissionais
                        WHERE company_id = ? AND id IN (' . $placeholders . ')
                    ');
                    $stmt->execute(array_merge([$companyId], array_values($idsProfissionais)));
                    $comissoesProfissionais = [];
                    foreach ($stmt->fetchAll() as $profissional) {
                        $comissoesProfissionais[(int) $profissional['id']] = (string) $profissional['comissao_percentual'];
                    }
                    if (count($comissoesProfissionais) !== count($idsProfissionais)) {
                        throw new InvalidArgumentException('Um ou mais profissionais selecionados não pertencem a esta empresa.');
                    }
                }
                if ($idsProfissionais) {
                    $placeholders = implode(',', array_fill(0, count($idsProfissionais), '?'));
                    $stmt = $pdo->prepare('
                        DELETE FROM profissional_servicos
                        WHERE servico_id = ? AND profissional_id NOT IN (' . $placeholders . ')
                    ');
                    $stmt->execute(array_merge([$servicoId], array_values($idsProfissionais)));
                    $stmt = $pdo->prepare('SELECT profissional_id FROM profissional_servicos WHERE servico_id = ?');
                    $stmt->execute([$servicoId]);
                    $existentes = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
                    $stmt = $pdo->prepare('
                        INSERT INTO profissional_servicos (profissional_id, servico_id, comissao_percentual)
                        VALUES (?, ?, ?)
                    ');
                    foreach ($idsProfissionais as $profissionalId) {
                        if (!in_array($profissionalId, $existentes, true)) {
                            $stmt->execute([
                                $profissionalId,
                                $servicoId,
                                $comissoesProfissionais[$profissionalId],
                            ]);
                        }
                    }
                } else {
                    $stmt = $pdo->prepare('DELETE FROM profissional_servicos WHERE servico_id = ?');
                    $stmt->execute([$servicoId]);
                }
            }

            $pdo->commit();
            if ($fotoAnterior !== $fotoUrl && !removerImagemCatalogo($fotoAnterior, 'servicos', $companyId)) {
                error_log('Não foi possível remover a foto antiga do serviço ' . (int) $servicoId . '.');
            }
            $_SESSION['catalogo_servicos_flash'] = $mensagem;
            header('Location: /owner/servicos.php');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($fotoNova !== null && !removerImagemCatalogo($fotoNova, 'servicos', $companyId)) {
                error_log('Não foi possível remover a foto temporária do serviço após falha.');
            }
            if ($e instanceof CadastroCodigoException || $e instanceof InvalidArgumentException || ($e instanceof RuntimeException && !$e instanceof PDOException)) {
                $erro = $e->getMessage();
            } else {
                error_log('Erro ao salvar serviço: ' . $e->getMessage());
                $erro = $e instanceof PDOException && $e->getCode() === '23000'
                    ? 'Não foi possível salvar. Verifique a categoria selecionada.'
                    : 'Não foi possível salvar o serviço.';
            }
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'status') {
    exigirTokenCsrf();
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    $novoStatus = (string) ($_POST['novo_status'] ?? '');
    if ($id && in_array($novoStatus, ['ativo', 'inativo'], true)) {
        $stmt = $pdo->prepare('UPDATE servicos SET status = ? WHERE id = ? AND company_id = ?');
        $stmt->execute([$novoStatus, $id, $companyId]);
        $sucesso = 'Status atualizado.';
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'excluir') {
    exigirTokenCsrf();
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if ($id && $id > 0) {
        $stmt = $pdo->prepare('UPDATE servicos SET status = "inativo" WHERE id = ? AND company_id = ?');
        $stmt->execute([$id, $companyId]);
        $sucesso = 'Serviço inativado; os agendamentos relacionados foram preservados.';
    }
}

$stmt = $pdo->prepare('
    SELECT id, codigo, nome, status
    FROM categorias_servicos
    WHERE company_id = ? AND (status = "ativo" OR id = ?)
    ORDER BY status, nome
');
$stmt->execute([$companyId, (int) ($servicoEdicao['categoria_id'] ?? 0)]);
$categorias = $stmt->fetchAll();
$categoriaAtualId = (int) ($valores['categoria_id'] ?? 0);
$categoriasDisponiveis = $categorias;
$marcadosProfissionais = $profissionaisSelecionados;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['profissionais_present'])) {
    $marcadosProfissionais = array_values(array_filter(
        array_map('intval', is_array($_POST['profissionais'] ?? null) ? $_POST['profissionais'] : []),
        static fn (int $id): bool => $id > 0
    ));
} elseif (!$servicoEdicao && !isset($_POST['profissionais_present'])) {
    $marcadosProfissionais = array_map(
        static fn (array $profissional): int => (int) $profissional['id'],
        array_filter($profissionais, static fn (array $profissional): bool => $profissional['status'] === 'ativo')
    );
}

$stmt = $pdo->prepare('
    SELECT s.*, COALESCE(cs.nome, s.categoria) AS categoria_nome
    FROM servicos s
    LEFT JOIN categorias_servicos cs ON cs.id = s.categoria_id AND cs.company_id = s.company_id
    WHERE s.company_id = ?
    ORDER BY categoria_nome, s.nome
');
$stmt->execute([$companyId]);
$servicos = $stmt->fetchAll();
$mostrarFormulario = $servicoEdicao !== null || isset($_GET['novo']) || ($_SERVER['REQUEST_METHOD'] === 'POST' && $erro !== '');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>">
<title>Serviços</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>">
<style>:root{<?= luxThemeVariablesForCompany($companyId) ?>}</style>
</head>
<body class="app-theme app-owner min-h-screen bg-gray-50 text-gray-800">
<?php
$appCurrentPage = 'servicos';
$appPageTitle = 'Serviços';
$appPageSubtitle = 'Organize o catálogo e os preços dos atendimentos.';
require __DIR__ . '/../includes/app_navigation.php';
?>

<main class="mx-auto max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8">
  <?php if ($erro !== ''): ?><div role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
  <?php if ($sucesso !== ''): ?><div role="status" class="rounded-lg bg-green-50 p-3 text-sm text-green-700"><?= htmlspecialchars($sucesso, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

  <?php if ($mostrarFormulario): ?>
    <a href="/owner/servicos.php" class="inline-flex items-center gap-2 text-sm text-purple-700 hover:underline">‹ Ver todos os serviços</a>
    <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-7">
      <h2 class="mb-5 text-lg font-semibold"><?= $servicoEdicao ? 'Editar serviço' : 'Adicionar serviço' ?></h2>
      <form method="post" enctype="multipart/form-data" class="space-y-7">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="acao" value="<?= $servicoEdicao ? 'editar' : 'criar' ?>">
        <input type="hidden" name="id" value="<?= (int) $valores['id'] ?>">
        <input type="hidden" name="visibilidade_enviada" value="1">
        <input type="hidden" name="profissionais_present" value="1">

        <section class="space-y-4">
          <h3 class="border-b pb-3 font-medium">Dados básicos</h3>
          <label class="block text-sm">Status
            <select name="status" class="mt-1 w-full rounded-lg border px-3 py-2">
              <option value="ativo" <?= $valores['status'] === 'ativo' ? 'selected' : '' ?>>Ativo</option>
              <option value="inativo" <?= $valores['status'] === 'inativo' ? 'selected' : '' ?>>Inativo</option>
            </select>
          </label>
          <div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="visivel_clientes" value="1" <?= (int) $valores['visivel_clientes'] === 1 ? 'checked' : '' ?>>Visível para clientes</label>
            <p class="mt-1 text-xs text-gray-500">A opção é salva para o catálogo de clientes; a agenda interna continua usando os serviços ativos.</p>
          </div>
          <label class="block text-sm">Categoria
            <select name="categoria_id" class="mt-1 w-full rounded-lg border px-3 py-2">
              <option value="0">Sem categoria</option>
              <?php foreach ($categoriasDisponiveis as $categoria): ?>
                <option value="<?= (int) $categoria['id'] ?>" <?= (int) $valores['categoria_id'] === (int) $categoria['id'] ? 'selected' : '' ?>>
                  <?= htmlspecialchars($categoria['codigo'] . ' · ' . $categoria['nome'] . ($categoria['status'] === 'inativo' ? ' (inativa)' : ''), ENT_QUOTES, 'UTF-8') ?>
                </option>
              <?php endforeach; ?>
            </select>
            <?php if (!$categorias): ?><span class="mt-1 block text-xs text-gray-500">Nenhuma categoria cadastrada. <a class="text-purple-700 underline" href="/owner/categorias.php?novo=1">Cadastrar categoria</a></span><?php endif; ?>
          </label>
          <label class="block text-sm">Nome do serviço *
            <input name="nome" required maxlength="150" value="<?= htmlspecialchars((string) $valores['nome'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Nome do serviço" class="mt-1 w-full rounded-lg border px-3 py-2">
          </label>
          <label class="block text-sm">Descrição
            <textarea name="descricao" rows="3" maxlength="4000" placeholder="Opcional. Uma descrição breve e objetiva para seus clientes." class="mt-1 w-full rounded-lg border px-3 py-2"><?= htmlspecialchars((string) $valores['descricao'], ENT_QUOTES, 'UTF-8') ?></textarea>
          </label>
          <label class="block text-sm">Duração (em minutos) *
            <input type="number" name="duracao_min" min="1" required value="<?= htmlspecialchars((string) $valores['duracao_min'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border px-3 py-2">
          </label>
          <label class="block text-sm">Preço (R$) *
            <input type="number" name="preco" min="0" step="0.01" required value="<?= htmlspecialchars((string) $valores['preco'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-lg border px-3 py-2">
          </label>
          <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="preco_sob_consulta" value="1" <?= (int) $valores['preco_sob_consulta'] === 1 ? 'checked' : '' ?>>Ativar preço sob consulta</label>
          <p class="text-xs text-gray-500">O preço cadastrado continua sendo usado nos cálculos internos de agendamento e comanda.</p>
          <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="preco_a_partir" value="1" <?= (int) $valores['preco_a_partir'] === 1 ? 'checked' : '' ?>>Mostrar “a partir de” antes do preço</label>
          <label class="flex items-start gap-2 text-sm text-gray-500"><input type="checkbox" disabled class="mt-0.5">Exigir pagamento antecipado via PIX</label>
          <p class="text-xs text-gray-500">Disponível quando houver configuração de recebimento via PIX.</p>
          <label class="block text-sm">Foto do serviço <span class="text-xs text-gray-500">PNG ou JPG, até 8 MB</span>
            <input type="file" name="foto" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="mt-2 block w-full text-sm">
          </label>
          <?php if (!empty($valores['foto_url'])): ?>
            <div class="flex items-center gap-4">
              <img src="<?= htmlspecialchars((string) $valores['foto_url'], ENT_QUOTES, 'UTF-8') ?>" alt="Foto atual do serviço" class="h-20 w-20 rounded-full border object-cover">
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remover_foto" value="1">Remover foto atual</label>
            </div>
          <?php endif; ?>
          <label class="block text-sm">Observações
            <textarea name="observacoes" rows="3" maxlength="4000" placeholder="Opcional. Visível apenas para a equipe da empresa." class="mt-1 w-full rounded-lg border px-3 py-2"><?= htmlspecialchars((string) $valores['observacoes'], ENT_QUOTES, 'UTF-8') ?></textarea>
          </label>
        </section>

        <section class="space-y-4 border-t pt-5">
          <h3 class="font-medium">Opções</h3>
          <div>
            <p class="mb-2 text-sm font-medium">Adicionais</p>
            <p class="rounded-lg border bg-gray-50 px-3 py-3 text-sm text-gray-500">Nenhum adicional cadastrado na empresa.</p>
          </div>
          <div>
            <p class="mb-2 text-sm font-medium">Profissionais que prestam esse serviço</p>
            <?php if (!$profissionais): ?>
              <p class="rounded-lg border bg-gray-50 px-3 py-3 text-sm text-gray-500">Nenhum profissional cadastrado na empresa.</p>
            <?php else: ?>
              <div class="rounded-lg border p-3">
                <label class="flex items-center gap-2 border-b pb-3 text-sm font-medium">
                  <input type="checkbox" id="selecionarTodosProfissionais">
                  Selecionar todos os profissionais ativos
                </label>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                  <?php foreach ($profissionais as $profissional): ?>
                    <label class="flex items-center gap-2 text-sm <?= $profissional['status'] === 'ativo' ? '' : 'text-gray-400' ?>">
                      <input type="checkbox" name="profissionais[]" value="<?= (int) $profissional['id'] ?>" data-profissional-check data-profissional-ativo="<?= $profissional['status'] === 'ativo' ? '1' : '0' ?>" <?= in_array((int) $profissional['id'], $marcadosProfissionais, true) ? 'checked' : '' ?>>
                      <?= htmlspecialchars($profissional['nome'], ENT_QUOTES, 'UTF-8') ?><?= $profissional['status'] === 'ativo' ? '' : ' (inativo)' ?>
                    </label>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>
          </div>
        </section>

        <div class="flex justify-end gap-3 border-t pt-4">
          <a href="/owner/servicos.php" class="rounded-lg border px-4 py-2 text-sm">Cancelar</a>
          <button class="rounded-lg bg-purple-600 px-5 py-2 text-sm font-medium text-white hover:bg-purple-700"><?= $servicoEdicao ? 'Salvar alterações' : 'Cadastrar' ?></button>
        </div>
      </form>
    </section>
  <?php else: ?>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-xl font-semibold">Serviços</h2>
        <p class="mt-1 text-sm text-gray-500"><?= count($servicos) ?> serviço(s) cadastrado(s)</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <a href="/owner/servicos.php?novo=1" class="rounded-lg bg-purple-600 px-4 py-2 text-sm font-medium text-white hover:bg-purple-700">+ Adicionar serviço</a>
        <a href="/owner/categorias.php" class="rounded-lg border px-4 py-2 text-sm font-medium hover:bg-gray-50">Categorias</a>
      </div>
    </div>
    <section data-catalog-list class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
      <div class="flex flex-col justify-between gap-3 border-b p-4 sm:flex-row sm:items-center">
        <span class="text-sm text-gray-500">Catálogo de serviços da empresa</span>
        <?php if ($servicos): ?>
          <div class="flex flex-wrap gap-2">
            <button type="button" data-catalog-export class="rounded-lg border px-3 py-2 text-sm hover:bg-gray-50">Exportar CSV</button>
            <input data-catalog-search type="search" placeholder="Pesquisar serviços..." class="rounded-lg border px-3 py-2 text-sm">
          </div>
        <?php endif; ?>
      </div>
      <?php if (!$servicos): ?>
        <p class="p-10 text-center text-sm text-gray-500">Nenhum serviço cadastrado ainda.</p>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table data-catalog-table data-export-name="servicos" class="w-full min-w-[980px] text-left text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500"><tr>
              <th class="px-5 py-3"><button type="button" data-sort-column="0">Código</button></th>
              <th class="px-5 py-3"><button type="button" data-sort-column="1">Nome</button></th>
              <th class="px-5 py-3"><button type="button" data-sort-column="2">Categoria</button></th>
              <th class="px-5 py-3"><button type="button" data-sort-column="3">Status</button></th>
              <th class="px-5 py-3"><button type="button" data-sort-column="4">Preço</button></th>
              <th class="px-5 py-3"><button type="button" data-sort-column="5">Duração</button></th>
              <th class="px-5 py-3"><button type="button" data-sort-column="6">Visibilidade</button></th>
              <th data-no-export class="px-5 py-3">Ações</th>
            </tr></thead>
            <tbody id="linhasServicos" class="divide-y">
            <?php foreach ($servicos as $servico):
                $precoLabel = (int) $servico['preco_sob_consulta'] === 1
                    ? 'Sob consulta'
                    : (((int) $servico['preco_a_partir'] === 1 ? 'A partir de ' : '') . 'R$ ' . number_format((float) $servico['preco'], 2, ',', '.'));
            ?>
              <tr data-servico class="hover:bg-purple-50/40">
                <td class="whitespace-nowrap px-5 py-3 font-mono text-gray-600"><?= htmlspecialchars($servico['codigo'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-5 py-3 font-medium"><?= htmlspecialchars($servico['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-5 py-3 text-gray-600"><?= htmlspecialchars((string) ($servico['categoria_nome'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
                <td data-sort-value="<?= htmlspecialchars($servico['status'], ENT_QUOTES, 'UTF-8') ?>" data-export-value="<?= $servico['status'] === 'ativo' ? 'Ativo' : 'Inativo' ?>" class="px-5 py-3"><form method="post" class="inline"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="acao" value="status"><input type="hidden" name="id" value="<?= (int) $servico['id'] ?>"><select name="novo_status" class="rounded border px-2 py-1 text-xs" onchange="this.form.submit()"><option value="ativo" <?= $servico['status'] === 'ativo' ? 'selected' : '' ?>>Ativo</option><option value="inativo" <?= $servico['status'] === 'inativo' ? 'selected' : '' ?>>Inativo</option></select></form></td>
                <td data-sort-value="<?= number_format((float) $servico['preco'], 2, '.', '') ?>" data-export-value="<?= htmlspecialchars(number_format((float) $servico['preco'], 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>" class="whitespace-nowrap px-5 py-3 text-gray-600"><?= htmlspecialchars($precoLabel, ENT_QUOTES, 'UTF-8') ?></td>
                <td data-sort-value="<?= (int) $servico['duracao_min'] ?>" data-export-value="<?= (int) $servico['duracao_min'] ?>" class="whitespace-nowrap px-5 py-3 text-gray-600"><?= (int) $servico['duracao_min'] ?> min</td>
                <td data-sort-value="<?= (int) $servico['visivel_clientes'] ?>" data-export-value="<?= (int) $servico['visivel_clientes'] === 1 ? 'Visível' : 'Oculto' ?>" class="px-5 py-3 text-gray-600"><?= (int) $servico['visivel_clientes'] === 1 ? 'Visível' : 'Oculto' ?></td>
                <td data-no-export class="whitespace-nowrap px-5 py-3"><a href="/owner/servicos.php?editar=<?= (int) $servico['id'] ?>" class="font-medium text-purple-700 hover:underline">Editar</a> <form method="post" class="ml-3 inline" onsubmit="return confirm('Inativar este serviço?')"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>"><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int) $servico['id'] ?>"><button type="submit" class="text-xs text-red-600 hover:underline">Inativar</button></form></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t p-4 text-sm">
          <div class="flex flex-wrap items-center gap-2">
            <span data-catalog-count aria-live="polite"></span>
            <label>por página
              <select data-catalog-page-size class="rounded border px-2 py-1">
                <option>10</option><option selected>20</option><option>50</option><option>100</option>
              </select>
            </label>
          </div>
          <div class="flex items-center gap-2">
            <button type="button" data-catalog-previous aria-label="Página anterior" class="rounded border px-2 py-1 disabled:opacity-40">‹</button>
            <span data-catalog-page aria-live="polite"></span>
            <button type="button" data-catalog-next aria-label="Próxima página" class="rounded border px-2 py-1 disabled:opacity-40">›</button>
          </div>
        </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>
</main>
<script>
const selecionarTodos = document.getElementById('selecionarTodosProfissionais');
if (selecionarTodos) {
  const profissionais = Array.from(document.querySelectorAll('[data-profissional-check]'));
  const profissionaisAtivos = profissionais.filter(item => item.dataset.profissionalAtivo === '1');
  const atualizarTodos = () => {
    selecionarTodos.checked = profissionaisAtivos.length > 0 && profissionaisAtivos.every(item => item.checked);
    selecionarTodos.indeterminate = profissionaisAtivos.some(item => item.checked) && !selecionarTodos.checked;
  };
  selecionarTodos.addEventListener('change', () => {
    profissionaisAtivos.forEach(item => { item.checked = selecionarTodos.checked; });
  });
  profissionais.forEach(item => item.addEventListener('change', atualizarTodos));
  atualizarTodos();
}
</script>
<script src="<?= htmlspecialchars(urlRecursoVersionado('/assets/js/catalog-list.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
