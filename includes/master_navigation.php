<?php
$masterNome = trim((string) ($_SESSION['nome'] ?? ''));
$masterCodigo = (string) ($_SESSION['codigo_master'] ?? '');
$masterCurrentPage = (string) ($masterCurrentPage ?? '');
$masterPageTitle = (string) ($masterPageTitle ?? 'Painel Master');
$masterPageSubtitle = (string) ($masterPageSubtitle ?? '');
$masterMenuGroups = [
    [
        'label' => 'Painel',
        'items' => [
            ['dashboard', 'Visão geral', '/master/dashboard.php'],
        ],
    ],
    [
        'label' => 'Gestão',
        'items' => [
            ['empresas', 'Empresas', '/master/empresas.php'],
            ['servicos', 'Serviços', '/master/servicos.php'],
        ],
    ],
    [
        'label' => 'Comercial',
        'items' => [
            ['assinaturas', 'Planos e assinaturas', '/master/assinaturas.php'],
            ['financeiro', 'Financeiro', '/master/financeiro.php'],
            ['pagamentos', 'Configuração de pagamento', '/master/pagamentos.php'],
        ],
    ],
];
$masterIcons = [
    'dashboard' => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>',
    'empresas' => '<path d="M3 21h18M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16M9 7h1m4 0h1m-6 4h1m4 0h1m-6 4h1m4 0h1M10 21v-3h4v3"/>',
    'assinaturas' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>',
    'servicos' => '<path d="M14.5 6.5a4 4 0 0 0-5.3 5.3L3 18l3 3 6.2-6.2a4 4 0 0 0 5.3-5.3L15 12l-3-3 2.5-2.5Z"/>',
    'financeiro' => '<path d="M12 2v20M17 6H9a3 3 0 0 0 0 6h6a3 3 0 0 1 0 6H7"/>',
    'pagamentos' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>',
];
?>
<header class="app-shell-header app-master-shell-header">
  <div class="app-shell-header__top">
    <div class="app-shell-header__brand-row">
      <a class="app-shell-brand" href="/master/dashboard.php" aria-label="UPLY — painel Master">
        <img class="app-shell-brand__logo" src="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/logo.png'), ENT_QUOTES, 'UTF-8') ?>" alt="UPLY">
      </a>
      <button class="app-shell-menu-toggle" type="button" aria-controls="appShellDrawer" aria-expanded="false" aria-label="Abrir menu">
        <svg class="app-shell-menu-toggle__open" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        <svg class="app-shell-menu-toggle__close" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
      </button>
    </div>
    <div class="app-shell-page">
      <span class="app-shell-page__eyebrow">Administração Master</span>
      <h1><?= htmlspecialchars($masterPageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
      <?php if ($masterPageSubtitle !== ''): ?>
        <p><?= htmlspecialchars($masterPageSubtitle, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
    </div>
  </div>
  <div class="app-shell-drawer" id="appShellDrawer">
    <a class="app-shell-brand app-shell-drawer__brand" href="/master/dashboard.php" aria-label="UPLY — painel Master">
      <img class="app-shell-brand__logo" src="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/logo.png'), ENT_QUOTES, 'UTF-8') ?>" alt="UPLY">
    </a>
    <nav class="app-shell-nav" aria-label="Navegação Master">
    <?php foreach ($masterMenuGroups as $grupo): ?>
      <span class="app-shell-nav__section"><?= htmlspecialchars($grupo['label'], ENT_QUOTES, 'UTF-8') ?></span>
      <?php foreach ($grupo['items'] as [$id, $label, $href]): ?>
        <a class="app-shell-nav__item" href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"<?= $masterCurrentPage === $id ? ' aria-current="page"' : '' ?>>
          <svg class="app-shell-nav__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $masterIcons[$id] ?? '' ?></svg>
          <span><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
        </a>
      <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="app-shell-account">
      <span class="app-shell-account__avatar" aria-hidden="true"><?= htmlspecialchars(function_exists('mb_substr') ? mb_substr($masterNome, 0, 1) : substr($masterNome, 0, 1), ENT_QUOTES, 'UTF-8') ?></span>
      <span class="app-shell-account__name"><?= htmlspecialchars($masterNome, ENT_QUOTES, 'UTF-8') ?><?php if ($masterCodigo !== ''): ?><small class="block font-mono text-xs opacity-70">Código <?= htmlspecialchars($masterCodigo, ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?></span>
      <a href="/includes/logout.php">Sair</a>
    </div>
  </div>
</header>
<button class="app-shell-backdrop" type="button" aria-label="Fechar menu de navegação" hidden></button>
<script src="<?= htmlspecialchars(urlRecursoVersionado('/assets/js/app-shell.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
