<?php
$masterNome = trim((string) ($_SESSION['nome'] ?? ''));
$masterCurrentPage = (string) ($masterCurrentPage ?? '');
$masterPageTitle = (string) ($masterPageTitle ?? 'Painel Master');
$masterPageSubtitle = (string) ($masterPageSubtitle ?? '');
$masterLinks = [
    ['dashboard', 'Visão geral', '/master/dashboard.php'],
    ['empresas', 'Empresas', '/master/empresas.php'],
    ['assinaturas', 'Planos e assinaturas', '/master/assinaturas.php'],
    ['servicos', 'Serviços', '/master/servicos.php'],
];
?>
<header class="app-shell-header app-master-shell-header">
  <div class="app-shell-header__top">
    <a class="app-shell-brand" href="/master/dashboard.php" aria-label="Clouddi ERP — painel Master">
      <span class="app-shell-brand__mark" aria-hidden="true">C</span>
      <span>clouddi<span class="app-shell-brand__dot">.</span></span>
    </a>
    <div class="app-shell-page">
      <span class="app-shell-page__eyebrow">Administração Master</span>
      <h1><?= htmlspecialchars($masterPageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
      <?php if ($masterPageSubtitle !== ''): ?>
        <p><?= htmlspecialchars($masterPageSubtitle, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
    </div>
    <div class="app-shell-account">
      <span class="app-shell-account__avatar" aria-hidden="true"><?= htmlspecialchars(function_exists('mb_substr') ? mb_substr($masterNome, 0, 1) : substr($masterNome, 0, 1), ENT_QUOTES, 'UTF-8') ?></span>
      <span class="app-shell-account__name"><?= htmlspecialchars($masterNome, ENT_QUOTES, 'UTF-8') ?></span>
      <a href="/includes/logout.php">Sair</a>
    </div>
  </div>
  <nav class="app-shell-nav" aria-label="Navegação Master">
    <?php foreach ($masterLinks as [$id, $label, $href]): ?>
      <a href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"<?= $masterCurrentPage === $id ? ' aria-current="page"' : '' ?>>
        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
      </a>
    <?php endforeach; ?>
  </nav>
</header>
