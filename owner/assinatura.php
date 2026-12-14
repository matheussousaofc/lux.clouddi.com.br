<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/theme.php';
iniciarSessao();

$tipo = (string) ($_SESSION['tipo'] ?? '');
$companyId = (int) ($_SESSION['company_id'] ?? 0);
if (!in_array($tipo, ['owner', 'profissional'], true) || $companyId < 1) {
    header('Location: /owner/login.php');
    exit;
}

$pdo = getDB();
$stmt = $pdo->prepare('
    SELECT c.nome_fantasia, c.status_mensalidade, c.plano, c.valor_mensalidade, cs.ciclo, cs.valor_ciclo
    FROM companies c
    LEFT JOIN company_subscriptions cs ON cs.company_id = c.id
    WHERE c.id = ?
');
$stmt->execute([$companyId]);
$empresa = $stmt->fetch();
if (!$empresa) {
    http_response_code(404);
    exit('Empresa não encontrada.');
}

$ativa = empresaTemAcessoAtivo($companyId);
$nomePlanoAtual = trim((string) ($empresa['plano'] ?? ''));
$statusMensalidade = (string) ($empresa['status_mensalidade'] ?? '');
$valorCiclo = $empresa['valor_ciclo'] ?? $empresa['valor_mensalidade'];
$cicloAnual = ($empresa['ciclo'] ?? 'mensal') === 'anual';
$planos = [];
$opcoes = [];
$selecionado = null;
$selecaoInvalida = false;
if ($tipo === 'owner') {
    require_once __DIR__ . '/../includes/planos_vitrine.php';
    $stmt = $pdo->query('
        SELECT id, nome, valor_mensal, limite_profissionais, ativo
        FROM subscription_plans
        WHERE ativo = 1 AND nome IN ("Solo", "Equipe", "Completo")
    ');
    $planos = organizarPlanosVitrine($stmt->fetchAll());
    $opcoes = opcoesPlanosVitrine($planos, $nomePlanoAtual, $ativa);
    if (isset($_GET['plano'])) {
        $id = is_string($_GET['plano']) ? filter_var($_GET['plano'], FILTER_VALIDATE_INT) : false;
        foreach ($opcoes as $plano) {
            if ($id !== false && $id > 0 && (int) $plano['id'] === $id) {
                $selecionado = $plano;
                break;
            }
        }
        $selecaoInvalida = $selecionado === null;
    }
}

function hAssinatura(?string $valor): string
{
    return htmlspecialchars($valor ?? '', ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>">
<title><?= $tipo === 'owner' ? 'Meu Plano' : 'Acesso da assinatura' ?> · UPLY</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/lux-theme.css'), ENT_QUOTES, 'UTF-8') ?>">
<style>:root{<?= luxThemeVariablesForCompany($companyId) ?>}</style>
</head>
<?php if ($tipo === 'owner'): ?>
<body class="app-theme app-owner min-h-screen bg-gray-50 text-gray-800">
<?php
$appCurrentPage = 'plano';
$appPageTitle = 'Meu Plano';
$appPageSubtitle = 'Acompanhe sua assinatura e compare as opções disponíveis.';
require __DIR__ . '/../includes/app_navigation.php';
?>
<main class="mx-auto max-w-6xl space-y-6 p-4 sm:p-6 lg:p-8">
  <header>
    <h1 class="text-xl font-bold text-slate-900 sm:text-2xl">Meu Plano</h1>
    <p class="mt-1 text-sm text-slate-500">Acompanhe sua assinatura e compare as opções disponíveis.</p>
  </header>

  <section aria-labelledby="plano-atual-titulo" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
    <div class="flex flex-wrap items-center gap-3">
      <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-sky-50 text-sky-700" aria-hidden="true">
        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h3"/></svg>
      </span>
      <div>
        <h2 id="plano-atual-titulo" class="font-semibold text-slate-900">Seu plano</h2>
        <p class="text-xs text-slate-500">Dados cadastrados para sua empresa</p>
      </div>
      <span class="ml-auto rounded-full px-3 py-1 text-xs font-semibold <?= $ativa ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-50 text-amber-900' ?>">
        <?= $ativa ? 'Acesso ativo' : 'Acesso indisponível' ?>
      </span>
    </div>
    <div class="mt-5 grid gap-3 sm:grid-cols-3">
      <div class="rounded-lg border border-slate-200 p-4">
        <p class="text-xs text-slate-500"><?= $ativa && $nomePlanoAtual !== '' ? 'Plano ativo' : 'Plano cadastrado' ?></p>
        <p class="mt-1 font-semibold text-slate-900"><?= hAssinatura($nomePlanoAtual !== '' ? $nomePlanoAtual : 'Não definido') ?></p>
      </div>
      <div class="rounded-lg border border-slate-200 p-4">
        <p class="text-xs text-slate-500">Valor cadastrado</p>
        <p class="mt-1 font-semibold text-slate-900"><?= $valorCiclo !== null ? 'R$ ' . number_format((float) $valorCiclo, 2, ',', '.') . ($cicloAnual ? ' /ano' : ' /mês') : 'Não definido' ?></p>
      </div>
      <div class="rounded-lg border border-slate-200 p-4">
        <p class="text-xs text-slate-500">Status da mensalidade</p>
        <p class="mt-1 font-semibold text-slate-900"><?= hAssinatura($statusMensalidade !== '' ? ucfirst($statusMensalidade) : 'Não informado') ?></p>
      </div>
    </div>
    <?php if (!$ativa): ?><p class="mt-4 text-sm leading-6 text-amber-900">O acesso da empresa está indisponível. Fale com o suporte ou com o administrador para regularizá-lo.</p><?php endif; ?>
  </section>

  <section id="opcoes" aria-labelledby="planos-titulo" class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
    <div class="border-b border-slate-200 pb-4">
      <h2 id="planos-titulo" class="text-lg font-semibold text-slate-900">Planos disponíveis</h2>
      <p class="mt-1 text-sm leading-6 text-slate-500">Compare as opções mensais. A seleção é apenas uma visualização e não altera sua assinatura atual.</p>
    </div>

    <?php if (count($planos) < 3): ?>
      <p role="status" class="mt-4 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">Um ou mais planos estão indisponíveis. O administrador deve conferir o cadastro de planos no Master e a migração de planos.</p>
    <?php endif; ?>
    <?php if ($selecaoInvalida): ?>
      <p role="alert" class="mt-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800">Plano indisponível. Escolha um dos planos exibidos abaixo.</p>
    <?php endif; ?>
    <div id="selecao-plano" role="status" aria-live="polite" class="<?= $selecionado === null ? 'hidden ' : '' ?>mt-4 rounded-lg border border-sky-200 bg-sky-50 p-4">
      <p id="selecao-plano-titulo" class="font-semibold text-sky-900"><?php if ($selecionado !== null): ?>Plano <?= hAssinatura($selecionado['nome']) ?> selecionado para visualização<?php endif; ?></p>
      <p id="selecao-plano-valor" class="mt-1 text-sm text-sky-900"><?php if ($selecionado !== null): ?>Valor: R$ <?= number_format((float) $selecionado['valor_mensal'], 2, ',', '.') ?>/mês.<?php endif; ?></p>
      <p class="mt-1 text-sm leading-6 text-sky-900">A escolha não é salva, não gera cobrança e não altera o plano ou o acesso da empresa.</p>
    </div>

    <?php if (!$opcoes): ?>
      <p class="mt-5 rounded-lg bg-slate-50 p-4 text-sm text-slate-600"><?= $planos ? 'Não há outros planos disponíveis no momento.' : 'Nenhum dos planos está disponível no momento.' ?></p>
    <?php else: ?>
      <div class="mt-5 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <?php foreach ($opcoes as $plano):
            $limite = $plano['limite_profissionais'] === null ? null : (int) $plano['limite_profissionais'];
            $escolhido = $selecionado !== null && (int) $selecionado['id'] === (int) $plano['id'];
            $valorFormatado = number_format((float) $plano['valor_mensal'], 2, ',', '.');
            $entregasFuturas = match ($plano['nome']) {
                'Equipe' => [
                    'Link público de agendamento e confirmação automática.',
                    'Lembretes e confirmações por WhatsApp como adicional opcional.',
                ],
                'Completo' => [
                    'Link público de agendamento e confirmação automática.',
                    'Lembretes e confirmações por WhatsApp.',
                    'Relatórios avançados e exportação.',
                    'Controle de estoque.',
                    'Clube de assinaturas.',
                ],
                default => [],
            };
        ?>
          <article data-plano-card class="flex flex-col rounded-xl border <?= $escolhido ? 'border-sky-500 ring-2 ring-sky-100' : 'border-slate-200' ?> p-5">
            <h3 class="text-base font-semibold text-slate-900"><?= hAssinatura($plano['nome']) ?></h3>
            <p class="mt-4"><span class="text-2xl font-bold text-slate-900">R$ <?= $valorFormatado ?></span><span class="text-sm text-slate-500"> /mês</span></p>
            <p class="mt-4 text-sm font-medium text-slate-700"><?= $limite === null ? 'Sem limite de profissionais ativos' : ($limite === 1 ? '1 profissional ativo' : 'Até ' . $limite . ' profissionais ativos') ?></p>
            <div class="mt-4 flex-1 space-y-4 rounded-lg bg-slate-50 p-4">
              <section aria-label="Fase atual do plano <?= hAssinatura($plano['nome']) ?>">
                <h4 class="text-sm font-semibold text-emerald-800">Fase atual · disponível</h4>
                <ul class="mt-2 list-disc space-y-1 pl-5 text-sm leading-5 text-slate-600">
                  <li>Agenda e visualização por profissional</li>
                  <li>Cadastro de serviços, categorias e clientes</li>
                  <li>Horários configuráveis e permissões da equipe</li>
                  <li>Caixa com entradas, saídas e recebimento de atendimentos</li>
                  <li>Relatórios por profissional/serviço e consolidado do caixa</li>
                </ul>
              </section>
              <section aria-label="Fase 2 do plano <?= hAssinatura($plano['nome']) ?>" class="border-t border-slate-200 pt-3">
                <h4 class="text-sm font-semibold text-amber-800">Fase 2 · planejada</h4>
                <?php if ($entregasFuturas): ?>
                  <ul class="mt-2 list-disc space-y-1 pl-5 text-sm leading-5 text-slate-600">
                    <?php foreach ($entregasFuturas as $entregaFutura): ?><li><?= hAssinatura($entregaFutura) ?></li><?php endforeach; ?>
                  </ul>
                  <?php if ($plano['nome'] === 'Equipe'): ?><p class="mt-2 text-xs leading-5 text-slate-500">WhatsApp previsto como adicional opcional; preço e disponibilidade ainda não definidos.</p><?php endif; ?>
                <?php else: ?>
                  <p class="mt-2 text-sm leading-5 text-slate-600">Nenhuma entrega específica de Fase 2 definida na referência deste plano.</p>
                <?php endif; ?>
                <p class="mt-2 text-xs leading-5 text-amber-800">Ainda indisponível e não contratável.</p>
              </section>
            </div>
            <form method="get" action="/owner/assinatura.php#opcoes" class="mt-6" data-plano-form data-nome="<?= hAssinatura($plano['nome']) ?>" data-valor="<?= hAssinatura($valorFormatado) ?>">
              <input type="hidden" name="plano" value="<?= (int) $plano['id'] ?>">
              <button type="submit" class="w-full rounded-lg bg-indigo-600 px-4 py-3 text-sm font-semibold text-white hover:bg-indigo-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-700"><?= $escolhido ? 'Selecionado' : 'Selecionar ' . hAssinatura($plano['nome']) ?></button>
            </form>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <p class="mt-5 rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900">O pagamento pelo Mercado Pago será integrado posteriormente. Nenhuma cobrança será iniciada e nenhuma assinatura será efetivada nesta tela.</p>
  </section>

  <p class="rounded-lg border border-amber-200 bg-amber-50 p-4 text-sm leading-6 text-amber-900">Nenhum item da Fase 2 está disponível para contratação agora. Datas de entrega e condições comerciais ainda serão definidas. O pagamento pelo Mercado Pago também será integrado futuramente; esta tela não inicia cobranças nem efetiva assinaturas.</p>
</main>
<script>
document.querySelectorAll('[data-plano-form]').forEach(form => {
  form.addEventListener('submit', event => {
    event.preventDefault();
    document.querySelectorAll('[data-plano-form]').forEach(other => {
      const selected = other === form;
      const card = other.closest('[data-plano-card]');
      card.classList.toggle('border-sky-500', selected);
      card.classList.toggle('border-slate-200', !selected);
      card.classList.toggle('ring-2', selected);
      card.classList.toggle('ring-sky-100', selected);
      other.querySelector('button').textContent = selected ? 'Selecionado' : `Selecionar ${other.dataset.nome}`;
    });
    document.getElementById('selecao-plano-titulo').textContent = `Plano ${form.dataset.nome} selecionado para visualização`;
    document.getElementById('selecao-plano-valor').textContent = `Valor: R$ ${form.dataset.valor}/mês.`;
    document.getElementById('selecao-plano').classList.remove('hidden');
  });
});
</script>
</body>
<?php else: ?>
<body class="app-theme app-auth flex min-h-screen items-center justify-center bg-slate-50 p-4 text-slate-800">
<main class="w-full max-w-lg rounded-2xl border bg-white p-6 shadow-sm sm:p-8">
  <div class="mb-2">
    <img class="auth-brand__logo" src="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/logo.png'), ENT_QUOTES, 'UTF-8') ?>" alt="UPLY">
    <p class="mt-2 text-sm font-semibold text-sky-800"><?= hAssinatura($empresa['nome_fantasia']) ?></p>
  </div>
  <h1 class="mt-2 text-xl font-bold"><?= $ativa ? 'Assinatura ativa' : 'Acesso indisponível' ?></h1>
  <p class="mt-3 text-sm leading-6 text-slate-600">
    Status atual: <strong><?= hAssinatura(ucfirst($statusMensalidade)) ?></strong>.
    <?php if (!$ativa): ?>Fale com o suporte ou com o administrador do sistema para regularizar o acesso.<?php else: ?>O acesso da empresa está liberado.<?php endif; ?>
  </p>
  <div class="mt-5 rounded-lg bg-slate-50 p-4 text-sm">
    <p><span class="text-slate-500">Plano:</span> <?= hAssinatura($nomePlanoAtual !== '' ? $nomePlanoAtual : 'Não definido') ?></p>
    <p class="mt-1"><span class="text-slate-500">Valor cadastrado:</span>
      <?= $valorCiclo !== null ? 'R$ ' . number_format((float) $valorCiclo, 2, ',', '.') . ($cicloAnual ? ' /ano' : ' /mês') : 'Não definido' ?>
    </p>
  </div>
  <p class="mt-4 text-xs leading-5 text-amber-800">O sistema ainda não possui gateway de pagamento configurado. Esta tela informa o status gerenciado manualmente; não há cobrança ou confirmação automática.</p>
  <div class="mt-6 flex flex-wrap gap-3">
    <?php if ($ativa): ?><a href="/owner/agenda.php" class="rounded-lg bg-indigo-600 px-4 py-2 text-sm font-medium text-white">Voltar ao sistema</a><?php endif; ?>
    <a href="/includes/logout.php" class="rounded-lg border px-4 py-2 text-sm font-medium text-slate-700">Sair</a>
  </div>
</main>
</body>
<?php endif; ?>
</html>
