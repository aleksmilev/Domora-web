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
   * Prev/next pager for lists the browser slices itself.
   * @param {HTMLElement} container
   * @param {number} page current page (1-based)
   * @param {number} total number of items
   * @param {number} pageSize
   * @param {(page: number) => void} go
   */
  function drawPager(container, page, total, pageSize, go) {
    const { el, btn } = UI();
    container.replaceChildren();
    const pages = Math.max(1, Math.ceil(total / pageSize));
    if (pages < 2) {
      return;
    }
    const prev = btn('Предишна', () => go(page - 1));
    const next = btn('Следваща', () => go(page + 1));
    prev.disabled = page <= 1;
    next.disabled = page >= pages;
    container.append(prev, el('span', '', page + ' / ' + pages), next);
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
    const pagination = el('div', 'cms-orders-pagination');
    content.append(tools, list, pagination);

    let debounceTimer = 0;
    let requestSeq = 0;
    let page = 1;

    async function draw() {
      const seq = ++requestSeq;
      errorText(error, '');
      try {
        const data = await Api().get('/api/admin/products', {
          status: filter.value,
          q: search.value.trim(),
          page,
        });
        if (seq !== requestSeq) {
          return;
        }
        const items = Array.isArray(data.items) ? data.items : [];
        const total = Number(data.count) || items.length;
        const pageSize = Number(data.pageSize) || items.length || 1;
        page = Number(data.page) || 1;
        const pages = Math.max(1, Math.ceil(total / pageSize));
        count.textContent = total + ' продукта';
        list.replaceChildren();
        pagination.replaceChildren();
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
          const twin = p.archived ? null : '/admin/product/' + encodeURIComponent(p.publicId);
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
        if (total > pageSize) {
          const prev = btn('Предишна', () => {
            page -= 1;
            draw();
          });
          const next = btn('Следваща', () => {
            page += 1;
            draw();
          });
          prev.disabled = page <= 1;
          next.disabled = page >= pages;
          pagination.append(prev, el('span', '', page + ' / ' + pages), next);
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
      page = 1;
      window.clearTimeout(debounceTimer);
      debounceTimer = window.setTimeout(draw, 250);
    });
    filter.addEventListener('change', () => {
      page = 1;
      draw();
    });
    draw();
  }

  /**
   * @param {HTMLElement} content
   * @param {HTMLElement} actions
   * @param {HTMLElement} error
   */
  function renderCategories(content, actions, error) {
    const { el, btn, errorText, reload, confirmDialog } = UI();

    actions.append(
      btn(
        'Нова категория',
        () => window.DomoraCategoryEditor.open({ mode: 'create' }),
        { sym: 'plus', kind: 'primary' }
      )
    );

    content.append(
      el(
        'p',
        'admin-hint',
        'Подредбата определя менюто и списъка с категории. Първите шест активни категории се показват в навигацията и на началната страница.'
      )
    );
    const list = el('div', 'cms-list');
    const pagination = el('div', 'cms-orders-pagination');
    content.append(list, pagination);
    const pageSize = 10;
    let page = 1;

    async function draw() {
      errorText(error, '');
      try {
        const data = await Api().get('/api/admin/categories');
        const all = Array.isArray(data) ? data : [];
        const activeCats = all.filter((c) => !c.archived);
        list.replaceChildren();

        /**
         * @param {number} id
         * @param {number} delta
         */
        async function move(id, delta) {
          const ids = activeCats.map((c) => Number(c.id));
          const index = ids.indexOf(id);
          const other = ids[index + delta];
          if (other == null) {
            return;
          }
          ids[index] = other;
          ids[index + delta] = id;
          try {
            await Api().post('/api/admin/categories/order', { ids });
            reload('Подредбата е запазена.');
          } catch (err) {
            errorText(
              error,
              err && err.message ? String(err.message) : 'Възникна грешка.'
            );
          }
        }

        const ordered = [...activeCats, ...all.filter((cat) => cat.archived)];
        page = Math.min(page, Math.max(1, Math.ceil(ordered.length / pageSize)));
        drawPager(pagination, page, ordered.length, pageSize, (n) => {
          page = n;
          draw();
        });
        for (const c of ordered.slice((page - 1) * pageSize, page * pageSize)) {
          const row = el('div', 'cms-row category-row');
          const i = activeCats.indexOf(c);
          const moves = el('div', 'cms-actions');
          const ops = el('div', 'cms-actions');
          const up = btn(
            'Премести ' + c.name + ' нагоре',
            () => move(Number(c.id), -1),
            { sym: 'up', iconOnly: true }
          );
          const down = btn(
            'Премести ' + c.name + ' надолу',
            () => move(Number(c.id), 1),
            { sym: 'down', iconOnly: true }
          );
          up.disabled = !!c.archived || i === 0;
          down.disabled = !!c.archived || i === activeCats.length - 1;
          moves.append(up, down);

          ops.append(
            btn('Редактирай', () =>
              window.DomoraCategoryEditor.open({ id: c.id, mode: 'edit' }), {
              sym: 'pencil',
            }),
            btn(
              c.archived ? 'Възстанови' : 'Архивирай',
              () => archiveCategory(c),
              { kind: c.archived ? '' : 'danger' }
            )
          );

          const n = Number(c.activeProductCount) || 0;
          const countLabel =
            n === 1 ? '1 активен продукт' : n + ' активни продукта';
          const twin = c.archived
            ? null
            : '/admin/category/' + encodeURIComponent(c.publicId);
          row.append(
            moves,
            rowIdentity(c, '/' + c.slug + ' · ' + countLabel, twin),
            chip(
              c.archived ? 'Архивирана' : 'Активна',
              c.archived ? 'neutral' : 'good'
            ),
            ops
          );
          list.append(row);
        }
      } catch (err) {
        errorText(
          error,
          err && err.message ? String(err.message) : 'Възникна грешка.'
        );
      }
    }

    /**
     * @param {object} c
     */
    async function archiveCategory(c) {
      const ok = await confirmDialog(
        c.archived ? 'Възстановяване на категория' : 'Архивиране на категория',
        c.archived
          ? 'Категорията отново ще присъства в менюто.'
          : 'Категорията ще бъде премахната от навигацията. Продуктите и връзките им с категорията се запазват.',
        c.archived ? 'Възстанови' : 'Архивирай',
        !c.archived
      );
      if (!ok) {
        return;
      }
      try {
        const path =
          '/api/admin/categories/' +
          c.id +
          (c.archived ? '/restore' : '/archive');
        await Api().post(path, {});
        reload('Категорията е обновена.');
      } catch (err) {
        errorText(
          error,
          err && err.message ? String(err.message) : 'Възникна грешка.'
        );
      }
    }

    draw();
  }

  /**
   * @param {HTMLElement} content
   * @param {HTMLElement} actions
   * @param {HTMLElement} error
   */
  function renderHome(content, actions, error) {
    const { el, btn, select, check, errorText, reload, guardDirty } = UI();
    let dirty = false;
    /** @type {object|null} */
    let home = null;
    const labels = {
      hero: 'Основен банер',
      services: 'Услуги',
      categories: 'Категории',
      offers: 'Специални предложения',
      guides: 'Информация и предимства',
      popular: 'Популярни продукти',
      stores: 'Магазини',
    };

    guardDirty(() => dirty);

    actions.append(
      btn('Отказ', () => {
        dirty = false;
        location.reload();
      }),
      btn(
        'Запази подредбата',
        () => saveHome(),
        { sym: 'check', kind: 'primary' }
      )
    );

    content.append(
      el(
        'p',
        'admin-hint',
        'Премествайте секциите, скривайте ги или подбирайте продуктите във витрините. Натиснете „Запази подредбата“, за да приложите промените.'
      )
    );
    const panels = el('div', 'cms-home-panels');
    content.append(panels);
    const sectionList = el('div', 'cms-list');
    const sectionPanel = el('section', 'cms-subpanel');
    sectionPanel.append(el('h3', '', 'Секции на началната страница'), sectionList);
    panels.append(sectionPanel);

    /**
     * @param {string[]} arr
     * @param {number} index
     * @param {() => void} draw
     */
    function orderButtons(arr, index, draw) {
      const group = el('div', 'cms-actions');
      const up = btn(
        'Премести нагоре',
        () => {
          const tmp = arr[index - 1];
          arr[index - 1] = arr[index];
          arr[index] = tmp;
          dirty = true;
          draw();
        },
        { sym: 'up', iconOnly: true }
      );
      const down = btn(
        'Премести надолу',
        () => {
          const tmp = arr[index + 1];
          arr[index + 1] = arr[index];
          arr[index] = tmp;
          dirty = true;
          draw();
        },
        { sym: 'down', iconOnly: true }
      );
      up.disabled = index === 0;
      down.disabled = index === arr.length - 1;
      group.append(up, down);
      return group;
    }

    function drawSections() {
      if (!home) {
        return;
      }
      sectionList.replaceChildren();
      home.sections.forEach((id, i) => {
        const row = el('div', 'cms-row home-row');
        const visibility = check('Видима', !home.hidden.includes(id));
        visibility.x.addEventListener('change', () => {
          home.hidden = visibility.x.checked
            ? home.hidden.filter((k) => k !== id)
            : [...home.hidden, id];
          dirty = true;
        });
        row.append(
          orderButtons(home.sections, i, drawSections),
          el('strong', '', labels[id] || id),
          visibility.w
        );
        sectionList.append(row);
      });
    }

    /**
     * @param {'featured'|'popular'} key
     * @param {string} title
     */
    function showcasePanel(key, title) {
      const panel = el('section', 'cms-subpanel');
      const list = el('div', 'cms-list');
      const picker = el('div', 'cms-add-row');
      panel.append(el('h3', '', title), list, picker);
      panels.append(panel);

      function draw() {
        if (!home) {
          return;
        }
        list.replaceChildren();
        picker.replaceChildren();
        const arr = home[key];
        if (!arr.length) {
          list.append(empty('Няма избрани продукти.'));
        }
        arr.forEach((item, i) => {
          const row = el('div', 'cms-row selection-row');
          row.append(
            orderButtons(arr, i, draw),
            rowIdentity(
              item,
              item.archived ? 'Архивиран · няма да се показва' : item.code
            ),
            btn(
              'Премахни ' + item.name,
              () => {
                arr.splice(i, 1);
                dirty = true;
                draw();
              },
              { sym: 'trash', iconOnly: true, kind: 'danger' }
            )
          );
          list.append(row);
        });
        const selected = new Set(arr.map((p) => Number(p.id)));
        const available = (home.available || []).filter(
          (p) => !selected.has(Number(p.id))
        );
        const sel = select(
          [
            ['', 'Изберете продукт'],
            ...available.map((p) => [String(p.id), p.name]),
          ],
          ''
        );
        sel.setAttribute('aria-label', 'Добавяне на продукт в ' + title);
        sel.className = 'admin-control';
        picker.append(
          sel,
          btn(
            'Добави',
            () => {
              if (!sel.value) {
                return;
              }
              const id = Number(sel.value);
              const meta =
                (home.available || []).find((p) => Number(p.id) === id) ||
                null;
              if (!meta) {
                return;
              }
              arr.push({
                id,
                name: meta.name,
                code: '',
                image: null,
                archived: false,
              });
              dirty = true;
              draw();
            },
            { sym: 'plus' }
          )
        );
      }

      return draw;
    }

    const drawFeatured = showcasePanel('featured', 'Специални предложения');
    const drawPopular = showcasePanel('popular', 'Популярни продукти');

    async function saveHome() {
      if (!home) {
        return;
      }
      errorText(error, '');
      try {
        await Api().post('/api/admin/home', {
          sections: home.sections,
          hidden: home.hidden,
          featured: home.featured.map((p) => Number(p.id)),
          popular: home.popular.map((p) => Number(p.id)),
          updatedAt: home.updatedAt,
        });
        dirty = false;
        reload('Началната страница е запазена.');
      } catch (err) {
        errorText(
          error,
          err && err.message ? String(err.message) : 'Възникна грешка.'
        );
      }
    }

    (async () => {
      try {
        const data = await Api().get('/api/admin/home');
        home = {
          sections: Array.isArray(data.sections) ? [...data.sections] : [],
          hidden: Array.isArray(data.hidden) ? [...data.hidden] : [],
          featured: Array.isArray(data.featured)
            ? data.featured.map((p) => ({ ...p }))
            : [],
          popular: Array.isArray(data.popular)
            ? data.popular.map((p) => ({ ...p }))
            : [],
          available: Array.isArray(data.available) ? data.available : [],
          updatedAt: data.updatedAt || null,
        };
        drawSections();
        drawFeatured();
        drawPopular();
      } catch (err) {
        errorText(
          error,
          err && err.message ? String(err.message) : 'Възникна грешка.'
        );
      }
    })();
  }

  /**
   * @param {HTMLElement} content
   * @param {HTMLElement} actions
   * @param {HTMLElement} error
   */
  function renderPromotions(content, actions, error) {
    const { el, btn, field, input, select, errorText } = UI();
    const statuses = {
      active: 'Активна',
      scheduled: 'Планирана',
      expired: 'Изтекла',
      none: 'Без намаление',
    };
    const filter = select(
      [
        ['all', 'Всички продукти'],
        ['active', 'Активни'],
        ['scheduled', 'Планирани'],
        ['expired', 'Изтекли'],
        ['none', 'Без намаление'],
      ],
      'all'
    );
    const search = input('', 'search', { placeholder: 'Име или код…' });
    const filters = el('div', 'cms-filters');
    const list = el('div', 'cms-list');
    const pagination = el('div', 'cms-orders-pagination');
    filters.append(field('Търсене', search), field('Състояние на промоцията', filter));
    content.append(
      el(
        'p',
        'admin-hint',
        'Промоциите се изчисляват по календарната дата в София. Началната и крайната дата са включени; при варианти всеки размер има отделна промоция.'
      ),
      filters,
      list,
      pagination
    );

    const pageSize = 10;
    let page = 1;
    let debounceTimer = 0;
    let requestSeq = 0;

    /**
     * @param {object} rule
     */
    function ruleDetail(rule) {
      if (rule.status === 'none') {
        return '—';
      }
      const range = [rule.start || 'Веднага', rule.end || 'Без краен срок'].join(
        ' – '
      );
      if (rule.kind === 'amount') {
        return money(Number(rule.value) || 0) + ' · ' + range;
      }
      const pct = (Number(rule.value) || 0) / 100;
      return pct + '% · ' + range;
    }

    async function draw() {
      const seq = ++requestSeq;
      errorText(error, '');
      try {
        const data = await Api().get('/api/admin/promotions', {
          status: filter.value,
          q: search.value.trim(),
        });
        if (seq !== requestSeq) {
          return;
        }
        const all = Array.isArray(data) ? data : [];
        page = Math.min(page, Math.max(1, Math.ceil(all.length / pageSize)));
        const items = all.slice((page - 1) * pageSize, page * pageSize);
        list.replaceChildren();
        drawPager(pagination, page, all.length, pageSize, (n) => {
          page = n;
          draw();
        });
        for (const row of items) {
          const p = row.product || {};
          const rules = Array.isArray(row.rules) ? row.rules : [];
          const item = el('div', 'cms-row promotion-row');
          const details = el('div', 'cms-promotion-rules');
          for (const v of rules) {
            const status = v.status || 'none';
            const line = el('div', 'cms-rule');
            line.append(
              el('span', '', v.size || 'Основна цена'),
              chip(
                statuses[status] || status,
                status === 'active'
                  ? 'good'
                  : status === 'scheduled'
                    ? 'pending'
                    : 'neutral'
              ),
              el('small', '', ruleDetail(v))
            );
            details.append(line);
          }
          item.append(
            rowIdentity(p, p.code || '', p.url || null),
            details,
            btn(
              'Настрой промоция',
              () =>
                window.DomoraProductEditor.open({
                  id: p.id,
                  mode: 'edit',
                  startTab: row.hasVariants ? 'variants' : 'pricing',
                }),
              { sym: 'pencil' }
            )
          );
          list.append(item);
        }
        if (!list.children.length) {
          list.append(empty('Няма съвпадащи промоции.'));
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

    search.addEventListener('input', () => {
      page = 1;
      window.clearTimeout(debounceTimer);
      debounceTimer = window.setTimeout(draw, 250);
    });
    filter.addEventListener('change', () => {
      page = 1;
      draw();
    });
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
    } else if (active === 'categories') {
      renderCategories(content, actions, error);
    } else if (active === 'home') {
      renderHome(content, actions, error);
    } else if (active === 'promotions') {
      renderPromotions(content, actions, error);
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
