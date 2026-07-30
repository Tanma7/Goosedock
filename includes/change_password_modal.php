<?php /* Change Password Modal — shared across admin, agency, vendor profile pages. Include once per page before </body>. */ ?>
<style>
.cp-backdrop{
  display:none;position:fixed;inset:0;z-index:9200;
  align-items:center;justify-content:center;
  background:rgba(26,20,20,.54);
  backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);
  padding:16px;
}
.cp-backdrop.cp-open{display:flex;animation:cpFadeIn .18s ease both}
@keyframes cpFadeIn{from{opacity:0}to{opacity:1}}
.cp-box{
  background:#FAF9F5;
  border:1px solid rgba(44,106,84,.18);
  border-top:3px solid #2c6a54;
  width:100%;max-width:420px;
  box-shadow:0 24px 60px rgba(26,20,20,.22),0 8px 24px rgba(26,20,20,.1);
  animation:cpSlide .22s cubic-bezier(.4,0,.2,1) both;
}
@keyframes cpSlide{from{transform:translateY(16px);opacity:.5}to{transform:none;opacity:1}}
.cp-head{
  display:flex;align-items:center;justify-content:space-between;
  padding:16px 20px 14px;
  border-bottom:1px solid rgba(44,106,84,.1);
}
.cp-title{
  display:flex;align-items:center;gap:8px;
  font-family:'Plus Jakarta Sans',sans-serif;
  font-size:.94rem;font-weight:900;color:#1a1414;letter-spacing:-.25px;
}
.cp-title i{width:16px;height:16px;color:#2c6a54;flex-shrink:0}
.cp-close-btn{
  width:28px;height:28px;display:flex;align-items:center;justify-content:center;
  background:transparent;border:1px solid rgba(26,20,20,.14);cursor:pointer;
  color:rgba(26,20,20,.45);font-size:.9rem;line-height:1;
  transition:background .14s,color .14s,border-color .14s;
}
.cp-close-btn:hover{background:rgba(192,101,74,.07);border-color:#c0654a;color:#c0654a}
.cp-close-btn i{width:13px;height:13px}
.cp-body{padding:18px 20px;display:flex;flex-direction:column;gap:14px}
.cp-fld{display:flex;flex-direction:column;gap:5px}
.cp-fld label{
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.68rem;font-weight:800;
  color:rgba(26,20,20,.65);letter-spacing:.7px;text-transform:uppercase;
}
.cp-fld label span{color:#c0654a;margin-left:1px}
.cp-inp-wrap{position:relative;display:flex}
.cp-inp-wrap input{
  flex:1;padding:10px 40px 10px 12px;
  background:#fff;border:1.5px solid rgba(26,20,20,.14);
  font-family:'Inter',sans-serif;font-size:.85rem;color:#1a1414;
  outline:none;transition:border-color .15s,box-shadow .15s;
}
.cp-inp-wrap input::placeholder{color:rgba(26,20,20,.3)}
.cp-inp-wrap input:focus{border-color:#2c6a54;box-shadow:0 0 0 3px rgba(44,106,84,.09)}
.cp-inp-wrap input.cp-err{border-color:#dc2626;box-shadow:0 0 0 3px rgba(220,38,38,.09)}
.cp-eye{
  position:absolute;right:0;top:0;bottom:0;width:38px;
  display:flex;align-items:center;justify-content:center;
  background:transparent;border:none;cursor:pointer;
  color:rgba(26,20,20,.35);transition:color .14s;
}
.cp-eye:hover{color:#2c6a54}
.cp-eye i{width:15px;height:15px}
.cp-str-track{height:3px;background:rgba(26,20,20,.08);overflow:hidden;margin-top:5px}
.cp-str-bar{height:100%;width:0;transition:width .28s ease,background .28s ease}
.cp-str-txt{font-family:'Inter',sans-serif;font-size:.66rem;font-weight:600;margin-top:3px}
.cp-alert-box{
  display:flex;align-items:flex-start;gap:8px;
  padding:10px 12px;
  border:1px solid;
  font-family:'Inter',sans-serif;font-size:.79rem;font-weight:600;line-height:1.4;
}
.cp-alert-box.success{background:rgba(44,106,84,.05);border-color:rgba(44,106,84,.25);color:#1f5742}
.cp-alert-box.danger{background:rgba(220,38,38,.05);border-color:rgba(220,38,38,.2);color:#b91c1c}
.cp-alert-box i{width:14px;height:14px;flex-shrink:0;margin-top:1px}
.cp-foot{
  display:flex;align-items:center;justify-content:flex-end;gap:10px;
  padding:13px 20px 16px;
  border-top:1px solid rgba(44,106,84,.08);
}
.cp-cancel{
  padding:9px 17px;background:transparent;
  border:1.5px solid rgba(26,20,20,.16);
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:700;
  color:rgba(26,20,20,.6);cursor:pointer;transition:all .14s;
}
.cp-cancel:hover{border-color:rgba(26,20,20,.32);color:#1a1414}
.cp-submit{
  display:inline-flex;align-items:center;gap:7px;
  padding:9px 19px;
  background:#2c6a54;color:#FAF9F5;
  border:1px solid #2c6a54;border-bottom:3px solid #c0654a;
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.78rem;font-weight:800;
  letter-spacing:.4px;cursor:pointer;
  box-shadow:0 4px 10px rgba(44,106,84,.2);
  transition:transform .18s,box-shadow .18s,opacity .18s;
}
.cp-submit:hover{transform:translateY(-1px);box-shadow:0 6px 14px rgba(44,106,84,.28)}
.cp-submit:disabled{opacity:.55;pointer-events:none}
.cp-submit i{width:13px;height:13px}
/* Trigger button — same on all 3 profile pages */
.cp-trigger-btn{
  display:inline-flex;align-items:center;gap:7px;
  padding:9px 18px;
  background:transparent;color:#2c6a54;
  border:1.5px solid rgba(44,106,84,.32);
  font-family:'Plus Jakarta Sans',sans-serif;font-size:.8rem;font-weight:700;
  letter-spacing:.3px;cursor:pointer;
  transition:background .14s,border-color .14s;
  white-space:nowrap;
}
.cp-trigger-btn:hover{background:rgba(44,106,84,.06);border-color:#2c6a54}
.cp-trigger-btn i{width:14px;height:14px}
@keyframes cpSpin{to{transform:rotate(360deg)}}
</style>

<!-- ── Change Password Modal ────────────────────────────────────────────────── -->
<div id="cpBackdrop" class="cp-backdrop" role="dialog" aria-modal="true" aria-labelledby="cpTitle">
  <div class="cp-box">

    <div class="cp-head">
      <div class="cp-title" id="cpTitle">
        <i data-lucide="lock-keyhole"></i> Change Password
      </div>
      <button class="cp-close-btn" id="cpCloseBtn" aria-label="Close dialog">
        <i data-lucide="x"></i>
      </button>
    </div>

    <div class="cp-body">
      <div id="cpAlertWrap" style="display:none;"></div>

      <div class="cp-fld">
        <label for="cpCurr">Current Password <span>*</span></label>
        <div class="cp-inp-wrap">
          <input type="password" id="cpCurr" placeholder="Enter your current password" autocomplete="current-password">
          <button type="button" class="cp-eye" data-for="cpCurr" aria-label="Toggle visibility">
            <i data-lucide="eye"></i>
          </button>
        </div>
      </div>

      <div class="cp-fld">
        <label for="cpNew">New Password <span>*</span></label>
        <div class="cp-inp-wrap">
          <input type="password" id="cpNew" placeholder="Min 8 chars · uppercase · number · symbol" autocomplete="new-password">
          <button type="button" class="cp-eye" data-for="cpNew" aria-label="Toggle visibility">
            <i data-lucide="eye"></i>
          </button>
        </div>
        <div class="cp-str-track"><div class="cp-str-bar" id="cpStrBar"></div></div>
        <div class="cp-str-txt" id="cpStrTxt"></div>
      </div>

      <div class="cp-fld">
        <label for="cpConf">Confirm New Password <span>*</span></label>
        <div class="cp-inp-wrap">
          <input type="password" id="cpConf" placeholder="Re-enter new password" autocomplete="new-password">
          <button type="button" class="cp-eye" data-for="cpConf" aria-label="Toggle visibility">
            <i data-lucide="eye"></i>
          </button>
        </div>
      </div>
    </div>

    <div class="cp-foot">
      <button type="button" class="cp-cancel" id="cpCancelBtn">Cancel</button>
      <button type="button" class="cp-submit" id="cpSubmitBtn">
        <i data-lucide="lock"></i> Change Password
      </button>
    </div>

  </div>
</div>

<script>
(function () {
  'use strict';

  var backdrop = document.getElementById('cpBackdrop');
  var curr     = document.getElementById('cpCurr');
  var newp     = document.getElementById('cpNew');
  var conf     = document.getElementById('cpConf');
  var submitBtn = document.getElementById('cpSubmitBtn');
  var alertWrap = document.getElementById('cpAlertWrap');
  var strBar    = document.getElementById('cpStrBar');
  var strTxt    = document.getElementById('cpStrTxt');
  var inputs    = [curr, newp, conf];

  function getCsrf() {
    var el = document.querySelector('input[name="_csrf_token"]');
    return el ? el.value : '';
  }

  /* ── Open / Close ────────────────────────────────── */
  window.cpOpenModal = function () {
    inputs.forEach(function (i) { i.value = ''; i.classList.remove('cp-err'); });
    cpHideAlert();
    cpUpdateStrength('');
    backdrop.classList.add('cp-open');
    document.body.style.overflow = 'hidden';
    if (typeof lucide !== 'undefined') lucide.createIcons();
    setTimeout(function () { curr.focus(); }, 60);
  };

  function cpClose() {
    backdrop.classList.remove('cp-open');
    document.body.style.overflow = '';
  }

  document.getElementById('cpCloseBtn').addEventListener('click', cpClose);
  document.getElementById('cpCancelBtn').addEventListener('click', cpClose);
  backdrop.addEventListener('click', function (e) { if (e.target === backdrop) cpClose(); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && backdrop.classList.contains('cp-open')) cpClose();
  });

  /* ── Alert helpers ───────────────────────────────── */
  function cpShowAlert(type, msg) {
    var icon = type === 'success' ? 'check-circle-2' : 'alert-circle';
    alertWrap.innerHTML =
      '<div class="cp-alert-box ' + type + '">' +
      '<i data-lucide="' + icon + '"></i>' + e(msg) + '</div>';
    alertWrap.style.display = 'block';
    if (typeof lucide !== 'undefined') lucide.createIcons();
  }
  function cpHideAlert() {
    alertWrap.style.display = 'none';
    alertWrap.innerHTML = '';
  }
  function e(s) {
    var d = document.createElement('div');
    d.textContent = s;
    return d.innerHTML;
  }

  /* ── Show / hide password toggle ────────────────── */
  document.querySelectorAll('.cp-eye').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var inp = document.getElementById(btn.dataset.for);
      if (!inp) return;
      var icon = btn.querySelector('i[data-lucide]');
      if (inp.type === 'password') {
        inp.type = 'text';
        if (icon) icon.setAttribute('data-lucide', 'eye-off');
      } else {
        inp.type = 'password';
        if (icon) icon.setAttribute('data-lucide', 'eye');
      }
      if (typeof lucide !== 'undefined') lucide.createIcons();
    });
  });

  /* ── Password strength ───────────────────────────── */
  var STR_LEVELS = [
    { w: '20%', color: '#ef4444', label: 'Very weak'  },
    { w: '40%', color: '#f97316', label: 'Weak'       },
    { w: '60%', color: '#eab308', label: 'Fair'       },
    { w: '80%', color: '#22c55e', label: 'Strong'     },
    { w: '100%',color: '#16a34a', label: 'Very strong'},
  ];
  function cpUpdateStrength(pwd) {
    if (!pwd) {
      strBar.style.width = '0'; strBar.style.background = '';
      strTxt.textContent = ''; strTxt.style.color = '';
      return;
    }
    var score = 0;
    if (pwd.length >= 8)          score++;
    if (/[A-Z]/.test(pwd))        score++;
    if (/[a-z]/.test(pwd))        score++;
    if (/[0-9]/.test(pwd))        score++;
    if (/[^A-Za-z0-9]/.test(pwd)) score++;
    var lvl = STR_LEVELS[score - 1] || STR_LEVELS[0];
    strBar.style.width      = lvl.w;
    strBar.style.background = lvl.color;
    strTxt.textContent      = lvl.label;
    strTxt.style.color      = lvl.color;
  }
  newp.addEventListener('input', function () { cpUpdateStrength(newp.value); });

  /* ── Submit ──────────────────────────────────────── */
  function cpDoSubmit() {
    cpHideAlert();
    inputs.forEach(function (i) { i.classList.remove('cp-err'); });

    var c = curr.value.trim();
    var n = newp.value;
    var cf = conf.value;

    if (!c) { curr.classList.add('cp-err'); cpShowAlert('danger', 'Current password is required.'); curr.focus(); return; }
    if (!n) { newp.classList.add('cp-err'); cpShowAlert('danger', 'New password is required.'); newp.focus(); return; }
    if (n !== cf) { conf.classList.add('cp-err'); cpShowAlert('danger', 'Passwords do not match.'); conf.focus(); return; }

    submitBtn.disabled = true;
    submitBtn.innerHTML =
      '<svg style="width:13px;height:13px;animation:cpSpin 1s linear infinite" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg> Saving…';

    var body = new URLSearchParams();
    body.append('_csrf_token',       getCsrf());
    body.append('current_password',  c);
    body.append('new_password',      n);
    body.append('confirm_password',  cf);

    fetch('<?= APP_URL ?>/api/change_password.php', {
      method:      'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type':     'application/x-www-form-urlencoded',
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: body.toString(),
    })
    .then(function (r) {
      return r.text().then(function (text) {
        if (!text || !text.trim()) {
          console.error('[cp] Server returned empty body. Status:', r.status);
          throw new Error('Server returned an empty response (HTTP ' + r.status + '). Please try again.');
        }
        var ct = r.headers.get('content-type') || '';
        if (ct.indexOf('application/json') !== -1) {
          try {
            return JSON.parse(text);
          } catch (e) {
            console.error('[cp] Invalid JSON from server:', text.substring(0, 400));
            throw new Error('Server returned an unexpected response. Please try again.');
          }
        }
        // Non-JSON response — strip HTML tags and show first 180 chars
        var msg = text.replace(/<[^>]*>/g, '').trim().substring(0, 180);
        throw new Error(msg || 'HTTP ' + r.status);
      });
    })
    .then(function (data) {
      if (data.success) {
        cpShowAlert('success', data.message || 'Password changed successfully.');
        inputs.forEach(function (i) { i.value = ''; });
        cpUpdateStrength('');
        setTimeout(cpClose, 2400);
      } else {
        cpShowAlert('danger', data.message || 'Something went wrong. Please try again.');
      }
    })
    .catch(function (err) {
      var msg = (err && err.message && err.message.indexOf('Failed to fetch') === -1)
        ? err.message
        : 'Network error. Please check your connection and try again.';
      cpShowAlert('danger', msg);
    })
    .finally(function () {
      submitBtn.disabled = false;
      submitBtn.innerHTML = '<i data-lucide="lock"></i> Change Password';
      if (typeof lucide !== 'undefined') lucide.createIcons();
    });
  }

  submitBtn.addEventListener('click', cpDoSubmit);
  inputs.forEach(function (inp) {
    inp.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); cpDoSubmit(); }
    });
  });

})();
</script>
