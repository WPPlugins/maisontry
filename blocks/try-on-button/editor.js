/* Block editor preview — no build step needed. The real button renders on the storefront. */
(function (blocks, element, i18n) {
  var el = element.createElement;
  var __ = i18n.__;
  blocks.registerBlockType('tryonme/button', {
    edit: function () {
      return el(
        'div',
        {
          style: {
            border: '1px solid currentColor',
            padding: '14px 20px',
            textAlign: 'center',
            letterSpacing: '0.06em',
            textTransform: 'uppercase',
            fontSize: '13px',
            opacity: 0.8,
          },
        },
        __('Try it on', 'maisontry'),
        el('div', { style: { fontSize: '11px', textTransform: 'none', letterSpacing: 0, marginTop: '4px' } },
          __('MaisonTry button. It shows on products with try-on enabled.', 'maisontry'))
      );
    },
    save: function () {
      return null;
    },
  });
})(window.wp.blocks, window.wp.element, window.wp.i18n);
