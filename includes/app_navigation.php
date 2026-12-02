<?php
$appTipo = (string) ($_SESSION['tipo'] ?? '');
$appEhOwner = $appTipo === 'owner';
$appNome = trim((string) ($_SESSION['nome'] ?? ''));
$appCurrentPage = (string) ($appCurrentPage ?? '');
$appPageTitle = (string) ($appPageTitle ?? 'Clouddi ERP');
$appPageSubtitle = (string) ($appPageSubtitle ?? '');
$appRoleLabel = $appEhOwner ? 'Empresário' : 'Profissional';
$appPageEyebrow = (string) ($appPageEyebrow ?? $appRoleLabel);
$appLinks = [
    ['dashboard', 'Dashboard', '/owner/dashboard.php'],
    ['agenda', 'Agenda', '/owner/agenda.php'],
];

if ($appEhOwner) {
    $appLinks[] = ['financeiro', 'Financeiro', '/owner/financeiro.php'];
    $appLinks[] = ['servicos', 'Serviços', '/owner/servicos.php'];
    $appLinks[] = ['equipe', 'Equipe', '/owner/profissionais.php'];
    $appLinks[] = ['configuracoes', 'Configurações', '/owner/configuracoes.php'];
} else {
    $appLinks[] = ['perfil', 'Meu perfil', '/profissional/perfil.php'];
}
?>
<header class="app-shell-header">
  <div class="app-shell-header__top">
    <a class="app-shell-brand" href="/owner/dashboard.php" aria-label="Clouddi ERP — dashboard">
      <span class="app-shell-brand__mark" aria-hidden="true">C</span>
      <span>clouddi<span class="app-shell-brand__dot">.</span></span>
    </a>
    <div class="app-shell-page">
      <span class="app-shell-page__eyebrow"><?= htmlspecialchars($appPageEyebrow, ENT_QUOTES, 'UTF-8') ?></span>
      <h1><?= htmlspecialchars($appPageTitle, ENT_QUOTES, 'UTF-8') ?></h1>
      <?php if ($appPageSubtitle !== ''): ?>
        <p><?= htmlspecialchars($appPageSubtitle, ENT_QUOTES, 'UTF-8') ?></p>
      <?php endif; ?>
    </div>
    <div class="app-shell-account">
      <span class="app-shell-account__avatar" aria-hidden="true"><?= htmlspecialchars(function_exists('mb_substr') ? mb_substr($appNome, 0, 1) : substr($appNome, 0, 1), ENT_QUOTES, 'UTF-8') ?></span>
      <span class="app-shell-account__name"><?= htmlspecialchars($appNome, ENT_QUOTES, 'UTF-8') ?></span>
      <a href="/includes/logout.php">Sair</a>
    </div>
  </div>
  <nav class="app-shell-nav" aria-label="Navegação principal">
    <?php foreach ($appLinks as [$id, $label, $href]): ?>
      <a href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"<?= $appCurrentPage === $id ? ' aria-current="page"' : '' ?>>
        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
      </a>
    <?php endforeach; ?>
  </nav>
</header>
