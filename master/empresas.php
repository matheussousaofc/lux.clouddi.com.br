<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/company_backup.php';
require_once __DIR__ . '/../includes/cadastro_codigos.php';
exigirMaster();

$pdo = getDB();
$erro = '';
$sucesso = '';
$planosAtivos = $pdo->query('
    SELECT id, nome, valor_mensal, duracao_dias
    FROM subscription_plans
    WHERE ativo = 1
    ORDER BY valor_mensal, nome
')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirTokenCsrf();
}

// Cadastro de nova empresa + usuário proprietário
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'criar_empresa') {
    $nome_fantasia    = trim($_POST['nome_fantasia'] ?? '');
    $razao_social     = trim($_POST['razao_social'] ?? '');
    $telefone         = trim($_POST['telefone'] ?? '');
    $email_contato    = trim($_POST['email_contato'] ?? '');
    $planId = filter_var($_POST['plan_id'] ?? null, FILTER_VALIDATE_INT);
    $diaInformado = trim((string) ($_POST['dia_vencimento'] ?? ''));
    $dia_vencimento = $diaInformado !== '' ? filter_var($diaInformado, FILTER_VALIDATE_INT) : null;
    $status_mensalidade = $_POST['status_mensalidade'] ?? 'ativa';

    $owner_nome  = trim($_POST['owner_nome'] ?? '');
    $owner_email = trim($_POST['owner_email'] ?? '');
    $owner_senha = $_POST['owner_senha'] ?? '';

    if ($nome_fantasia === '' || $owner_nome === '' || $owner_email === '' || $owner_senha === '') {
        $erro = 'Preencha nome da empresa e os dados de acesso do proprietário (nome, e-mail, senha).';
    } elseif (!filter_var($owner_email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Informe um e-mail válido para o proprietário.';
    } elseif (strlen($owner_senha) < 8 || strlen($owner_senha) > 72) {
        $erro = 'A senha do proprietário deve ter entre 8 e 72 caracteres.';
    } elseif (
        ($planId === false || $planId < 1)
        || ($dia_vencimento !== null && ($dia_vencimento === false || $dia_vencimento < 1 || $dia_vencimento > 31))
        || !in_array($status_mensalidade, ['ativa', 'atrasada', 'suspensa', 'cancelada'], true)
    ) {
        $erro = 'Selecione um plano válido e confira o dia de vencimento e o status informados.';
    } else {
        try {
            $stmtPlano = $pdo->prepare('
                SELECT id, nome, valor_mensal, duracao_dias
                FROM subscription_plans
                WHERE id = ? AND ativo = 1
            ');
            $stmtPlano->execute([$planId]);
            $plano = $stmtPlano->fetch();
            if (!$plano) {
                throw new RuntimeException('O plano selecionado não está mais disponível. Atualize a página e tente novamente.');
            }

            // Verifica se e-mail do proprietário já existe
            $check = $pdo->prepare('SELECT id FROM owner_users WHERE email = ?');
            $check->execute([$owner_email]);
            if ($check->fetch()) {
                $erro = 'Já existe um proprietário cadastrado com esse e-mail.';
            } else {
                $pdo->beginTransaction();
                $codigoEmpresa = proximoCodigoCadastro($pdo, 'companies');

                $stmt = $pdo->prepare('
                    INSERT INTO companies
                        (codigo, nome_fantasia, razao_social, telefone, email_contato, status_mensalidade, plano, valor_mensalidade, dia_vencimento)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ');
                $stmt->execute([
                    $codigoEmpresa,
                    $nome_fantasia,
                    $razao_social ?: null,
                    $telefone ?: null,
                    $email_contato ?: null,
                    $status_mensalidade,
                    $plano['nome'],
                    $plano['valor_mensal'],
                    $dia_vencimento,
                ]);
                $company_id = (int) $pdo->lastInsertId();

                $statusAssinatura = $status_mensalidade;
                $stmtAssinatura = $pdo->prepare('
                    INSERT INTO company_subscriptions
                        (codigo, company_id, plan_id, status, valor_ciclo, inicio_vigencia, proxima_cobranca)
                    VALUES (?, ?, ?, ?, ?, IF(? = ?, CURRENT_DATE, NULL),
                            IF(? IS NOT NULL AND ? = ?, DATE_ADD(CURRENT_DATE, INTERVAL ? DAY), NULL))
                ');
                $stmtAssinatura->execute([
                    proximoCodigoCadastro($pdo, 'company_subscriptions'),
                    $company_id,
                    (int) $plano['id'],
                    $statusAssinatura,
                    $plano['valor_mensal'],
                    $statusAssinatura,
                    'ativa',
                    $plano['duracao_dias'],
                    $statusAssinatura,
                    'ativa',
                    (int) ($plano['duracao_dias'] ?? 0),
                ]);
                $subscriptionId = (int) $pdo->lastInsertId();
                $stmtEvento = $pdo->prepare('
                    INSERT INTO subscription_events (codigo, subscription_id, tipo_evento, status_anterior, status_novo)
                    VALUES (?, ?, "plano_atribuido_no_cadastro", NULL, ?)
                ');
                $stmtEvento->execute([
                    proximoCodigoCadastro($pdo, 'subscription_events'),
                    $subscriptionId,
                    $statusAssinatura,
                ]);

                $hash = password_hash($owner_senha, PASSWORD_DEFAULT);
                $codigoOwner = proximoCodigoCadastro($pdo, 'owner_users');
                $stmtOwner = $pdo->prepare('
                    INSERT INTO owner_users (codigo, company_id, nome, email, senha_hash)
                    VALUES (?, ?, ?, ?, ?)
                ');
                $stmtOwner->execute([$codigoOwner, $company_id, $owner_nome, $owner_email, $hash]);

                // Configuração padrão de agenda (intervalo 30min)
                $stmtSettings = $pdo->prepare('
                    INSERT INTO company_settings (company_id, intervalo_agendamento_min, antecedencia_minima_min)
                    VALUES (?, 30, 0)
                ');
                $stmtSettings->execute([$company_id]);

                $pdo->commit();
                $sucesso = 'Empresa e acesso do proprietário criados. Códigos: empresa ' . $codigoEmpresa
                    . ' · proprietário ' . $codigoOwner . '.';
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Erro ao criar empresa: ' . $e->getMessage());
            $erro = $e instanceof CadastroCodigoException
                ? $e->getMessage()
                : ($e instanceof RuntimeException
                    ? $e->getMessage()
                    : 'Erro ao salvar. Nenhuma alteração foi mantida; tente novamente.');
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'editar_empresa') {
    $companyId = filter_var($_POST['company_id'] ?? null, FILTER_VALIDATE_INT);
    $nomeFantasia = trim((string) ($_POST['nome_fantasia'] ?? ''));
    $razaoSocial = trim((string) ($_POST['razao_social'] ?? ''));
    $telefone = trim((string) ($_POST['telefone'] ?? ''));
    $emailContato = trim((string) ($_POST['email_contato'] ?? ''));
    $diaInformado = trim((string) ($_POST['dia_vencimento'] ?? ''));
    $diaVencimento = $diaInformado === '' ? null : filter_var($diaInformado, FILTER_VALIDATE_INT);

    $comprimento = static function (string $valor): int {
        return function_exists('mb_strlen') ? mb_strlen($valor, 'UTF-8') : strlen($valor);
    };

    if ($companyId === false || $companyId < 1
        || $nomeFantasia === '' || $comprimento($nomeFantasia) > 160
        || $comprimento($razaoSocial) > 160
        || $comprimento($telefone) > 20
        || $comprimento($emailContato) > 160
        || ($emailContato !== '' && !filter_var($emailContato, FILTER_VALIDATE_EMAIL))
        || ($diaInformado !== '' && ($diaVencimento === false || $diaVencimento < 1 || $diaVencimento > 31))) {
        $erro = 'Confira os dados da empresa. Nome fantasia é obrigatório; e-mail e dia de vencimento devem ser válidos.';
    } else {
        try {
            $stmt = $pdo->prepare('
                UPDATE companies
                SET nome_fantasia = ?, razao_social = ?, telefone = ?, email_contato = ?, dia_vencimento = ?
                WHERE id = ?
            ');
            $stmt->execute([
                $nomeFantasia,
                $razaoSocial ?: null,
                $telefone ?: null,
                $emailContato ?: null,
                $diaVencimento,
                $companyId,
            ]);
            if ($stmt->rowCount() > 0) {
                $sucesso = 'Dados da empresa atualizados.';
            } else {
                $stmt = $pdo->prepare('SELECT id FROM companies WHERE id = ?');
                $stmt->execute([$companyId]);
                if ($stmt->fetchColumn()) {
                    $sucesso = 'Os dados informados já estavam atualizados.';
                } else {
                    $erro = 'Empresa não encontrada. Atualize a página e tente novamente.';
                }
            }
        } catch (Throwable $e) {
            error_log('Erro ao editar empresa ' . $companyId . ': ' . $e->getMessage());
            $erro = 'Não foi possível salvar os dados da empresa. Nenhuma alteração foi aplicada.';
        }
    }
}

// Atualizar status da mensalidade (ação rápida na listagem)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'atualizar_status') {
    $company_id = filter_var($_POST['company_id'] ?? null, FILTER_VALIDATE_INT);
    $novo_status = is_string($_POST['novo_status'] ?? null) ? $_POST['novo_status'] : '';
    $status_validos = ['ativa', 'atrasada', 'suspensa', 'cancelada'];

    if ($company_id === false || $company_id < 1 || !in_array($novo_status, $status_validos, true)) {
        $erro = 'Selecione uma empresa e um status válidos.';
    } else {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('UPDATE companies SET status_mensalidade = ? WHERE id = ?');
            $stmt->execute([$novo_status, $company_id]);
            if ($stmt->rowCount() === 0) {
                $stmt = $pdo->prepare('SELECT id FROM companies WHERE id = ?');
                $stmt->execute([$company_id]);
                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException('Empresa não encontrada.');
                }
            }
            $stmt = $pdo->prepare('
                SELECT COUNT(*) FROM information_schema.tables
                WHERE table_schema = DATABASE() AND table_name = ?
            ');
            $stmt->execute(['company_subscriptions']);
            if ((int) $stmt->fetchColumn() > 0) {
                $stmt = $pdo->prepare('SELECT id, status FROM company_subscriptions WHERE company_id = ? FOR UPDATE');
                $stmt->execute([$company_id]);
                $assinatura = $stmt->fetch();
                if ($assinatura) {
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
                            cs.status = ?, cs.atualizado_em = NOW()
                        WHERE cs.id = ?
                    ');
                    $stmt->execute([
                        $novo_status, 'ativa', 'ativa',
                        $novo_status, 'ativa', 'ativa',
                        $novo_status, 'cancelada',
                        $novo_status, $assinatura['id'],
                    ]);
                    $stmt = $pdo->prepare('
                        INSERT INTO subscription_events (codigo, subscription_id, tipo_evento, status_anterior, status_novo)
                        VALUES (?, ?, "status_atualizado_manualmente", ?, ?)
                    ');
                    $stmt->execute([
                        proximoCodigoCadastro($pdo, 'subscription_events'),
                        $assinatura['id'],
                        $assinatura['status'],
                        $novo_status,
                    ]);
                }
            }
            $pdo->commit();
            $sucesso = 'Status da empresa e da assinatura atualizado.';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof RuntimeException) {
                $erro = $e->getMessage();
            } else {
                error_log('Erro ao atualizar status da empresa: ' . $e->getMessage());
                $erro = 'Não foi possível atualizar o status. Nenhuma alteração foi mantida.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['acao'] ?? '') === 'gerar_backup') {
    $rawCompanyId = $_POST['company_id'] ?? '';
    $validatedCompanyId = is_string($rawCompanyId)
        ? filter_var($rawCompanyId, FILTER_VALIDATE_INT)
        : false;
    $backupCompanyId = $validatedCompanyId === false ? 0 : (int) $validatedCompanyId;

    if ($backupCompanyId < 1) {
        $erro = 'Selecione uma empresa válida para gerar o backup.';
    } else {
        $stream = fopen('php://temp/maxmemory:2097152', 'w+b');
        if ($stream === false) {
            $erro = 'Não foi possível preparar o arquivo de backup. Tente novamente.';
        } else {
            try {
                $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
                $pdo->beginTransaction();
                escreverBackupEmpresaJson($pdo, $backupCompanyId, $stream);
                $pdo->commit();

                if (!rewind($stream)) {
                    throw new RuntimeException('Não foi possível ler o arquivo de backup temporário.');
                }

                header('Content-Type: application/json; charset=utf-8');
                header(
                    'Content-Disposition: attachment; filename="uply-backup-empresa-'
                    . $backupCompanyId . '-' . gmdate('Ymd-His') . '.json"'
                );
                header('Cache-Control: no-store, private, max-age=0, must-revalidate');
                header('Pragma: no-cache');
                header('Expires: 0');
                header('X-Content-Type-Options: nosniff');
                fpassthru($stream);
                fclose($stream);
                exit;
            } catch (OutOfBoundsException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                fclose($stream);
                $erro = $e->getMessage();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                fclose($stream);
                error_log('Erro ao gerar backup da empresa ' . $backupCompanyId . ': ' . $e->getMessage());
                $erro = 'Não foi possível gerar o backup. Verifique o esquema e a integridade dos dados e tente novamente.';
            }
        }
    }
}

// Listagem de empresas
$empresas = $pdo->query('
    SELECT c.*,
           (SELECT COUNT(*) FROM owner_users o WHERE o.company_id = c.id) AS total_owners,
           sp.nome AS plano_vinculado,
           sp.duracao_dias AS plano_duracao_dias,
           cs.status AS assinatura_status,
           cs.proxima_cobranca AS assinatura_proxima_cobranca
    FROM companies c
    LEFT JOIN company_subscriptions cs ON cs.company_id = c.id
    LEFT JOIN subscription_plans sp ON sp.id = cs.plan_id
    ORDER BY c.criado_em DESC
')->fetchAll();

$busca = trim(is_string($_GET['busca'] ?? null) ? $_GET['busca'] : '');
$filtroStatus = is_string($_GET['status'] ?? null) ? $_GET['status'] : '';
if (!in_array($filtroStatus, ['', 'ativa', 'atrasada', 'suspensa', 'cancelada'], true)) {
    $filtroStatus = '';
}
$empresasFiltradas = array_values(array_filter($empresas, static function (array $empresa) use ($busca, $filtroStatus): bool {
    $texto = implode(' ', [$empresa['codigo'], $empresa['nome_fantasia'], $empresa['razao_social'] ?? '', $empresa['email_contato'] ?? '']);
    return ($busca === '' || (function_exists('mb_stripos') ? mb_stripos($texto, $busca, 0, 'UTF-8') : stripos($texto, $busca)) !== false)
        && ($filtroStatus === '' || $empresa['status_mensalidade'] === $filtroStatus);
}));

function badgeStatus(string $status): string
{
    $cores = [
        'ativa'     => 'bg-emerald-100 text-emerald-900 ring-1 ring-inset ring-emerald-700/25',
        'atrasada'  => 'bg-amber-100 text-amber-900 ring-1 ring-inset ring-amber-700/25',
        'suspensa'  => 'bg-orange-100 text-orange-900 ring-1 ring-inset ring-orange-700/25',
        'cancelada' => 'bg-red-100 text-red-900 ring-1 ring-inset ring-red-700/25',
    ];
    $classe = $cores[$status] ?? 'bg-slate-50 text-slate-700 ring-1 ring-inset ring-slate-600/20';
    return '<span class="px-2.5 py-0.5 rounded-full text-xs font-medium ' . $classe . '">' . ucfirst(htmlspecialchars($status)) . '</span>';
}
$masterCurrentPage = 'empresas';
$masterPageTitle = 'Empresas clientes';
$masterPageSubtitle = 'Cadastre e gerencie empresas e mensalidades.';
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>">
<title>Empresas - Painel Master</title>
<script src="https://cdn.tailwindcss.com"></script>
<style>body { font-family: 'Segoe UI', Tahoma, Arial, sans-serif; }</style>
<link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="app-theme app-master bg-slate-50 text-slate-800 min-h-screen">
<?php require __DIR__ . '/../includes/master_navigation.php'; ?>
<main class="app-master-dashboard mx-auto max-w-7xl space-y-8 p-4 sm:p-6 lg:p-8">

  <?php if ($erro): ?>
    <div role="alert" class="rounded-lg border border-red-300 bg-red-100 p-3 text-sm text-red-900"><?= htmlspecialchars($erro, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>
  <?php if ($sucesso): ?>
    <div role="status" class="rounded-lg border border-emerald-300 bg-emerald-100 p-3 text-sm text-emerald-900"><?= htmlspecialchars($sucesso, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>

  <!-- Formulário de cadastro -->
  <section class="bg-white rounded-xl border border-slate-200 p-6">
    <h2 class="text-sm font-semibold text-slate-900 mb-4">Cadastrar nova empresa</h2>
    <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <input type="hidden" name="acao" value="criar_empresa">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">

      <div class="md:col-span-2 border-b border-slate-200 pb-2 mb-2">
        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Dados da empresa</span>
      </div>

      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Nome fantasia *</label>
        <input type="text" name="nome_fantasia" required class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Razão social</label>
        <input type="text" name="razao_social" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Telefone</label>
        <input type="text" name="telefone" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">E-mail de contato</label>
        <input type="email" name="email_contato" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Plano *</label>
        <select required name="plan_id" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-700">
          <option value="">Selecione um plano ativo</option>
          <?php foreach ($planosAtivos as $planoAtivo): ?>
            <option value="<?= (int) $planoAtivo['id'] ?>">
              <?= htmlspecialchars($planoAtivo['nome'], ENT_QUOTES, 'UTF-8') ?> · R$ <?= number_format((float) $planoAtivo['valor_mensal'], 2, ',', '.') ?>/mês
              <?= !empty($planoAtivo['duracao_dias']) ? ' · ' . (int) $planoAtivo['duracao_dias'] . ' dias' : '' ?>
            </option>
          <?php endforeach; ?>
        </select>
        <?php if (!$planosAtivos): ?><span class="mt-1 block text-xs text-red-800">Não há planos ativos para atribuir.</span><?php endif; ?>
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Dia de vencimento</label>
        <input type="number" min="1" max="31" name="dia_vencimento" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Status da mensalidade</label>
        <select name="status_mensalidade" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
          <option value="ativa">Ativa</option>
          <option value="atrasada">Atrasada</option>
          <option value="suspensa">Suspensa</option>
          <option value="cancelada">Cancelada</option>
        </select>
      </div>

      <div class="md:col-span-2 border-b border-slate-200 pb-2 mb-2 mt-4">
        <span class="text-xs font-semibold text-slate-400 uppercase tracking-wide">Acesso do proprietário</span>
      </div>

      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Nome do proprietário *</label>
        <input type="text" name="owner_nome" required class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">E-mail de acesso *</label>
        <input type="email" name="owner_email" required class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
      </div>
      <div>
        <label class="block text-sm font-medium text-slate-700 mb-1">Senha de acesso *</label>
        <input type="password" name="owner_senha" required minlength="8" maxlength="72" class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
      </div>

      <div class="md:col-span-2 pt-2">
        <button type="submit" <?= !$planosAtivos ? 'disabled' : '' ?>
          class="bg-indigo-800 text-white text-sm font-medium px-6 py-2.5 rounded-lg hover:bg-indigo-900 disabled:cursor-not-allowed disabled:opacity-50 transition">
          Cadastrar empresa
        </button>
      </div>
    </form>
  </section>

  <section class="bg-white rounded-xl border border-slate-200 p-6">
    <h2 class="text-sm font-semibold text-slate-900 mb-2">Backup por empresa</h2>
    <p class="text-sm text-slate-500 mb-4">
      Gere um arquivo JSON com os dados da empresa selecionada e seus registros relacionados.
    </p>
    <form method="POST" class="flex flex-col sm:flex-row sm:items-end gap-3">
      <input type="hidden" name="acao" value="gerar_backup">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
      <div class="w-full sm:max-w-md">
        <label for="backup_company_id" class="block text-sm font-medium text-slate-700 mb-1">Empresa</label>
        <select id="backup_company_id" name="company_id" required
          class="w-full border border-slate-200 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500">
          <option value="">Selecione uma empresa</option>
          <?php foreach ($empresas as $emp): ?>
            <option value="<?= (int) $emp['id'] ?>" <?= isset($backupCompanyId) && $backupCompanyId === (int) $emp['id'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($emp['nome_fantasia'], ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit"
        class="bg-indigo-600 text-white text-sm font-medium px-5 py-2.5 rounded-lg hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition">
        Gerar e baixar backup
      </button>
    </form>
    <p class="text-xs text-amber-700 mt-4">
      O arquivo pode conter dados pessoais, financeiros e hashes de senha. Armazene-o em local restrito e seguro.
    </p>
  </section>

  <section class="rounded-xl border border-slate-300 bg-slate-100/70 p-4 sm:p-5" aria-labelledby="master-contact-title">
    <h2 id="master-contact-title" class="text-sm font-semibold text-slate-900">Contato com empresas</h2>
    <p class="mt-1 text-sm text-slate-700">
      O painel não envia mensagens. Use os links de telefone e e-mail na listagem para abrir o aplicativo correspondente no seu dispositivo.
    </p>
    <a href="/master/assinaturas.php" class="mt-3 inline-flex min-h-10 items-center rounded-lg border border-slate-400 bg-white px-3 text-sm font-medium text-slate-800 hover:bg-slate-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-700">
      Gerenciar planos e assinaturas
    </a>
  </section>

  <!-- Listagem de empresas -->
  <section class="master-company-list overflow-hidden rounded-xl border border-slate-300 bg-white">
    <div class="flex flex-col gap-3 border-b border-slate-300 bg-slate-100/70 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
      <div>
        <h2 class="text-sm font-semibold text-slate-900">Empresas cadastradas (<?= count($empresasFiltradas) ?> de <?= count($empresas) ?>)</h2>
        <p class="mt-1 text-xs text-slate-700">Plano e acesso refletem o vínculo atual da assinatura; a alteração do plano é feita na área de assinaturas.</p>
      </div>
      <a href="/master/assinaturas.php" class="text-sm font-semibold text-indigo-900 underline decoration-indigo-400 underline-offset-4 hover:text-indigo-700">Atribuir ou trocar plano</a>
    </div>

    <form method="get" class="grid gap-3 border-b p-4 sm:grid-cols-[1fr_auto_auto_auto] sm:items-end">
      <label class="text-sm">Pesquisar empresa<input type="search" name="busca" value="<?= htmlspecialchars($busca, ENT_QUOTES, 'UTF-8') ?>" placeholder="Nome, código ou e-mail" class="mt-1 w-full rounded-lg border px-3 py-2"></label>
      <label class="text-sm">Status da mensalidade<select name="status" class="mt-1 w-full rounded-lg border px-3 py-2"><option value="">Todos</option><?php foreach (['ativa', 'atrasada', 'suspensa', 'cancelada'] as $st): ?><option value="<?= $st ?>" <?= $filtroStatus === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?></select></label>
      <button class="rounded-lg bg-indigo-800 px-4 py-2 text-sm font-semibold text-white">Filtrar</button>
      <a class="rounded-lg border px-4 py-2 text-center text-sm" href="/master/empresas.php">Limpar</a>
    </form>
    <?php if (empty($empresasFiltradas)): ?>
      <p class="text-sm text-slate-600 px-6 py-8 text-center"><?= $empresas ? 'Nenhuma empresa encontrada para os filtros.' : 'Nenhuma empresa cadastrada ainda.' ?></p>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="text-left text-slate-700 bg-slate-100 border-b border-slate-300">
              <th class="py-3 px-6 font-medium">Código</th>
              <th class="py-3 px-6 font-medium">Empresa</th>
              <th class="py-3 px-6 font-medium">Plano</th>
              <th class="py-3 px-6 font-medium">Valor mensal equivalente</th>
              <th class="py-3 px-6 font-medium">Vencimento</th>
              <th class="py-3 px-6 font-medium">Status</th>
              <th class="py-3 px-6 font-medium">Proprietários</th>
              <th class="py-3 px-6 font-medium">Acesso e edição</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($empresasFiltradas as $emp): ?>
              <tr class="border-b border-slate-100 last:border-0 hover:bg-slate-50/60 transition">
                <td class="py-3 px-6 font-mono text-slate-600"><?= htmlspecialchars($emp['codigo'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="py-3 px-6 font-medium text-slate-900">
                  <?= htmlspecialchars($emp['nome_fantasia'], ENT_QUOTES, 'UTF-8') ?>
                  <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1 text-xs font-normal">
                    <?php if (!empty($emp['telefone'])): ?>
                      <a class="text-indigo-900 underline underline-offset-2" href="tel:<?= htmlspecialchars(preg_replace('/[^0-9+]/', '', $emp['telefone']), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($emp['telefone'], ENT_QUOTES, 'UTF-8') ?></a>
                    <?php endif; ?>
                    <?php if (!empty($emp['email_contato']) && filter_var($emp['email_contato'], FILTER_VALIDATE_EMAIL)): ?>
                      <a class="text-indigo-900 underline underline-offset-2" href="mailto:<?= htmlspecialchars($emp['email_contato'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($emp['email_contato'], ENT_QUOTES, 'UTF-8') ?></a>
                    <?php endif; ?>
                    <?php if (empty($emp['telefone']) && (empty($emp['email_contato']) || !filter_var($emp['email_contato'], FILTER_VALIDATE_EMAIL))): ?>
                      <span class="text-slate-600">Sem contato cadastrado</span>
                    <?php endif; ?>
                  </div>
                </td>
                <td class="py-3 px-6 text-slate-700"><?= htmlspecialchars($emp['plano_vinculado'] ?? $emp['plano'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                <td class="py-3 px-6 text-slate-700">
                  <?= $emp['valor_mensalidade'] !== null ? 'R$ ' . number_format((float)$emp['valor_mensalidade'], 2, ',', '.') : '-' ?>
                </td>
                <td class="py-3 px-6 text-slate-700"><?= $emp['dia_vencimento'] ? 'Dia ' . (int) $emp['dia_vencimento'] : '-' ?></td>
                <td class="py-3 px-6">
                  <div class="flex flex-col items-start gap-1">
                    <span class="text-[11px] font-medium text-slate-600">Mensalidade</span>
                    <?= badgeStatus((string) $emp['status_mensalidade']) ?>
                    <?php if (!empty($emp['assinatura_status'])): ?>
                      <span class="mt-1 text-[11px] font-medium text-slate-600">Assinatura</span>
                      <?= badgeStatus((string) $emp['assinatura_status']) ?>
                      <?php if (!empty($emp['plano_duracao_dias'])): ?>
                        <span class="text-xs text-slate-700">
                          <?= !empty($emp['assinatura_proxima_cobranca'])
                            ? 'Válido até ' . date('d/m/Y', strtotime($emp['assinatura_proxima_cobranca']))
                            : (int) $emp['plano_duracao_dias'] . ' dias' ?>
                        </span>
                      <?php endif; ?>
                    <?php else: ?>
                      <span class="text-xs text-amber-900">Sem assinatura vinculada</span>
                    <?php endif; ?>
                  </div>
                </td>
                <td class="py-3 px-6 text-slate-700"><?= (int) $emp['total_owners'] ?></td>
                <td class="min-w-60 py-3 px-6">
                  <form method="POST" class="relative flex flex-wrap items-center gap-2" onsubmit="return confirm('Alterar o status e o acesso desta empresa?')">
                    <input type="hidden" name="acao" value="atualizar_status">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="company_id" value="<?= (int) $emp['id'] ?>">
                    <label class="sr-only" for="status-empresa-<?= (int) $emp['id'] ?>">Status da mensalidade de <?= htmlspecialchars($emp['nome_fantasia'], ENT_QUOTES, 'UTF-8') ?></label>
                    <select id="status-empresa-<?= (int) $emp['id'] ?>" name="novo_status" class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs text-slate-900 focus:outline-none focus:ring-2 focus:ring-indigo-700">
                      <?php foreach (['ativa','atrasada','suspensa','cancelada'] as $st): ?>
                        <option value="<?= $st ?>" <?= $emp['status_mensalidade'] === $st ? 'selected' : '' ?>>
                          <?= ucfirst($st) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                    <button class="rounded-lg bg-indigo-800 px-3 py-1.5 text-xs font-semibold text-white hover:bg-indigo-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-800">Salvar status</button>
                  </form>
                  <details class="mt-2">
                    <summary class="cursor-pointer rounded-lg border border-slate-300 px-3 py-1.5 text-center text-xs font-semibold text-slate-800 hover:bg-slate-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-indigo-700">Editar dados</summary>
                    <form method="POST" class="mt-2 grid min-w-64 gap-2 rounded-lg border border-slate-300 bg-slate-50 p-3">
                      <input type="hidden" name="acao" value="editar_empresa">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(tokenCsrf(), ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="company_id" value="<?= (int) $emp['id'] ?>">
                      <label class="text-xs font-medium text-slate-800">Nome fantasia *
                        <input required maxlength="160" name="nome_fantasia" value="<?= htmlspecialchars($emp['nome_fantasia'], ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm">
                      </label>
                      <label class="text-xs font-medium text-slate-800">Razão social
                        <input maxlength="160" name="razao_social" value="<?= htmlspecialchars($emp['razao_social'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm">
                      </label>
                      <label class="text-xs font-medium text-slate-800">Telefone
                        <input maxlength="20" name="telefone" value="<?= htmlspecialchars($emp['telefone'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm">
                      </label>
                      <label class="text-xs font-medium text-slate-800">E-mail de contato
                        <input type="email" maxlength="160" name="email_contato" value="<?= htmlspecialchars($emp['email_contato'] ?? '', ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm">
                      </label>
                      <label class="text-xs font-medium text-slate-800">Dia de vencimento
                        <input type="number" min="1" max="31" name="dia_vencimento" value="<?= htmlspecialchars((string) ($emp['dia_vencimento'] ?? ''), ENT_QUOTES, 'UTF-8') ?>" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm">
                      </label>
                      <p class="text-xs text-slate-700">Para alterar o plano, use “Atribuir ou trocar plano”.</p>
                      <button class="rounded-lg bg-indigo-800 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-900">Salvar empresa</button>
                    </form>
                  </details>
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
