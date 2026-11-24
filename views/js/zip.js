/**
 * Josra Checkout - al escribir el código postal se rellenan la población y la provincia.
 * - Población: si el código postal tiene una, se pone (si el campo está vacío o lo había puesto esto);
 *   si tiene varias, se ofrece la lista. Siempre se puede escribir a mano.
 * - Provincia: se elige la del código postal; si se cambia a otra, se avisa (al guardar no se deja).
 * Sirve en el checkout y en las direcciones de «Mi cuenta» (mismos campos).
 *
 * @author    Josra
 */
(function () {
  'use strict';
  var cfg = window.jcoZip;
  if (!cfg || !cfg.url || !window.fetch) { return; }

  var last = {};      // por formulario: { zip, places, states, names, autoCity }
  var timers = {};
  var elems = {};     // el formulario que se ha rellenado (el checkout lo vuelve a pintar al cambiar la provincia)

  function qs(sel, el) { return (el || document).querySelector(sel); }
  function formKey(form) { return form.getAttribute('data-jco-addr') || 'address'; }
  function fieldBox(el) { return el ? el.closest('.jco-field') : null; }

  function closeList(form) {
    var box = fieldBox(qs('[data-jco-city]', form));
    var l = box ? qs('.jco-ac[data-jco-zip-list]', box) : null;
    if (l) { l.parentNode.removeChild(l); }
  }

  function setValue(el, value) {
    if (!el || el.value === value) { return; }
    el.value = value;
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  }

  function showPlaces(form, places) {
    closeList(form);
    var city = qs('[data-jco-city]', form);
    var box = fieldBox(city);
    if (!box) { return; }
    var list = document.createElement('div');
    list.className = 'jco-ac';
    list.setAttribute('data-jco-zip-list', '');
    var head = document.createElement('div');
    head.className = 'jco-ac__item jco-ac__manual';
    head.textContent = cfg.pick;
    list.appendChild(head);
    places.forEach(function (p) {
      var b = document.createElement('button');
      b.type = 'button';
      b.className = 'jco-ac__item';
      b.textContent = p;
      b.addEventListener('mousedown', function (e) {
        e.preventDefault();
        var st = last[formKey(form)];
        if (st) { st.autoCity = p; }
        setValue(qs('[data-jco-city]', form), p);
        closeList(form);
      });
      list.appendChild(b);
    });
    var other = document.createElement('button');
    other.type = 'button';
    other.className = 'jco-ac__item jco-ac__manual';
    other.textContent = cfg.other;
    other.addEventListener('mousedown', function (e) {
      e.preventDefault();
      closeList(form);
      var c = qs('[data-jco-city]', form);
      if (c) { c.focus(); }
    });
    list.appendChild(other);
    box.appendChild(list);
  }

  function stateWarning(form) {
    var st = qs('[data-jco-state]', form);
    var info = last[formKey(form)];
    var box = fieldBox(st);
    var err = box ? qs('[data-jco-err]', box) : null;
    if (!st || !err) { return; }
    var wrong = info && info.states.length && st.value && info.states.indexOf(parseInt(st.value, 10)) === -1;
    if (wrong) {
      var names = info.states.map(function (id) { return info.names[id] || ''; }).filter(Boolean).join(' / ');
      err.textContent = cfg.wrong.replace('%1$s', info.zip).replace('%2$s', names);
      box.classList.add('has-error');
      box.setAttribute('data-jco-zip-err', '1');
    } else if (box.getAttribute('data-jco-zip-err')) {
      err.textContent = '';
      box.classList.remove('has-error');
      box.removeAttribute('data-jco-zip-err');
    }
  }

  /** Lista de poblaciones y aviso de provincia otra vez, sobre el formulario recién pintado */
  function refresh(form) {
    var info = last[formKey(form)];
    if (!info) { return; }
    var city = qs('[data-jco-city]', form);
    var cur = city ? String(city.value || '').trim().toLowerCase() : '';
    if (city && info.places.length > 1 && info.places.map(function (p) { return p.toLowerCase(); }).indexOf(cur) === -1) {
      showPlaces(form, info.places);
    }
    stateWarning(form);
  }

  function apply(form, r, zip) {
    var key = formKey(form);
    elems[key] = form;
    var prev = last[key] || {};
    var info = { zip: zip, places: r.places || [], states: (r.states || []).map(function (s) { return parseInt(s, 10); }), names: r.names || {}, autoCity: prev.autoCity || '' };
    last[key] = info;

    // población: se pone si el campo está vacío o lo puso esto antes; con varias, se ofrece la lista
    var city = qs('[data-jco-city]', form);
    if (city) {
      var cur = String(city.value || '').trim();
      var ours = cur === '' || (info.autoCity && cur === info.autoCity);
      if (info.places.length === 1 && ours) {
        info.autoCity = info.places[0];
        setValue(city, info.places[0]);
        closeList(form);
      } else if (info.places.length > 1 && (ours || info.places.map(function (p) { return p.toLowerCase(); }).indexOf(cur.toLowerCase()) === -1)) {
        if (ours && cur !== '') { info.autoCity = ''; }
        showPlaces(form, info.places);
      } else {
        closeList(form);
      }
    }

    // provincia: la del código postal (si hay una sola y no está ya elegida otra que también vale)
    var st = qs('[data-jco-state]', form);
    if (st && info.states.length) {
      var now = parseInt(st.value, 10) || 0;
      if (info.states.indexOf(now) === -1 && info.states.length === 1) {
        var want = String(info.states[0]);
        for (var i = 0; i < st.options.length; i++) {
          if (st.options[i].value === want) { setValue(st, want); break; }
        }
      }
    }
    stateWarning(form);
  }

  function lookup(form) {
    var pc = qs('[data-jco-postcode]', form);
    var country = qs('[data-jco-country]', form) || qs('[name$="[id_country]"]', form);
    if (!pc || !country) { return; }
    var zip = String(pc.value || '').trim();
    var key = formKey(form);
    if (zip.replace(/[\s-]/g, '').length < 3) { delete last[key]; closeList(form); stateWarning(form); return; }
    var q = country.value + '|' + zip.toUpperCase();
    if (last[key] && last[key].q === q) { return; }
    fetch(cfg.url + (cfg.url.indexOf('?') === -1 ? '?' : '&') + 'id_country=' + encodeURIComponent(country.value) + '&postcode=' + encodeURIComponent(zip), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (r) {
        // el formulario puede haberse vuelto a pintar: se busca otra vez por su nombre
        var f = document.querySelector('[data-jco-addr="' + key + '"]') || form;
        var pcNow = qs('[data-jco-postcode]', f);
        if (!r || !r.ok || !pcNow || String(pcNow.value || '').trim() !== zip) { return; }
        apply(f, r, zip);
        last[key].q = q;
      })
      .catch(function () { /* sin ayuda: se escribe a mano */ });
  }

  function schedule(form, delay) {
    var key = formKey(form);
    clearTimeout(timers[key]);
    timers[key] = setTimeout(function () { lookup(form); }, delay);
  }

  document.addEventListener('input', function (e) {
    var t = e.target;
    if (t && t.matches && t.matches('[data-jco-addr] [data-jco-postcode]') && e.isTrusted !== false) {
      schedule(t.closest('[data-jco-addr]'), 450);
    }
  });
  document.addEventListener('change', function (e) {
    var t = e.target;
    if (!t || !t.matches) { return; }
    var form = t.closest('[data-jco-addr]');
    if (!form) { return; }
    if (t.matches('[data-jco-postcode]')) { schedule(form, 0); }
    if (t.matches('[data-jco-country]')) { delete last[formKey(form)]; closeList(form); schedule(form, 600); }
    if (t.matches('[data-jco-state]')) { stateWarning(form); }
  });
  // el checkout vuelve a pintar las direcciones (al cambiar la provincia, el país...): se recupera lo de arriba
  if (window.MutationObserver) {
    var pending = null;
    new MutationObserver(function () {
      clearTimeout(pending);
      pending = setTimeout(function () {
        Object.keys(last).forEach(function (key) {
          var f = document.querySelector('[data-jco-addr="' + key + '"]');
          var pc = f ? qs('[data-jco-postcode]', f) : null;
          if (!f || f === elems[key]) { return; }
          elems[key] = f;
          if (pc && String(pc.value || '').trim() === last[key].zip) { refresh(f); }
        });
      }, 60);
    }).observe(document.body, { childList: true, subtree: true });
  }

  document.addEventListener('focusout', function (e) {
    var t = e.target;
    if (t && t.matches && t.matches('[data-jco-addr] [data-jco-city]')) {
      var form = t.closest('[data-jco-addr]');
      setTimeout(function () { closeList(form); }, 150);
    }
  });
})();
