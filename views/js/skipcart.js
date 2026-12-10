/**
 * Josra Checkout - «Saltar la página del carrito»
 * Quita el botón «Carrito» del carrito desplegable cuando al lado está el de tramitar pedido.
 * No toca el icono del carrito de la cabecera (lleva el contador) ni la ventana de producto añadido.
 */
(function () {
  'use strict';
  var cfg = window.jcoSkipCart;
  if (!cfg || !document.querySelectorAll) { return; }

  function key(href) {
    try {
      var u = new URL(href, window.location.href);
      var ctrl = u.searchParams.get('controller') || '';
      var mod = u.searchParams.get('module') || '';
      return u.host + u.pathname.replace(/\/+$/, '') + '|' + ctrl + '|' + mod;
    } catch (e) { return ''; }
  }
  var cartKey = key(cfg.cart);
  var orderKeys = (cfg.order || []).map(key);

  function isOrder(a) { return orderKeys.indexOf(key(a.getAttribute('href') || '')) !== -1; }
  function isCart(a) { return key(a.getAttribute('href') || '') === cartKey; }

  function run() {
    var links = document.querySelectorAll('a[href]');
    for (var i = 0; i < links.length; i++) {
      var a = links[i];
      if (a.getAttribute('data-jco-skipcart') || !isCart(a)) { continue; }
      // el icono de la cabecera lleva el contador de productos: ese se deja
      if (a.querySelector('.cart-products-count, .cart-count, .badge, [class*="count"]')) { continue; }
      // solo si en el mismo grupo (padre o abuelo) hay un enlace a tramitar pedido
      var box = a.parentElement, found = false;
      for (var up = 0; up < 2 && box && !found; up++, box = box.parentElement) {
        var near = box.querySelectorAll('a[href]');
        for (var j = 0; j < near.length; j++) {
          if (near[j] !== a && isOrder(near[j])) { found = true; break; }
        }
      }
      if (found) {
        a.style.display = 'none';
        a.setAttribute('data-jco-skipcart', '1');
      }
    }
  }

  var t;
  function later() { clearTimeout(t); t = setTimeout(run, 60); }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', run); } else { run(); }
  // el carrito desplegable se vuelve a pintar al añadir o cambiar productos
  if (window.MutationObserver) {
    new MutationObserver(later).observe(document.documentElement, { childList: true, subtree: true });
  }
  if (window.prestashop && typeof window.prestashop.on === 'function') { window.prestashop.on('updateCart', later); }
})();
