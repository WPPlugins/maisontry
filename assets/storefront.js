/**
 * MaisonTry × WooCommerce bridge.
 * Hands the product to the widget, adds to the WooCommerce cart through the Store API,
 * follows the selected variation, then loads the widget loader from the MaisonTry CDN.
 */
(function () {
  'use strict';

  var cfg = window.tryonmeWoo;
  if (!cfg || !cfg.product || !cfg.key) return;

  function refreshMiniCart() {
    // Classic themes (cart fragments) and the Mini-Cart block.
    if (window.jQuery) {
      window.jQuery(document.body).trigger('wc_fragment_refresh');
      window.jQuery(document.body).trigger('added_to_cart', [{}, '', window.jQuery()]);
    }
    document.body.dispatchEvent(new CustomEvent('wc-blocks_added_to_cart', { bubbles: true }));
  }

  // The nonce printed in the page can belong to someone else when the store caches pages,
  // so keep the freshest one the Store API hands back, and fetch a new one if it's refused.
  var nonce = cfg.storeApi.nonce;

  function remember(res) {
    var fresh = res.headers.get('Nonce');
    if (fresh) nonce = fresh;
    return res;
  }

  function refreshNonce() {
    return fetch(cfg.storeApi.url + 'cart', { credentials: 'same-origin' }).then(remember);
  }

  function postItem(body) {
    return fetch(cfg.storeApi.url + 'cart/add-item', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Nonce: nonce },
      body: JSON.stringify(body),
    })
      .then(remember)
      .then(function (res) {
        return res.json().then(function (data) {
          return { res: res, data: data || {} };
        });
      });
  }

  function addToCart(input) {
    var id = Number(input.variantRef || input.productRef);
    var body = { id: id, quantity: input.quantity || 1 };
    var attrs = cfg.variationAttributes && cfg.variationAttributes[String(id)];
    if (attrs && attrs.length) body.variation = attrs;

    return postItem(body)
      .then(function (r) {
        var stale = !r.res.ok && /nonce/.test(String(r.data.code || ''));
        return stale ? refreshNonce().then(function () { return postItem(body); }) : r;
      })
      .then(function (r) {
        if (!r.res.ok) {
          return { ok: false, message: r.data.message || 'Could not add to bag' };
        }
        refreshMiniCart();
        return { ok: true };
      })
      .catch(function () {
        return { ok: false, message: 'Network error' };
      });
  }

  window.TryOnMeConfig = {
    key: cfg.key,
    apiBase: cfg.apiBase,
    locale: cfg.locale,
    product: cfg.product,
    cart: { add: addToCart },
    addToCartSelector: '.single_add_to_cart_button',
  };

  // Try on the colour the shopper picked on the page.
  if (window.jQuery) {
    window.jQuery(function ($) {
      $('.variations_form').on('found_variation', function (_event, variation) {
        var match = (cfg.product.variants || []).filter(function (v) {
          return v.ref === String(variation.variation_id);
        })[0];
        if (match && match.image && window.TryOnMe) {
          window.TryOnMe.update({ product: Object.assign({}, cfg.product, { tryonImage: match.image }) });
        }
      });
    });
  }

  var script = document.createElement('script');
  script.src = cfg.loaderUrl;
  script.async = true;
  script.setAttribute('data-key', cfg.key);
  document.head.appendChild(script);
})();
