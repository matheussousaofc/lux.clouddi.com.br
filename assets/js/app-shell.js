(() => {
  const header = document.querySelector('.app-shell-header');
  const toggle = header && header.querySelector('.app-shell-menu-toggle');
  const drawer = document.getElementById('appShellDrawer');
  const backdrop = document.querySelector('.app-shell-backdrop');

  if (!header || !toggle || !drawer || !backdrop) {
    return;
  }

  const setMenuOpen = (isOpen, restoreFocus) => {
    header.classList.toggle('is-open', isOpen);
    toggle.setAttribute('aria-expanded', String(isOpen));
    toggle.setAttribute('aria-label', isOpen ? 'Fechar menu' : 'Abrir menu');
    backdrop.hidden = !isOpen;
    document.body.classList.toggle('app-shell-menu-open', isOpen);

    if (isOpen) {
      const firstLink = drawer.querySelector('a');
      if (firstLink) {
        firstLink.focus();
      }
    } else if (restoreFocus) {
      toggle.focus();
    }
  };

  toggle.addEventListener('click', () => {
    setMenuOpen(toggle.getAttribute('aria-expanded') !== 'true', false);
  });
  backdrop.addEventListener('click', () => setMenuOpen(false, true));
  drawer.addEventListener('click', (event) => {
    if (event.target.closest('a')) {
      setMenuOpen(false, false);
    }
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
      setMenuOpen(false, true);
      return;
    }

    if (event.key === 'Tab' && toggle.getAttribute('aria-expanded') === 'true') {
      const focusable = [toggle, ...drawer.querySelectorAll('a[href]')];
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      const active = document.activeElement;

      if (!focusable.includes(active)) {
        event.preventDefault();
        (event.shiftKey ? last : first).focus();
      } else if (event.shiftKey && active === first) {
        event.preventDefault();
        last.focus();
      } else if (!event.shiftKey && active === last) {
        event.preventDefault();
        first.focus();
      }
    }
  });
  window.addEventListener('resize', () => {
    if (window.innerWidth > 1023 && toggle.getAttribute('aria-expanded') === 'true') {
      setMenuOpen(false, false);
    }
  });
})();
