/* NSWebhook portal — toasts, sorting, filtering, export */
(function () {
  'use strict';

  // ----- Toast notifications ------------------------------------------------
  var TOAST_MS = 6000;

  function dismissToast(toast) {
    if (!toast || toast.dataset.hiding === '1') { return; }
    toast.dataset.hiding = '1';
    toast.classList.add('hiding');
    setTimeout(function () { toast.remove(); }, 350);
  }

  function showToast(message, type) {
    var container = document.querySelector('[data-toasts]');
    if (!container) {
      container = document.createElement('div');
      container.className = 'toasts';
      container.setAttribute('data-toasts', '');
      document.body.appendChild(container);
    }
    var toast = document.createElement('div');
    toast.className = 'toast toast-' + (type === 'error' ? 'error' : 'success');
    toast.setAttribute('data-toast', '');
    toast.setAttribute('role', 'status');

    var msg = document.createElement('span');
    msg.className = 'toast-msg';
    msg.textContent = message;

    var close = document.createElement('button');
    close.type = 'button';
    close.className = 'toast-close';
    close.setAttribute('data-toast-close', '');
    close.setAttribute('aria-label', 'Dismiss');
    close.innerHTML = '&times;';
    close.addEventListener('click', function () { dismissToast(toast); });

    toast.appendChild(msg);
    toast.appendChild(close);
    container.appendChild(toast);
    // .toast starts at opacity:0 — the visible state comes from .toast-in
    // (server-rendered flash toasts get it in initToasts; add it here too or
    // client-side toasts are invisible).
    if (window.requestAnimationFrame) {
      window.requestAnimationFrame(function () { toast.classList.add('toast-in'); });
    } else {
      toast.classList.add('toast-in');
    }
    setTimeout(function () { dismissToast(toast); }, TOAST_MS);

    return toast;
  }

  window.toast = showToast;

  function initToasts() {
    document.querySelectorAll('[data-toast]').forEach(function (toast) {
      var container = document.querySelector('[data-toasts]');
      if (container && toast.parentElement !== container) {
        container.appendChild(toast);
      }
      toast.classList.add('toast-in');
      toast.addEventListener('click', function (event) {
        if (event.target.closest('[data-toast-close]')) { dismissToast(toast); }
      });
      setTimeout(function () { dismissToast(toast); }, TOAST_MS);
    });
  }

  // ----- Field tooltips (docs payload lines) --------------------------------
  function initTooltips() {
    var tip = null;

    function hide() {
      if (tip) { tip.remove(); tip = null; }
    }

    document.addEventListener('mouseover', function (event) {
      var line = event.target.closest ? event.target.closest('[data-tip]') : null;
      if (!line) { return; }
      hide();

      tip = document.createElement('div');
      tip.className = 'floating-tip';
      tip.textContent = line.getAttribute('data-tip') || '';
      document.body.appendChild(tip);

      var rect = line.getBoundingClientRect();
      var top = rect.bottom + 6;
      if (top + tip.offsetHeight > window.innerHeight - 8) {
        top = rect.top - tip.offsetHeight - 6;
      }
      var left = Math.max(8, Math.min(rect.left + 20, window.innerWidth - tip.offsetWidth - 8));
      tip.style.top = Math.max(8, top) + 'px';
      tip.style.left = left + 'px';
    });

    document.addEventListener('mouseout', function (event) {
      if (event.target.closest && event.target.closest('[data-tip]')) { hide(); }
    });
    window.addEventListener('scroll', hide, true);
  }

  // ----- Dark mode toggle ---------------------------------------------------
  function initTheme() {
    document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
      button.addEventListener('click', function () {
        var current = document.documentElement.getAttribute('data-theme');
        var next = current === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        try { localStorage.setItem('theme', next); } catch (e) { /* private mode */ }
      });
    });
  }

  // ----- Destructive action confirmation ------------------------------------
  function initConfirm() {
    document.querySelectorAll('form[data-confirm]:not([data-ajax-delete])').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        var message = form.getAttribute('data-confirm') || 'Are you sure?';
        if (!window.confirm(message)) {
          event.preventDefault();
        }
      });
    });
  }

  // ----- In-table delete (no page reload) -----------------------------------
  function bumpStat(name) {
    var el = document.querySelector('[data-stat="' + name + '"]');
    if (!el) { return; }
    var value = parseInt(el.textContent, 10);
    el.textContent = String(Math.max(0, (isNaN(value) ? 1 : value) - 1));
    if (name === 'total') {
      var count = document.querySelector('[data-stat-count]');
      if (count) { count.textContent = el.textContent; }
    }
  }

  function showEmptyStateIfDone(table) {
    if (!table || !table.tBodies[0] || table.tBodies[0].rows.length > 0) { return; }
    var wrap = table.closest('.table-wrap');
    if (wrap) { wrap.hidden = true; }
    var empty = document.querySelector('[data-empty-state]');
    if (empty) { empty.hidden = false; }
    var filtered = document.querySelector('[data-filter-empty]');
    if (filtered) { filtered.hidden = true; }
  }

  function initAjaxDelete() {
    document.querySelectorAll('form[data-ajax-delete]').forEach(function (form) {
      form.addEventListener('submit', function (event) {
        event.preventDefault();

        var message = form.getAttribute('data-confirm') || 'Are you sure?';
        if (!window.confirm(message)) { return; }

        var row = form.closest('tr');
        var status = row ? row.getAttribute('data-status') : null;
        var button = form.querySelector('button[type="submit"]');
        if (button) { button.disabled = true; }

        fetch(form.action, {
          method: 'POST',
          body: new FormData(form),
          headers: { 'X-Requested-With': 'XMLHttpRequest' },
          credentials: 'same-origin'
        })
          .then(function (response) {
            return response.json().catch(function () { return null; });
          })
          .then(function (data) {
            if (data && data.ok) {
              if (data.approval) {
                // Filed for approval — the subscription still exists, so the
                // row stays; a Super User will action the request.
                showToast((data && data.message) || 'Submitted for approval.', 'success');
                if (button) { button.disabled = false; }
                return;
              }
              if (row) { row.remove(); }
              bumpStat('total');
              if (status) { bumpStat(status); }
              showEmptyStateIfDone(table());
              showToast((data && data.message) || 'Subscription deleted.', 'success');
            } else {
              if (button) { button.disabled = false; }
              showToast(
                (data && data.message) || 'Could not delete the subscription. Please try again.',
                'error'
              );
            }
          })
          .catch(function () {
            if (button) { button.disabled = false; }
            showToast('Could not delete the subscription. Check your connection and try again.', 'error');
          });
      });
    });

    function table() {
      return document.querySelector('table[data-sortable]');
    }
  }

  // ----- Copy-to-clipboard buttons ------------------------------------------
  function initCopy() {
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
  }

  // ----- Table: search + status filter (stats cards) ------------------------
  function initTableFilters() {
    var filterInput = document.querySelector('[data-filter]');
    var table = document.querySelector('table[data-sortable]');
    if (!table) { return; }

    var rows = Array.prototype.slice.call(table.tBodies[0].rows);
    var emptyFiltered = document.querySelector('[data-filter-empty]');
    var statButtons = Array.prototype.slice.call(document.querySelectorAll('[data-status-filter]'));
    var statusFilter = null; // null = all

    function apply() {
      var query = filterInput ? filterInput.value.trim().toLowerCase() : '';
      var visible = 0;

      rows.forEach(function (row) {
        var matchesQuery = query === '' || row.textContent.toLowerCase().indexOf(query) !== -1;
        var matchesStatus = statusFilter === null || row.getAttribute('data-status') === statusFilter;
        var show = matchesQuery && matchesStatus;
        row.style.display = show ? '' : 'none';
        if (show) { visible++; }
      });

      if (emptyFiltered) {
        emptyFiltered.hidden = visible !== 0;
      }
      if (filterInput) {
        filterInput.classList.toggle('has-filter', query !== '' || statusFilter !== null);
      }
    }

    if (filterInput) {
      filterInput.addEventListener('input', apply);
    }

    statButtons.forEach(function (button) {
      button.addEventListener('click', function () {
        var value = button.getAttribute('data-status-filter');
        // Clicking Total (or the active card again) clears the filter.
        statusFilter = (value === '' || statusFilter === value) ? null : value;
        statButtons.forEach(function (other) {
          var active = statusFilter !== null && other.getAttribute('data-status-filter') === statusFilter;
          other.classList.toggle('is-active', active);
        });
        if (statusFilter === null) {
          var total = document.querySelector('[data-status-filter=""]');
          if (total) { total.classList.add('is-active'); }
        }
        apply();
      });
    });

    var clear = document.querySelector('[data-clear-filters]');
    if (clear) {
      clear.addEventListener('click', function () {
        statusFilter = null;
        if (filterInput) { filterInput.value = ''; }
        statButtons.forEach(function (b) {
          b.classList.toggle('is-active', b.getAttribute('data-status-filter') === '');
        });
        apply();
      });
    }

    apply();
  }

  // ----- Table sorting -------------------------------------------------------
  function initSorting() {
    document.querySelectorAll('table[data-sortable]').forEach(function (table) {
      var tbody = table.tBodies[0];
      if (!tbody) { return; }

      table.querySelectorAll('th[data-sort]').forEach(function (th, index) {
        th.setAttribute('title', 'Click to sort');
        th.addEventListener('click', function () {
          var direction = th.getAttribute('data-sort-dir') === 'asc' ? 'desc' : 'asc';
          table.querySelectorAll('th[data-sort]').forEach(function (other) {
            other.removeAttribute('data-sort-dir');
            other.removeAttribute('aria-sort');
          });
          th.setAttribute('data-sort-dir', direction);
          th.setAttribute('aria-sort', direction === 'asc' ? 'ascending' : 'descending');

          var type = th.getAttribute('data-sort') || 'text';
          var cellValue = function (row) {
            var cell = row.cells[index];
            if (!cell) { return null; }
            var raw = (cell.getAttribute('data-sort-value') || cell.textContent || '').trim();
            if (raw === '' || raw === '—' || raw === '-') { return null; }
            if (type === 'num' || type === 'rank') {
              var num = parseFloat(raw.replace(/[^0-9.\-]/g, ''));
              return isNaN(num) ? null : num;
            }
            return raw.toLowerCase();
          };

          var sorted = Array.prototype.slice.call(tbody.rows).sort(function (a, b) {
            var av = cellValue(a);
            var bv = cellValue(b);
            if (av === null && bv === null) { return 0; }
            if (av === null) { return 1; }   // empties always last
            if (bv === null) { return -1; }
            var result = av < bv ? -1 : (av > bv ? 1 : 0);
            return direction === 'asc' ? result : -result;
          });

          sorted.forEach(function (row) { tbody.appendChild(row); });
        });
      });
    });
  }

  // ----- Export to Excel (visible rows only) ---------------------------------
  function initExport() {
    var button = document.querySelector('[data-export]');
    if (!button) { return; }

    button.addEventListener('click', function () {
      var table = document.querySelector('table[data-sortable]');
      if (!table || !table.tBodies[0]) {
        showToast('Nothing to export — there are no rows to export.', 'error');
        return;
      }

      var headerCells = Array.prototype.slice.call(table.tHead.rows[0].cells)
        .filter(function (th) { return th.getAttribute('data-export') !== 'no'; });
      var headerIndexes = headerCells.map(function (th) {
        return Array.prototype.indexOf.call(th.parentElement.cells, th);
      });

      var rows = Array.prototype.slice.call(table.tBodies[0].rows)
        .filter(function (row) { return row.style.display !== 'none'; });

      if (rows.length === 0) {
        showToast('Nothing to export — no rows match the current filter.', 'error');
        return;
      }

      var esc = function (value) {
        return String(value)
          .replace(/&/g, '&amp;')
          .replace(/</g, '&lt;')
          .replace(/>/g, '&gt;');
      };

      var html = '<table border="1"><thead><tr>';
      headerCells.forEach(function (th) {
        html += '<th>' + esc(th.textContent.trim()) + '</th>';
      });
      html += '</tr></thead><tbody>';
      rows.forEach(function (row) {
        html += '<tr>';
        headerIndexes.forEach(function (i) {
          var cell = row.cells[i];
          // Actions column excluded above; strip nested form controls' noise.
          var text = cell ? cell.textContent.replace(/\s+/g, ' ').trim() : '';
          html += '<td>' + esc(text) + '</td>';
        });
        html += '</tr>';
      });
      html += '</tbody></table>';

      var blob = new Blob(['\ufeff' + html], { type: 'application/vnd.ms-excel;charset=utf-8' });
      var link = document.createElement('a');
      var stamp = new Date().toISOString().slice(0, 10);
      link.href = URL.createObjectURL(blob);
      link.download = 'subscriptions-' + stamp + '.xls';
      document.body.appendChild(link);
      link.click();
      setTimeout(function () {
        URL.revokeObjectURL(link.href);
        link.remove();
      }, 1000);

      showToast('Exported ' + rows.length + ' row' + (rows.length === 1 ? '' : 's') + ' to Excel.', 'success');
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    initToasts();
    initTheme();
    initConfirm();
    initCopy();
    initTooltips();
    initTableFilters();
    initSorting();
    initExport();
    initAjaxDelete();
    initApprovalNotice();
  });

  function initApprovalNotice() {
    var backdrop = document.querySelector('[data-approval-notice]');
    if (!backdrop) { return; }

    var user = backdrop.getAttribute('data-user') || '';
    var key = 'nswebhook-approval-notice:' + user;
    var now = new Date();
    var stamp = now.getFullYear() + '-'
      + String(now.getMonth() + 1).padStart(2, '0') + '-'
      + String(now.getDate()).padStart(2, '0');

    var dismissed = null;
    try {
      dismissed = window.localStorage.getItem(key);
    } catch (e) { /* storage unavailable — show the notice */ }

    if (dismissed !== stamp) {
      backdrop.hidden = false;
    }

    var todayBtn = backdrop.querySelector('[data-notice-today]');
    if (todayBtn) {
      todayBtn.addEventListener('click', function () {
        try {
          window.localStorage.setItem(key, stamp);
        } catch (e) { /* ignore */ }
        backdrop.hidden = true;
      });
    }

    var closeBtn = backdrop.querySelector('[data-notice-close]');
    if (closeBtn) {
      closeBtn.addEventListener('click', function () {
        backdrop.hidden = true;
      });
    }
  }
})();
