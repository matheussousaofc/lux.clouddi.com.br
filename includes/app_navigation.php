<?php
$appTipo = (string) ($_SESSION['tipo'] ?? '');
$appEhOwner = $appTipo === 'owner';
$appNome = trim((string) ($_SESSION['nome'] ?? ''));
$appCodigo = (string) ($_SESSION[$appEhOwner ? 'codigo_owner' : 'codigo_profissional'] ?? '');
$appCurrentPage = (string) ($appCurrentPage ?? '');
$appCompanyName = '';
$appCompanyCode = '';
if (isset($empresa) && is_array($empresa)) {
    $appCompanyName = trim((string) ($empresa['nome_fantasia'] ?? ''));
    $appCompanyCode = (string) ($empresa['codigo'] ?? '');
}
if ($appCompanyName === '' && isset($config) && is_array($config)) {
    $appCompanyName = trim((string) ($config['nome_fantasia'] ?? ''));
}
$appCompanyCode = $appCompanyCode !== '' ? $appCompanyCode : (string) ($config['codigo'] ?? '');
$appCompanyId = (int) ($_SESSION['company_id'] ?? 0);
if (($appCompanyName === '' || $appCompanyCode === '') && $appCompanyId > 0 && function_exists('getDB')) {
    $stmtEmpresaMenu = getDB()->prepare('SELECT codigo, nome_fantasia FROM companies WHERE id = ? AND ativo = 1 LIMIT 1');
    $stmtEmpresaMenu->execute([$appCompanyId]);
    $empresaMenu = $stmtEmpresaMenu->fetch();
    if ($empresaMenu) {
        $appCompanyName = trim((string) $empresaMenu['nome_fantasia']);
        $appCompanyCode = (string) $empresaMenu['codigo'];
    }
}
$appIcons = [
    'dashboard' => '<path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1V10Z"/>',
    'agenda' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
    'agendamentos' => '<rect x="3" y="4.5" width="18" height="17" rx="2"/><path d="M8 2.5v4M16 2.5v4M3 9.5h18M14 14l2 2 4-4"/>',
    'link' => '<path d="M10 13.5a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1.7 1.7"/><path d="M14 10.5a4 4 0 0 0-5.7 0l-3 3A4 4 0 0 0 11 19.2l1.7-1.7"/>',
    'clientes' => '<path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20"/><circle cx="10" cy="8" r="3.5"/><path d="M20 20v-1.5a3.5 3.5 0 0 0-2.5-3.35M16.5 4.65A3.5 3.5 0 0 1 16.5 11"/>',
    'financeiro' => '<path d="M12 2.75v18.5M17 7.25c0-1.52-1.97-2.75-4.4-2.75S8.2 5.73 8.2 7.25 10.17 10 12.6 10s4.4 1.23 4.4 2.75-1.97 2.75-4.4 2.75-4.4-1.23-4.4-2.75"/>',
    'servicos' => '<path d="m12 3 1.4 2.8 3.1.45-2.25 2.2.53 3.1L12 10.1l-2.78 1.46.53-3.1-2.25-2.2 3.1-.45L12 3Z"/><path d="M5 14.5h14M7 18h10"/>',
    'equipe' => '<path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20"/><circle cx="10" cy="8" r="3.5"/><path d="M20 20v-1.5a3.5 3.5 0 0 0-2.5-3.35M16.5 4.65A3.5 3.5 0 0 1 16.5 11"/>',
    'relatorios' => '<path d="M4 19V5m0 14h17"/><path d="m7 15 4-4 3 2 5-6"/>',
    'logs' => '<path d="M4 4h16v16H4z"/><path d="M8 8h8M8 12h8M8 16h5"/>',
    'configuracoes' => '<circle cx="12" cy="12" r="3"/><path d="m19.4 15 .1.1a1.7 1.7 0 0 1-2.4 2.4l-.1-.1a1.7 1.7 0 0 0-2.9 1.2v.2a1.7 1.7 0 0 1-3.4 0v-.2a1.7 1.7 0 0 0-2.9-1.2l-.1.1a1.7 1.7 0 1 1-2.4-2.4l.1-.1a1.7 1.7 0 0 0-1.2-2.9H4a1.7 1.7 0 0 1 0-3.4h.2a1.7 1.7 0 0 0 1.2-2.9l-.1-.1a1.7 1.7 0 1 1 2.4-2.4l.1.1a1.7 1.7 0 0 0 2.9-1.2V2a1.7 1.7 0 0 1 3.4 0v.2a1.7 1.7 0 0 0 2.9 1.2l.1-.1a1.7 1.7 0 1 1 2.4 2.4l-.1.1a1.7 1.7 0 0 0 1.2 2.9h.2a1.7 1.7 0 0 1 0 3.4h-.2a1.7 1.7 0 0 0-1.2 2.9Z"/>',
    'perfil' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20a7 7 0 0 1 14 0"/>',
    'plano' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h3"/>',
    'indicacoes' => '<path d="M20 12v9H4v-9M2 7h20v5H2zM12 7v14"/><path d="M12 7H7.5a2.5 2.5 0 1 1 2.4-3.2L12 7Zm0 0h4.5a2.5 2.5 0 1 0-2.4-3.2L12 7Z"/>',
    'ajuda' => '<circle cx="12" cy="12" r="9"/><path d="M9.6 9a2.5 2.5 0 1 1 4.2 1.8c-1.1 1-1.8 1.4-1.8 3M12 17h.01"/>',
    'sugestoes' => '<path d="M21 11.5a7.5 7.5 0 0 1-7.5 7.5H7l-4 2v-5.5A7.5 7.5 0 1 1 21 11.5Z"/><path d="M8 10h.01M12 10h.01M16 10h.01"/>',
];

