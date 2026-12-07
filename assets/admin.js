(function () {
  'use strict';
  var cfg = window.IndexPilotAdmin || {};
  var toast = document.getElementById('ip-toast');

  function showToast(msg) {
    if (!toast) return;
    toast.textContent = msg;
    toast.classList.add('is-visible');
    setTimeout(function () { toast.classList.remove('is-visible'); }, 2600);
  }

  function postAjax(action, params, cb) {
    var body = new URLSearchParams(Object.assign({ action: action, nonce: cfg.nonce || '' }, params || {}));
    fetch(cfg.ajaxUrl || window.ajaxurl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(cb).catch(function () {
      showToast('Request failed.');
    });
  }

  document.querySelectorAll('.ip-tab').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = btn.getAttribute('data-tab');
      document.querySelectorAll('.ip-tab').forEach(function (t) { t.classList.toggle('is-active', t === btn); });
      document.querySelectorAll('.ip-pane').forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-pane') === target); });
    });
  });

  function bindForm(id, action, reloadOnOk) {
    var form = document.getElementById(id);
    if (!form) return;
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(form);
      var obj = {};
      fd.forEach(function (v, k) { obj[k] = v; });
      postAjax(action, obj, function (res) {
        showToast((res && res.data && res.data.message) || 'Updated');
        if (reloadOnOk && res && res.success) setTimeout(function () { window.location.reload(); }, 500);
      });
    });
  }

  bindForm('ip-push-form', 'indexpilot_submit_urls', true);
  bindForm('ip-gone-form', 'indexpilot_save_gone', true);
  bindForm('ip-settings-form', 'indexpilot_save_settings', false);

  function runSitemapProbe() {
    var input = document.getElementById('ip-sitemap-input');
    var out = document.getElementById('ip-sitemap-out');
    if (!input || !out) return;
    out.textContent = 'Probing sitemap...';
    postAjax('indexpilot_audit_sitemap', { sitemap_url: input.value.trim() }, function (res) {
      if (res && res.success && res.data) {
        out.textContent = 'URL: ' + res.data.url + '\nHTTP Status: ' + res.data.status + '\nEntries Found: ' + res.data.found + '\n\nSample <loc> URLs:\n' + (res.data.samples || []).join('\n');
        showToast(res.data.message || 'Done');
      } else {
        out.textContent = 'Error probing sitemap.';
      }
    });
  }

  var probeBtn = document.getElementById('ip-run-sitemap-btn');
  if (probeBtn) probeBtn.addEventListener('click', runSitemapProbe);

  var heroAudit = document.getElementById('ip-audit-sitemap-btn');
  if (heroAudit) {
    heroAudit.addEventListener('click', function () {
      var tabBtn = document.querySelector('.ip-tab[data-tab="sitemap"]');
      if (tabBtn) tabBtn.click();
      runSitemapProbe();
    });
  }
})();
