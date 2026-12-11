/**
 * Josra Checkout - crear cuenta y direcciones de Mi cuenta con el tipo de cliente
 * Sin dependencias.
 */
(function () {
  'use strict';

  var cfg = window.jcoAccount;
  var root = document.getElementById('jco-account');
  if (!cfg || !root) { return; }
  var form = root.querySelector('[data-jco-acc-form]');
  var body = root.querySelector('[data-jco-acc-body]');
  var txt = cfg.txt || {};
  var busy = false;
  var captchaId;

  function qs(sel, ctx) { return (ctx || root).querySelector(sel); }
  function qsa(sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); }

  function collect(extra) {
    var p = new URLSearchParams();
    qsa('input[name], select[name], textarea[name]', form).forEach(function (el) {
      if (el.disabled) { return; }
      if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) { return; }
      p.append(el.name, el.value);
    });
    p.set('token', cfg.token);
    var tok = captchaToken();
    if (tok) { p.set('cf-turnstile-response', tok); }
    Object.keys(extra || {}).forEach(function (k) { p.set(k, extra[k]); });
    return p;
  }

  function post(action, extra) {
    var b = collect(extra);
    b.set('jco_action', action);
    return fetch(cfg.url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8', 'X-Requested-With': 'XMLHttpRequest' },
      body: b.toString()
    }).then(function (res) {
      return res.text().then(function (t) {
        try { return JSON.parse(t); } catch (e) { var err = new Error('notjson'); err.notJson = true; throw err; }
      });
    }).then(function (r) {
      if (r && r.token) { cfg.token = r.token; }
      if (r && r.reload) { window.location.reload(); }
      return r;
    });
  }

  /* ---------------- errores ---------------- */
  function clearErrors() {
    qsa('.jco-field.has-error').forEach(function (f) { f.classList.remove('has-error'); var e = qs('[data-jco-err]', f); if (e) { e.textContent = ''; } });
    var box = qs('[data-jco-errors]');
    if (box) { box.hidden = true; box.innerHTML = ''; }
  }
  function fieldError(key, msg) {
    var f = qs('[data-jco-field="' + key + '"]');
    if (!f) { return null; }
    f.classList.remove('is-ok');
    f.classList.add('has-error');
    var e = qs('[data-jco-err]', f);
    if (e) { e.textContent = [].concat(msg).join(' '); }
    return f;
  }
  function labelOf(key) {
    var f = qs('[data-jco-field="' + key + '"]');
    var l = f ? qs('.jco-float__label, .jco-radios__label, .jco-check span', f) : null;
    if (!l) { return ''; }
    var c = l.cloneNode(true);
    qsa('em', c).forEach(function (x) { x.parentNode.removeChild(x); });
    return c.textContent.trim();
  }
  function showErrors(fieldErrors, general, labels) {
    var lines = (general || []).slice();
    var keys = Object.keys(fieldErrors || {});
    keys.forEach(function (k) {
      var shown = fieldError(k, fieldErrors[k]);
      var lab = labelOf(k) || (labels && labels[k]) || '';
      if (!shown) { lines.push((lab ? lab + ': ' : '') + [].concat(fieldErrors[k]).join(' ')); }
    });
    var box = qs('[data-jco-errors]');
    if (box && (lines.length || !keys.length)) {
      box.innerHTML = '';
      var b = document.createElement('b');
      b.textContent = keys.length ? txt.fixThese : '';
      if (b.textContent) { box.appendChild(b); }
      var ul = document.createElement('ul');
      (lines.length ? lines : [txt.error]).forEach(function (m) { var li = document.createElement('li'); li.textContent = m; ul.appendChild(li); });
      box.appendChild(ul);
      box.hidden = false;
    }
    var first = qs('.jco-field.has-error') || (box && !box.hidden ? box : null);
    if (first) {
      first.scrollIntoView({ behavior: 'smooth', block: 'center' });
      var input = qs('input, select, textarea', first);
      if (input) { setTimeout(function () { try { input.focus({ preventScroll: true }); } catch (e) { input.focus(); } }, 300); }
    }
  }

  /* ---------------- repintar al cambiar el tipo o el país ---------------- */
  function refresh() {
    var focused = document.activeElement && document.activeElement.name;
    root.classList.add('is-loading');
    post('fields').then(function (r) {
      root.classList.remove('is-loading');
      if (r && r.html) {
        body.innerHTML = r.html;
        captchaId = undefined;
        init();
        if (focused) { var el = qs('[name="' + focused.replace(/"/g, '\\"') + '"]'); if (el && el.type !== 'radio') { el.focus(); } }
      }
    }).catch(function () { root.classList.remove('is-loading'); });
  }

  /* ---------------- comprobar al salir del campo (DNI, NIF-IVA, email, contraseña…) ---------------- */
  var checkable = { customer: ['email', 'password'], delivery: ['dni', 'vat_number', 'phone', 'phone_mobile', 'postcode', 'company'] };
  function check(el) {
    var m = /^(customer|delivery)\[([a-z_]+)\]$/.exec(el.name || '');
    if (!m || checkable[m[1]].indexOf(m[2]) === -1 || String(el.value).trim() === '') { return; }
    var extra = { which: m[1] };
    post('check', extra.which === 'customer' ? { which: 'customer', 'fields[]': m[2] } : { which: 'delivery', 'fields[]': m[2] }).then(function (r) {
      if (!r || !r.checks) { return; }
      Object.keys(r.checks).forEach(function (k) {
        var f = qs('[data-jco-field="' + k + '"]');
        if (!f) { return; }
        var e = qs('[data-jco-err]', f);
        var msgs = r.checks[k] || [];
        if (msgs.length) {
          f.classList.remove('is-ok');
          f.classList.add('has-error');
          if (e) { e.textContent = msgs.join(' '); }
        } else {
          f.classList.remove('has-error');
          if (r.good && r.good[k]) { f.classList.add('is-ok'); if (e) { e.textContent = r.good[k]; } } else if (e) { e.textContent = ''; }
        }
      });
    }).catch(function () { /* sin comprobar */ });
  }

  /* ---------------- antispam: pmcaptcha (Cloudflare Turnstile) en el alta ---------------- */
  function pm() { return window.pmcaptcha && window.pmcaptcha.siteKey ? window.pmcaptcha : null; }
  function needsCaptcha() {
    var c = pm();
    return !!(cfg.mode === 'register' && c && c.forms && c.forms.indexOf('customer_registration') !== -1 && qs('[data-jco-customer]'));
  }
  function renderCaptcha() {
    var box = qs('[data-jco-captcha]');
    if (!box || !needsCaptcha()) { return; }
    var draw = function () {
      try { captchaId = window.turnstile.render(box, { sitekey: pm().siteKey, language: pm().lang || 'auto' }); } catch (e) { /* sin captcha */ }
    };
    if (window.turnstile && window.turnstile.render) { draw(); return; }
    window.jcoAccTurnstile = draw;
    var s = document.createElement('script');
    s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=jcoAccTurnstile';
    s.async = true;
    s.defer = true;
    document.head.appendChild(s);
  }
  function captchaToken() {
    if (captchaId === undefined || !window.turnstile) { return ''; }
    try { return window.turnstile.getResponse(captchaId) || ''; } catch (e) { return ''; }
  }

  /* ---------------- guardar ---------------- */
  function submit(ev) {
    ev.preventDefault();
    if (busy) { return; }
    clearErrors();
    // obligatorios vacíos: se dice antes de mandar
    var missing = {};
    qsa('[data-jco-field].is-required').forEach(function (f) {
      var el = qs('input, select, textarea', f);
      if (!el || el.type === 'hidden') { return; }
      var empty = el.type === 'checkbox' ? !el.checked : String(el.value || '').trim() === '';
      if (empty) { missing[f.getAttribute('data-jco-field')] = [txt.required]; }
    });
    if (Object.keys(missing).length) { showErrors(missing, []); return; }
    if (needsCaptcha() && !captchaToken()) { showErrors({}, [txt.captcha]); return; }

    var btn = qs('[data-jco-acc-submit]');
    var label = btn ? btn.textContent : '';
    busy = true;
    if (btn) { btn.classList.add('is-busy'); btn.disabled = true; btn.textContent = txt.saving; }
    post('submit').then(function (r) {
      if (r && r.ok && r.redirect) { window.location.href = r.redirect; return; }
      busy = false;
      if (r && r.html) { body.innerHTML = r.html; captchaId = undefined; init(); }
      btn = qs('[data-jco-acc-submit]');
      if (btn) { btn.classList.remove('is-busy'); btn.disabled = false; if (!r || !r.html) { btn.textContent = label; } }
      if (r && r.captchaReset && captchaId !== undefined) { try { window.turnstile.reset(captchaId); } catch (e) { /* nada */ } }
      showErrors((r && r.fieldErrors) || {}, (r && r.errors) || [], r && r.labels);
    }).catch(function (e) {
      // la tienda ha respondido algo que no es del módulo: se recarga para ver cómo ha quedado (si la cuenta
      // ya está creada, la página lleva a completar la dirección o adonde iba)
      if (e && e.notJson) { window.location.reload(); return; }
      busy = false;
      if (btn) { btn.classList.remove('is-busy'); btn.disabled = false; btn.textContent = label; }
      showErrors({}, [txt.network]);
    });
  }

  /* ---------------- ver contraseña ---------------- */
  function toggleEye(btn) {
    var input = btn.parentNode.querySelector('input');
    if (!input) { return; }
    var on = input.type === 'password';
    input.type = on ? 'text' : 'password';
    btn.classList.toggle('is-on', on);
    var t = on ? txt.hide : txt.show;
    btn.setAttribute('aria-label', t);
    btn.setAttribute('title', t);
  }

  function init() {
    renderCaptcha();
  }

  root.addEventListener('change', function (e) {
    var t = e.target;
    if (t.matches('[data-jco-itype], [data-jco-country]')) { refresh(); return; }
    if (t.matches('input, select, textarea')) {
      var f = t.closest('[data-jco-field]');
      if (f && f.classList.contains('has-error') && String(t.value).trim() !== '') { f.classList.remove('has-error'); var er = qs('[data-jco-err]', f); if (er) { er.textContent = ''; } }
    }
  });
  root.addEventListener('focusout', function (e) {
    if (e.target.matches('input')) { check(e.target); }
  });
  root.addEventListener('click', function (e) {
    var eye = e.target.closest('[data-jco-eye]');
    if (eye) { e.preventDefault(); toggleEye(eye); }
  });
  form.addEventListener('submit', submit);
  init();
})();
