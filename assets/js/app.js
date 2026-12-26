// WebsiteFull CMS — interaksi tampilan publik
(function () {
  // Mode gelap / terang (tersimpan di browser pengunjung)
  var saved = localStorage.getItem('wf-theme');
  if (saved) document.documentElement.setAttribute('data-theme', saved);
  var toggle = document.getElementById('themeToggle');
  if (toggle) {
    var syncIcon = function () {
      toggle.textContent =
        document.documentElement.getAttribute('data-theme') === 'dark' ? '☀️' : '🌙';
    };
    syncIcon();
    toggle.addEventListener('click', function () {
      var next =
        document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      document.documentElement.setAttribute('data-theme', next);
      localStorage.setItem('wf-theme', next);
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
