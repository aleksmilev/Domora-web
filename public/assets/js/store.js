(function () {
  'use strict';

  var currency = new Intl.NumberFormat('bg-BG', { style: 'currency', currency: 'EUR' });
  var PRICE_ERROR =
    'Въведете валидни неотрицателни цени. Минималната цена не може да надвишава максималната.';

  function $(selector, root) {
    return (root || document).querySelector(selector);
  }

  function $$(selector, root) {
    return Array.prototype.slice.call((root || document).querySelectorAll(selector));
  }

  function money(cents) {
    return currency.format(cents / 100);
  }

  function removeNoJs() {
    document.documentElement.classList.remove('no-js');
  }

  function initMenu() {
    var menu = $('.menu-toggle');
    var nav = $('#storefront-nav');
    if (!menu || !nav) {
      return;
    }

    function showMenu(open) {
      menu.setAttribute('aria-expanded', String(open));
      menu.setAttribute('aria-label', open ? 'Затвори менюто' : 'Отвори менюто');
      nav.classList.toggle('is-open', open);
    }

    menu.addEventListener('click', function () {
      showMenu(menu.getAttribute('aria-expanded') !== 'true');
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && menu.getAttribute('aria-expanded') === 'true') {
        showMenu(false);
        menu.focus();
      }
    });

    document.addEventListener('click', function (e) {
      if (
        menu.getAttribute('aria-expanded') === 'true' &&
        !nav.contains(e.target) &&
        !menu.contains(e.target)
      ) {
        showMenu(false);
      }
    });

    nav.addEventListener('click', function (e) {
      if (e.target.closest('a')) {
        showMenu(false);
      }
    });
  }

  function initSearch() {
    var search = $('#store-search');
    if (!search || !search.form) {
      return;
    }
    var form = search.form;
    var params = new URLSearchParams(location.search);
    if (params.has('q')) {
      search.value = params.get('q');
    }
    form.addEventListener('submit', function (e) {
      search.value = search.value.trim();
      if (!search.value) {
        e.preventDefault();
        var base = (form.getAttribute('data-base') || '').replace(/\/$/, '');
        location.href = base + '/categories';
      }
    });
  }

  function parsePrice(value) {
    var trimmed = String(value || '').trim();
    if (trimmed === '') {
      return null;
    }
    var n = Number(trimmed.replace(',', '.'));
    return n;
  }

  function pricesValid(min, max) {
    return (
      [min, max].every(function (n) {
        return n === null || (Number.isFinite(n) && n >= 0);
      }) &&
      (min === null || max === null || min <= max)
    );
  }

  function isMobileFiltersOpen() {
    var toggle = $('.mobile-filter-toggle');
    if (!toggle || toggle.hidden) {
      return false;
    }
    if (window.getComputedStyle(toggle).display === 'none') {
      return false;
    }
    return toggle.getAttribute('aria-expanded') === 'true';
  }

  function initFilters() {
    var form = $('#catalog-form');
    if (!form) {
      return;
    }

    var filters = $('#catalog-filters');
    var filterToggle = $('.mobile-filter-toggle');
    var sort = $('#srt');
    var filterError = $('#filter-error');
    var pmin = $('#pmin');
    var pmax = $('#pmax');

    function clearError() {
      if (filterError) {
        filterError.hidden = true;
        filterError.textContent = '';
      }
      if (pmin) {
        pmin.removeAttribute('aria-invalid');
      }
      if (pmax) {
        pmax.removeAttribute('aria-invalid');
      }
    }

    function setError() {
      if (filterError) {
        filterError.textContent = PRICE_ERROR;
        filterError.hidden = false;
      }
      if (pmin) {
        pmin.setAttribute('aria-invalid', 'true');
      }
      if (pmax) {
        pmax.setAttribute('aria-invalid', 'true');
      }
    }

    function buildUrl() {
      var action = form.getAttribute('action') || location.pathname;
      var url = new URL(action, location.origin);
      var groups = {};

      Array.prototype.forEach.call(form.elements, function (el) {
        if (!el.name || el.disabled) {
          return;
        }
        var name = el.name;
        if (name.slice(-2) === '[]') {
          name = name.slice(0, -2);
        }
        if (el.type === 'checkbox') {
          if (!el.checked) {
            return;
          }
          if (!groups[name]) {
            groups[name] = [];
          }
          groups[name].push(el.value);
          return;
        }
        if (el.type === 'radio') {
          if (!el.checked) {
            return;
          }
          groups[name] = [el.value];
          return;
        }
        if (el.tagName === 'SELECT' || el.type === 'hidden' || el.type === 'text' || el.type === 'search') {
          var value = String(el.value || '').trim();
          if (value === '') {
            return;
          }
          if (name === 'sort' && value === '0') {
            return;
          }
          groups[name] = [value];
        }
      });

      Object.keys(groups).forEach(function (key) {
        url.searchParams.set(key, groups[key].join(','));
      });

      return url;
    }

    function submitFilters() {
      var min = pmin ? parsePrice(pmin.value) : null;
      var max = pmax ? parsePrice(pmax.value) : null;
      if (!pricesValid(min, max)) {
        setError();
        return false;
      }
      clearError();
      location.assign(buildUrl().toString());
      return true;
    }

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var wasOpen = isMobileFiltersOpen();
      if (submitFilters() && wasOpen && filterToggle) {
        showFilters(false);
        filterToggle.focus();
      }
    });

    function showFilters(open) {
      if (!filterToggle || !filters) {
        return;
      }
      filterToggle.setAttribute('aria-expanded', String(open));
      filters.classList.toggle('filters-open', open);
    }

    if (filterToggle && filters) {
      filterToggle.addEventListener('click', function () {
        showFilters(filterToggle.getAttribute('aria-expanded') !== 'true');
      });
    }

    $$('input[type="checkbox"]', form).forEach(function (box) {
      box.addEventListener('change', function () {
        if (!isMobileFiltersOpen()) {
          submitFilters();
        }
      });
    });

    if (sort) {
      sort.addEventListener('change', function () {
        submitFilters();
      });
    }

    [pmin, pmax].forEach(function (el) {
      if (!el) {
        return;
      }
      el.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          submitFilters();
        }
      });
    });
  }

  function initProduct() {
    var block = $('#product-data');
    if (!block) {
      return;
    }

    var data;
    try {
      data = JSON.parse(block.textContent || '{}');
    } catch (err) {
      return;
    }

    var variants = Array.isArray(data.variants) ? data.variants : [];
    var selected = data.selected != null ? data.selected : null;
    var stockEl = $('#product-stock');
    var deliveryText = '';
    if (stockEl) {
      var stockInitial = stockEl.textContent || '';
      if (stockInitial.indexOf('По поръчка · ') === 0) {
        deliveryText = stockInitial.slice('По поръчка · '.length);
      }
    }

    function variantFor(size) {
      for (var i = 0; i < variants.length; i++) {
        if (variants[i].size === size) {
          return variants[i];
        }
      }
      return variants[0] || null;
    }

    function updateSpecs(size) {
      var rows = $$('#product-specs tr');
      if (!rows.length || size == null) {
        return;
      }
      var last = rows[rows.length - 1];
      var th = last.querySelector('th');
      var td = last.querySelector('td');
      if (th && td && th.textContent === 'Избран размер') {
        td.textContent = String(size).replace('/', ' × ') + ' см';
      }
    }

    function draw() {
      var v = variantFor(selected);
      if (!v) {
        return;
      }

      var priceEl = $('#p-price');
      var oldEl = $('#p-old');
      var discountEl = $('#product-discount');
      var saveEl = $('#p-save');
      var installmentEl = $('#p-installment');

      if (priceEl) {
        priceEl.textContent = money(v.priceCents);
      }
      if (oldEl) {
        oldEl.textContent = v.oldCents != null ? money(v.oldCents) : '';
        if (oldEl.parentElement) {
          oldEl.parentElement.hidden = v.oldCents == null;
        }
      }
      if (discountEl) {
        discountEl.hidden = v.oldCents == null;
        discountEl.textContent = v.oldCents != null ? v.badge || '' : '';
      }
      if (saveEl) {
        saveEl.textContent =
          (v.savingsText ? v.savingsText + ' · ' : '') +
          'Цена с ДДС' +
          (selected != null ? ' за ' + String(selected).replace('/', ' × ') + ' см' : '');
      }
      if (installmentEl) {
        installmentEl.textContent = money(Math.round(v.priceCents / 12));
      }
      if (stockEl) {
        stockEl.textContent = v.madeToOrder
          ? 'По поръчка · ' + (deliveryText || '10–15 дни')
          : 'В наличност';
        stockEl.classList.toggle('stock-order', !!v.madeToOrder);
      }

      $$('.szb').forEach(function (btn) {
        btn.setAttribute('aria-pressed', String(btn.value === selected));
      });
      updateSpecs(selected);
    }

    $$('.szb').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        selected = btn.value;
        draw();
        var url = new URL(location.href);
        url.searchParams.set('size', selected);
        history.replaceState(null, '', url);
        document.dispatchEvent(
          new CustomEvent('domora-size-change', { detail: { size: selected } })
        );
      });
    });
  }

  function initGallery() {
    var mainSlot = $('#product-image');
    var photo = mainSlot ? $('img', mainSlot) : null;
    var thumbs = $('#product-thumbs');
    var dialog = $('.image-dialog');
    var zoom = $('.photo-zoom');

    if (!photo) {
      return;
    }

    function setMainFromButton(btn) {
      var large = btn.getAttribute('data-large') || '';
      var width = btn.getAttribute('data-width');
      var height = btn.getAttribute('data-height');
      var alt = btn.getAttribute('data-alt') || '';
      photo.src = large;
      photo.srcset = large + (width ? ' ' + width + 'w' : '');
      if (width) {
        photo.width = Number(width);
      }
      if (height) {
        photo.height = Number(height);
      }
      photo.alt = alt;
      var thumbSlot = btn.querySelector('.photo-slot');
      if (mainSlot && thumbSlot) {
        mainSlot.classList.toggle('isolated-photo', thumbSlot.classList.contains('isolated-photo'));
      }
      $$('.thumbnail-control', thumbs || document).forEach(function (b) {
        var pressed = b === btn;
        b.setAttribute('aria-pressed', String(pressed));
        if (b.firstElementChild) {
          b.firstElementChild.className = pressed ? 'layout-132' : 'layout-134';
        }
      });
    }

    if (thumbs) {
      $$('.thumbnail-control', thumbs).forEach(function (btn) {
        btn.addEventListener('click', function () {
          setMainFromButton(btn);
        });
      });
    }

    if (zoom && dialog) {
      zoom.addEventListener('click', function () {
        var img = $('img', dialog);
        if (img) {
          img.src = photo.src;
          img.alt = photo.alt;
        }
        if (typeof dialog.showModal === 'function') {
          dialog.showModal();
        } else {
          window.open(photo.src, '_blank', 'noopener');
        }
      });

      var closeBtn = $('.dialog-close', dialog);
      if (closeBtn) {
        closeBtn.addEventListener('click', function () {
          dialog.close();
        });
      }
      dialog.addEventListener('click', function (e) {
        if (e.target === dialog) {
          dialog.close();
        }
      });
      dialog.addEventListener('close', function () {
        zoom.focus();
      });
    }
  }

  removeNoJs();
  initMenu();
  initSearch();
  initFilters();
  initProduct();
  initGallery();

  window.DOMORA_STORE = { money: money };
})();