$appMenuGroups = [
    [
        'label' => '',
        'items' => [
            ['id' => 'dashboard', 'label' => 'Início', 'href' => '/owner/dashboard.php', 'icon' => 'dashboard'],
            ['id' => 'agenda', 'label' => 'Agenda', 'href' => '/owner/agenda.php', 'icon' => 'agenda'],
            [
                'id' => 'agendamentos',
                'label' => 'Agendamentos',
                'icon' => 'agendamentos',
                'open_on' => 'agenda',
                'children' => [
                    ['label' => 'Ver agenda', 'href' => '/owner/agenda.php'],
                    ['label' => 'Novo agendamento', 'href' => '/owner/agenda.php?novo=1'],
                ],
            ],
            ['id' => 'link-agendamento', 'label' => 'Link de Agendamento', 'icon' => 'link', 'disabled' => true],
        ],
    ],
];

if ($appEhOwner) {
    $appMenuGroups[] = [
        'label' => 'Cadastros',
        'items' => [
            ['id' => 'clientes', 'label' => 'Clientes', 'icon' => 'clientes', 'disabled' => true],
            [
                'id' => 'servicos',
                'label' => 'Serviços',
                'icon' => 'servicos',
                'children' => [
                    ['id' => 'servicos', 'label' => 'Gerenciar serviços', 'href' => '/owner/servicos.php'],
                    ['id' => 'categorias', 'label' => 'Categorias', 'href' => '/owner/categorias.php'],
                ],
            ],
            ['id' => 'equipe', 'label' => 'Profissionais', 'href' => '/owner/profissionais.php', 'icon' => 'equipe'],
        ],
    ];
    $appMenuGroups[] = [
        'label' => 'Gestão',
        'items' => [
            ['id' => 'financeiro', 'label' => 'Financeiro', 'href' => '/owner/financeiro.php', 'icon' => 'financeiro'],
            ['id' => 'relatorios', 'label' => 'Relatórios', 'href' => '/owner/relatorios.php', 'icon' => 'relatorios'],
            ['id' => 'logs', 'label' => 'Logs', 'icon' => 'logs', 'disabled' => true],
            ['id' => 'configuracoes', 'label' => 'Configurações', 'href' => '/owner/configuracoes.php', 'icon' => 'configuracoes'],
            ['id' => 'plano', 'label' => 'Meu Plano', 'href' => '/owner/assinatura.php', 'icon' => 'plano'],
            ['id' => 'indicacoes', 'label' => 'Indique e ganhe', 'icon' => 'indicacoes', 'disabled' => true],
        ],
    ];
    $appMenuGroups[] = [
        'label' => 'Ajuda',
        'items' => [
            ['id' => 'central-ajuda', 'label' => 'Central de Ajuda', 'icon' => 'ajuda', 'disabled' => true],
            ['id' => 'sugestoes', 'label' => 'Sugestões', 'icon' => 'sugestoes', 'disabled' => true],
        ],
    ];
} else {
    $appMenuGroups[] = [
        'label' => 'Conta',
        'items' => [
            ['id' => 'perfil', 'label' => 'Meu perfil', 'href' => '/profissional/perfil.php', 'icon' => 'perfil'],
        ],
    ];
}
?>
<header class="app-shell-header">
  <div class="app-shell-header__top">
    <div class="app-shell-header__brand-row">
      <a class="app-shell-brand" href="/owner/dashboard.php" aria-label="UPLY — início">
        <img class="app-shell-brand__logo" src="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/logo.png'), ENT_QUOTES, 'UTF-8') ?>" alt="UPLY">
      </a>
      <button class="app-shell-menu-toggle" type="button" aria-controls="appShellDrawer" aria-expanded="false" aria-label="Abrir menu">
        <svg class="app-shell-menu-toggle__open" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
        <svg class="app-shell-menu-toggle__close" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
      </button>
    </div>
    <?php if ($appCompanyName !== ''): ?>
      <div class="app-shell-company"><?= htmlspecialchars($appCompanyName, ENT_QUOTES, 'UTF-8') ?><?php if ($appCompanyCode !== ''): ?><small class="ml-2 font-mono opacity-70"><?= htmlspecialchars($appCompanyCode, ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?></div>
    <?php endif; ?>
  </div>
  <div class="app-shell-drawer" id="appShellDrawer">
    <a class="app-shell-brand app-shell-drawer__brand" href="/owner/dashboard.php" aria-label="UPLY — início">
      <img class="app-shell-brand__logo" src="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/logo.png'), ENT_QUOTES, 'UTF-8') ?>" alt="UPLY">
    </a>
    <nav class="app-shell-nav" aria-label="Navegação principal">
      <?php foreach ($appMenuGroups as $grupo): ?>
        <?php if ($grupo['label'] !== ''): ?>
          <span class="app-shell-nav__section"><?= htmlspecialchars($grupo['label'], ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
        <?php foreach ($grupo['items'] as $item): ?>
          <?php if (isset($item['children'])):
              $grupoAberto = ($item['open_on'] ?? '') === $appCurrentPage
                  || array_filter($item['children'], static fn(array $filho): bool => ($filho['id'] ?? '') === $appCurrentPage) !== [];
          ?>
            <details class="app-shell-nav__group"<?= $grupoAberto ? ' open' : '' ?>>
              <summary class="app-shell-nav__item">
                <svg class="app-shell-nav__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $appIcons[$item['icon']] ?></svg>
                <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
                <svg class="app-shell-nav__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
              </summary>
              <div class="app-shell-nav__children">
                <?php foreach ($item['children'] as $filho): ?>
                  <a href="<?= htmlspecialchars($filho['href'], ENT_QUOTES, 'UTF-8') ?>"<?= ($filho['id'] ?? '') === $appCurrentPage ? ' aria-current="page"' : '' ?>>
                    <?= htmlspecialchars($filho['label'], ENT_QUOTES, 'UTF-8') ?>
                  </a>
                <?php endforeach; ?>
              </div>
            </details>
          <?php elseif (!empty($item['disabled'])): ?>
            <button type="button" class="app-shell-nav__item is-unavailable" disabled aria-label="<?= htmlspecialchars($item['label'] . ' — indisponível nesta instalação', ENT_QUOTES, 'UTF-8') ?>" title="Este módulo não está disponível nesta instalação">
              <svg class="app-shell-nav__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $appIcons[$item['icon']] ?></svg>
              <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
              <svg class="app-shell-nav__lock" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
            </button>
          <?php else: ?>
            <a class="app-shell-nav__item" href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>"<?= $appCurrentPage === $item['id'] ? ' aria-current="page"' : '' ?>>
              <svg class="app-shell-nav__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $appIcons[$item['icon']] ?></svg>
              <span><?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?></span>
            </a>
          <?php endif; ?>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="app-shell-account">
      <span class="app-shell-account__avatar" aria-hidden="true"><?= htmlspecialchars(function_exists('mb_substr') ? mb_substr($appNome, 0, 1) : substr($appNome, 0, 1), ENT_QUOTES, 'UTF-8') ?></span>
      <span class="app-shell-account__name"><?= htmlspecialchars($appNome, ENT_QUOTES, 'UTF-8') ?><?php if ($appCodigo !== ''): ?><small class="block font-mono text-xs opacity-70">Código <?= htmlspecialchars($appCodigo, ENT_QUOTES, 'UTF-8') ?></small><?php endif; ?></span>
      <a href="/includes/logout.php">Sair</a>
    </div>
  </div>
</header>
<button class="app-shell-backdrop" type="button" aria-label="Fechar menu de navegação" hidden></button>
<script src="<?= htmlspecialchars(urlRecursoVersionado('/assets/js/app-shell.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
