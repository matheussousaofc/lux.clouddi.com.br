<?php
require_once __DIR__ . '/includes/assets.php';
header('Cache-Control: no-cache');
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#f5fafc">
  <meta name="description" content="UPLY reúne agenda, serviços, equipe e financeiro para negócios que trabalham com hora marcada.">
  <title>UPLY — Gestão para negócios com hora marcada</title>
  <link rel="icon" type="image/png" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/favicon.png'), ENT_QUOTES, 'UTF-8') ?>">
  <link rel="stylesheet" href="<?= htmlspecialchars(urlRecursoVersionado('/assets/css/public-home.css'), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="home-page">
  <header class="site-header">
    <div class="page-container header-content">
      <a class="brand" href="/" aria-label="UPLY — página inicial">
        <img src="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/logo.png'), ENT_QUOTES, 'UTF-8') ?>" alt="UPLY" width="300" height="75">
      </a>

      <nav class="desktop-nav" aria-label="Navegação principal">
        <a href="#recursos">Recursos</a>
        <a href="#como-funciona">Como funciona</a>
        <a href="#acesso">Acesso</a>
        <a href="/profissional/login.php">Profissionais</a>
      </nav>

      <div class="header-actions">
        <a class="header-login" href="/owner/login.php">Entrar</a>
        <a class="button button-small button-primary" href="/owner/cadastro.php">Criar conta</a>
      </div>

      <details class="mobile-menu">
        <summary aria-controls="mobile-navigation">
          <span>Menu</span>
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <path d="M4 7h16M4 12h16M4 17h16" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
          </svg>
        </summary>
        <nav id="mobile-navigation" aria-label="Navegação móvel">
          <a href="#recursos">Recursos</a>
          <a href="#como-funciona">Como funciona</a>
          <a href="#acesso">Acesso</a>
          <a href="/owner/login.php">Entrar na plataforma</a>
          <a href="/profissional/login.php">Acesso profissional</a>
          <a class="mobile-menu-cta" href="/owner/cadastro.php">Criar conta</a>
        </nav>
      </details>
    </div>
  </header>

  <main>
    <section class="hero page-container" aria-labelledby="hero-title">
      <div class="hero-copy">
        <p class="eyebrow"><span aria-hidden="true"></span> Gestão para negócios com hora marcada</p>
        <h1 id="hero-title">Sua rotina merece uma agenda à altura.</h1>
        <p class="hero-description">
          Organize agendamentos, serviços, equipe e financeiro da sua empresa em um só sistema.
        </p>
        <div class="hero-actions">
          <a class="button button-primary" href="/owner/cadastro.php">
            Criar minha conta
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
              <path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
          </a>
          <a class="button button-secondary" href="#recursos">Conhecer o sistema</a>
        </div>
        <p class="access-note">
          Novas empresas passam por liberação manual do administrador antes de ter acesso completo.
        </p>
        <div class="hero-capabilities" aria-label="Áreas do sistema">
          <span><b aria-hidden="true">01</b> Agenda</span>
          <span><b aria-hidden="true">02</b> Equipe e serviços</span>
          <span><b aria-hidden="true">03</b> Financeiro</span>
        </div>
      </div>

      <div class="hero-art" role="img" aria-label="Prévia ilustrativa da agenda e das áreas do sistema UPLY">
        <div class="art-orbit art-orbit-one"></div>
        <div class="art-orbit art-orbit-two"></div>
        <div class="preview-card">
          <div class="preview-sidebar" aria-hidden="true">
            <span class="preview-mark">u</span>
            <span class="sidebar-icon is-active">
              <svg viewBox="0 0 24 24" fill="none"><path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>
            </span>
            <span class="sidebar-icon">
              <svg viewBox="0 0 24 24" fill="none"><path d="M7 3v3m10-3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <span class="sidebar-icon">
              <svg viewBox="0 0 24 24" fill="none"><path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20m6-8a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm6-6h4m-2-2v4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
            </span>
            <span class="sidebar-icon">
              <svg viewBox="0 0 24 24" fill="none"><path d="M4 19V5m0 14h16M8 15l3-4 3 2 5-6" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
          </div>

          <div class="preview-main" aria-hidden="true">
            <div class="preview-topbar">
              <span>UPLY <i>/</i> PAINEL</span>
              <span class="preview-avatar">U</span>
            </div>
            <div class="preview-heading">
              <div>
                <span class="preview-overline">VISÃO DA AGENDA</span>
                <strong>Organize seu dia</strong>
              </div>
              <span class="preview-view">Calendário <b>⌄</b></span>
            </div>

            <div class="preview-summary">
              <div class="summary-tile">
                <span class="summary-icon summary-icon-teal">
                  <svg viewBox="0 0 24 24" fill="none"><path d="M7 3v3m10-3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                </span>
                <span><small>Agenda</small><b>Atendimentos</b></span>
              </div>
              <div class="summary-tile">
                <span class="summary-icon summary-icon-blue">
                  <svg viewBox="0 0 24 24" fill="none"><path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20m6-8a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm6-6h4m-2-2v4" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
                </span>
                <span><small>Equipe</small><b>Profissionais</b></span>
              </div>
            </div>

            <div class="calendar-preview">
              <div class="calendar-title">
                <span>Agenda</span>
                <span class="calendar-legend"><i></i> Horários</span>
              </div>
              <div class="calendar-row">
                <span class="calendar-time">Manhã</span>
                <span class="calendar-slot slot-teal">Atendimento</span>
              </div>
              <div class="calendar-row">
                <span class="calendar-time">Tarde</span>
                <span class="calendar-slot slot-blue">Atendimento</span>
              </div>
              <div class="calendar-row">
                <span class="calendar-time">Agenda</span>
                <span class="calendar-slot slot-empty">Horários disponíveis</span>
              </div>
            </div>
            <span class="preview-caption">Prévia ilustrativa do sistema</span>
          </div>
        </div>
        <div class="floating-note">
          <span class="floating-note-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><path d="m5 12 4 4L19 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </span>
          <span><b>Mais visão da rotina</b><small>Agenda, equipe e gestão</small></span>
        </div>
        <span class="art-spark art-spark-one" aria-hidden="true">✳</span>
        <span class="art-spark art-spark-two" aria-hidden="true">✳</span>
      </div>
    </section>

    <section class="resource-section" id="recursos" aria-labelledby="resources-title">
      <div class="page-container">
        <div class="section-heading">
          <p class="eyebrow"><span aria-hidden="true"></span> Um sistema, várias rotinas</p>
          <h2 id="resources-title">O essencial para manter seu negócio em movimento.</h2>
          <p>Tenha as principais informações da operação reunidas e acompanhe o trabalho com mais clareza.</p>
        </div>

        <div class="resource-grid">
          <article class="resource-card">
            <span class="resource-icon icon-calendar" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none"><path d="M7 3v3m10-3v3M4 9h16M5 5h14a1 1 0 0 1 1 1v13H4V6a1 1 0 0 1 1-1Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <h3>Agenda de atendimentos</h3>
            <p>Consulte os agendamentos e organize os horários da empresa e dos profissionais.</p>
            <span class="card-index">01</span>
          </article>
          <article class="resource-card">
            <span class="resource-icon icon-team" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none"><path d="M16 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-5A3.5 3.5 0 0 0 4 18.5V20m6-8a4 4 0 1 0 0-8 4 4 0 0 0 0 8Zm6-6h4m-2-2v4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
            </span>
            <h3>Equipe e serviços</h3>
            <p>Cadastre seus serviços, profissionais e as informações usadas na rotina de atendimento.</p>
            <span class="card-index">02</span>
          </article>
          <article class="resource-card">
            <span class="resource-icon icon-clients" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none"><path d="M20 20v-1.5a4.5 4.5 0 0 0-4.5-4.5h-7A4.5 4.5 0 0 0 4 18.5V20m8-9a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
            </span>
            <h3>Cadastro de clientes</h3>
            <p>Mantenha os dados dos clientes organizados para os atendimentos.</p>
            <span class="card-index">03</span>
          </article>
          <article class="resource-card">
            <span class="resource-icon icon-finance" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none"><path d="M4 19V5m0 14h16M8 15l3-4 3 2 5-6m-4 0h4v4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </span>
            <h3>Financeiro e relatórios</h3>
            <p>Registre recebimentos e consulte informações do caixa e relatórios da operação.</p>
            <span class="card-index">04</span>
          </article>
        </div>
      </div>
    </section>

    <section class="workflow-section page-container" id="como-funciona" aria-labelledby="workflow-title">
      <div class="workflow-intro">
        <p class="eyebrow"><span aria-hidden="true"></span> Comece pela sua operação</p>
        <h2 id="workflow-title">Da configuração ao acompanhamento, no seu ritmo.</h2>
        <p>O UPLY reúne os cadastros e ferramentas usados para organizar os atendimentos da empresa.</p>
        <a class="text-link" href="/owner/cadastro.php">
          Iniciar cadastro
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </a>
      </div>

      <div class="workflow-list">
        <article class="workflow-step">
          <span class="step-number">01</span>
          <div><h3>Crie sua conta</h3><p>Informe seus dados para criar o acesso de proprietário.</p></div>
        </article>
        <article class="workflow-step">
          <span class="step-number">02</span>
          <div><h3>Cadastre sua empresa</h3><p>Adicione os dados da empresa e configure os cadastros usados na operação.</p></div>
        </article>
        <article class="workflow-step">
          <span class="step-number">03</span>
          <div><h3>Acompanhe sua rotina</h3><p>Use a agenda e as ferramentas de gestão para acompanhar os atendimentos.</p></div>
        </article>
        <aside class="approval-note">
          <span aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><path d="M12 8v4m0 4h.01M10.3 4.7 2.8 18a1.5 1.5 0 0 0 1.3 2.2h15.8a1.5 1.5 0 0 0 1.3-2.2l-7.5-13.3a1.5 1.5 0 0 0-2.6 0Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </span>
          <p><b>Sobre a ativação:</b> após o cadastro da empresa, o acesso completo depende da liberação manual pelo administrador.</p>
        </aside>
      </div>
    </section>

    <section class="closing-section" id="acesso" aria-labelledby="closing-title">
      <div class="page-container closing-card">
        <div>
          <p class="eyebrow eyebrow-light"><span aria-hidden="true"></span> UPLY</p>
          <h2 id="closing-title">Organize o próximo passo do seu negócio.</h2>
          <p>Crie seu acesso ou entre na plataforma para continuar.</p>
        </div>
        <div class="closing-actions">
          <a class="button button-light" href="/owner/cadastro.php">
            Criar minha conta
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </a>
          <a class="closing-login" href="/owner/login.php">Já tenho acesso</a>
        </div>
        <span class="closing-decoration" aria-hidden="true">u</span>
      </div>
    </section>
  </main>

  <footer class="site-footer">
    <div class="page-container footer-content">
      <div class="footer-brand">
        <a class="brand" href="/" aria-label="UPLY — página inicial">
          <img src="<?= htmlspecialchars(urlRecursoVersionado('/assets/img/logo.png'), ENT_QUOTES, 'UTF-8') ?>" alt="UPLY" width="300" height="75" loading="lazy">
        </a>
        <p>Gestão para negócios com hora marcada.</p>
      </div>
      <nav class="footer-links" aria-label="Links do rodapé">
        <a href="#recursos">Recursos</a>
        <a href="#como-funciona">Como funciona</a>
        <a href="/owner/login.php">Acesso da empresa</a>
        <a href="/profissional/login.php">Acesso profissional</a>
      </nav>
      <p class="copyright">&copy; 2026 UPLY. Todos os direitos reservados.</p>
    </div>
  </footer>
  <script src="<?= htmlspecialchars(urlRecursoVersionado('/assets/js/public-home.js'), ENT_QUOTES, 'UTF-8') ?>" defer></script>
</body>
</html>
