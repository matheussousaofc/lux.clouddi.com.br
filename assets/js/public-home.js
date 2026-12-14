const mobileNavigation = document.querySelector('.mobile-menu');

if (mobileNavigation) {
  mobileNavigation.querySelectorAll('nav a').forEach((link) => {
    link.addEventListener('click', () => {
      mobileNavigation.open = false;
    });
  });
}
