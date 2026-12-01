<?php
require_once __DIR__ . '/../includes/auth.php';
exigirOwner();

$pdo = getDB();
$companyId = companyIdDoOwner();
$erro = '';
$sucesso = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    exigirTokenCsrf();
    $acao = $_POST['acao'] ?? '';

    if ($acao === 'estabelecimento') {
        $nome = trim((string) ($_POST['nome_fantasia'] ?? ''));
        $razaoSocial = trim((string) ($_POST['razao_social'] ?? ''));
        $telefone = trim((string) ($_POST['telefone'] ?? ''));
        $email = trim((string) ($_POST['email_contato'] ?? ''));

        if ($nome === '' || strlen($nome) > 160 || strlen($razaoSocial) > 160
            || strlen($telefone) > 20 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $erro = 'Confira o nome, telefone e e-mail do estabelecimento.';
        } else {
            $stmt = $pdo->prepare('
                UPDATE companies
                SET nome_fantasia = ?, razao_social = ?, telefone = ?, email_contato = ?
                WHERE id = ?
            ');
            $stmt->execute([$nome, $razaoSocial ?: null, $telefone ?: null, $email ?: null, $companyId]);
            $sucesso = 'Informações do estabelecimento atualizadas.';
        }
    } elseif ($acao === 'agendamento') {
        $intervalo = filter_var($_POST['intervalo_agendamento_min'] ?? null, FILTER_VALIDATE_INT);
        $antecedencia = filter_var($_POST['antecedencia_minima_min'] ?? null, FILTER_VALIDATE_INT);
        if ($intervalo === false || !in_array($intervalo, [5, 10, 15, 20, 30, 60], true)
            || $antecedencia === false || $antecedencia < 0 || $antecedencia > 10080) {
            $erro = 'Informe um intervalo e uma antecedência válidos.';
        } else {
            $stmt = $pdo->prepare('
                UPDATE company_settings
                SET intervalo_agendamento_min = ?, antecedencia_minima_min = ?
                WHERE company_id = ?
            ');
            $stmt->execute([$intervalo, $antecedencia, $companyId]);
            if ($stmt->rowCount() === 0) {
                $check = $pdo->prepare('SELECT company_id FROM company_settings WHERE company_id = ?');
                $check->execute([$companyId]);
                if (!$check->fetchColumn()) {
                    $stmt = $pdo->prepare('
                        INSERT INTO company_settings
                            (company_id, intervalo_agendamento_min, antecedencia_minima_min)
                        VALUES (?, ?, ?)
                    ');
                    $stmt->execute([$companyId, $intervalo, $antecedencia]);
                }
            }
            $sucesso = 'Regras de agendamento atualizadas.';
        }
    } elseif ($acao === 'notificacoes') {
        $email = trim((string) ($_POST['email_notificacoes'] ?? ''));
        $whatsapp = preg_replace('/\D+/', '', (string) ($_POST['whatsapp_notificacoes'] ?? ''));
        if (($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))
            || ($whatsapp !== '' && (strlen($whatsapp) < 8 || strlen($whatsapp) > 20))) {
            $erro = 'Informe um e-mail ou WhatsApp válido.';
        } else {
            $stmt = $pdo->prepare('
                UPDATE company_settings
                SET email_notificacoes = ?, whatsapp_notificacoes = ?
                WHERE company_id = ?
            ');
            $stmt->execute([$email ?: null, $whatsapp ?: null, $companyId]);
            $sucesso = 'Contatos de notificação salvos. O envio automático exige integração externa.';
        }
    } elseif ($acao === 'personalizacao') {
        $cor = trim((string) ($_POST['cor_primaria'] ?? ''));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $cor)) {
            $erro = 'Escolha uma cor hexadecimal válida.';
        } else {
            $stmt = $pdo->prepare('UPDATE company_settings SET cor_primaria = ? WHERE company_id = ?');
            $stmt->execute([$cor, $companyId]);
            $sucesso = 'Personalização salva.';
        }
    } elseif ($acao === 'horarios') {
        $dias = ['domingo', 'segunda', 'terca', 'quarta', 'quinta', 'sexta', 'sabado'];
        $horariosInvalidos = false;
        $horarios = [];
        $diasFechados = [];
        $horariosPostados = $_POST['horarios'] ?? [];
        if (!is_array($horariosPostados)) {
            $horariosInvalidos = true;
            $horariosPostados = [];
        }
        foreach ($dias as $indice => $dia) {
            $horarioPostado = $horariosPostados[$dia] ?? [];
            if (!is_array($horarioPostado)) {
                $horariosInvalidos = true;
                break;
            }
            $inicio = trim((string) ($horarioPostado['inicio'] ?? ''));
            $fim = trim((string) ($horarioPostado['fim'] ?? ''));
            if ($inicio === '' && $fim === '') {
                $diasFechados[] = $indice + 1;
                continue;
            }
            if (!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $inicio)
                || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $fim)
                || $inicio >= $fim) {
                $horariosInvalidos = true;
                break;
            }
            $horarios[] = [$indice + 1, $inicio . ':00', $fim . ':00'];
        }

        if ($horariosInvalidos) {
            $erro = 'Confira os horários. O término deve ser posterior ao início.';
        } else {
            $pdo->beginTransaction();
            try {
                foreach ($diasFechados as $diaSemana) {
                    $stmt = $pdo->prepare('
                        DELETE FROM business_hours
                        WHERE company_id = ? AND professional_id IS NULL AND dia_semana = ?
                    ');
                    $stmt->execute([$companyId, $diaSemana]);
                }
                foreach ($horarios as [$diaSemana, $inicio, $fim]) {
                    $stmt = $pdo->prepare('
                        SELECT id FROM business_hours
                        WHERE company_id = ? AND professional_id IS NULL AND dia_semana = ?
                        ORDER BY id
                    ');
                    $stmt->execute([$companyId, $diaSemana]);
                    $idsExistentes = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
                    if ($idsExistentes) {
                        $stmt = $pdo->prepare('
                            UPDATE business_hours
                            SET hora_inicio = ?, hora_fim = ?
                            WHERE id = ? AND company_id = ? AND professional_id IS NULL
                        ');
                        $stmt->execute([$inicio, $fim, $idsExistentes[0], $companyId]);
                        if (count($idsExistentes) > 1) {
                            $placeholders = implode(',', array_fill(0, count($idsExistentes) - 1, '?'));
                            $stmt = $pdo->prepare("DELETE FROM business_hours WHERE id IN ($placeholders) AND company_id = ? AND professional_id IS NULL");
                            $stmt->execute(array_merge(array_slice($idsExistentes, 1), [$companyId]));
                        }
                    } else {
                        $stmt = $pdo->prepare('
                            INSERT INTO business_hours
                                (company_id, professional_id, dia_semana, hora_inicio, hora_fim)
                            VALUES (?, NULL, ?, ?, ?)
                        ');
                        $stmt->execute([$companyId, $diaSemana, $inicio, $fim]);
                    }
                }
                $pdo->commit();
                $sucesso = 'Horários de funcionamento salvos.';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Erro ao salvar horários de funcionamento: ' . $e->getMessage());
                $erro = 'Não foi possível salvar os horários.';
            }
        }
    }
}

$stmt = $pdo->prepare('
    SELECT c.nome_fantasia, c.razao_social, c.telefone, c.email_contato,
           cs.intervalo_agendamento_min, cs.antecedencia_minima_min,
           cs.email_notificacoes, cs.whatsapp_notificacoes, cs.cor_primaria
    FROM companies c
    LEFT JOIN company_settings cs ON cs.company_id = c.id
    WHERE c.id = ?
');
$stmt->execute([$companyId]);
$config = $stmt->fetch();
if (!$config) {
    http_response_code(404);
    exit('Estabelecimento não encontrado.');
}

$stmt = $pdo->prepare('
    SELECT dia_semana, hora_inicio, hora_fim
    FROM business_hours
    WHERE company_id = ? AND professional_id IS NULL
    ORDER BY dia_semana
');
$stmt->execute([$companyId]);
$horariosAtuais = [];
foreach ($stmt->fetchAll() as $horario) {
    $horariosAtuais[(int) $horario['dia_semana']] = $horario;
}

function h(string|null $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

$diasSemana = [1 => 'Domingo', 2 => 'Segunda-feira', 3 => 'Terça-feira', 4 => 'Quarta-feira', 5 => 'Quinta-feira', 6 => 'Sexta-feira', 7 => 'Sábado'];
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Configurações</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="/assets/css/lux-theme.css">
</head>
<body class="app-theme app-owner min-h-screen bg-gray-50 text-gray-800">
<header class="border-b bg-white">
  <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-6">
    <div><p class="text-xs font-semibold uppercase tracking-wide text-purple-600">Clouddi ERP</p><h1 class="text-lg font-bold">Configurações do estabelecimento</h1></div>
    <div class="flex items-center gap-4 text-sm">
      <a href="/owner/dashboard.php" class="text-purple-700 hover:underline">Painel</a>
      <span class="text-gray-500"><?= h((string) ($_SESSION['nome'] ?? '')) ?></span>
      <a href="/includes/logout.php" class="text-red-600 hover:underline">Sair</a>
    </div>
  </div>
  <nav class="mx-auto flex max-w-7xl gap-2 overflow-x-auto px-4 pb-3 text-sm sm:px-6">
    <a class="whitespace-nowrap rounded-lg px-3 py-2 text-gray-600 hover:bg-purple-50" href="/owner/agenda.php">Agenda</a>
    <a class="whitespace-nowrap rounded-lg px-3 py-2 text-gray-600 hover:bg-purple-50" href="/owner/financeiro.php">Financeiro</a>
    <a class="whitespace-nowrap rounded-lg bg-purple-100 px-3 py-2 font-medium text-purple-800" href="/owner/configuracoes.php">Configurações</a>
    <a class="whitespace-nowrap rounded-lg px-3 py-2 text-gray-600 hover:bg-purple-50" href="/owner/servicos.php">Serviços</a>
    <a class="whitespace-nowrap rounded-lg px-3 py-2 text-gray-600 hover:bg-purple-50" href="/owner/profissionais.php">Profissionais</a>
  </nav>
</header>

<main class="mx-auto max-w-7xl space-y-6 p-4 sm:p-6">
  <?php if ($erro !== ''): ?><p role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700"><?= h($erro) ?></p><?php endif; ?>
  <?php if ($sucesso !== ''): ?><p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700"><?= h($sucesso) ?></p><?php endif; ?>

  <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
    <h2 class="mb-1 text-base font-semibold">Personalize seu estabelecimento</h2>
    <p class="mb-5 text-sm text-gray-500">Acesse os principais ajustes do sistema.</p>
    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
      <a href="#estabelecimento" class="rounded-lg border border-gray-200 p-4 shadow-sm transition hover:border-purple-300 hover:shadow"><span class="text-xs font-medium text-gray-500">Informações do Estabelecimento</span><span class="mt-1 block text-sm text-gray-700">Configure nome, endereço e contato do estabelecimento <b class="float-right text-purple-600">›</b></span></a>
      <a href="#agendamento" class="rounded-lg border border-gray-200 p-4 shadow-sm transition hover:border-purple-300 hover:shadow"><span class="text-xs font-medium text-gray-500">Agendamento</span><span class="mt-1 block text-sm text-gray-700">Configure as regras e os horários de atendimento <b class="float-right text-purple-600">›</b></span></a>
      <a href="#notificacoes" class="rounded-lg border border-gray-200 p-4 shadow-sm transition hover:border-purple-300 hover:shadow"><span class="text-xs font-medium text-gray-500">Notificações</span><span class="mt-1 block text-sm text-gray-700">Defina os contatos de e-mail e WhatsApp <b class="float-right text-purple-600">›</b></span></a>
      <a href="/owner/servicos.php" class="rounded-lg border border-gray-200 p-4 shadow-sm transition hover:border-purple-300 hover:shadow"><span class="text-xs font-medium text-gray-500">Serviços e Pacotes</span><span class="mt-1 block text-sm text-gray-700">Cadastre e gerencie seus serviços <b class="float-right text-purple-600">›</b></span></a>
      <a href="/owner/profissionais.php#comissoes" class="rounded-lg border border-gray-200 p-4 shadow-sm transition hover:border-purple-300 hover:shadow"><span class="text-xs font-medium text-gray-500">Comissões</span><span class="mt-1 block text-sm text-gray-700">Consulte e ajuste as comissões da equipe <b class="float-right text-purple-600">›</b></span></a>
      <a href="/owner/profissionais.php" class="rounded-lg border border-gray-200 p-4 shadow-sm transition hover:border-purple-300 hover:shadow"><span class="text-xs font-medium text-gray-500">Profissionais</span><span class="mt-1 block text-sm text-gray-700">Cadastre e gerencie a equipe <b class="float-right text-purple-600">›</b></span></a>
      <a href="#estoque" class="rounded-lg border border-gray-200 p-4 shadow-sm transition hover:border-purple-300 hover:shadow"><span class="text-xs font-medium text-gray-500">Estoque</span><span class="mt-1 block text-sm text-gray-700">Consulte a disponibilidade do módulo <b class="float-right text-purple-600">›</b></span></a>
      <a href="/owner/financeiro.php" class="rounded-lg border border-gray-200 p-4 shadow-sm transition hover:border-purple-300 hover:shadow"><span class="text-xs font-medium text-gray-500">Financeiro</span><span class="mt-1 block text-sm text-gray-700">Gerencie comandas e recebimentos <b class="float-right text-purple-600">›</b></span></a>
      <a href="/owner/profissionais.php#permissoes" class="rounded-lg border border-gray-200 p-4 shadow-sm transition hover:border-purple-300 hover:shadow"><span class="text-xs font-medium text-gray-500">Grupos de Acessos</span><span class="mt-1 block text-sm text-gray-700">Gerencie as permissões atuais da equipe <b class="float-right text-purple-600">›</b></span></a>
      <a href="#personalizacao" class="rounded-lg border border-gray-200 p-4 shadow-sm transition hover:border-purple-300 hover:shadow"><span class="text-xs font-medium text-gray-500">Customizações</span><span class="mt-1 block text-sm text-gray-700">Personalize a cor de destaque <b class="float-right text-purple-600">›</b></span></a>
      <a href="#nota-fiscal" class="rounded-lg border border-gray-200 p-4 shadow-sm transition hover:border-purple-300 hover:shadow"><span class="text-xs font-medium text-gray-500">Nota Fiscal</span><span class="mt-1 block text-sm text-gray-700">Veja os requisitos de integração fiscal <b class="float-right text-purple-600">›</b></span></a>
    </div>
  </section>

  <section id="estabelecimento" class="scroll-mt-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
    <h2 class="mb-4 text-base font-semibold">Informações do estabelecimento</h2>
    <form method="post" class="grid gap-4 md:grid-cols-2">
      <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="estabelecimento">
      <label class="text-sm">Nome fantasia *<input required maxlength="160" name="nome_fantasia" value="<?= h($config['nome_fantasia']) ?>" class="mt-1 w-full rounded-lg border px-3 py-2"></label>
      <label class="text-sm">Razão social<input maxlength="160" name="razao_social" value="<?= h($config['razao_social']) ?>" class="mt-1 w-full rounded-lg border px-3 py-2"></label>
      <label class="text-sm">Telefone<input maxlength="20" name="telefone" value="<?= h($config['telefone']) ?>" class="mt-1 w-full rounded-lg border px-3 py-2"></label>
      <label class="text-sm">E-mail<input type="email" name="email_contato" value="<?= h($config['email_contato']) ?>" class="mt-1 w-full rounded-lg border px-3 py-2"></label>
      <button class="w-fit rounded-lg bg-purple-600 px-4 py-2 text-sm font-medium text-white hover:bg-purple-700">Salvar informações</button>
    </form>
  </section>

  <section id="agendamento" class="scroll-mt-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
    <h2 class="mb-4 text-base font-semibold">Regras de agendamento</h2>
    <form method="post" class="grid gap-4 md:grid-cols-3">
      <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="agendamento">
      <label class="text-sm">Intervalo entre horários<select name="intervalo_agendamento_min" class="mt-1 w-full rounded-lg border px-3 py-2"><?php foreach ([5,10,15,20,30,60] as $minutos): ?><option value="<?= $minutos ?>" <?= (int) $config['intervalo_agendamento_min'] === $minutos ? 'selected' : '' ?>><?= $minutos ?> minutos</option><?php endforeach; ?></select></label>
      <label class="text-sm">Antecedência mínima (minutos)<input type="number" min="0" max="10080" name="antecedencia_minima_min" value="<?= (int) $config['antecedencia_minima_min'] ?>" class="mt-1 w-full rounded-lg border px-3 py-2"></label>
      <div class="flex items-end"><button class="rounded-lg bg-purple-600 px-4 py-2 text-sm font-medium text-white hover:bg-purple-700">Salvar regras</button></div>
    </form>
  </section>

  <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
    <h2 class="mb-1 text-base font-semibold">Horário de funcionamento</h2>
    <p class="mb-4 text-sm text-gray-500">Deixe os dois campos vazios para manter o horário atual sem alterações.</p>
    <form method="post" class="space-y-3">
      <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="horarios">
      <?php foreach ($diasSemana as $numero => $dia): $linha = $horariosAtuais[$numero] ?? []; ?>
        <div class="grid grid-cols-1 items-center gap-2 border-b pb-3 sm:grid-cols-[1fr_1fr_1fr]">
          <span class="text-sm font-medium"><?= h($dia) ?></span>
          <label class="text-xs text-gray-500">Abertura<input type="time" name="horarios[<?= ['domingo','segunda','terca','quarta','quinta','sexta','sabado'][$numero - 1] ?>][inicio]" value="<?= h(isset($linha['hora_inicio']) ? substr((string) $linha['hora_inicio'], 0, 5) : '') ?>" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
          <label class="text-xs text-gray-500">Fechamento<input type="time" name="horarios[<?= ['domingo','segunda','terca','quarta','quinta','sexta','sabado'][$numero - 1] ?>][fim]" value="<?= h(isset($linha['hora_fim']) ? substr((string) $linha['hora_fim'], 0, 5) : '') ?>" class="mt-1 w-full rounded-lg border px-3 py-2 text-sm"></label>
        </div>
      <?php endforeach; ?>
      <button class="rounded-lg bg-purple-600 px-4 py-2 text-sm font-medium text-white hover:bg-purple-700">Salvar horários</button>
    </form>
  </section>

  <section id="notificacoes" class="scroll-mt-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
    <h2 class="mb-1 text-base font-semibold">Contatos para notificações</h2>
    <p class="mb-4 text-sm text-amber-700">Os contatos são armazenados, mas o envio automático ainda depende de um provedor de e-mail/WhatsApp.</p>
    <form method="post" class="grid gap-4 md:grid-cols-3">
      <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="notificacoes">
      <label class="text-sm">E-mail<input type="email" name="email_notificacoes" value="<?= h($config['email_notificacoes']) ?>" class="mt-1 w-full rounded-lg border px-3 py-2"></label>
      <label class="text-sm">WhatsApp<input type="tel" name="whatsapp_notificacoes" value="<?= h($config['whatsapp_notificacoes']) ?>" class="mt-1 w-full rounded-lg border px-3 py-2"></label>
      <div class="flex items-end"><button class="rounded-lg bg-purple-600 px-4 py-2 text-sm font-medium text-white hover:bg-purple-700">Salvar contatos</button></div>
    </form>
  </section>

  <section id="personalizacao" class="scroll-mt-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
    <h2 class="mb-4 text-base font-semibold">Customizações</h2>
    <form method="post" class="flex flex-wrap items-end gap-4">
      <input type="hidden" name="csrf_token" value="<?= h(tokenCsrf()) ?>"><input type="hidden" name="acao" value="personalizacao">
      <label class="text-sm">Cor de destaque<input type="color" name="cor_primaria" value="<?= h($config['cor_primaria'] ?: '#7c3aed') ?>" class="mt-1 block h-10 w-20 rounded border p-1"></label>
      <button class="rounded-lg bg-purple-600 px-4 py-2 text-sm font-medium text-white hover:bg-purple-700">Salvar personalização</button>
    </form>
  </section>

  <section id="estoque" class="scroll-mt-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
    <h2 class="mb-2 text-base font-semibold">Estoque</h2>
    <p class="text-sm text-gray-600">O repositório não possui tabelas nem fluxos de estoque. Nenhum saldo ou local de estoque é criado até que as regras desse módulo sejam definidas.</p>
  </section>

  <section id="nota-fiscal" class="scroll-mt-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6">
    <h2 class="mb-2 text-base font-semibold">Nota fiscal</h2>
    <p class="text-sm text-gray-600">A emissão fiscal requer definição de provedor, certificado e dados tributários. O sistema não simula emissões nem armazena credenciais fiscais nesta tela.</p>
  </section>
</main>
</body>
</html>
