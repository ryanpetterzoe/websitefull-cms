// WebsiteFull CMS — interaksi tampilan publik (Tailwind CSS v4, dark/light)
(function () {
  // Mode gelap / terang berbasis class .dark (tersimpan di browser pengunjung)
  var toggle = document.getElementById('themeToggle');
  if (toggle) {
    var syncIcon = function () {
      toggle.textContent =
        document.documentElement.classList.contains('dark') ? '☀️' : '🌙';
      toggle.setAttribute(
        'aria-label',
        document.documentElement.classList.contains('dark')
          ? 'Beralih ke mode terang'
          : 'Beralih ke mode gelap'
      );
    };
    syncIcon();
    toggle.addEventListener('click', function () {
      var dark = document.documentElement.classList.toggle('dark');
      localStorage.setItem('wf-theme', dark ? 'dark' : 'light');
      syncIcon();
    });
  }

  // Menu navigasi di layar kecil
  var navToggle = document.getElementById('navToggle');
  var navMenu = document.getElementById('navMenu');
  if (navToggle && navMenu) {
    navToggle.addEventListener('click', function () {
      navMenu.classList.toggle('open');
    });
  }

  // Tombol salin tautan artikel
  document.querySelectorAll('[data-copy-link]').forEach(function (button) {
    button.addEventListener('click', function () {
      var url = button.getAttribute('data-copy-link');
      if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(function () {
          button.textContent = 'Tautan disalin ✓';
          setTimeout(function () { button.textContent = 'Salin Tautan'; }, 2000);
        });
      }
    });
  });
})();
