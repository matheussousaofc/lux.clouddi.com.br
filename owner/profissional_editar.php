<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/theme.php';
exigirOwner();

$pdo = getDB();
$companyId = companyIdDoOwner();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$id = $id === false || $id === null ? 0 : $id;
$erro = '';
$sucesso = '';

function h(string|null $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

$stmt = $pdo->prepare('SELECT * FROM profissionais WHERE id = ? AND company_id = ?');
$stmt->execute([$id, $companyId]);
$profissional = $stmt->fetch();
if (!$profissional) {
    http_response_code(404);
    exit('Profissional não encontrado.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirTokenCsrf();

    $nome = trim((string) ($_POST['nome'] ?? ''));
    $nomeSocial = trim((string) ($_POST['nome_social'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $senha = (string) ($_POST['senha'] ?? '');
    $cpf = trim((string) ($_POST['cpf'] ?? ''));
    $rg = trim((string) ($_POST['rg'] ?? ''));
    $nascimento = trim((string) ($_POST['data_nascimento'] ?? ''));
    $cargo = trim((string) ($_POST['cargo'] ?? ''));
    $especialidades = trim((string) ($_POST['especialidades'] ?? ''));
    $descricao = trim((string) ($_POST['descricao'] ?? ''));
    $emailContato = trim((string) ($_POST['email_contato'] ?? ''));
    $endereco = trim((string) ($_POST['endereco'] ?? ''));
    $observacoes = trim((string) ($_POST['observacoes'] ?? ''));
    $corAgenda = trim((string) ($_POST['cor_agenda'] ?? ''));
    $intervalo = filter_var($_POST['intervalo_agendamento_min'] ?? null, FILTER_VALIDATE_INT);
    $ordem = filter_var($_POST['ordem_agenda'] ?? null, FILTER_VALIDATE_INT);
    $comissao = filter_var($_POST['comissao_percentual'] ?? null, FILTER_VALIDATE_FLOAT);
    $status = (string) ($_POST['status'] ?? '');
    $permissaoAgenda = isset($_POST['pode_gerenciar_agenda_geral']) ? 1 : 0;
    $podeSerAssistente = isset($_POST['pode_ser_assistente']) ? 1 : 0;
    $possuiAgenda = isset($_POST['possui_agenda']) ? 1 : 0;
    $online = isset($_POST['aparece_agendamento_online']) ? 1 : 0;
    $servicosEnviados = $_POST['servicos'] ?? [];
    if (!is_array($servicosEnviados)) {
        $servicosEnviados = [];
        $erro = 'A seleção de serviços é inválida.';
    }
    $servicoIds = array_values(array_unique(array_filter(array_map('intval', $servicosEnviados))));

    $dataNascimento = null;
    if ($nascimento !== '') {
        $dataNascimentoDate = DateTime::createFromFormat('!Y-m-d', $nascimento);
        $dateErrors = DateTime::getLastErrors();
        if ($dataNascimentoDate === false
            || ($dateErrors !== false && ($dateErrors['warning_count'] || $dateErrors['error_count']))
            || $dataNascimentoDate->format('Y-m-d') !== $nascimento
            || $nascimento > date('Y-m-d')) {
            $erro = 'Informe uma data de nascimento válida.';
        } else {
            $dataNascimento = $nascimento;
        }
    }

    if ($erro === '' && ($nome === '' || strlen($nome) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen($nomeSocial) > 150 || strlen($cpf) > 14 || strlen($rg) > 30
        || strlen($cargo) > 80 || strlen($corAgenda) > 9
        || !preg_match('/^#[0-9a-fA-F]{6}$/', $corAgenda)
        || $intervalo === false || !in_array($intervalo, [5, 10, 15, 20, 30, 60], true)
        || $ordem === false || $ordem < 0
        || $comissao === false || $comissao < 0 || $comissao > 100
        || !in_array($status, ['ativo', 'inativo'], true)
        || ($emailContato !== '' && !filter_var($emailContato, FILTER_VALIDATE_EMAIL))
        || ($senha !== '' && (strlen($senha) < 8 || strlen($senha) > 72)))) {
        $erro = 'Revise os dados obrigatórios, e-mails, permissões e valores informados.';
    }

    if ($erro === '') {
        $check = $pdo->prepare('SELECT id FROM profissionais WHERE company_id = ? AND email = ? AND id <> ?');
        $check->execute([$companyId, $email, $id]);
        if ($check->fetchColumn()) {
            $erro = 'Este e-mail já pertence a outro profissional da empresa.';
        }
    }
    if ($erro === '' && $status === 'ativo' && $profissional['status'] !== 'ativo') {
        $limite = limiteProfissionaisAtivo($companyId);
        $stmt = $pdo->prepare('
            SELECT COUNT(*) FROM profissionais
            WHERE company_id = ? AND status = "ativo" AND id <> ?
        ');
        $stmt->execute([$companyId, $id]);
        if ($limite !== null && (int) $stmt->fetchColumn() >= $limite) {
            $erro = 'O limite de profissionais ativos do plano foi atingido.';
        }
    }

    $fotoUrl = $profissional['foto_url'];
    if ($erro === '' && isset($_POST['remover_foto'])) {
        $fotoUrl = null;
    }
    if ($erro === '' && isset($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE) {
        $permitidas = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        $extensao = strtolower(pathinfo((string) $_FILES['foto']['name'], PATHINFO_EXTENSION));
        $imagem = $_FILES['foto']['error'] === UPLOAD_ERR_OK
            ? getimagesize($_FILES['foto']['tmp_name'])
            : false;
        if ($_FILES['foto']['error'] !== UPLOAD_ERR_OK || $_FILES['foto']['size'] > 4 * 1024 * 1024
            || !isset($permitidas[$extensao]) || $imagem === false || $imagem['mime'] !== $permitidas[$extensao]) {
            $erro = 'Envie uma imagem JPG, PNG ou WEBP válida, de até 4 MB.';
        } else {
            $pasta = __DIR__ . '/../uploads/profissionais/';
            if (!is_dir($pasta) && !mkdir($pasta, 0755, true) && !is_dir($pasta)) {
                $erro = 'Não foi possível preparar a pasta de fotos.';
            } else {
                $nomeArquivo = 'prof_' . $id . '_' . bin2hex(random_bytes(8)) . '.' . $extensao;
                if (move_uploaded_file($_FILES['foto']['tmp_name'], $pasta . $nomeArquivo)) {
                    $fotoUrl = '/uploads/profissionais/' . $nomeArquivo;
                } else {
                    $erro = 'Não foi possível salvar a foto enviada.';
                }
            }
        }
    }

    if ($erro === '') {
        $servicosDaEmpresa = [];
        if ($servicoIds) {
            $placeholders = implode(',', array_fill(0, count($servicoIds), '?'));
            $stmt = $pdo->prepare("SELECT id FROM servicos WHERE company_id = ? AND id IN ($placeholders)");
            $stmt->execute(array_merge([$companyId], $servicoIds));
            $servicosDaEmpresa = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            if (count($servicosDaEmpresa) !== count($servicoIds)) {
                $erro = 'Um ou mais serviços selecionados não pertencem a esta empresa.';
            }
        }
    }

    if ($erro === '') {
        $pdo->beginTransaction();
        try {
            $sqlSenha = $senha !== '' ? ', senha_hash = ?' : '';
            $parametros = [
                $nome, $nomeSocial ?: null, $email, $cpf ?: null, $rg ?: null, $dataNascimento,
                $cargo ?: null, $especialidades ?: null, $descricao ?: null, $emailContato ?: null,
                $endereco ?: null, $observacoes ?: null, $fotoUrl, $corAgenda, $intervalo, $ordem,
                $comissao, $status, $permissaoAgenda, $podeSerAssistente, $possuiAgenda, $online,
            ];
            if ($senha !== '') {
                $parametros[] = password_hash($senha, PASSWORD_DEFAULT);
            }
            array_push($parametros, $id, $companyId);
            $stmt = $pdo->prepare("
                UPDATE profissionais SET
                    nome = ?, nome_social = ?, email = ?, cpf = ?, rg = ?, data_nascimento = ?,
                    cargo = ?, especialidades = ?, descricao = ?, email_contato = ?, endereco = ?,
                    observacoes = ?, foto_url = ?, cor_agenda = ?, intervalo_agendamento_min = ?,
                    ordem_agenda = ?, comissao_percentual = ?, status = ?,
                    pode_gerenciar_agenda_geral = ?, pode_ser_assistente = ?, possui_agenda = ?,
                    aparece_agendamento_online = ? $sqlSenha
                WHERE id = ? AND company_id = ?
            ");
            $stmt->execute($parametros);

            $stmt = $pdo->prepare('DELETE FROM profissional_servicos WHERE profissional_id = ?');
            $stmt->execute([$id]);
            if ($servicosDaEmpresa) {
                $stmt = $pdo->prepare('
                    INSERT INTO profissional_servicos (profissional_id, servico_id, comissao_percentual)
                    VALUES (?, ?, ?)
                ');
                foreach ($servicosDaEmpresa as $servicoId) {
                    $stmt->execute([$id, $servicoId, $comissao]);
                }
            }

            $pdo->commit();
            $sucesso = 'Dados do profissional atualizados.';
            $stmt = $pdo->prepare('SELECT * FROM profissionais WHERE id = ? AND company_id = ?');
            $stmt->execute([$id, $companyId]);
            $profissional = $stmt->fetch();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Erro ao atualizar profissional: ' . $e->getMessage());
            $erro = 'Não foi possível salvar as alterações.';
        }
    }
}

$stmt = $pdo->prepare('
    SELECT s.id, s.nome, ps.profissional_id IS NOT NULL AS selecionado
    FROM servicos s
    LEFT JOIN profissional_servicos ps ON ps.servico_id = s.id AND ps.profissional_id = ?
    WHERE s.company_id = ?
    ORDER BY s.nome
');
$stmt->execute([$id, $companyId]);
$servicos = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>">
<title>Editar profissional</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>">
<style>:root{<?= luxThemeVariablesForCompany($companyId) ?>}</style>
</head>
<body class="app-theme app-owner min-h-screen bg-gray-50 text-gray-800">
<?php
$appCurrentPage = 'equipe';
$appPageTitle = 'Editar profissional';
$appPageSubtitle = 'Atualize os dados e as permissões deste perfil.';
require __DIR__ . '/../includes/app_navigation.php';
?>
<main class="mx-auto max-w-6xl space-y-5 p-4 sm:p-6">
  <?php if ($erro): ?><p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-red-700"><?= h($erro) ?></p><?php endif; ?>
  <?php if ($sucesso): ?><p role="status" class="rounded-lg bg-green-50 p-3 text-sm text-green-700"><?= h($sucesso) ?></p><?php endif; ?>

  <form method="post" enctype="multipart/form-data" class="space-y-5">
    <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>">
    <section class="grid gap-5 rounded-xl border bg-white p-5 shadow-sm md:grid-cols-[150px_1fr_1fr]">
      <div>
        <div class="flex h-28 w-28 items-center justify-center overflow-hidden rounded-full border bg-gray-100">
          <?php if ($profissional['foto_url']): ?><img src="<?= h($profissional['foto_url']) ?>" alt="Foto de <?= h($profissional['nome']) ?>" class="h-full w-full object-cover"><?php else: ?><span class="text-sm text-gray-400">Sem foto</span><?php endif; ?>
        </div>
        <label class="mt-2 block text-xs text-gray-500">Foto (máx. 4 MB)<input type="file" name="foto" accept=".jpg,.jpeg,.png,.webp" class="mt-1 block w-full text-xs"></label>
        <?php if ($profissional['foto_url']): ?><label class="mt-2 flex items-center gap-2 text-xs"><input type="checkbox" name="remover_foto" value="1">Remover foto</label><?php endif; ?>
      </div>
      <div class="space-y-3">
        <label class="block text-xs font-medium">Nome conforme documento *<input required maxlength="150" name="nome" value="<?= h($profissional['nome']) ?>" class="mt-1 w-full rounded border px-3 py-2 text-sm"></label>
        <label class="block text-xs font-medium">Nome social<input maxlength="150" name="nome_social" value="<?= h($profissional['nome_social']) ?>" class="mt-1 w-full rounded border px-3 py-2 text-sm"></label>
        <label class="block text-xs font-medium">Cargo<input maxlength="80" name="cargo" value="<?= h($profissional['cargo']) ?>" class="mt-1 w-full rounded border px-3 py-2 text-sm"></label>
        <label class="block text-xs font-medium">Especialidades<input name="especialidades" value="<?= h($profissional['especialidades']) ?>" class="mt-1 w-full rounded border px-3 py-2 text-sm"></label>
        <label class="block text-xs font-medium">Descrição<textarea name="descricao" rows="3" class="mt-1 w-full rounded border px-3 py-2 text-sm"><?= h($profissional['descricao']) ?></textarea></label>
      </div>
      <div class="space-y-3">
        <label class="block text-xs font-medium">CPF<input maxlength="14" name="cpf" value="<?= h($profissional['cpf']) ?>" class="mt-1 w-full rounded border px-3 py-2 text-sm"></label>
        <label class="block text-xs font-medium">RG<input maxlength="30" name="rg" value="<?= h($profissional['rg']) ?>" class="mt-1 w-full rounded border px-3 py-2 text-sm"></label>
        <label class="block text-xs font-medium">Data de nascimento<input type="date" name="data_nascimento" value="<?= h($profissional['data_nascimento']) ?>" class="mt-1 w-full rounded border px-3 py-2 text-sm"></label>
        <label class="block text-xs font-medium">Cor na agenda<input type="color" name="cor_agenda" value="<?= h($profissional['cor_agenda'] ?: '#8b5cf6') ?>" class="mt-1 block h-10 w-20 rounded border p-1"></label>
      </div>
    </section>

    <details open class="rounded-xl border bg-white shadow-sm">
      <summary class="cursor-pointer border-b px-5 py-4 font-medium">Acesso</summary>
      <div class="grid gap-4 p-5 md:grid-cols-2">
        <label class="text-sm">E-mail de acesso<input type="email" required name="email" value="<?= h($profissional['email']) ?>" class="mt-1 w-full rounded border px-3 py-2"></label>
        <label class="text-sm">Nova senha (opcional)<input type="password" name="senha" minlength="8" maxlength="72" autocomplete="new-password" class="mt-1 w-full rounded border px-3 py-2"><span class="mt-1 block text-xs text-gray-500">Deixe em branco para manter a senha atual.</span></label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="pode_gerenciar_agenda_geral" <?= $profissional['pode_gerenciar_agenda_geral'] ? 'checked' : '' ?>>Pode gerenciar a agenda de toda a equipe</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="pode_ser_assistente" <?= $profissional['pode_ser_assistente'] ? 'checked' : '' ?>>Pode ser assistente</label>
      </div>
    </details>

    <details open class="rounded-xl border bg-white shadow-sm">
      <summary id="comissoes" class="cursor-pointer border-b px-5 py-4 font-medium">Serviços e comissão</summary>
      <div class="grid gap-4 p-5 md:grid-cols-2">
        <label class="text-sm">Comissão padrão (%)<input type="number" min="0" max="100" step="0.01" name="comissao_percentual" value="<?= h((string) $profissional['comissao_percentual']) ?>" class="mt-1 w-full rounded border px-3 py-2"></label>
        <div class="space-y-2">
          <p class="text-sm font-medium">Serviços atendidos</p>
          <?php foreach ($servicos as $servico): ?>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="servicos[]" value="<?= (int) $servico['id'] ?>" <?= $servico['selecionado'] ? 'checked' : '' ?>><?= h($servico['nome']) ?></label>
          <?php endforeach; ?>
          <?php if (!$servicos): ?><p class="text-sm text-gray-500">Cadastre serviços antes de associá-los.</p><?php endif; ?>
        </div>
      </div>
    </details>

    <details class="rounded-xl border bg-white shadow-sm">
      <summary class="cursor-pointer border-b px-5 py-4 font-medium">Agenda e regras de acesso</summary>
      <div class="grid gap-4 p-5 md:grid-cols-2">
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="possui_agenda" <?= $profissional['possui_agenda'] ? 'checked' : '' ?>>Este profissional possui agenda</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="aparece_agendamento_online" <?= $profissional['aparece_agendamento_online'] ? 'checked' : '' ?>>Exibir em agendamento online</label>
        <label class="text-sm">Intervalo na agenda<select name="intervalo_agendamento_min" class="mt-1 w-full rounded border px-3 py-2"><?php foreach ([5,10,15,20,30,60] as $minutos): ?><option value="<?= $minutos ?>" <?= (int) $profissional['intervalo_agendamento_min'] === $minutos ? 'selected' : '' ?>><?= $minutos ?> minutos</option><?php endforeach; ?></select></label>
        <label class="text-sm">Ordem na agenda<input type="number" min="0" name="ordem_agenda" value="<?= (int) $profissional['ordem_agenda'] ?>" class="mt-1 w-full rounded border px-3 py-2"></label>
      </div>
    </details>

    <details class="rounded-xl border bg-white shadow-sm">
      <summary class="cursor-pointer border-b px-5 py-4 font-medium">Contato e endereço</summary>
      <div class="grid gap-4 p-5 md:grid-cols-2">
        <label class="text-sm">E-mail de contato<input type="email" name="email_contato" value="<?= h($profissional['email_contato']) ?>" class="mt-1 w-full rounded border px-3 py-2"></label>
        <label class="text-sm">Endereço<input name="endereco" value="<?= h($profissional['endereco']) ?>" class="mt-1 w-full rounded border px-3 py-2"></label>
        <label class="text-sm md:col-span-2">Observações<textarea name="observacoes" rows="3" class="mt-1 w-full rounded border px-3 py-2"><?= h($profissional['observacoes']) ?></textarea></label>
      </div>
    </details>

    <section class="flex flex-col gap-4 rounded-xl border bg-white p-5 shadow-sm sm:flex-row sm:items-end sm:justify-between">
      <label class="text-sm">Status<select name="status" class="mt-1 block rounded border px-3 py-2"><option value="ativo" <?= $profissional['status'] === 'ativo' ? 'selected' : '' ?>>Ativo</option><option value="inativo" <?= $profissional['status'] === 'inativo' ? 'selected' : '' ?>>Inativo</option></select></label>
      <div class="flex gap-2"><a href="/owner/profissionais.php" class="rounded-lg border px-4 py-2 text-sm">Cancelar</a><button class="rounded-lg bg-purple-600 px-5 py-2 text-sm font-medium text-white hover:bg-purple-700">Salvar alterações</button></div>
    </section>
  </form>
</main>
</body>
</html>
