/**
 * Josra Checkout - compra en un paso
 * Sin dependencias (usa jQuery solo para avisar a otros módulos con los eventos de PrestaShop).
 */
(function () {
  'use strict';

  var cfg = window.josracheckout;
  var root = document.getElementById('jco');
  if (!cfg || !root) { return; }
  var txt = cfg.txt || {};
  var busy = 0;
  var captcha = { api: false, loading: false, queue: [], ids: {} };

  /* ---------------- utilidades ---------------- */
  function qs(sel, ctx) { return (ctx || root).querySelector(sel); }
  function qsa(sel, ctx) { return Array.prototype.slice.call((ctx || root).querySelectorAll(sel)); }
  function block(name) { return qs('[data-jco-block="' + name + '"]'); }
  function debounce(fn, ms) { var t; return function () { var a = arguments, self = this; clearTimeout(t); t = setTimeout(function () { fn.apply(self, a); }, ms); }; }
  function visible(el) {
    while (el && el !== root) {
      if (el.hidden) { return false; }
      el = el.parentNode;
    }
    return true;
  }
  function emit(name, data) {
    if (window.prestashop && typeof window.prestashop.emit === 'function') {
      try { window.prestashop.emit(name, data || {}); } catch (e) { /* módulo ajeno */ }
    }
  }
  function $j(el) { return window.jQuery ? window.jQuery(el) : el; }
  function norm(s) { return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim(); }

  /* ---------------- datos del formulario ---------------- */
  function collect(extra) {
    var p = new URLSearchParams();
    qsa('input[name], select[name], textarea[name]').forEach(function (el) {
      if (el.disabled || el.closest('[data-jco-block="payment"]')) { return; }
      if ((el.type === 'checkbox' || el.type === 'radio') && !el.checked) { return; }
      p.append(el.name, el.value);
    });
    p.set('token', cfg.token);
    var tok = captchaToken();
    if (tok) { p.set('cf-turnstile-response', tok); }
    Object.keys(extra || {}).forEach(function (k) { p.set(k, extra[k]); });
    return p;
  }

  // cada bloque solo se repinta con la respuesta de la última petición que lo pidió: si el cliente cambia de
  // dirección varias veces seguidas, una respuesta vieja que llega tarde no machaca a la buena
  var reqSeq = 0;
  var blockSeq = {};
  function post(action, extra, blocks) {
    var body = collect(extra);
    body.set('jco_action', action);
    var seq = ++reqSeq;
    (blocks || []).forEach(function (n) { blockSeq[n] = seq; });
    setBusy(blocks || [], true);
    return fetch(cfg.url, {
      method: 'POST', body: body, credentials: 'same-origin',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
    }).then(function (r) {
      return r.text().then(function (t) {
        try { return JSON.parse(t); } catch (e) { return { ok: false, reload: true }; }
      });
    }).catch(function () {
      return { ok: false, errors: [txt.network] };
    }).then(function (resp) {
      setBusy(blocks || [], false);
      if (resp && resp.refetch && resp.ok) {
        // las direcciones ya están guardadas: los bloques se piden en una petición nueva para que PrestaShop
        // calcule todo (productos y transporte) con las direcciones nuevas
        if (blockSeq[(blocks || [])[0]] && blockSeq[(blocks || [])[0]] !== seq) { return resp; }
        var again = {};
        Object.keys(extra || {}).forEach(function (k) { again[k] = extra[k]; });
        again.jco_blocks = (blocks || []).join(',');
        return post('render', again, blocks);
      }
      if (resp && resp.blocks) {
        Object.keys(resp.blocks).forEach(function (n) {
          if (blockSeq[n] && blockSeq[n] !== seq) { delete resp.blocks[n]; }
        });
      }
      return apply(resp);
    });
  }

  function setBusy(names, on) {
    busy += on ? 1 : -1;
    root.classList.toggle('is-busy', busy > 0);
    names.forEach(function (n) { var b = block(n); if (b) { b.classList.toggle('is-loading', on); } });
  }

  /* ---------------- repintar bloques ---------------- */
  function runScripts(el) {
    qsa('script', el).forEach(function (old) {
      var s = document.createElement('script');
      for (var i = 0; i < old.attributes.length; i++) { s.setAttribute(old.attributes[i].name, old.attributes[i].value); }
      s.text = old.text;
      old.parentNode.replaceChild(s, old);
    });
  }

  function apply(resp) {
    resp = resp || {};
    if (resp.token) { cfg.token = resp.token; }
    if (resp.redirect) { window.location.href = resp.redirect; return resp; }
    if (resp.reload) {
      if (resp.errors && resp.errors.length) { showErrors(resp.errors); }
      setTimeout(function () { window.location.reload(); }, resp.errors && resp.errors.length ? 1800 : 0);
      return resp;
    }
    if (resp.blocks) {
      var keep = saveState();
      Object.keys(resp.blocks).forEach(function (name) {
        var b = block(name);
        if (!b) { return; }
        b.innerHTML = resp.blocks[name];
        if (name === 'delivery' || name === 'payment' || name === 'customer') { runScripts(b); }
      });
      restoreState(keep);
      afterRender(Object.keys(resp.blocks));
    }
    // los errores al pagar los enseña pay(), con el nombre de cada campo
    if (resp.errors && resp.errors.length && !resp.fieldErrors && !busyPay) { showErrors(resp.errors); }
    return resp;
  }

  function saveState() {
    var st = { conditions: {}, payment: null, paymentModule: null, paymentKey: null, voucher: '', pw: '', pwShown: false };
    var pw = qs('input[name="customer[password]"]');
    if (pw) { st.pw = pw.value; st.pwShown = pw.type === 'text'; }
    qsa('#conditions-to-approve input[type="checkbox"]').forEach(function (c) { st.conditions[c.name] = c.checked; });
    var sel = qs('input[name="payment-option"]:checked');
    if (sel) { st.payment = sel.id; st.paymentModule = sel.getAttribute('data-module-name'); st.paymentKey = sel.getAttribute('data-jco-key'); }
    var v = qs('[data-jco-voucher-code]');
    if (v) { st.voucher = v.value; }
    return st;
  }

  function restoreState(st) {
    qsa('#conditions-to-approve input[type="checkbox"]').forEach(function (c) { if (st.conditions[c.name]) { c.checked = true; } });
    if (st.payment && !qs('input[name="payment-option"]:checked')) {
      // primero por módulo|posición: los ids «payment-option-N» cambian si aparece o desaparece otra opción
      // (PayPal solo da su opción de verdad cuando el cliente ya existe, al pulsar «Pagar»)
      // (si la opción elegida ya no está, no se marca otra: el cliente vuelve a elegir)
      var el = st.paymentKey
        ? qs('input[name="payment-option"][data-jco-key="' + st.paymentKey.replace(/"/g, '') + '"]')
        : (document.getElementById(st.payment) || qs('input[name="payment-option"][data-module-name="' + st.paymentModule + '"]'));
      if (el && root.contains(el)) { el.checked = true; }
    }
    var v = qs('[data-jco-voucher-code]');
    if (v && st.voucher && !v.value) { v.value = st.voucher; }
    var pw = qs('input[name="customer[password]"]');
    if (pw && st.pw && !pw.value) {
      pw.value = st.pw;
      if (st.pwShown) { var eye = pw.parentNode.querySelector('[data-jco-eye]'); if (eye) { toggleEye(eye); } }
    }
  }

  function afterRender(names) {
    // pagos repintados (algo ha cambiado): hay que volver a pasar por «Pagar» antes de enviar un formulario de pago
    if (names.indexOf('payment') !== -1 && !busyPay) { payAllowed = false; }
    restoreChecks();
    paymentDefault();
    payMoreSync();
    paymentUi();
    deliveryUi();
    mbar();
    if (names.indexOf('summary') !== -1) {
      lastSummaryAt = Date.now();
      renderCaptchas();
      // el carrito puede haber cambiado: avisa a los módulos que escuchan a PrestaShop (regalos, carrito lateral...)
      emit('updatedCart', { eventType: 'updateCart', resp: {} });
    }
    if (names.indexOf('addresses') !== -1 || names.indexOf('customer') !== -1) { initPhoton(); restoreRemembered(); syncNames(); }
    if (names.indexOf('delivery') !== -1) {
      var opt = qs('input[name^="delivery_option"]:checked');
      emit('updatedDeliveryForm', { dataForm: [], deliveryOption: $j(opt ? opt.closest('.delivery-option') : null), resp: {} });
    }
  }

  /* ---------------- errores ---------------- */
  function errorBoxes() { return qsa('[data-jco-errors], [data-jco-pay-errors]'); }

  function clearErrors() {
    qsa('.jco-field.has-error, .jco-field.is-ok').forEach(function (f) { f.classList.remove('has-error', 'is-ok'); var e = qs('[data-jco-err]', f); if (e) { e.textContent = ''; } });
    errorBoxes().forEach(function (box) { box.hidden = true; box.innerHTML = ''; });
  }

  function fieldError(key, msg) {
    var f = qs('[data-jco-field="' + key + '"]');
    if (!f) { return false; }
    f.classList.remove('is-ok');
    f.classList.add('has-error');
    var e = qs('[data-jco-err]', f);
    if (e) { e.textContent = Array.isArray(msg) ? msg.join(' ') : msg; }
    return f;
  }

  /** Nombre del campo tal como lo ve el cliente (con la dirección a la que pertenece si hay dos) */
  function labelOf(key) {
    var f = qs('[data-jco-field="' + key + '"]');
    if (!f) { return ''; }
    var t = '';
    var l = qs('.jco-float__label, .jco-radios__label', f);
    if (l) {
      var c = l.cloneNode(true);
      qsa('em', c).forEach(function (x) { x.parentNode.removeChild(x); });
      t = c.textContent;
    } else {
      var sp = qs('.jco-check span', f);
      t = sp ? sp.textContent : '';
    }
    t = t.replace(/\s+/g, ' ').trim();
    if (t.length > 60) { t = t.slice(0, 57) + '…'; }
    var inv = qs('[data-jco-invoice]');
    var sec = f.closest('.jco-addrs__delivery, .jco-addrs__invoice');
    if (sec && inv && !inv.hidden) {
      var h = qs('h3', sec);
      if (h) { t += ' (' + h.textContent.replace(/\s+/g, ' ').trim().toLowerCase() + ')'; }
    }
    return t;
  }

  /**
   * Avisos arriba y junto al botón de pagar.
   * opts.title: encabezado; opts.scroll: llevar la vista al aviso de arriba
   */
  function showErrors(list, opts) {
    opts = opts || {};
    errorBoxes().forEach(function (box) {
      box.innerHTML = '';
      if (opts.title) { var b = document.createElement('b'); b.textContent = opts.title; box.appendChild(b); }
      var ul = document.createElement('ul');
      list.forEach(function (m) { var li = document.createElement('li'); li.textContent = m; ul.appendChild(li); });
      box.appendChild(ul);
      box.hidden = false;
    });
    if (opts.scroll !== false) { var top = qs('[data-jco-errors]'); if (top) { top.scrollIntoView({ behavior: 'smooth', block: 'center' }); } }
  }

  /** Errores del servidor: cada uno con el nombre de su campo, para que se sepa siempre el motivo */
  function reportErrors(fieldErrors, general, labels) {
    var lines = (general || []).slice();
    var keys = Object.keys(fieldErrors || {});
    keys.forEach(function (k) {
      var msg = [].concat(fieldErrors[k]).join(' ');
      var shown = fieldError(k, fieldErrors[k]);
      // si el campo no está a la vista (lo exige PrestaShop o un módulo), se dice cuál es
      var lab = (shown && visible(shown) ? labelOf(k) : '') || (labels && labels[k]) || labelOf(k);
      if (!(shown && visible(shown)) && labels && labels[k]) {
        var sec = k.split('.')[0];
        if (sec === 'delivery' && txt.secDelivery) { lab += ' (' + txt.secDelivery + ')'; }
        if (sec === 'invoice' && txt.secInvoice) { lab += ' (' + txt.secInvoice + ')'; }
      }
      lines.push(lab ? lab + ': ' + msg : msg);
    });
    if (!lines.length) { lines.push(txt.error); }
    showErrors(lines, { title: keys.length ? txt.fixThese : '', scroll: !qs('.jco-field.has-error') });
    focusFirstError();
    if (fieldErrors && fieldErrors['customer.email']) { customerCheck('email'); }
  }

  function focusFirstError() {
    var f = qsa('.jco-field.has-error').filter(visible)[0];
    if (!f) { return; }
    f.scrollIntoView({ behavior: 'smooth', block: 'center' });
    var i = qs('input, select, textarea', f);
    if (i) { setTimeout(function () { try { i.focus({ preventScroll: true }); } catch (e) { i.focus(); } }, 300); }
  }

  /** Comprobación rápida en el navegador; la de verdad la hace PrestaShop al pagar */
  function validate() {
    // los errores ya marcados por la comprobación en vivo (DNI, contraseña...) se mantienen
    var live = [];
    qsa('.jco-field.has-error').forEach(function (f) {
      if (!visible(f)) { return; }
      var e = qs('[data-jco-err]', f);
      var m = e ? e.textContent.trim() : '';
      if (m && m !== txt.required && m !== txt.email && m !== txt.conditions) { live.push({ key: f.getAttribute('data-jco-field'), msg: m }); }
    });
    clearErrors();
    var ok = true;
    var missing = [];
    var lines = [];
    qsa('.jco-field.is-required').forEach(function (f) {
      if (!visible(f)) { return; }
      var i = qs('input:not([type="hidden"]), select, textarea', f);
      if (!i) { return; }
      var empty = (i.type === 'checkbox') ? !i.checked : !String(i.value || '').trim();
      if (i.type === 'radio') { empty = !qs('input[name="' + i.name + '"]:checked', f); }
      if (empty && !f.closest('#conditions-to-approve')) {
        ok = false;
        var key = f.getAttribute('data-jco-field');
        fieldError(key, txt.required);
        var lab = labelOf(key);
        if (lab && missing.indexOf(lab) === -1) { missing.push(lab); }
      }
    });
    if (missing.length) { lines.push((txt.missing || '%s').replace('%s', missing.join(', '))); }
    qsa('input[type="email"]').forEach(function (i) {
      if (!visible(i) || !i.value) { return; }
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(i.value.trim())) {
        ok = false;
        var k = i.closest('[data-jco-field]').getAttribute('data-jco-field');
        fieldError(k, txt.email);
        lines.push(labelOf(k) + ': ' + txt.email);
      }
    });
    live.forEach(function (l) {
      ok = false;
      fieldError(l.key, l.msg);
      lines.push((labelOf(l.key) ? labelOf(l.key) + ': ' : '') + l.msg);
    });
    var cond = false;
    qsa('#conditions-to-approve input[type="checkbox"]').forEach(function (c) {
      if (!c.checked) { ok = false; cond = true; fieldError(c.closest('[data-jco-field]').getAttribute('data-jco-field'), txt.conditions); }
    });
    if (cond) { lines.push(txt.conditions); }
    if (qs('input[name^="delivery_option"]') && !qs('input[name^="delivery_option"]:checked')) { ok = false; lines.push(txt.carrier); }
    var payments = qs('[data-jco-payments]');
    if (payments && !payments.hidden && qs('input[name="payment-option"]') && !qs('input[name="payment-option"]:checked')) { ok = false; lines.push(txt.payment); }
    if (needsCaptcha('checkout') && !captchaToken()) { ok = false; lines.push(txt.captcha); }
    if (!ok) {
      showErrors(lines.length ? lines : [txt.error], { title: txt.fixThese, scroll: !qs('.jco-field.has-error') });
      focusFirstError();
    }
    return ok;
  }

  /* ---------------- envío ---------------- */
  function deliveryUi() {
    qsa('.delivery-option').forEach(function (o) {
      var i = qs('input[name^="delivery_option"]', o);
      var on = i && i.checked;
      o.classList.toggle('is-on', !!on);
      var extra = qs('.js-carrier-extra-content', o);
      if (extra) { extra.hidden = !on; }
    });
  }

  /* ---------------- pago ---------------- */
  function paymentUi() {
    var sel = qs('input[name="payment-option"]:checked');
    qsa('[data-jco-pay-option]').forEach(function (o) {
      var i = qs('input[name="payment-option"]', o);
      var on = i && i === sel;
      o.classList.toggle('is-on', on);
      qsa('.js-additional-information, .js-payment-option-form', o).forEach(function (el) { el.hidden = !on; });
    });
    var total = applyFee(sel);
    var label = qs('[data-jco-pay-label]');
    var btn = qs('[data-jco-pay]');
    if (!label || !btn) { return; }
    if (sel && sel.classList.contains('binary')) {
      var name = qs('label[for="' + sel.id + '"] b', root);
      label.textContent = (txt.continueWith || 'Continuar con %s').replace('%s', name ? name.textContent : '');
    } else {
      label.textContent = (label.getAttribute('data-tpl') || '%s').replace('%s', total);
    }
    mbar();
    // los botones propios de los módulos "binarios" (PayPal...) se ocultan hasta guardar los datos
    qsa('.js-payment-binary').forEach(function (b) { b.style.display = 'none'; });
    var conf = document.getElementById('payment-confirmation');
    if (conf) { conf.style.display = ''; }
  }

  /**
   * Comisión del método de pago. El cobro lo hace siempre el propio módulo al crear el pedido; aquí solo se enseña
   * en el resumen y en el botón. Se lee, por este orden:
   *  1. [data-summary] con JSON (josracodfee, josrapaypal...).
   *  2. Marcas de otros módulos en su información adicional: atributos fee_amount / total_amount / no_fee o ids
   *     que acaban en «fee» y «total» (paypalwithfee y demás módulos de 4webs, y similares).
   *  3. El importe del nombre del método, tipo «Pagar con PayPal + 3,57 €» o «(+3,57 € de comisión)».
   * Si el módulo cambia el total en el servidor y avisa con updateCart, se repinta el resumen (ver más abajo).
   */
  function parseMoney(str) {
    var m = String(str || '').replace(/ /g, ' ').match(/-?\d[\d.,\s']*/);
    if (!m) { return null; }
    var n = m[0].replace(/[\s']/g, '');
    var lc = n.lastIndexOf(','), ld = n.lastIndexOf('.');
    var dec = lc > ld ? ',' : '.';
    var parts = n.split(dec);
    if (parts.length > 1 && parts[parts.length - 1].length === 3 && (dec === ',' ? ld === -1 : lc === -1) && parts.length === 2 && n.length > 4) {
      // «1.234» o «1,234» sin más separadores: es de miles
      return parseFloat(n.replace(/[.,]/g, ''));
    }
    var intPart = parts.slice(0, -1).join('').replace(/[.,]/g, '');
    var v = parseFloat((parts.length > 1 ? intPart + '.' + parts[parts.length - 1] : n.replace(/[.,]/g, '')));
    return isNaN(v) ? null : v;
  }

  function formatMoney(v) {
    try {
      return new Intl.NumberFormat(String(cfg.locale || cfg.lang || 'es').replace('_', '-'), { style: 'currency', currency: cfg.currency || 'EUR' }).format(v);
    } catch (e) {
      return v.toFixed(2).replace('.', ',') + ' €';
    }
  }

  function feeFromModule(sel) {
    var info = document.getElementById(sel.id + '-additional-information');
    var data = null;
    if (info) {
      // 1. formato propio (josracodfee, josrapaypal...)
      var holder = info.querySelector('[data-summary]');
      if (holder) {
        try { data = JSON.parse(holder.getAttribute('data-summary')); } catch (e) { data = null; }
        if (data && data.fee) {
          return { label: data.label || '', fee: data.fee, total: data.mode === 'two' && data.total_incl ? data.total_incl : (data.total_one || data.total_incl || '') };
        }
      }
      // 2. marcas de otros módulos
      var feeEl = info.querySelector('[fee_amount], [data-fee-amount], [data-fee]');
      if (!feeEl) {
        feeEl = qsa('[id]', info).filter(function (el) { return /(^|[_-])fee$/i.test(el.id); })[0] || null;
      }
      if (feeEl) {
        var noFee = feeEl.getAttribute('no_fee') || feeEl.getAttribute('data-no-fee');
        if (noFee === 'true' || noFee === '1') { return null; }
        var feeTxt = feeEl.getAttribute('fee_amount') || feeEl.getAttribute('data-fee-amount') || feeEl.getAttribute('data-fee') || feeEl.textContent;
        var feeNum = parseMoney(feeTxt);
        if (feeNum && feeNum > 0) {
          var totEl = info.querySelector('[total_amount], [data-total-amount]')
            || qsa('[id]', info).filter(function (el) { return /(^|[_-])total$/i.test(el.id); })[0] || null;
          var totTxt = totEl ? (totEl.getAttribute('total_amount') || totEl.getAttribute('data-total-amount') || totEl.textContent) : '';
          var labEl = qsa('[id]', info).filter(function (el) { return /t_?fee$/i.test(el.id) && el !== feeEl; })[0];
          if (!labEl && feeEl.previousElementSibling && feeEl.previousElementSibling.tagName === 'DT') { labEl = feeEl.previousElementSibling; }
          return {
            label: labEl ? labEl.textContent.trim() : (cfg.feeLabel || ''),
            fee: String(feeTxt).trim(),
            total: totTxt && parseMoney(totTxt) ? String(totTxt).trim() : '',
            amount: feeNum
          };
        }
      }
    }
    // 3. importe en el nombre del método, solo si lleva símbolo o código de moneda (evita «+ de 3 meses»)
    var lab = document.querySelector('label[for="' + sel.id + '"]');
    var name = lab ? lab.textContent.replace(/\s+/g, ' ') : '';
    var cur = '(?:€|\\$|£|EUR|USD|GBP' + (cfg.currency ? '|' + String(cfg.currency).replace(/[^A-Z]/gi, '') : '') + ')';
    var mm = name.match(new RegExp('\\+\\s*(' + cur + '\\s?\\d[\\d.,]*|\\d[\\d.,]*\\s?' + cur + ')'));
    if (mm) {
      var n = parseMoney(mm[1]);
      if (n && n > 0) { return { label: cfg.feeLabel || '', fee: formatMoney(n), total: '', amount: n }; }
    }
    return null;
  }

  function applyFee(sel) {
    var row = qs('[data-jco-fee]');
    var totalEl = qs('[data-jco-total]');
    if (!totalEl) { return ''; }
    var base = totalEl.getAttribute('data-base') || totalEl.textContent;
    var data = sel ? feeFromModule(sel) : null;
    if (data && data.fee) {
      var total = data.total;
      if (!total) {
        var baseNum = parseFloat(totalEl.getAttribute('data-base-amount'));
        if (isNaN(baseNum)) { baseNum = parseMoney(base); }
        var feeNum = data.amount || parseMoney(data.fee);
        total = baseNum !== null && !isNaN(baseNum) && feeNum ? formatMoney(baseNum + feeNum) : base;
      }
      if (row) {
        qs('[data-jco-fee-label]', row).textContent = data.label || cfg.feeLabel || '';
        qs('[data-jco-fee-value]', row).textContent = data.fee;
        row.hidden = false;
      }
      totalEl.textContent = total;
      return total;
    }
    if (row) { row.hidden = true; }
    totalEl.textContent = base;
    return base;
  }

  /**
   * Módulos que cambian el total en el servidor (override de Cart, producto o regla de comisión...) y avisan con
   * el evento updateCart de PrestaShop, como en el checkout normal: se pide el resumen nuevo.
   * Tras repintar el resumen el checkout emite updatedCart; si algún módulo contesta a eso con un updateCart,
   * se ignora durante un momento para no entrar en un bucle de repintados.
   */
  var lastSummaryAt = 0;
  (function listenCartUpdates() {
    var refresh = debounce(function () { post('summary', {}, ['summary']); }, 250);
    function bind() {
      if (!window.prestashop || typeof window.prestashop.on !== 'function') { return false; }
      window.prestashop.on('updateCart', function (ev) {
        if (ev && ev.reason && ev.reason.linkAction && /add-to-cart|delete-from-cart|update/.test(ev.reason.linkAction)) { return; }
        if (Date.now() - lastSummaryAt < 1500) { return; }
        refresh();
      });
      return true;
    }
    if (!bind()) { document.addEventListener('DOMContentLoaded', bind); }
  })();

  function submitPayment() {
    var sel = qs('input[name="payment-option"]:checked');
    var payments = qs('[data-jco-payments]');
    if (!sel && payments && payments.hidden) {
      // pedido gratis: la opción "free_order" llega marcada; si no, se busca cualquier formulario
      sel = qs('input[name="payment-option"]');
    }
    if (!sel) { lockPay(false); showErrors([txt.payment]); return; }
    if (sel.hasAttribute('data-jco-pending')) { lockPay(false); showErrors([txt.payGone]); return; }
    if (sel.classList.contains('binary')) {
      var mod = sel.getAttribute('data-module-name');
      var conf = document.getElementById('payment-confirmation');
      if (conf) { conf.style.display = 'none'; }
      qsa('.js-payment-binary').forEach(function (b) { b.style.display = 'none'; });
      qsa('.js-payment-' + mod).forEach(function (b) { b.style.display = ''; b.classList.remove('disabled'); });
      lockPay(false);
      return;
    }
    var holder = document.getElementById('pay-with-' + sel.id + '-form');
    var form = holder ? holder.querySelector('form') : null;
    if (!form) { lockPay(false); showErrors([txt.error]); return; }
    // opción sin dirección de pago (PayPal en modo «En contexto» solo funciona con su botón en el checkout normal)
    if (form.id === 'payment-' + sel.id + '-form' && !form.getAttribute('action')) { lockPay(false); showErrors([txt.payNoAction]); return; }
    emit('jcoBeforePayment', { option: sel.id });
    payAllowed = true;
    if (typeof form.requestSubmit === 'function') {
      form.requestSubmit();
    } else {
      var b = form.querySelector('[type="submit"]');
      if (b) { b.click(); } else { form.submit(); }
    }
  }

  /*
   * Ningún formulario de pago sale sin haber guardado antes cliente y direcciones en el carrito: si se envía por
   * otro camino (Enter en un campo, el JavaScript de un módulo, un botón propio...), se para y se hace el
   * proceso normal de «Pagar». Hay pagos que crean el pedido nada más empezar (Aplazame con «crear pedido
   * primero», transferencia...) con el carrito tal como esté.
   */
  var payAllowed = false;
  root.addEventListener('submit', function (e) {
    var f = e.target;
    if (!f || !f.closest || !f.closest('[data-jco-block="payment"]') || payAllowed) { return; }
    e.preventDefault();
    e.stopImmediatePropagation();
    if (!busyPay) { pay(); }
  }, true);

  function lockPay(on) {
    qsa('[data-jco-pay], [data-jco-pay-proxy]', document).forEach(function (b) {
      b.disabled = on;
      b.classList.toggle('is-busy', on);
    });
  }

  var busyPay = false;
  function pay() {
    if (busy) { return; }
    if (!validate()) { return; }
    lockPay(true);
    busyPay = true;
    var picked = qs('input[name="payment-option"]:checked');
    var wantKey = picked ? picked.getAttribute('data-jco-key') : '';
    post('submit', {}, ['payment']).then(function (resp) {
      busyPay = false;
      if (!resp || !resp.ok) {
        if (window.console && console.warn) { console.warn('[josracheckout] no se ha podido completar', resp); }
        lockPay(false);
        if (resp && (resp.fieldErrors || (resp.errors && resp.errors.length))) {
          if (!resp.reload) { reportErrors(resp.fieldErrors || {}, resp.errors || [], resp.labels || {}); }
        } else if (!resp || !resp.reload) {
          showErrors([txt.error]);
        }
        resetCaptchas();
        return;
      }
      // al repintar los pagos con el cliente ya creado, la opción elegida tiene que seguir ahí: nunca se paga con otra
      var now = qs('input[name="payment-option"]:checked');
      if (wantKey && (!now || now.getAttribute('data-jco-key') !== wantKey)) {
        if (now) { now.checked = false; paymentUi(); }
        lockPay(false);
        showErrors([txt.payGone]);
        return;
      }
      forget();
      forgetChecks();
      submitPayment();
    });
  }

  /* ---------------- antispam: pmcaptcha (Cloudflare Turnstile) ---------------- */
  function pm() { return window.pmcaptcha && window.pmcaptcha.siteKey ? window.pmcaptcha : null; }
  function needsCaptcha(where) {
    var c = pm();
    if (!c || !c.forms) { return false; }
    if (where === 'login') { return c.forms.indexOf('customer_login') !== -1; }
    if (!qs('[data-jco-customer]')) { return false; } // ya identificado
    return c.forms.indexOf('customer_registration') !== -1 || c.forms.indexOf('guest_checkout') !== -1;
  }
  function loadTurnstile(cb) {
    if (window.turnstile && window.turnstile.render) { cb(); return; }
    captcha.queue.push(cb);
    if (captcha.loading) { return; }
    captcha.loading = true;
    window.jcoTurnstileReady = function () { var q = captcha.queue; captcha.queue = []; q.forEach(function (f) { f(); }); };
    var s = document.createElement('script');
    s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=jcoTurnstileReady';
    s.async = true;
    s.defer = true;
    document.head.appendChild(s);
  }
  function renderCaptcha(where) {
    var box = qs('[data-jco-captcha="' + where + '"]');
    if (!box || !needsCaptcha(where) || box.getAttribute('data-done')) { return; }
    box.setAttribute('data-done', '1');
    loadTurnstile(function () {
      if (!document.body.contains(box)) { return; }
      try {
        if (captcha.ids[where] !== undefined) { try { window.turnstile.remove(captcha.ids[where]); } catch (e) { /* ya no existe */ } }
        captcha.ids[where] = window.turnstile.render(box, { sitekey: pm().siteKey, language: pm().lang || 'auto' });
      } catch (e) { /* sin captcha */ }
    });
  }
  function renderCaptchas() {
    renderCaptcha('checkout');
    var login = qs('[data-jco-login]');
    if (login && !login.hidden) { renderCaptcha('login'); }
  }
  function captchaToken(where) {
    var id = captcha.ids[where || 'checkout'];
    if (id === undefined || !window.turnstile) { return ''; }
    try { return window.turnstile.getResponse(id) || ''; } catch (e) { return ''; }
  }
  function resetCaptchas() {
    Object.keys(captcha.ids).forEach(function (k) { try { window.turnstile.reset(captcha.ids[k]); } catch (e) { /* nada */ } });
  }

  /* ---------------- buscador de direcciones (Photon, OpenStreetMap) ---------------- */
  function initPhoton() {
    if (!cfg.photon) { return; }
    qsa('[data-jco-addr][data-jco-photon] [data-jco-street]').forEach(function (input) {
      if (input.getAttribute('data-photon')) { return; }
      input.setAttribute('data-photon', '1');
      input.setAttribute('autocomplete', 'off');
      var wrap = input.closest('.jco-field');
      var list = document.createElement('div');
      list.className = 'jco-ac';
      list.hidden = true;
      wrap.appendChild(list);
      var items = [];
      var active = -1;
      var form = input.closest('[data-jco-addr]');

      function iso() {
        var c = qs('[data-jco-country]', form);
        return c && cfg.photonCountries ? cfg.photonCountries[c.value] : null;
      }
      function close() { list.hidden = true; list.innerHTML = ''; items = []; active = -1; }
      function pick(f) {
        var pr = f.properties || {};
        var street = pr.street || pr.name || '';
        if (pr.housenumber) { street += ', ' + pr.housenumber; }
        input.value = street;
        var city = qs('[data-jco-city]', form);
        if (city && (pr.city || pr.town || pr.village || pr.locality)) { city.value = pr.city || pr.town || pr.village || pr.locality; }
        var pc = qs('[data-jco-postcode]', form);
        if (pc && pr.postcode) { pc.value = pr.postcode; }
        var st = qs('[data-jco-state]', form);
        if (st && (pr.county || pr.state)) {
          var wanted = [norm(pr.county), norm(pr.state)];
          for (var i = 0; i < st.options.length; i++) {
            var o = norm(st.options[i].text);
            if (o && (wanted.indexOf(o) !== -1 || wanted.some(function (w) { return w && (w.indexOf(o) !== -1 || o.indexOf(w) !== -1); }))) {
              if (st.value !== st.options[i].value) {
                st.value = st.options[i].value;
                st.dispatchEvent(new Event('change', { bubbles: true }));
              }
              break;
            }
          }
        }
        input.dispatchEvent(new Event('input', { bubbles: true }));
        close();
      }
      function render(features) {
        list.innerHTML = '';
        items = [];
        active = -1;
        features.forEach(function (f) {
          var pr = f.properties || {};
          var b = document.createElement('button');
          b.type = 'button';
          b.className = 'jco-ac__item';
          var main = (pr.street || pr.name || '') + (pr.housenumber ? ', ' + pr.housenumber : '');
          var rest = [pr.postcode, pr.city || pr.town || pr.village || pr.locality, pr.county || pr.state].filter(Boolean).join(' · ');
          b.innerHTML = '<b></b><span></span>';
          b.firstChild.textContent = main;
          b.lastChild.textContent = rest;
          b.addEventListener('mousedown', function (e) { e.preventDefault(); pick(f); });
          list.appendChild(b);
          items.push(b);
        });
        var manual = document.createElement('button');
        manual.type = 'button';
        manual.className = 'jco-ac__item jco-ac__manual';
        manual.textContent = txt.manual;
        manual.addEventListener('mousedown', function (e) { e.preventDefault(); close(); });
        list.appendChild(manual);
        list.hidden = !features.length;
      }
      var search = debounce(function () {
        var q = input.value.trim();
        var code = iso();
        if (q.length < 4 || !code) { close(); return; }
        var lang = ['de', 'en', 'fr', 'it'].indexOf(cfg.lang) !== -1 ? '&lang=' + cfg.lang : '';
        fetch('https://photon.komoot.io/api/?limit=8' + lang + '&q=' + encodeURIComponent(q + ' ' + code))
          .then(function (r) { return r.json(); })
          .then(function (data) {
            var feats = (data.features || []).filter(function (f) {
              var pr = f.properties || {};
              return String(pr.countrycode || '').toLowerCase() === code && (pr.street || pr.type === 'street' || pr.type === 'house');
            }).slice(0, 5);
            if (document.activeElement === input) { render(feats); }
          })
          .catch(close);
      }, 320);
      input.addEventListener('input', function (e) { if (e.isTrusted !== false) { search(); } });
      input.addEventListener('blur', function () { setTimeout(close, 150); });
      input.addEventListener('keydown', function (e) {
        if (list.hidden || !items.length) { return; }
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          e.preventDefault();
          active = (active + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
          items.forEach(function (b, i) { b.classList.toggle('is-active', i === active); });
        } else if (e.key === 'Enter' && active >= 0) {
          e.preventDefault();
          items[active].dispatchEvent(new MouseEvent('mousedown'));
        } else if (e.key === 'Escape') {
          close();
        }
      });
    });
  }

  /* ---------------- recordar lo escrito (solo en el navegador) ---------------- */
  var storeKey = 'jco:' + cfg.idShop;
  function remembered() {
    if (!cfg.remember) { return {}; }
    try { return JSON.parse(window.localStorage.getItem(storeKey) || '{}') || {}; } catch (e) { return {}; }
  }
  var remember = debounce(function () {
    if (!cfg.remember) { return; }
    var data = {};
    qsa('input[type="text"][name], input[type="email"][name], input[type="tel"][name], textarea[name]').forEach(function (el) {
      if (/password/.test(el.name)) { return; }
      if (/^(customer|delivery|invoice)\[/.test(el.name) || el.name === 'jco[message]' || el.name === 'jco[gift_message]') {
        if (el.value) { data[el.name] = el.value; }
      }
    });
    try { window.localStorage.setItem(storeKey, JSON.stringify(data)); } catch (e) { /* modo privado */ }
  }, 400);
  function restoreRemembered() {
    var data = remembered();
    Object.keys(data).forEach(function (name) {
      qsa('[name="' + name.replace(/"/g, '') + '"]').forEach(function (el) {
        if ((el.tagName === 'TEXTAREA' || /^(text|email|tel)$/.test(el.type)) && !el.value) { el.value = data[name]; }
      });
    });
  }
  function forget() { try { window.localStorage.removeItem(storeKey); } catch (e) { /* nada */ } }

  /* ---------------- casillas (privacidad, condiciones, newsletter...): fijas durante la sesión ---------------- */
  var checksKey = 'jco-checks:' + cfg.idShop;
  var checksMem = {};
  function isSessionCheck(el) {
    return el && el.type === 'checkbox' && el.name && el.name.indexOf('jco[') !== 0
      && !el.closest('[data-jco-block="payment"]') && !el.closest('[data-jco-block="delivery"]');
  }
  function readChecks() {
    try { return JSON.parse(window.sessionStorage.getItem(checksKey) || 'null') || checksMem; } catch (e) { return checksMem; }
  }
  function saveCheck(el) {
    var map = readChecks();
    map[el.name] = !!el.checked;
    checksMem = map;
    try { window.sessionStorage.setItem(checksKey, JSON.stringify(map)); } catch (e) { /* modo privado: queda en memoria */ }
  }
  function restoreChecks() {
    var map = readChecks();
    qsa('input[type="checkbox"][name]').forEach(function (el) {
      if (isSessionCheck(el) && Object.prototype.hasOwnProperty.call(map, el.name) && el.checked !== map[el.name]) {
        el.checked = map[el.name];
      }
    });
  }
  function forgetChecks() { checksMem = {}; try { window.sessionStorage.removeItem(checksKey); } catch (e) { /* nada */ } }

  /* ---------------- medio de pago marcado al entrar (configurable) ---------------- */
  function paymentDefault() {
    // el de la zona del cliente viene en el bloque de pagos (cambia al cambiar de dirección); si no, el general
    var holder = qs('[data-jco-payments]');
    var d = holder && holder.hasAttribute('data-jco-pay-default') ? holder.getAttribute('data-jco-pay-default') : cfg.paymentDefault;
    if (!d || qs('input[name="payment-option"]:checked')) { return; }
    var el = d === '__first' ? null : qs('input[name="payment-option"][data-module-name="' + d.replace(/"/g, '') + '"]');
    if (!el) { el = qs('input[name="payment-option"]'); }
    if (el) { el.checked = true; }
  }

  /* ---------------- «Ver más formas de pago» ---------------- */
  // una vez abierto se queda abierto aunque se repinten los pagos (cambio de dirección, transporte...)
  var payMoreOpen = false;
  function payMore() {
    payMoreOpen = true;
    qsa('.jco-opt--more').forEach(function (o) { o.hidden = false; });
    qsa('[data-jco-pay-more]').forEach(function (b) { b.hidden = true; });
  }
  function payMoreSync() {
    var sel = qs('input[name="payment-option"]:checked');
    // también si la marcada (la de antes o la predeterminada) está entre las plegadas
    if (payMoreOpen || (sel && sel.closest('.jco-opt--more'))) { payMore(); }
  }

  /* ---------------- barra del móvil ---------------- */
  function mbar() {
    var t = qs('[data-jco-total]');
    var m = qs('[data-jco-mbar-total]');
    if (t && m) { m.textContent = t.textContent; }
  }

  /* ---------------- direcciones guardadas: la elegida + buscador ---------------- */
  function savedData() {
    var el = qs('[data-jco-addr-data]');
    if (!el) { return []; }
    try { return JSON.parse(el.textContent) || []; } catch (e) { return []; }
  }
  function pickerOf(which) { return qs('[data-jco-picker="' + which + '"]'); }
  function renderPicker(which, q) {
    var p = pickerOf(which);
    if (!p) { return; }
    var box = qs('[data-jco-picker-results]', p);
    var words = norm(q).split(/\s+/).filter(Boolean);
    var current = (qs('[data-jco-mode="' + which + '"]') || {}).value;
    var list = savedData().filter(function (a) {
      if (String(a.id) === String(current)) { return false; }
      var t = norm(a.text);
      return words.every(function (w) { return t.indexOf(w) !== -1; });
    }).slice(0, 8);
    box.innerHTML = '';
    list.forEach(function (a) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'jco-picker__item';
      b.setAttribute('data-jco-picker-item', a.id);
      b.setAttribute('data-which', which);
      b.innerHTML = '<b></b><span></span>';
      b.firstChild.textContent = a.alias;
      if (a.short) { b.lastChild.textContent = a.short; } else { b.lastChild.innerHTML = a.html; }
      box.appendChild(b);
    });
    if (!list.length) {
      var n = document.createElement('p');
      n.className = 'jco-sub';
      n.textContent = txt.noAddress || '';
      box.appendChild(n);
    }
  }
  function setMode(which, id) {
    var input = qs('[data-jco-mode="' + which + '"]');
    var p = pickerOf(which);
    if (!input || !p) { return; }
    input.value = String(id);
    var isNew = String(id) === 'new';
    var form = qs('[data-jco-addr="' + which + '"]');
    // salir de «Editar»: la nueva dirección empieza vacía
    var edit = qs('[data-jco-edit="' + which + '"]');
    if (edit && edit.value && edit.value !== '0') {
      edit.value = '';
      if (isNew && form) {
        qsa('input[type="text"], input[type="tel"], textarea', form).forEach(function (el) { el.value = ''; });
        var bar = qs('.jco-editbar', form);
        if (bar) { bar.parentNode.removeChild(bar); }
      }
    }
    if (form) { form.hidden = !isNew; }
    var card = qs('[data-jco-picked]', p);
    if (!isNew) {
      var a = savedData().filter(function (x) { return String(x.id) === String(id); })[0];
      if (a) {
        qs('[data-jco-picked-alias]', p).textContent = a.alias;
        qs('[data-jco-picked-html]', p).innerHTML = a.html;
      }
    }
    card.hidden = isNew;
    qs('[data-jco-picker-panel]', p).hidden = true;
    qs('[data-jco-picker-new]', p).hidden = isNew;
    qs('[data-jco-picker-saved]', p).hidden = !isNew;
    if (which === 'delivery') { post('address', {}, ['delivery', 'payment', 'summary']); }
    // la de facturación también cambia impuestos (NIF-IVA, recargo...) y pagos
    else if (which === 'invoice') { post('invoice', { jco_keep_addr: 1 }, ['delivery', 'payment', 'summary']); }
  }
  /**
   * «Guardar dirección» (cliente con direcciones guardadas que edita una o añade otra): se guarda ya en su cuenta,
   * pasa a ser la elegida y se repintan direcciones, transporte, pagos y resumen. Si no se pulsa, se guarda al pagar.
   */
  function forgetSection(which) {
    if (!cfg.remember) { return; }
    var data = remembered();
    Object.keys(data).forEach(function (k) { if (k.indexOf(which + '[') === 0) { delete data[k]; } });
    try { window.localStorage.setItem(storeKey, JSON.stringify(data)); } catch (e) { /* modo privado */ }
  }
  function saveAddr(which, btn, tries) {
    if (btn && btn.disabled && !tries) { return; }
    if (busy) {
      // todavía se está buscando el código postal o recalculando el transporte: se guarda en cuanto termine
      if (btn) { btn.disabled = true; btn.classList.add('is-busy'); }
      if ((tries || 0) < 40) { setTimeout(function () { saveAddr(which, btn, (tries || 0) + 1); }, 250); }
      else if (btn) { btn.disabled = false; btn.classList.remove('is-busy'); }
      return;
    }
    var form = qs('[data-jco-addr="' + which + '"]');
    if (form) {
      qsa('.jco-field.has-error', form).forEach(function (f) { f.classList.remove('has-error'); var er = qs('[data-jco-err]', f); if (er) { er.textContent = ''; } });
    }
    if (btn) { btn.disabled = true; btn.classList.add('is-busy'); }
    post('saveaddr', { jco_which: which }, ['addresses']).then(function (resp) {
      if (btn) { btn.disabled = false; btn.classList.remove('is-busy'); }
      if (!resp || !resp.ok || !resp.saved) {
        if (resp && !resp.reload) { reportErrors(resp.fieldErrors || {}, resp.errors || [], resp.labels || {}); }
        return;
      }
      clearErrors();
      forgetSection(which);
      // el formulario queda limpio por si luego se pulsa «Nueva dirección»
      if (form) { qsa('input[type="text"], input[type="tel"], textarea', form).forEach(function (el) { el.value = ''; }); }
      var ex = { jco_blocks: 'addresses,delivery,payment,summary' };
      ex['jco[' + which + '_mode]'] = String(resp.saved);
      ex['jco[' + which + '_edit]'] = '';
      post('render', ex, ['addresses', 'delivery', 'payment', 'summary']).then(function () {
        var p = pickerOf(which);
        var card = p && qs('[data-jco-picked]', p);
        if (!card) { return; }
        var ok = document.createElement('p');
        ok.className = 'jco-saved-ok';
        ok.setAttribute('role', 'status');
        ok.textContent = '\u2713 ' + (txt.addrSaved || '');
        card.appendChild(ok);
        p.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(function () { if (ok.parentNode) { ok.parentNode.removeChild(ok); } }, 5000);
      });
    });
  }

  function openPicker(which) {
    var p = pickerOf(which);
    if (!p) { return; }
    var panel = qs('[data-jco-picker-panel]', p);
    panel.hidden = false;
    var q = qs('[data-jco-picker-q]', p);
    q.value = '';
    renderPicker(which, '');
    panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    try { q.focus({ preventScroll: true }); } catch (e) { q.focus(); }
  }

  /* ---------------- condiciones, privacidad...: en ventana, sin salir de la compra ---------------- */
  var modal = null;
  function closeModal() {
    if (!modal) { return; }
    modal.remove();
    modal = null;
    document.documentElement.classList.remove('jco-modal-open');
  }
  function openModal(href, title) {
    closeModal();
    var sameSite = false;
    try { sameSite = new URL(href, window.location.href).host === window.location.host; } catch (e) { sameSite = false; }
    if (!sameSite) { window.open(href, '_blank', 'noopener'); return; }
    var url = href + (href.indexOf('?') === -1 ? '?' : '&') + 'content_only=1';
    modal = document.createElement('div');
    modal.className = 'jco-modal';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.innerHTML = '<div class="jco-modal__box"><div class="jco-modal__head"><b></b><a class="jco-link" target="_blank" rel="noopener"></a><button type="button" class="jco-modal__x" aria-label="Cerrar">&times;</button></div><iframe class="jco-modal__frame"></iframe></div>';
    modal.querySelector('b').textContent = title || '';
    var tab = modal.querySelector('a');
    tab.href = href;
    tab.textContent = txt.newTab || '';
    modal.querySelector('iframe').src = url;
    modal.addEventListener('click', function (e) {
      if (e.target === modal || e.target.closest('.jco-modal__x')) { closeModal(); }
    });
    document.body.appendChild(modal);
    document.documentElement.classList.add('jco-modal-open');
    modal.querySelector('.jco-modal__x').focus();
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { closeModal(); } });

  /* ---------------- comprobación mientras se escribe (DNI, NIF-IVA, teléfono...) ---------------- */
  var LIVE = ['dni', 'vat_number', 'phone', 'phone_mobile', 'postcode'];
  function liveInfo(el) {
    var m = el && el.name ? el.name.match(/^(delivery|invoice)\[([a-z_]+)\]$/) : null;
    return m && LIVE.indexOf(m[2]) !== -1 ? { which: m[1], field: m[2] } : null;
  }
  var liveTimers = {};
  function liveCheck(el, delay) {
    var info = liveInfo(el);
    if (!info) { return; }
    var key = info.which + '.' + info.field;
    clearTimeout(liveTimers[key]);
    liveTimers[key] = setTimeout(function () {
      if (!String(el.value || '').trim()) { fieldOk(key); return; }
      var body = collect({ which: info.which, 'fields[]': info.field });
      body.set('jco_action', 'check');
      fetch(cfg.url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (r) {
          if (r && r.token) { cfg.token = r.token; }
          if (!r || !r.checks) { return; }
          Object.keys(r.checks).forEach(function (k) {
            if (r.checks[k] && r.checks[k].length) { fieldError(k, r.checks[k]); } else { fieldOk(k); }
          });
        })
        .catch(function () { /* se comprobará al pagar */ });
    }, delay);
  }
  function fieldOk(key) {
    var f = qs('[data-jco-field="' + key + '"]');
    if (!f) { return; }
    f.classList.remove('has-error', 'is-ok');
    var e = qs('[data-jco-err]', f);
    if (e) { e.textContent = ''; }
  }
  function fieldGood(key, msg) {
    var f = qs('[data-jco-field="' + key + '"]');
    if (!f) { return; }
    f.classList.remove('has-error');
    f.classList.add('is-ok');
    var e = qs('[data-jco-err]', f);
    if (e) { e.textContent = msg; }
  }

  /* ---------------- email (¿ya tiene cuenta?) y contraseña (reglas de la tienda) ---------------- */
  var custTimer = {};
  function customerCheck(field, delay) {
    clearTimeout(custTimer[field]);
    custTimer[field] = setTimeout(function () {
      var input = qs('input[name="customer[' + field + ']"]');
      if (!input || !visible(input)) { return; }
      var key = 'customer.' + field;
      var note = field === 'email' ? qs('[data-jco-field="customer.email"] [data-jco-note]') : null;
      if (!String(input.value || '').trim()) { fieldOk(key); if (note) { note.hidden = true; } return; }
      var body = collect({ which: 'customer', 'fields[]': field });
      body.set('jco_action', 'check');
      fetch(cfg.url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (r) {
          if (r && r.token) { cfg.token = r.token; }
          if (!r || !r.checks) { return; }
          var errs = r.checks[key] || [];
          if (errs.length) { fieldError(key, errs); } else if (r.good && r.good[key]) { fieldGood(key, r.good[key]); } else { fieldOk(key); }
          if (note) {
            var exists = (r.notes && r.notes[key]) || (errs.length && r.exists);
            note.innerHTML = '';
            if (exists) {
              if (r.notes && r.notes[key]) { var sp = document.createElement('span'); sp.textContent = r.notes[key] + ' '; note.appendChild(sp); }
              var b = document.createElement('button');
              b.type = 'button';
              b.className = 'jco-btn jco-btn--small';
              b.setAttribute('data-jco-login-with', '');
              b.textContent = txt.login || 'Iniciar sesión';
              note.appendChild(b);
            }
            note.hidden = !exists;
          }
        })
        .catch(function () { /* se comprobará al pagar */ });
    }, delay || 0);
  }

  function toggleEye(btn) {
    var inp = btn.parentNode.querySelector('input');
    if (!inp) { return; }
    var show = inp.type === 'password';
    inp.type = show ? 'text' : 'password';
    btn.classList.toggle('is-on', show);
    var l = show ? (txt.hide || '') : (txt.show || '');
    btn.setAttribute('aria-label', l);
    btn.title = l;
  }

  /* ---------------- tipo de factura y segunda dirección ---------------- */
  var invoiceTouched = false;
  /* nombre y apellidos de la dirección principal: se copian de «Tus datos» mientras el cliente no los cambie */
  var namesTouched = {};
  function syncNames() {
    if (!cfg.namesSync) { return; }
    var form = qs('[data-jco-addr][data-jco-main]');
    if (!form) { return; }
    var which = form.getAttribute('data-jco-addr');
    ['firstname', 'lastname'].forEach(function (n) {
      var src = qs('input[name="customer[' + n + ']"]');
      var dst = qs('input[name="' + which + '[' + n + ']"]', form);
      if (!src || !dst || namesTouched[which + n]) { return; }
      if (dst.value !== src.value) { dst.value = src.value; }
    });
  }
  var lastPc = { key: '', city: '' };
  function isBiz() {
    var r = qs('[data-jco-itype]:checked') || qs('input[name="jco[invoice_type]"]');
    return !!(r && r.value && r.value !== 'particular');
  }
  function modeOf(which) { var m = qs('[data-jco-mode="' + which + '"]'); return m ? m.value : 'new'; }
  /** Copia los campos de una dirección a la otra; devuelve los valores para mandarlos tal cual (las provincias cambian con el país) */
  function copyAddr(from, to, only, extra) {
    var src = qs('[data-jco-addr="' + from + '"]');
    if (!src) { return extra; }
    qsa('input[name], select[name], textarea[name]', src).forEach(function (el) {
      var m = el.name.match(/^[a-z]+\[([a-z_0-9]+)\]$/i);
      if (!m || (only && only.indexOf(m[1]) === -1) || el.type === 'hidden' || el.type === 'checkbox' || el.type === 'radio') { return; }
      var name = to + '[' + m[1] + ']';
      extra[name] = el.value;
      var dst = qs('[name="' + name + '"]');
      if (dst) { dst.value = el.value; }
    });
    return extra;
  }
  function clearAddr(which, names, extra) {
    names.forEach(function (n) {
      var name = which + '[' + n + ']';
      var el = qs('[name="' + name + '"]');
      if (el) { el.value = ''; extra[name] = ''; }
    });
    return extra;
  }

  /* ---------------- regalos a elegir (josra_giftproduct): al elegir o cambiar, se repinta ---------------- */
  // el regalo pesa y está en el carrito: puede cambiar el transporte y el resumen
  document.addEventListener('josragift:changed', function () {
    post('render', { jco_blocks: 'delivery,payment,summary' }, ['delivery', 'payment', 'summary']);
  });

  /* ---------------- eventos ---------------- */
  root.addEventListener('change', function (e) {
    var t = e.target;
    if (!t || !t.matches) { return; }
    if (isSessionCheck(t)) { saveCheck(t); }

    // código postal (y ciudad) de la entrega: algunos transportistas dan precio con ellos
    if (t.matches('[data-jco-addr="delivery"] [data-jco-postcode], [data-jco-addr="delivery"] [data-jco-city]')) {
      var pcIn = qs('[data-jco-addr="delivery"] [data-jco-postcode]');
      var pcv = pcIn ? String(pcIn.value || '').trim() : '';
      var key = pcv + '|' + (t.matches('[data-jco-city]') ? String(t.value || '').trim() : lastPc.city);
      if (pcv.length >= 3 && key !== lastPc.key) {
        lastPc.key = key;
        if (t.matches('[data-jco-city]')) { lastPc.city = String(t.value || '').trim(); }
        post('address', { jco_keep_addr: 1 }, ['delivery', 'payment', 'summary']);
      }
      return;
    }
    if (t.matches('[data-jco-country], [data-jco-state]')) {
      var form = t.closest('[data-jco-addr]');
      if (form && form.getAttribute('data-jco-addr') === 'delivery') {
        post('address', {}, ['addresses', 'delivery', 'payment', 'summary']);
      } else if (t.matches('[data-jco-country]')) {
        post('fields', {}, ['addresses']);
      }
      return;
    }
    if (t.matches('[data-jco-itype]')) {
      // cambian los campos fiscales (razón social, NIF/CIF, recargo...), los títulos y qué dirección factura:
      // también hay que recalcular impuestos, transporte y pagos
      post('invoice', {}, ['customer', 'addresses', 'delivery', 'payment', 'summary']);
      return;
    }
    if (t.matches('[data-jco-invoice-other]')) {
      var on = t.checked;
      var biz = isBiz();
      var extra = {};
      var dNew = modeOf('delivery') === 'new';
      if (biz && on) {
        // lo escrito era el domicilio fiscal: pasa a «Domicilio fiscal» y la entrega empieza vacía
        if (dNew) {
          copyAddr('delivery', 'invoice', null, extra);
          clearAddr('delivery', ['address1', 'address2', 'postcode', 'city', 'company', 'vat_number', 'other'], extra);
          extra['jco[invoice_mode]'] = 'new';
        } else {
          extra['jco[invoice_mode]'] = modeOf('delivery');
        }
      } else if (biz && !on) {
        // vuelve a ser una sola dirección: la del domicilio fiscal
        if (modeOf('invoice') === 'new') {
          copyAddr('invoice', 'delivery', null, extra);
          extra['jco[delivery_mode]'] = 'new';
        } else {
          extra['jco[delivery_mode]'] = modeOf('invoice');
        }
      } else if (on && !invoiceTouched && modeOf('invoice') === 'new') {
        // particular: la facturación empieza con el nombre y el país de la entrega
        copyAddr('delivery', 'invoice', ['firstname', 'lastname', 'id_country', 'id_state'], extra);
      }
      var inv = qs('[data-jco-invoice]');
      if (inv) { inv.hidden = !on; }
      if (biz && !on) {
        post('address', extra, ['addresses', 'delivery', 'payment', 'summary']);
      } else {
        post('invoice', extra, ['addresses', 'delivery', 'payment', 'summary']);
      }
      return;
    }
    if (t.matches('[data-jco-create-account]')) {
      var pw = qs('[data-jco-password]');
      if (pw) { pw.hidden = !t.checked; }
      var pf = pw ? qs('.jco-field', pw) : null;
      if (pf) { pf.classList.toggle('is-required', t.checked); }
      customerCheck('email');
      return;
    }
    if (t.matches('input[name^="delivery_option"]')) {
      deliveryUi();
      var extra = {};
      extra[t.name] = t.value;
      post('carrier', extra, ['payment', 'summary']).then(function () {
        emit('updatedDeliveryForm', { dataForm: [{ name: t.name, value: t.value }], deliveryOption: $j(t.closest('.delivery-option')), resp: {} });
      });
      return;
    }
    if (t.matches('[data-jco-giftwrap]')) {
      var msg = qs('[data-jco-gift-msg]');
      var gt = qs('[data-jco-gift-toggle]');
      if (msg && gt) { msg.hidden = !gt.checked; }
      post('giftwrap', {}, ['summary']);
      return;
    }
    if (t.name === 'payment-option') {
      paymentUi();
      return;
    }
    if (t.closest('.jco-field.has-error')) {
      var fe = t.closest('.jco-field');
      fe.classList.remove('has-error');
      var er = qs('[data-jco-err]', fe);
      if (er) { er.textContent = ''; }
    }
  });

  root.addEventListener('input', function (e) {
    if (e.target && e.target.matches && e.target.matches('[data-jco-picker-q]')) {
      renderPicker(e.target.closest('[data-jco-picker]').getAttribute('data-jco-picker'), e.target.value);
      return;
    }
    var fe = e.target && e.target.closest ? e.target.closest('.jco-field.has-error, .jco-field.is-ok') : null;
    if (fe) { fe.classList.remove('has-error', 'is-ok'); var er = qs('[data-jco-err]', fe); if (er) { er.textContent = ''; } }
    if (e.target && e.target.closest && e.target.closest('[data-jco-addr="invoice"]')) { invoiceTouched = true; }
    if (e.target && /^customer\[(firstname|lastname)\]$/.test(e.target.name || '')) { syncNames(); }
    var nm = e.target && e.target.name ? e.target.name.match(/^(delivery|invoice)\[(firstname|lastname)\]$/) : null;
    if (nm && e.target.closest('[data-jco-main]')) {
      var srcN = qs('input[name="customer[' + nm[2] + ']"]');
      namesTouched[nm[1] + nm[2]] = !!srcN && e.target.value !== srcN.value;
    }
    if (e.target && e.target.name === 'customer[password]') { customerCheck('password', 700); }
    if (e.target && e.target.name === 'customer[email]') {
      var nt = qs('[data-jco-field="customer.email"] [data-jco-note]');
      if (nt) { nt.hidden = true; }
    }
    remember();
    var li = liveInfo(e.target);
    // el NIF-IVA solo al salir del campo: cada comprobación puede consultar al VIES
    if (li && li.field !== 'vat_number' && (li.field !== 'dni' || String(e.target.value).replace(/[\s.-]/g, '').length >= 8)) { liveCheck(e.target, 800); }
  });
  root.addEventListener('focusout', function (e) {
    if (liveInfo(e.target)) { liveCheck(e.target, 50); }
    if (e.target && e.target.name === 'customer[email]') { customerCheck('email', 50); }
    if (e.target && e.target.name === 'customer[password]') { customerCheck('password', 50); }
  });

  root.addEventListener('click', function (e) {
    var t = e.target.closest ? e.target.closest('button, a') : null;
    if (!t || !root.contains(t)) { return; }

    if (t.hasAttribute('data-jco-pay-more')) {
      e.preventDefault();
      payMore();
      return;
    }

    // enlaces de condiciones, privacidad, newsletter... dentro de casillas: en ventana
    if (t.tagName === 'A' && t.getAttribute('href') && t.getAttribute('href').charAt(0) !== '#'
        && (t.closest('#conditions-to-approve') || t.closest('.jco-check') || t.closest('.jco-help') || t.closest('.jco-hook'))) {
      e.preventDefault();
      e.stopPropagation();
      openModal(t.href, t.textContent.trim());
      return;
    }

    if (t.hasAttribute('data-jco-eye')) { e.preventDefault(); toggleEye(t); return; }
    if (t.hasAttribute('data-jco-login-with')) {
      e.preventDefault();
      var lgw = qs('[data-jco-login]');
      var cuw = qs('[data-jco-customer]');
      var emw = qs('input[name="customer[email]"]');
      if (lgw) {
        lgw.hidden = false;
        if (cuw) { cuw.hidden = true; }
        renderCaptcha('login');
        var le = qs('[data-jco-login-email]');
        if (le && emw) { le.value = emw.value; }
        lgw.scrollIntoView({ behavior: 'smooth', block: 'center' });
        var lp = qs('[data-jco-login-password]');
        if (lp) { setTimeout(function () { lp.focus(); }, 250); }
      }
      return;
    }
    if (t.hasAttribute('data-jco-pay') || t.hasAttribute('data-jco-pay-proxy')) { e.preventDefault(); pay(); return; }
    var pk = t.closest('[data-jco-picker]');
    if (pk) {
      var which = pk.getAttribute('data-jco-picker');
      if (t.hasAttribute('data-jco-picker-open') || t.hasAttribute('data-jco-picker-saved')) { e.preventDefault(); openPicker(which); return; }
      if (t.hasAttribute('data-jco-picker-close')) { e.preventDefault(); qs('[data-jco-picker-panel]', pk).hidden = true; return; }
      if (t.hasAttribute('data-jco-picker-new')) { e.preventDefault(); setMode(which, 'new'); return; }
      if (t.hasAttribute('data-jco-picker-item')) { e.preventDefault(); setMode(which, t.getAttribute('data-jco-picker-item')); return; }
      if (t.hasAttribute('data-jco-picker-edit')) {
        // editar la dirección elegida aquí mismo: el formulario se abre con sus datos
        e.preventDefault();
        var cur = modeOf(which);
        if (!cur || cur === 'new') { return; }
        var ex = {};
        ex['jco[' + which + '_mode]'] = 'new';
        ex['jco[' + which + '_edit]'] = cur;
        ex['jco[' + which + '_load]'] = cur;
        post('fields', ex, ['addresses']).then(function () {
          var f = qs('[data-jco-addr="' + which + '"]');
          if (f) { f.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        });
        return;
      }
    }
    if (t.hasAttribute('data-jco-addr-save')) { e.preventDefault(); saveAddr(t.getAttribute('data-jco-addr-save'), t); return; }
    if (t.hasAttribute('data-jco-edit-cancel')) {
      e.preventDefault();
      var wc = t.getAttribute('data-jco-edit-cancel');
      var exc = {};
      exc['jco[' + wc + '_mode]'] = t.getAttribute('data-id');
      exc['jco[' + wc + '_edit]'] = '';
      if (wc === 'delivery') { post('address', exc, ['addresses', 'delivery', 'payment', 'summary']); } else { post('invoice', exc, ['addresses', 'delivery', 'payment', 'summary']); }
      return;
    }
    if (t.hasAttribute('data-jco-qty')) {
      e.preventDefault();
      post('cart', {
        op: t.getAttribute('data-jco-qty'),
        id_product: t.getAttribute('data-id-product'),
        id_product_attribute: t.getAttribute('data-id-product-attribute'),
        id_customization: t.getAttribute('data-id-customization')
      }, ['delivery', 'payment', 'summary']);
      return;
    }
    if (t.hasAttribute('data-jco-voucher-add')) {
      e.preventDefault();
      var code = qs('[data-jco-voucher-code]');
      if (code && code.value.trim()) { post('voucher', { code: code.value.trim() }, ['delivery', 'payment', 'summary']); }
      return;
    }
    if (t.hasAttribute('data-jco-voucher-del')) {
      e.preventDefault();
      post('voucher', { delete_rule: t.getAttribute('data-jco-voucher-del') }, ['delivery', 'payment', 'summary']);
      return;
    }
    if (t.hasAttribute('data-jco-voucher-code-fill')) {
      e.preventDefault();
      var c2 = qs('[data-jco-voucher-code]');
      if (c2) { c2.value = t.getAttribute('data-jco-voucher-code-fill'); }
      return;
    }
    if (t.hasAttribute('data-jco-toggle-login')) {
      e.preventDefault();
      var lg = qs('[data-jco-login]');
      var cu = qs('[data-jco-customer]');
      if (lg) {
        lg.hidden = !lg.hidden;
        if (cu) { cu.hidden = !lg.hidden; }
        if (!lg.hidden) { renderCaptcha('login'); var em = qs('[data-jco-login-email]'); if (em) { em.focus(); } }
      }
      return;
    }
    if (t.hasAttribute('data-jco-login-submit')) {
      e.preventDefault();
      var err = qs('[data-jco-login-err]');
      err.textContent = '';
      var p = new URLSearchParams();
      p.set('jco_action', 'login');
      p.set('token', cfg.token);
      p.set('email', qs('[data-jco-login-email]').value);
      p.set('password', qs('[data-jco-login-password]').value);
      var tk = captchaToken('login');
      if (tk) { p.set('cf-turnstile-response', tk); }
      t.disabled = true;
      fetch(cfg.url, { method: 'POST', body: p, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.text(); })
        .then(function (body) {
          var r;
          try { r = JSON.parse(body); } catch (x) { window.location.reload(); return; }
          if (r.ok || r.reload) { window.location.reload(); return; }
          t.disabled = false;
          err.textContent = (r.errors || []).join(' ');
          resetCaptchas();
        })
        .catch(function () { t.disabled = false; err.textContent = txt.network; });
    }
  });

  root.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && e.target.matches && e.target.matches('[data-jco-picker-q]')) {
      var pnl = e.target.closest('[data-jco-picker-panel]');
      if (pnl) { pnl.hidden = true; }
    }
    if (e.key === 'Enter' && e.target.matches && e.target.matches('[data-jco-voucher-code]')) {
      e.preventDefault();
      var b = qs('[data-jco-voucher-add]');
      if (b) { b.click(); }
    }
    if (e.key === 'Enter' && e.target.matches && e.target.matches('[data-jco-login-password], [data-jco-login-email]')) {
      e.preventDefault();
      var l = qs('[data-jco-login-submit]');
      if (l) { l.click(); }
    }
  });

  /* ---------------- arranque ---------------- */
  restoreRemembered();
  restoreChecks();
  syncNames();
  initPhoton();
  deliveryUi();
  paymentDefault();
  payMoreSync();
  paymentUi();
  mbar();
  renderCaptchas();
})();
