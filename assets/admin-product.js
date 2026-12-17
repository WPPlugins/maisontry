/* MaisonTry — media picker for the product and variation "image to try on" fields. */
(function ($) {
  'use strict';

  function bind(root) {
    $(root)
      .off('click.tryonme')
      .on('click.tryonme', '.tryonme-pick', function (event) {
        event.preventDefault();
        var picker = $(this).closest('.tryonme-image-picker');
        var frame = wp.media({
          title: window.tryonmeProduct.title,
          button: { text: window.tryonmeProduct.button },
          library: { type: 'image' },
          multiple: false,
        });
        frame.on('select', function () {
          var file = frame.state().get('selection').first().toJSON();
          var thumb = (file.sizes && file.sizes.thumbnail && file.sizes.thumbnail.url) || file.url;
          picker.find('input').val(file.id).trigger('change');
          picker.find('img').attr('src', thumb).show();
          picker.find('.tryonme-clear').show();
          // Variations only save when WooCommerce knows something changed.
          picker.closest('.woocommerce_variation').addClass('variation-needs-update');
          $('button.save-variation-changes, button.cancel-variation-changes').prop('disabled', false);
        });
        frame.open();
      })
      .on('click.tryonme', '.tryonme-clear', function (event) {
        event.preventDefault();
        var picker = $(this).closest('.tryonme-image-picker');
        picker.find('input').val('').trigger('change');
        picker.find('img').hide();
        $(this).hide();
        picker.closest('.woocommerce_variation').addClass('variation-needs-update');
        $('button.save-variation-changes, button.cancel-variation-changes').prop('disabled', false);
      });
  }

  $(function () {
    bind('#woocommerce-product-data');
  });
})(jQuery);
