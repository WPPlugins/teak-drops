// Shows only the Materials & Care entries for the selected options. Teak Drops option values end in a
// material code, e.g. "Natural Teak (TN)". Port of the Shopify td-materials.js for WooCommerce:
// Woo's variation inputs hold attribute term slugs, so the block ships a slug => name map.
(() => {
  const CODE_PATTERN = /\(([^)]+)\)\s*$/;

  const codeFromValue = (value) => {
    const match = `${value || ''}`.match(CODE_PATTERN);
    return match ? match[1].trim().toUpperCase() : null;
  };

  // Classic `.variations select`, the blockified Add to Cart with Options radios/pills, and the
  // `attribute_pa_*` query args Woo uses for preselected variations.
  const selectedValues = () => {
    const values = [
      ...Array.from(document.querySelectorAll('input[type="radio"]:checked'), (input) => input.value),
      ...Array.from(document.querySelectorAll('select'), (select) => select.value),
    ];
    if (!values.some(Boolean)) {
      new URLSearchParams(window.location.search).forEach((value, key) => {
        if (key.startsWith('attribute_')) values.push(value);
      });
    }
    return values.filter(Boolean);
  };

  const init = (block) => {
    const materials = Array.from(block.querySelectorAll('.td-material[data-material-code]'));
    if (!materials.length || block.dataset.tdReady) return;
    block.dataset.tdReady = 'true';

    let termNames = {};
    try {
      termNames = JSON.parse(block.querySelector('[data-td-term-names]')?.dataset.tdTermNames || '{}') || {};
    } catch (e) {
      termNames = {};
    }

    const update = () => {
      const codes = selectedValues().map((v) => codeFromValue(termNames[v] || v)).filter(Boolean);
      const matches = materials.filter((material) => codes.includes(material.dataset.materialCode));
      // Nothing matched (non-material option, or no codes): show everything rather than an empty section.
      materials.forEach((material) => {
        material.hidden = matches.length > 0 && !matches.includes(material);
      });
    };

    // Some pickers update their value after the change event, so check again shortly after.
    const scheduleUpdate = () => {
      update();
      setTimeout(update, 300);
    };

    document.addEventListener('change', scheduleUpdate);
    document.addEventListener('click', (e) => {
      if (e.target.closest?.('.wc-block-add-to-cart-with-options, .variations, .reset_variations')) scheduleUpdate();
    });
    window.addEventListener('popstate', scheduleUpdate);
    update();
  };

  const run = () => document.querySelectorAll('[data-td-materials-filter]').forEach(init);

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', run);
  } else {
    run();
  }
})();
