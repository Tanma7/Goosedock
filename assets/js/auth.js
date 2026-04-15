/**
 * SecureBid — Auth page JS
 * Tab switching + client-side validation
 */

'use strict';

// ── Tab switching ─────────────────────────────────────────────────────────────
document.querySelectorAll('.tab-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    const target = btn.dataset.tab;
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById(target)?.classList.add('active');
  });
});

// ── Password confirmation check ───────────────────────────────────────────────
document.querySelectorAll('form').forEach(form => {
  form.addEventListener('submit', e => {
    const pwd  = form.querySelector('[name="password"]');
    const conf = form.querySelector('[name="password_confirm"]');

    if (pwd && conf && pwd.value !== conf.value) {
      e.preventDefault();
      conf.classList.add('error');
      showInlineError(conf, 'Passwords do not match.');
      conf.focus();
      return;
    }

    // Disable submit button to prevent double-submit
    const submitBtn = form.querySelector('[type="submit"]');
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = 'Please wait…';
    }
  });
});

function showInlineError(field, message) {
  // Remove previous error
  field.parentElement.querySelectorAll('.form-error').forEach(el => el.remove());
  const err = document.createElement('p');
  err.className = 'form-error';
  err.textContent = message;
  field.parentElement.appendChild(err);
}
