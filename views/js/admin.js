/* Josra Checkout - back office */
(function ($) {
  'use strict';
  function sync($table) {
    var names = $table.find('tbody > tr').map(function () { return $(this).attr('data-name'); }).get();
    $table.prevAll('.jco-order').first().val(names.join(','));
  }
  $(function () {
    $('.jco-sortable-table').each(function () {
      var $t = $(this);
      sync($t);
      if ($.fn.sortable) {
        $t.find('tbody').sortable({
          handle: '.jco-drag', axis: 'y', placeholder: 'jco-placeholder', forcePlaceholderSize: true,
          helper: function (e, tr) { var $o = tr.children(); var $h = tr.clone(); $h.children().each(function (i) { $(this).width($o.eq(i).width()); }); return $h; },
          update: function () { sync($t); }
        });
      }
    });
    // pestaña Pago: «Orden para» cambia a la zona elegida
    $(document).on('change', '[data-jco-pzone]', function () {
      var url = $(this).find('option:selected').attr('data-url');
      if (url) { window.location.href = url; }
    });
    $(document).on('click', '.jco-lang-switch', function (e) {
      e.preventDefault();
      var id = $(this).data('lang');
      $('.jco-lang').hide().filter('.lang-' + id).show();
    });
  });
})(jQuery);
