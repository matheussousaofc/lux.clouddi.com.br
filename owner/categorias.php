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

if (isset($_SESSION['catalogo_categorias_flash'])) {
    $sucesso = (string) $_SESSION['catalogo_categorias_flash'];
    unset($_SESSION['catalogo_categorias_flash']);
}

$editarId = filter_input(INPUT_GET, 'editar', FILTER_VALIDATE_INT);
$categoriaEdicao = null;
if ($editarId !== null && $editarId !== false) {
    $stmt = $pdo->prepare('SELECT * FROM categorias_servicos WHERE id = ? AND company_id = ?');
    $stmt->execute([$editarId, $companyId]);
    $categoriaEdicao = $stmt->fetch() ?: null;
    if (!$categoriaEdicao) {
        http_response_code(404);
        exit('Categoria não encontrada.');
    }
}

$valores = $categoriaEdicao ?: [
    'id' => 0,
    'codigo' => '',
    'nome' => '',
    'descricao' => '',
    'foto_url' => null,
    'observacoes' => '',
    'status' => 'ativo',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirTokenCsrf();
    $acao = (string) ($_POST['acao'] ?? '');
    $id = filter_var($_POST['id'] ?? 0, FILTER_VALIDATE_INT);
    $nome = trim((string) ($_POST['nome'] ?? ''));
    $descricao = trim((string) ($_POST['descricao'] ?? ''));
    $observacoes = trim((string) ($_POST['observacoes'] ?? ''));
    $status = (string) ($_POST['status'] ?? '');
    $tamanhoNome = catalogoComprimentoUtf8($nome);
    $tamanhoDescricao = catalogoComprimentoUtf8($descricao);
    $tamanhoObservacoes = catalogoComprimentoUtf8($observacoes);
    $valores = [
        'id' => $id ?: 0,
        'codigo' => (string) ($categoriaEdicao['codigo'] ?? ''),
        'nome' => $nome,
        'descricao' => $descricao,
        'foto_url' => $categoriaEdicao['foto_url'] ?? null,
        'observacoes' => $observacoes,
        'status' => $status,
    ];

    if (!in_array($acao, ['criar', 'editar'], true) || $id === false || ($acao === 'editar' && $id < 1)) {
        $erro = 'A ação solicitada para a categoria é inválida.';
    } elseif (
        $nome === ''
        || $tamanhoNome === false
        || $tamanhoDescricao === false
        || $tamanhoObservacoes === false
        || $tamanhoNome > 100
        || $tamanhoDescricao > 4000
        || $tamanhoObservacoes > 4000
        || !in_array($status, ['ativo', 'inativo'], true)
    ) {
        $erro = 'Informe um nome de até 100 caracteres, descrições de até 4.000 caracteres e um status válido.';
    } else {
        $stmt = $pdo->prepare('SELECT id, codigo, nome, foto_url FROM categorias_servicos WHERE id = ? AND company_id = ?');
        $stmt->execute([$id, $companyId]);
        $categoriaAnterior = $acao === 'editar' ? ($stmt->fetch() ?: null) : null;
        if ($acao === 'editar' && !$categoriaAnterior) {
            http_response_code(404);
            exit('Categoria não encontrada.');
        }

        $fotoAnterior = $categoriaAnterior['foto_url'] ?? null;
        $fotoUrl = $fotoAnterior;
        $fotoNova = null;
        $arquivoEnviado = isset($_FILES['foto']) && ($_FILES['foto']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (isset($_POST['remover_foto']) && $_POST['remover_foto'] === '1') {
            $fotoUrl = null;
        }

        try {
            if ($arquivoEnviado) {
                $fotoNova = salvarImagemCatalogo($_FILES['foto'], 'categorias_servicos', $companyId);
                $fotoUrl = $fotoNova;
            }

            $pdo->beginTransaction();
            if ($acao === 'criar') {
                $codigo = proximoCodigoCadastro($pdo, 'categorias_servicos');
                $stmt = $pdo->prepare('
                    INSERT INTO categorias_servicos
                        (codigo, company_id, nome, descricao, foto_url, observacoes, status)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ');
                $stmt->execute([
                    $codigo,
                    $companyId,
                    $nome,
                    $descricao !== '' ? $descricao : null,
                    $fotoUrl,
                    $observacoes !== '' ? $observacoes : null,
                    $status,
                ]);
                $mensagem = 'Categoria cadastrada. Código: ' . $codigo . '.';
            } else {
                $stmt = $pdo->prepare('
                    UPDATE categorias_servicos
                    SET nome = ?, descricao = ?, foto_url = ?, observacoes = ?, status = ?
                    WHERE id = ? AND company_id = ?
                ');
                $stmt->execute([
                    $nome,
                    $descricao !== '' ? $descricao : null,
                    $fotoUrl,
                    $observacoes !== '' ? $observacoes : null,
                    $status,
                    $id,
                    $companyId,
                ]);
                if ($categoriaAnterior['nome'] !== $nome) {
                    $stmt = $pdo->prepare('
                        UPDATE servicos
                        SET categoria = ?
                        WHERE categoria_id = ? AND company_id = ?
                    ');
                    $stmt->execute([$nome, $id, $companyId]);
                }
                $mensagem = 'Categoria atualizada. Código: ' . $categoriaAnterior['codigo'] . '.';
            }
            $pdo->commit();

            if ($fotoAnterior !== $fotoUrl && !removerImagemCatalogo($fotoAnterior, 'categorias_servicos', $companyId)) {
                error_log('Não foi possível remover a foto antiga da categoria ' . (int) $id . '.');
            }
            $_SESSION['catalogo_categorias_flash'] = $mensagem;
            header('Location: /owner/categorias.php');
            exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($fotoNova !== null && !removerImagemCatalogo($fotoNova, 'categorias_servicos', $companyId)) {
                error_log('Não foi possível remover a foto temporária da categoria após falha.');
            }
            if ($e instanceof PDOException && $e->getCode() === '23000') {
                $erro = 'Já existe uma categoria com esse nome nesta empresa.';
            } elseif ($e instanceof CadastroCodigoException || ($e instanceof RuntimeException && !$e instanceof PDOException)) {
                $erro = $e->getMessage();
            } else {
                error_log('Erro ao salvar categoria: ' . $e->getMessage());
                $erro = 'Não foi possível salvar a categoria.';
            }
        }
    }
}

$stmt = $pdo->prepare('
    SELECT cs.*, COUNT(s.id) AS total_servicos
    FROM categorias_servicos cs
    LEFT JOIN servicos s ON s.categoria_id = cs.id AND s.company_id = cs.company_id
    WHERE cs.company_id = ?
    GROUP BY cs.id, cs.codigo, cs.company_id, cs.nome, cs.descricao, cs.foto_url, cs.observacoes, cs.status, cs.criado_em
    ORDER BY cs.nome
');
$stmt->execute([$companyId]);
$categorias = $stmt->fetchAll();
$mostrarFormulario = $categoriaEdicao !== null || isset($_GET['novo']) || ($_SERVER['REQUEST_METHOD'] === 'POST' && $erro !== '');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>">
<title>Categorias de serviços</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>">
<style>:root{<?= luxThemeVariablesForCompany($companyId) ?>}</style>
</head>
<body class="app-theme app-owner min-h-screen bg-gray-50 text-gray-800">
<?php
$appCurrentPage = 'categorias';
$appPageTitle = 'Categorias';
$appPageSubtitle = 'Organize os serviços em categorias da empresa.';
require __DIR__ . '/../includes/app_navigation.php';
?>

<main class="mx-auto max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8">
  <?php if ($erro !== ''): ?><div role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
  <?php if ($sucesso !== ''): ?><div role="status" class="rounded-lg bg-green-50 p-3 text-sm text-green-700"><?= htmlspecialchars($sucesso, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>

  <?php if ($mostrarFormulario): ?>
    <a href="/owner/categorias.php" class="inline-flex items-center gap-2 text-sm text-purple-700 hover:underline">‹ Ver todas as categorias</a>
    <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-7">
      <h2 class="mb-5 text-lg font-semibold"><?= $categoriaEdicao ? 'Editar categoria' : 'Adicionar categoria' ?></h2>
      <form method="post" enctype="multipart/form-data" class="space-y-6">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="acao" value="<?= $categoriaEdicao ? 'editar' : 'criar' ?>">
        <input type="hidden" name="id" value="<?= (int) $valores['id'] ?>">
        <section class="space-y-4">
          <h3 class="border-b pb-3 font-medium">Dados básicos</h3>
          <label class="block text-sm">Status
            <select name="status" class="mt-1 w-full rounded-lg border px-3 py-2">
              <option value="ativo" <?= $valores['status'] === 'ativo' ? 'selected' : '' ?>>Ativo</option>
              <option value="inativo" <?= $valores['status'] === 'inativo' ? 'selected' : '' ?>>Inativo</option>
            </select>
          </label>
          <label class="block text-sm">Nome da categoria *
            <input name="nome" required maxlength="100" value="<?= htmlspecialchars((string) $valores['nome'], ENT_QUOTES, 'UTF-8') ?>" placeholder="Nome da categoria" class="mt-1 w-full rounded-lg border px-3 py-2">
          </label>
          <label class="block text-sm">Descrição
            <textarea name="descricao" rows="3" maxlength="4000" placeholder="Opcional. Descreva esta categoria." class="mt-1 w-full rounded-lg border px-3 py-2"><?= htmlspecialchars((string) $valores['descricao'], ENT_QUOTES, 'UTF-8') ?></textarea>
          </label>
          <label class="block text-sm">Foto da categoria <span class="text-xs text-gray-500">PNG ou JPG, até 8 MB</span>
            <input type="file" name="foto" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="mt-2 block w-full text-sm">
          </label>
          <?php if (!empty($valores['foto_url'])): ?>
            <div class="flex items-center gap-4">
              <img src="<?= htmlspecialchars((string) $valores['foto_url'], ENT_QUOTES, 'UTF-8') ?>" alt="Foto atual da categoria" class="h-20 w-20 rounded-full border object-cover">
              <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="remover_foto" value="1">Remover foto atual</label>
            </div>
          <?php endif; ?>
          <label class="block text-sm">Observações
            <textarea name="observacoes" rows="3" maxlength="4000" placeholder="Opcional. Visível apenas para a equipe da empresa." class="mt-1 w-full rounded-lg border px-3 py-2"><?= htmlspecialchars((string) $valores['observacoes'], ENT_QUOTES, 'UTF-8') ?></textarea>
          </label>
        </section>
        <div class="flex justify-end gap-3 border-t pt-4">
          <a href="/owner/categorias.php" class="rounded-lg border px-4 py-2 text-sm">Cancelar</a>
          <button class="rounded-lg bg-purple-600 px-5 py-2 text-sm font-medium text-white hover:bg-purple-700"><?= $categoriaEdicao ? 'Salvar alterações' : 'Cadastrar categoria' ?></button>
        </div>
      </form>
    </section>
  <?php else: ?>
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-xl font-semibold">Categorias</h2>
        <p class="mt-1 text-sm text-gray-500"><?= count($categorias) ?> categoria(s) cadastrada(s)</p>
      </div>
      <a href="/owner/categorias.php?novo=1" class="rounded-lg bg-purple-600 px-4 py-2 text-sm font-medium text-white hover:bg-purple-700">+ Adicionar categoria</a>
    </div>
    <section data-catalog-list class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
      <div class="flex flex-col justify-between gap-3 border-b p-4 sm:flex-row sm:items-center">
        <span class="text-sm text-gray-500">Categorias cadastradas nesta empresa</span>
        <?php if ($categorias): ?>
          <div class="flex flex-wrap gap-2">
            <button type="button" data-catalog-export class="rounded-lg border px-3 py-2 text-sm hover:bg-gray-50">Exportar CSV</button>
            <input data-catalog-search type="search" placeholder="Pesquisar categorias..." class="rounded-lg border px-3 py-2 text-sm">
          </div>
        <?php endif; ?>
      </div>
      <?php if (!$categorias): ?>
        <p class="p-10 text-center text-sm text-gray-500">Nenhuma categoria cadastrada ainda.</p>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table data-catalog-table data-export-name="categorias" class="w-full min-w-[760px] text-left text-sm">
            <thead class="bg-gray-50 text-xs uppercase text-gray-500"><tr>
              <th class="px-5 py-3"><button type="button" data-sort-column="0">Código</button></th>
              <th class="px-5 py-3"><button type="button" data-sort-column="1">Nome</button></th>
              <th class="px-5 py-3"><button type="button" data-sort-column="2">Serviços</button></th>
              <th class="px-5 py-3"><button type="button" data-sort-column="3">Status</button></th>
              <th class="px-5 py-3"><button type="button" data-sort-column="4">Data de criação</button></th>
              <th data-no-export class="px-5 py-3">Ações</th>
            </tr></thead>
            <tbody id="linhasCategorias" class="divide-y">
            <?php foreach ($categorias as $categoria): ?>
              <tr data-categoria class="hover:bg-purple-50/40">
                <td class="whitespace-nowrap px-5 py-3 font-mono text-gray-600"><?= htmlspecialchars($categoria['codigo'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-5 py-3 font-medium"><?= htmlspecialchars($categoria['nome'], ENT_QUOTES, 'UTF-8') ?></td>
                <td data-sort-value="<?= (int) $categoria['total_servicos'] ?>" class="px-5 py-3 text-gray-600"><?= (int) $categoria['total_servicos'] ?></td>
                <td data-sort-value="<?= htmlspecialchars($categoria['status'], ENT_QUOTES, 'UTF-8') ?>" data-export-value="<?= $categoria['status'] === 'ativo' ? 'Ativa' : 'Inativa' ?>" class="px-5 py-3"><span class="rounded-full px-2.5 py-1 text-xs <?= $categoria['status'] === 'ativo' ? 'bg-green-50 text-green-700' : 'bg-gray-100 text-gray-600' ?>"><?= $categoria['status'] === 'ativo' ? 'Ativa' : 'Inativa' ?></span></td>
                <td data-sort-value="<?= htmlspecialchars((new DateTimeImmutable($categoria['criado_em']))->format('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" class="whitespace-nowrap px-5 py-3 text-gray-600"><?= htmlspecialchars((new DateTimeImmutable($categoria['criado_em']))->format('d/m/Y'), ENT_QUOTES, 'UTF-8') ?></td>
                <td data-no-export class="px-5 py-3"><a href="/owner/categorias.php?editar=<?= (int) $categoria['id'] ?>" class="font-medium text-purple-700 hover:underline">Editar</a></td>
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
</script>
<script src="<?= htmlspecialchars(urlRecursoVersionado('/assets/js/catalog-list.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
