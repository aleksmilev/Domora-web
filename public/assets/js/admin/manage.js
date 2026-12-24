(() => {
  'use strict';

  const UI = () => window.DomoraUI;
  const Api = () => window.DomoraApi;

  const currency = new Intl.NumberFormat('bg-BG', {
    style: 'currency',
    currency: 'EUR',
  });

  /** @param {number} cents */
  function money(cents) {
    return currency.format((Number(cents) || 0) / 100);
  }

  function tabFromQuery() {
    const tab = new URLSearchParams(location.search).get('tab') || 'products';
    const allowed = ['products', 'categories', 'home', 'promotions', 'orders'];
    return allowed.includes(tab) ? tab : 'products';
  }

  function editIdFromQuery() {
    const raw = new URLSearchParams(location.search).get('edit');
    if (!raw || !/^\d+$/.test(raw)) {
      return null;
    }
    return Number(raw);
  }

  /**
   * @param {object} item
   * @param {string} subtitle
   * @param {string|null} url
   */
  function rowIdentity(item, subtitle, url) {
    const { el, link } = UI();
    const w = el('div', 'cms-identity');
    const img = /** @type {HTMLImageElement} */ (el('img'));
    const t = el('div');
    const image = item.image;
    img.src =
      (image && (image.thumbUrl || image.url)) ||
      '';
    img.alt = '';
    img.loading = 'lazy';
    const title = url
      ? link(item.name, url)
      : el('strong', '', item.name);
    t.append(title, el('small', '', subtitle));
    w.append(img, t);
    return w;
  }

  /**
   * @param {string} label
   * @param {string} [kind]
   */
  function chip(label, kind = '') {
    return UI().el('span', 'cms-chip ' + kind, label);
  }

  /** @param {string} label */
  function empty(label) {
    return UI().el('p', 'cms-empty', label);
  }

  /**
   * @param {HTMLElement} content
   * @param {HTMLElement} actions
   * @param {HTMLElement} error
   */
  function renderProducts(content, actions, error) {
    const { el, btn, field, input, select, errorText, reload, confirmDialog } =
      UI();

    actions.append(
      btn(
        'Нов продукт',
        () => window.DomoraProductEditor.open({ mode: 'create' }),
        { sym: 'plus', kind: 'primary' }
      )
    );

    const search = input('', 'search', {
      placeholder: 'Име или продуктов код…',
    });
    const filter = select(
      [
        ['active', 'Активни'],
        ['archived', 'Архивирани'],
        ['all', 'Всички'],
      ],
      'active'
    );
    const tools = el('div', 'cms-filters');
    const count = el('span', 'admin-hint');
    const list = el('div', 'cms-list');
    tools.append(
      field('Търсене на продукт', search),
      field('Състояние', filter),
      count
    );
    content.append(tools, list);

    let debounceTimer = 0;
    let requestSeq = 0;

    async function draw() {
      const seq = ++requestSeq;
      errorText(error, '');
      try {
        const data = await Api().get('/api/admin/products', {
          status: filter.value,
          q: search.value.trim(),
        });
        if (seq !== requestSeq) {
          return;
        }
        const items = Array.isArray(data.items) ? data.items : [];
        count.textContent = items.length + ' продукта';
        list.replaceChildren();
        if (!items.length) {
          list.append(empty('Няма продукти, отговарящи на филтрите.'));
          return;
        }
        for (const p of items) {
          const row = el('div', 'cms-row product-row');
          const cats =
            Array.isArray(p.categoryNames) && p.categoryNames.length
              ? p.categoryNames.join(', ')
              : 'Без категория';
          const twin = p.archived ? null : '/admin/product/' + encodeURIComponent(p.slug);
          const info = rowIdentity(p, p.code + ' · ' + cats, twin);
          const priceLabel =
            (p.hasVariants ? 'от ' : '') + money(p.priceFromCents);
          const price = el('strong', 'cms-price', priceLabel);
          const ops = el('div', 'cms-actions');
          ops.append(
            btn('Редактирай', () =>
              window.DomoraProductEditor.open({ id: p.id, mode: 'edit' }), {
              sym: 'pencil',
            }),
            btn('Дублирай', () =>
              window.DomoraProductEditor.open({
                id: p.id,
                mode: 'duplicate',
              })
            ),
            btn(
              p.archived ? 'Възстанови' : 'Архивирай',
              () => archiveProduct(p),
              { kind: p.archived ? '' : 'danger' }
            )
          );
          row.append(
            info,
            price,
            chip(
              p.archived ? 'Архивиран' : 'Активен',
              p.archived ? 'neutral' : 'good'
            ),
            ops
          );
          list.append(row);
        }
      } catch (err) {
        if (seq !== requestSeq) {
          return;
        }
        errorText(
          error,
          err && err.message ? String(err.message) : 'Възникна грешка.'
        );
      }
    }

    /**
     * @param {object} p
     */
    async function archiveProduct(p) {
      const ok = await confirmDialog(
        p.archived ? 'Възстановяване на продукт' : 'Архивиране на продукт',
        p.archived
          ? 'Продуктът отново ще се показва в каталога.'
          : 'Продуктът ще бъде скрит от административния каталог, търсенето и началната страница. Данните му се запазват.',
        p.archived ? 'Възстанови' : 'Архивирай',
        !p.archived
      );
      if (!ok) {
        return;
      }
      try {
        const path =
          '/api/admin/products/' +
          p.id +
          (p.archived ? '/restore' : '/archive');
        await Api().post(path, {});
        reload('Промяната е запазена.');
      } catch (err) {
        errorText(
          error,
          err && err.message ? String(err.message) : 'Възникна грешка.'
        );
      }
    }

    search.addEventListener('input', () => {
      window.clearTimeout(debounceTimer);
      debounceTimer = window.setTimeout(draw, 250);
    });
    filter.addEventListener('change', draw);
    draw();
  }

  function renderManager() {
    const root = document.querySelector('#cms-root');
    if (!root || !UI() || !Api()) {
      return;
    }
    const { el, link, errorText } = UI();
    const tabs = [
      ['products', 'Продукти'],
      ['categories', 'Категории'],
      ['home', 'Начална страница'],
      ['promotions', 'Промоции'],
      ['orders', 'Поръчки'],
    ];
    const active = tabFromQuery();
    const header = el('div', 'cms-heading');
    const heading = el('div');
    heading.append(el('h1', '', 'Управление на сайта'));
    header.append(heading);

    const nav = el('nav', 'cms-tabs');
    nav.setAttribute('aria-label', 'Раздели за управление');
    tabs.forEach(([id, label]) => {
      const a = link(label, '/admin/manage?tab=' + id);
      if (id === active) {
        a.setAttribute('aria-current', 'page');
      }
      nav.append(a);
    });

    const content = el('div', 'cms-content');
    root.replaceChildren(header, nav, content);

    const titles = Object.fromEntries(tabs);
    const head = el('div', 'cms-panel-head');
    const h = el('h2', '', titles[active] || 'Продукти');
    const actions = el('div', 'cms-actions');
    head.append(h, actions);
    content.append(head);

    const error = el('p', 'admin-error');
    error.role = 'alert';
    error.hidden = true;
    content.append(error);

    if (active === 'products') {
      renderProducts(content, actions, error);
    } else if (active === 'orders' && window.DomoraOrders) {
      window.DomoraOrders.render(content, actions, error);
    } else {
      errorText(error, '');
    }

    const editId = editIdFromQuery();
    if (active === 'products' && editId !== null && window.DomoraProductEditor) {
      window.DomoraProductEditor.open({ id: editId, mode: 'edit' });
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    UI().showFeedback();
    if (document.body.getAttribute('data-template') === 'manage') {
      renderManager();
    }
  });
})();
