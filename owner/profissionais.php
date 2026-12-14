<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/theme.php';
require_once __DIR__ . '/../includes/cadastro_codigos.php';
exigirOwner();

$pdo = getDB();
$companyId = companyIdDoOwner();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirTokenCsrf();
}

$erro = '';
$sucesso = '';

// Cadastro de novo profissional
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'criar_profissional') {
    $nome  = trim($_POST['nome'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $senha = $_POST['senha'] ?? '';
    $podeGerenciarAgendaGeral = isset($_POST['pode_gerenciar_agenda_geral']) ? 1 : 0;

    if ($nome === '' || strlen($nome) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL) || $senha === '') {
        $erro = 'Preencha nome, e-mail e senha de acesso do profissional.';
    } elseif (strlen($senha) < 8 || strlen($senha) > 72) {
        $erro = 'A senha deve ter entre 8 e 72 caracteres.';
    } else {
        $check = $pdo->prepare('SELECT id FROM profissionais WHERE company_id = ? AND email = ?');
        $check->execute([$companyId, $email]);
        if ($check->fetch()) {
            $erro = 'Já existe um profissional cadastrado com esse e-mail.';
        } else {
            $limite = limiteProfissionaisAtivo($companyId);
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM profissionais WHERE company_id = ? AND status = "ativo"');
            $stmt->execute([$companyId]);
            if ($limite !== null && (int) $stmt->fetchColumn() >= $limite) {
                $erro = 'O limite de profissionais ativos do plano foi atingido.';
            } else {
                try {
                    $hash = password_hash($senha, PASSWORD_DEFAULT);
                    $codigo = proximoCodigoCadastro($pdo, 'profissionais');
                    $stmt = $pdo->prepare('
                        INSERT INTO profissionais (codigo, company_id, nome, email, senha_hash, status, pode_gerenciar_agenda_geral)
                        VALUES (?, ?, ?, ?, ?, "ativo", ?)
                    ');
                    $stmt->execute([$codigo, $companyId, $nome, $email, $hash, $podeGerenciarAgendaGeral]);
                    $sucesso = 'Profissional cadastrado com sucesso. Código: ' . $codigo . '.';
                } catch (CadastroCodigoException $e) {
                    $erro = $e->getMessage();
                } catch (Throwable $e) {
                    error_log('Erro ao cadastrar profissional: ' . $e->getMessage());
                    $erro = 'Não foi possível cadastrar o profissional.';
                }
            }
        }
    }
}

// Alterar permissão de gerenciar agenda geral
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'alterar_permissao') {
    $profId = (int) ($_POST['profissional_id'] ?? 0);
    $novaPermissao = isset($_POST['nova_permissao']) ? 1 : 0;

    if ($profId) {
        $stmt = $pdo->prepare('UPDATE profissionais SET pode_gerenciar_agenda_geral = ? WHERE id = ? AND company_id = ?');
        $stmt->execute([$novaPermissao, $profId, $companyId]);
        $sucesso = 'Permissão atualizada.';
    }
}

// Ativar/inativar profissional
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'alterar_status') {
    $profId = (int) ($_POST['profissional_id'] ?? 0);
    $novoStatus = $_POST['novo_status'] ?? '';

    if ($profId && in_array($novoStatus, ['ativo', 'inativo'], true)) {
        $podeAtivar = true;
        if ($novoStatus === 'ativo') {
            $limite = limiteProfissionaisAtivo($companyId);
            $stmt = $pdo->prepare('
                SELECT COUNT(*) FROM profissionais
                WHERE company_id = ? AND status = "ativo" AND id <> ?
            ');
            $stmt->execute([$companyId, $profId]);
            $podeAtivar = $limite === null || (int) $stmt->fetchColumn() < $limite;
        }
        if (!$podeAtivar) {
            $erro = 'O limite de profissionais ativos do plano foi atingido.';
        } else {
            // Garante isolamento: só altera profissional da própria empresa.
            $stmt = $pdo->prepare('UPDATE profissionais SET status = ? WHERE id = ? AND company_id = ?');
            $stmt->execute([$novoStatus, $profId, $companyId]);
            $sucesso = 'Status atualizado.';
        }
    }
}

$profissionais = $pdo->prepare('SELECT * FROM profissionais WHERE company_id = ? ORDER BY nome');
$profissionais->execute([$companyId]);
$profissionais = $profissionais->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>">
<title>Profissionais</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>">
<style>:root{<?= luxThemeVariablesForCompany($companyId) ?>}</style>
</head>
<body class="app-theme app-owner bg-gray-50 min-h-screen">
<?php
$appCurrentPage = 'equipe';
$appPageTitle = 'Equipe';
$appPageSubtitle = 'Gerencie os acessos e os profissionais do estabelecimento.';
require __DIR__ . '/../includes/app_navigation.php';
?>

<main class="max-w-4xl mx-auto p-6 space-y-8">

  <?php if ($erro): ?>
    <div class="bg-red-100 text-red-700 text-sm p-3 rounded"><?= htmlspecialchars($erro) ?></div>
  <?php endif; ?>
  <?php if ($sucesso): ?>
    <div class="bg-green-100 text-green-700 text-sm p-3 rounded"><?= htmlspecialchars($sucesso) ?></div>
  <?php endif; ?>

  <section class="bg-white rounded-xl shadow p-6">
    <h2 class="text-base font-bold text-gray-800 mb-4">Cadastrar novo profissional</h2>
    <form method="POST" class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <input type="hidden" name="acao" value="criar_profissional">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Nome completo *</label>
        <input type="text" name="nome" required class="w-full border rounded px-3 py-2">
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">E-mail de acesso *</label>
        <input type="email" name="email" required class="w-full border rounded px-3 py-2">
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Senha de acesso *</label>
        <input type="password" name="senha" required minlength="8" maxlength="72" class="w-full border rounded px-3 py-2">
      </div>
      <div id="permissoes" class="md:col-span-3 flex items-center gap-2">
        <input type="checkbox" name="pode_gerenciar_agenda_geral" id="permGeral" class="rounded">
        <label for="permGeral" class="text-sm text-gray-700">
          Permitir que este profissional edite e marque horários de qualquer profissional na agenda
        </label>
      </div>
      <div class="md:col-span-3">
        <button type="submit" class="bg-purple-600 text-white font-medium px-6 py-2 rounded hover:bg-purple-700 transition">
          Cadastrar profissional
        </button>
      </div>
    </form>
    <p class="text-xs text-gray-400 mt-3">
      Os dados complementares (CPF, e-mail alternativo, endereço, foto e observações) são opcionais e
      podem ser preenchidos pelo próprio profissional após o primeiro acesso.
    </p>
  </section>

  <section class="bg-white rounded-xl shadow p-6">
    <h2 class="text-base font-bold text-gray-800 mb-4">Profissionais cadastrados (<?= count($profissionais) ?>)</h2>

    <?php if (empty($profissionais)): ?>
      <p class="text-sm text-gray-500">Nenhum profissional cadastrado ainda.</p>
    <?php else: ?>
      <div class="overflow-x-auto">
      <table class="w-full min-w-[640px] text-sm">
        <thead>
          <tr class="text-left text-gray-500 border-b">
            <th class="py-2 pr-4">Nome</th>
            <th class="py-2 pr-4">Código</th>
            <th class="py-2 pr-4">E-mail</th>
            <th class="py-2 pr-4">Status</th>
            <th class="py-2 pr-4">Ação</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($profissionais as $p): ?>
            <tr class="border-b last:border-0">
              <td class="py-2 pr-4 font-medium text-gray-800"><?= htmlspecialchars($p['nome']) ?></td>
              <td class="py-2 pr-4 font-mono text-gray-600"><?= htmlspecialchars($p['codigo'], ENT_QUOTES, 'UTF-8') ?></td>
              <td class="py-2 pr-4 text-gray-600"><?= htmlspecialchars($p['email']) ?></td>
              <td class="py-2 pr-4">
                <span class="px-2 py-1 rounded-full text-xs font-medium <?= $p['status'] === 'ativo' ? 'bg-green-100 text-green-700' : 'bg-gray-200 text-gray-600' ?>">
                  <?= ucfirst($p['status']) ?>
                </span>
              </td>
              <td class="py-2 pr-4">
                <a href="/owner/profissional_editar.php?id=<?= (int) $p['id'] ?>" class="mr-3 text-xs text-purple-600 hover:underline">Editar</a>
                <form method="POST" class="inline">
                  <input type="hidden" name="acao" value="alterar_status">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="profissional_id" value="<?= (int) $p['id'] ?>">
                  <input type="hidden" name="novo_status" value="<?= $p['status'] === 'ativo' ? 'inativo' : 'ativo' ?>">
                  <button type="submit" class="text-xs text-purple-600 hover:underline">
                    <?= $p['status'] === 'ativo' ? 'Inativar' : 'Ativar' ?>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </section>

</main>
</body>
</html>
