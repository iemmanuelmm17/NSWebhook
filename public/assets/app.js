/* NSWebhook portal — progressive enhancement */
(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    // ----- Dark mode toggle -------------------------------------------------
    document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
      button.addEventListener('click', function () {
        var current = document.documentElement.getAttribute('data-theme');
        var next = current === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        try { localStorage.setItem('theme', next); } catch (e) { /* private mode */ }
      });
    });

    // ----- Destructive action confirmation ---------------------------------
    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        var message = form.getAttribute('data-confirm') || 'Are you sure?';
        if (!window.confirm(message)) {
          event.preventDefault();
        }
      });
    });

    // ----- Copy-to-clipboard buttons ---------------------------------------
    document.querySelectorAll('[data-copy]').forEach(function (button) {
      button.addEventListener('click', function () {
        var value = button.getAttribute('data-copy') || '';
        var done = function () {
          var original = button.textContent;
          button.textContent = 'Copied!';
          button.disabled = true;
          setTimeout(function () {
            button.textContent = original;
            button.disabled = false;
          }, 1200);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(value).then(done, function () {});
        } else {
          var area = document.createElement('textarea');
          area.value = value;
          document.body.appendChild(area);
          area.select();
          try { document.execCommand('copy'); done(); } catch (e) {}
          document.body.removeChild(area);
        }
      });
    });

    // ----- Client-side list filter -----------------------------------------
    var filterInput = document.querySelector('[data-filter]');
    if (filterInput) {
      var rows = Array.prototype.slice.call(document.querySelectorAll('[data-filter-row]'));
      var emptyFiltered = document.querySelector('[data-filter-empty]');
      var emptyAll = document.querySelector('.table-card .empty:not(.empty-filtered)');

      filterInput.addEventListener('input', function () {
        var query = filterInput.value.trim().toLowerCase();
        var visible = 0;

        rows.forEach(function (row) {
          var match = query === '' || row.textContent.toLowerCase().indexOf(query) !== -1;
          row.style.display = match ? '' : 'none';
          if (match) { visible++; }
        });

        if (emptyFiltered) {
          emptyFiltered.hidden = !(query !== '' && visible === 0);
        }
        if (emptyAll) {
          emptyAll.style.display = query === '' ? '' : 'none';
        }
      });
    }

    // ----- Dismissible flash messages --------------------------------------
    document.querySelectorAll('[data-dismiss]').forEach(function (button) {
      button.addEventListener('click', function () {
        var flash = button.closest('.flash');
        if (flash) { flash.remove(); }
      });
    });
  });
})();
