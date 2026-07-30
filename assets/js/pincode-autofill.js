/**
 * GooseDock — PIN Code Auto-fill Module v2.1
 * XSS-safe: API/DB values set via textContent; only hardcoded SVG markup uses innerHTML.
 *
 * Usage:
 *   gdPincodeAutofill({
 *     pin:       'epPincode',                      // ID string or element
 *     city:      'epCity',
 *     state:     'epState',
 *     result:    'epPincodeResult',                // status message container (optional)
 *     api:       '/api/pincode.php',               // endpoint URL
 *     submit:    '.ep-submit, button[type=submit]',// CSS selector for submit btns (optional)
 *     preloaded: true,                             // lock if already filled from DB
 *   });
 */
(function (root) {
  'use strict';

  /* ── Inject shared CSS once ──────────────────────────────── */
  if (!document.getElementById('gd-pin-css')) {
    var s = document.createElement('style');
    s.id = 'gd-pin-css';
    s.textContent = [
      '.gd-pin-wrap{position:relative;display:block}',
      '.gd-pin-spinner{position:absolute;right:10px;top:50%;transform:translateY(-50%);',
        'width:16px;height:16px;pointer-events:none;display:none}',
      '.gd-pin-spinner svg{width:100%;height:100%;display:block}',
      '.gd-pin-spinner.active{display:block;animation:gdSpin .7s linear infinite}',
      '.gd-pin-hint{font-family:"Plus Jakarta Sans",sans-serif;font-size:.67rem;',
        'color:rgba(26,20,20,.46);margin-top:5px;font-weight:600;line-height:1.4}',
      '.gd-pin-status{margin-top:6px;padding:8px 12px;border-radius:8px;',
        'font-size:.78rem;font-weight:600;display:none;align-items:center;gap:8px;',
        'font-family:"Plus Jakarta Sans",sans-serif}',
      '.gd-pin-status.loading{display:flex;background:rgba(166,138,74,.1);',
        'color:#7a6839;border:1px solid rgba(166,138,74,.3)}',
      '.gd-pin-status.success{display:flex;background:rgba(44,106,84,.08);',
        'color:#2c6a54;border:1px solid rgba(44,106,84,.25)}',
      '.gd-pin-status.error{display:flex;background:rgba(192,101,74,.08);',
        'color:#c0654a;border:1px solid rgba(192,101,74,.3)}',
      '.gd-locked{background:rgba(44,106,84,.03)!important;',
        'border-color:rgba(44,106,84,.2)!important;cursor:default!important;',
        'color:#1a1414!important;user-select:none}',
      '.gd-locked-tag{display:inline-flex;align-items:center;gap:3px;',
        'font-size:.55rem;font-weight:800;letter-spacing:.6px;text-transform:uppercase;',
        'color:#2c6a54;background:rgba(44,106,84,.1);border:1px solid rgba(44,106,84,.2);',
        'border-radius:4px;padding:1px 5px;margin-left:6px;vertical-align:middle}',
      '.gd-pin-fade{animation:gdFadeIn .35s ease}',
      '@keyframes gdSpin{to{transform:translateY(-50%) rotate(360deg)}}',
      '@keyframes gdFadeIn{from{opacity:0;transform:translateY(3px)}to{opacity:1;transform:translateY(0)}}',
    ].join('');
    document.head.appendChild(s);
  }

  /* ── Hardcoded SVG icon strings (no user data — safe for innerHTML) ─── */
  var SVG_SPIN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">'
    + '<path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>';
  var SVG_OK   = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"'
    + ' stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>';
  var SVG_PIN  = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
    + ' stroke-linecap="round" stroke-linejoin="round">'
    + '<path d="M20 10c0 7-8 13-8 13s-8-6-8-13a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>';
  var SVG_WARN = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"'
    + ' stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/>'
    + '<line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>';
  var SVG_LOCK = '<svg style="width:11px;height:11px" viewBox="0 0 24 24" fill="none"'
    + ' stroke="currentColor" stroke-width="2.5" stroke-linecap="round">'
    + '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';

  /* ── Resolve an ID string or element ────────────────────── */
  function gel(x) { return typeof x === 'string' ? document.getElementById(x) : x; }

  /* ── Create an icon span (safe innerHTML — hardcoded SVG) ── */
  function iconSpan(svgStr, extraStyle) {
    var sp = document.createElement('span');
    sp.style.flexShrink = '0';
    sp.style.display    = 'flex';
    sp.style.alignItems = 'center';
    if (extraStyle) sp.style.cssText += extraStyle;
    sp.innerHTML = svgStr; /* ← only hardcoded SVG constants, never user data */
    return sp;
  }

  /* ── Build the success status node without innerHTML for text ── */
  function buildSuccessNode(city, state, note) {
    var wrap = document.createElement('span');
    wrap.style.display    = 'flex';
    wrap.style.alignItems = 'center';
    wrap.style.gap        = '5px';

    var pinIcon = iconSpan(SVG_PIN, 'width:13px;height:13px');
    wrap.appendChild(pinIcon);

    /* City — textContent, never innerHTML */
    var strong = document.createElement('strong');
    strong.textContent = city;
    wrap.appendChild(strong);

    var comma = document.createTextNode(', ');
    wrap.appendChild(comma);

    var stateText = document.createTextNode(state);
    wrap.appendChild(stateText);

    if (note) {
      var sub = document.createElement('span');
      sub.style.cssText = 'font-size:.62rem;opacity:.55;font-weight:500;margin-left:4px';
      sub.textContent = note;
      wrap.appendChild(sub);
    }
    return wrap;
  }

  /* ── Public factory ──────────────────────────────────────── */
  root.gdPincodeAutofill = function (opts) {
    var pinEl    = gel(opts.pin);
    var cityEl   = gel(opts.city);
    var stateEl  = gel(opts.state);
    var resultEl = gel(opts.result);
    var apiUrl   = (opts.api || '/api/pincode.php').replace(/\/$/, '');
    var preloaded = opts.preloaded !== false;

    if (!pinEl || !cityEl || !stateEl) return;

    /* ── Create result div if not present ──────────────────── */
    if (!resultEl) {
      resultEl = document.createElement('div');
      resultEl.className = 'gd-pin-status';
      pinEl.parentNode.insertBefore(resultEl, pinEl.nextSibling);
    }

    /* ── Wrap pin field for spinner overlay ────────────────── */
    var wrap = pinEl.parentNode;
    if (!wrap.classList.contains('gd-pin-wrap')) wrap.classList.add('gd-pin-wrap');

    var spinner = document.createElement('div');
    spinner.className = 'gd-pin-spinner';
    spinner.innerHTML = SVG_SPIN; /* hardcoded SVG — safe */
    wrap.appendChild(spinner);

    /* ── Hint text ─────────────────────────────────────────── */
    if (!wrap.querySelector('.gd-pin-hint')) {
      var hint = document.createElement('p');
      hint.className   = 'gd-pin-hint';
      hint.textContent = 'City and State will be detected automatically after entering a valid PIN Code.';
      wrap.appendChild(hint);
    }

    /* ── Collect submit buttons ────────────────────────────── */
    var submitBtns = [];
    if (opts.submit) {
      var sel = document.querySelectorAll(opts.submit);
      for (var i = 0; i < sel.length; i++) submitBtns.push(sel[i]);
    }
    if (submitBtns.length === 0) {
      var form = pinEl.closest ? pinEl.closest('form') : null;
      if (form) {
        var fb = form.querySelectorAll('button[type=submit],input[type=submit]');
        for (var j = 0; j < fb.length; j++) submitBtns.push(fb[j]);
      }
    }

    /* ── Internal state ────────────────────────────────────── */
    var _locked = false;
    var _valid  = false;
    var _busy   = false;

    /* ── Submit enable/disable ─────────────────────────────── */
    function setSubmit(on) {
      for (var k = 0; k < submitBtns.length; k++) {
        submitBtns[k].disabled    = !on;
        submitBtns[k].style.opacity = on ? '' : '.5';
        submitBtns[k].style.cursor  = on ? '' : 'not-allowed';
      }
    }

    /* ── Status display ────────────────────────────────────── */
    function setStatus(type, iconSvg, contentNode) {
      /* clear previous children safely */
      while (resultEl.firstChild) resultEl.removeChild(resultEl.firstChild);
      resultEl.className = 'gd-pin-status ' + type;

      var icon = iconSpan(iconSvg); /* hardcoded SVG only */
      resultEl.appendChild(icon);
      if (contentNode) resultEl.appendChild(contentNode);
    }

    function setStatusText(type, iconSvg, message) {
      var txt = document.createTextNode(message);
      setStatus(type, iconSvg, txt);
    }

    function hideStatus() {
      while (resultEl.firstChild) resultEl.removeChild(resultEl.firstChild);
      resultEl.className = 'gd-pin-status';
    }

    /* ── Fill city + state (always editable — no readOnly) ─── */
    function lockLocation(city, state) {
      cityEl.value  = city;
      stateEl.value = state;
      cityEl.classList.add('gd-pin-fade');
      stateEl.classList.add('gd-pin-fade');
      _locked = _valid = true;
    }

    function unlock() {
      cityEl.value  = '';
      stateEl.value = '';
      cityEl.classList.remove('gd-pin-fade');
      stateEl.classList.remove('gd-pin-fade');
      _locked = _valid = false;
    }

    /* ── API lookup ──────────────────────────────────────── */
    function lookup(pin) {
      _busy = true;
      spinner.classList.add('active');
      setSubmit(false);
      setStatusText('loading', SVG_SPIN, 'Detecting location…');

      fetch(apiUrl + '?code=' + encodeURIComponent(pin))
        .then(function (r) {
          if (!r.ok) throw new Error('HTTP ' + r.status);
          return r.json();
        })
        .then(function (data) {
          _busy = false;
          spinner.classList.remove('active');

          if (
            data && Array.isArray(data) &&
            data[0] && data[0].Status === 'Success' &&
            Array.isArray(data[0].PostOffice) && data[0].PostOffice.length
          ) {
            var po   = data[0].PostOffice[0];
            var city = String(po.District || '');
            var state = String(po.State  || '');
            lockLocation(city, state);
            setStatus('success', SVG_OK, buildSuccessNode(city, state, 'detected automatically'));
            setSubmit(true);
          } else {
            /* Unknown PIN — show warning but allow manual entry */
            _valid = false;
            setStatusText('error', SVG_WARN,
              'PIN Code not found. You may enter city and state manually.');
            setSubmit(true);
          }
        })
        .catch(function () {
          _busy = false;
          spinner.classList.remove('active');
          /* Lookup failed (offline etc.) — warn but allow manual entry */
          _valid = false;
          setStatusText('error', SVG_WARN,
            'Could not verify PIN Code. Please enter city and state manually.');
          setSubmit(true);
        });
    }

    /* ── Init: pre-filled from DB — show status, keep editable ─ */
    var initPin   = pinEl.value.replace(/\D/g, '');
    var initCity  = cityEl.value.trim();
    var initState = stateEl.value.trim();

    if (initPin.length === 6 && initCity && initState) {
      _locked = _valid = true;
      setStatus('success', SVG_OK, buildSuccessNode(initCity, initState, 'saved location'));
    }

    /* ── Input: enforce numeric + trigger lookup ───────────── */
    pinEl.addEventListener('input', function () {
      var raw = pinEl.value.replace(/\D/g, '').slice(0, 6);
      if (pinEl.value !== raw) pinEl.value = raw;

      if (raw.length === 6) {
        lookup(raw);
      } else {
        unlock();
        hideStatus();
        spinner.classList.remove('active');
        setSubmit(raw.length === 0);
      }
    });

    /* ── Blur: re-trigger if 6 digits but not yet verified ─── */
    pinEl.addEventListener('blur', function () {
      var raw = pinEl.value.replace(/\D/g, '');
      if (raw.length === 6 && !_locked && !_busy) lookup(raw);
    });
  };

}(window));
