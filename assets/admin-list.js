/* MaisonTry — fills the quick edit fields with the product's current values. */
(function ($) {
  'use strict';

  $(function () {
    $('#the-list').on('click', '.editinline', function () {
      var id = $(this).closest('tr').attr('id').replace('post-', '');
      var data = $('#tryonme_inline_' + id);
      // WordPress builds the quick edit row after this click handler runs.
      setTimeout(function () {
        var row = $('#edit-' + id);
        row.find('select.tryonme_enabled').val(data.attr('data-enabled') || '');
        row.find('select.tryonme_category').val(data.attr('data-category') || '');
      }, 0);
    });
  });
})(jQuery);
