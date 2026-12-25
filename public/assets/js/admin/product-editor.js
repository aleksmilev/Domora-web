(() => {
  'use strict';

  const UI = () => window.DomoraUI;
  const Api = () => window.DomoraApi;
  const Images = () => window.DomoraImages;

  const currency = new Intl.NumberFormat('bg-BG', {
    style: 'currency',
    currency: 'EUR',
  });

  /** @param {number} cents */
  function money(cents) {
    return currency.format((Number(cents) || 0) / 100);
  }

  function todaySofia() {
    return new Intl.DateTimeFormat('sv-SE', {
      timeZone: 'Europe/Sofia',
      year: 'numeric',
      month: '2-digit',
      day: '2-digit',
    }).format(new Date());
  }

  /**
   * Editor rule shape uses euros / percent points in the form; API uses cents / hundredths.
   * @param {object} apiRule
   */
  function ruleFromApi(apiRule) {
    const r = apiRule || {};
    const kind = r.kind === 'amount' ? 'amount' : 'percent';
    const value =
      kind === 'percent'
        ? (Number(r.value) || 0) / 100
        : (Number(r.value) || 0) / 100;
    return {
      regular: (Number(r.regularCents) || 0) / 100,
      discount: !!r.discount,
      kind,
      value,
      display: r.display === 'amount' ? 'amount' : 'percent',
      start: r.start || '',
      end: r.end || '',
    };
  }

  /**
   * @param {object} formRule euros / percent points
   */
  function ruleToApi(formRule) {
    const kind = formRule.kind === 'amount' ? 'amount' : 'percent';
    const regularCents = Math.round((Number(formRule.regular) || 0) * 100);
    let value = 0;
    if (formRule.discount) {
      value =
        kind === 'percent'
          ? Math.round((Number(formRule.value) || 0) * 100)
          : Math.round((Number(formRule.value) || 0) * 100);
    }
    return {
      regularCents,
      discount: !!formRule.discount,
      kind,
      value,
      display: formRule.display === 'amount' ? 'amount' : 'percent',
      start: formRule.start || null,
      end: formRule.end || null,
    };
  }

  /**
   * @param {object} formRule
   * @param {string} [date]
   */
  function status(formRule, date = todaySofia()) {
    if (!formRule.discount || !Number(formRule.value)) {
      return 'none';
    }
    if (formRule.start && date < formRule.start) {
      return 'scheduled';
    }
    if (formRule.end && date > formRule.end) {
      return 'expired';
    }
    return 'active';
  }

  /**
   * @param {object} formRule
   * @param {string} [date]
   */
  function calculate(formRule, date = todaySofia()) {
    const regular = Math.round((Number(formRule.regular) || 0) * 100);
    let savings = 0;
    if (status(formRule, date) === 'active') {
      if (formRule.kind === 'amount') {
        savings = Math.min(
          Math.round((Number(formRule.value) || 0) * 100),
          regular
        );
      } else {
        const hundredths = Math.round((Number(formRule.value) || 0) * 100);
        savings = Math.round(
          (regular * Math.min(hundredths, 10000)) / 10000
        );
      }
    }
    const price = regular - savings;
    const old = savings > 0 ? regular : null;
    return {
      priceCents: price,
      oldCents: old,
      display: formRule.display === 'amount' ? 'amount' : 'percent',
    };
  }

  /**
   * @param {{priceCents: number, oldCents: number|null, display: string}} p
   */
  function badge(p) {
    if (p.oldCents === null) {
      return '';
    }
    const minus = '\u2212';
    if (p.display === 'amount') {
      return minus + money(p.oldCents - p.priceCents);
    }
    const pct = Math.round((1 - p.priceCents / p.oldCents) * 100);
    return minus + pct + '%';
  }

  /**
   * @param {object} v form rule
   * @param {{compact?: boolean}} [opts]
   */
  function pricing(v, { compact = false } = {}) {
    const { el, field, input, select, check, grid } = UI();
    const regular = input(String(v.regular ?? 0), 'number', {
      min: 0,
      step: 0.01,
    });
    const active = check('Настроено намаление', !!v.discount);
    const kind = select(
      [
        ['percent', 'Процент (%)'],
        ['amount', 'Фиксирана сума (€)'],
      ],
      v.kind || 'percent'
    );
    const value = input(String(v.value ?? 0), 'number', {
      min: 0,
      step: 0.01,
    });
    const display = select(
      [
        ['percent', 'Процент (%)'],
        ['amount', 'Сума (€)'],
      ],
      v.display || 'percent'
    );
    const start = input(v.start || '', 'date');
    const end = input(v.end || '', 'date');
    const opts = grid(
      field('Начин на изчисляване', kind),
      field('Стойност на намалението', value),
      field('Показване на етикета', display)
    );
    const dates = grid(
      field('Начална дата', start, 'Празно = веднага'),
      field('Крайна дата', end, 'Празно = без крайна дата')
    );
    opts.append(dates);
    const prev = el('div', 'admin-price-preview');
    const w = el('div', 'admin-tab-panel');
    w.append(field('Редовна цена (€)', regular), active.w, opts, prev);
    if (compact) {
      w.classList.add('admin-pricing-compact');
    }

    function get() {
      const r = Number(regular.value);
      if (!Number.isFinite(r) || r < 0) {
        throw new Error(
          'Въведете валидна неотрицателна стойност за „Редовна цена“.'
        );
      }
      const n = active.x.checked ? Number(value.value) : 0;
      if (active.x.checked && (!Number.isFinite(n) || n < 0)) {
        throw new Error(
          'Въведете валидна неотрицателна стойност за „Стойност на намалението“.'
        );
      }
      if (
        active.x.checked &&
        kind.value === 'percent' &&
        n >= 100
      ) {
        throw new Error('Намалението трябва да е по-малко от 100%.');
      }
      if (active.x.checked && kind.value === 'amount' && r > 0 && n >= r) {
        throw new Error('Намалението трябва да е по-малко от редовната цена.');
      }
      if (
        active.x.checked &&
        start.value &&
        end.value &&
        start.value > end.value
      ) {
        throw new Error(
          'Крайната дата трябва да е след или равна на началната.'
        );
      }
      return {
        regular: r,
        discount: active.x.checked,
        kind: kind.value,
        value: n,
        display: display.value,
        start: start.value,
        end: end.value,
      };
    }

    function render() {
      opts.hidden = !active.x.checked;
      value.max = String(
        kind.value === 'percent' ? 100 : Number(regular.value) || 0
      );
      prev.replaceChildren();
      try {
        const rule = get();
        const st = status(rule);
        const x = calculate(rule);
        if (st === 'scheduled' || st === 'expired') {
          prev.append(
            el(
              'span',
              'admin-hint',
              st === 'scheduled'
                ? 'Планирана промоция · от ' + rule.start
                : 'Изтекла промоция · до ' + rule.end
            )
          );
        }
        if (x.oldCents !== null) {
          prev.append(el('span', 'admin-price-badge', badge(x)));
        }
        const r = el('div');
        r.append(el('strong', '', money(x.priceCents)));
        if (x.oldCents !== null) {
          r.append(el('s', '', money(x.oldCents)));
        }
        prev.append(r);
        if (x.oldCents !== null) {
          prev.append(
            el(
              'span',
              'admin-hint',
              'Спестявате ' + money(x.oldCents - x.priceCents)
            )
          );
        }
      } catch (e) {
        prev.append(
          el('span', 'admin-error', e && e.message ? String(e.message) : '')
        );
      }
    }

    w.addEventListener('input', render);
    w.addEventListener('change', render);
    render();
    return { w, get };
  }

  /**
   * @param {string} field
   * @returns {string}
   */
  function tabForField(field) {
    if (!field) {
      return 'general';
    }
    if (
      field.startsWith('mainImage') ||
      field.startsWith('gallery')
    ) {
      return 'images';
    }
    if (field === 'base' || field.startsWith('base.')) {
      return 'pricing';
    }
    if (field.startsWith('variants')) {
      return 'variants';
    }
    if (field.startsWith('specs')) {
      return 'specs';
    }
    return 'general';
  }

  /**
   * @param {{
   *   id?: number|null,
   *   mode?: 'edit'|'create'|'duplicate',
   *   startTab?: string,
   *   categoryId?: number|null
   * }} opts
   */
  async function open(opts = {}) {
    const mode = opts.mode || 'edit';
    const startTab = opts.startTab || 'general';
    const {
      el,
      btn,
      field,
      input,
      textarea,
      select,
      check,
      grid,
      section,
      modal,
      confirmDialog,
      errorText,
      reload,
    } = UI();

    let original;
    try {
      if (mode === 'create') {
        original = await Api().get('/api/admin/products/new', {
          categoryId: opts.categoryId || undefined,
        });
      } else if (mode === 'duplicate') {
        original = await Api().get(
          '/api/admin/products/' + opts.id + '/duplicate'
        );
      } else {
        original = await Api().get('/api/admin/products/' + opts.id);
      }
    } catch (err) {
      window.alert(
        err && err.message ? String(err.message) : 'Продуктът не е намерен.'
      );
      return;
    }

    const options = await Api().get('/api/admin/categories/options');
    const memberIds = new Set(
      Array.isArray(original.categoryIds) ? original.categoryIds.map(Number) : []
    );
    const choices = (Array.isArray(options) ? options : [])
      .filter((c) => !c.archived || memberIds.has(Number(c.id)))
      .map((c) => [
        String(c.id),
        c.name + (c.archived ? ' (архив)' : ''),
      ]);

    const name = input(original.name || '');
    name.dataset.field = 'name';
    const code = input(original.code || '');
    code.dataset.field = 'code';
    const primary = select(
      [['', 'Без категория'], ...choices],
      original.primaryCategoryId != null
        ? String(original.primaryCategoryId)
        : ''
    );
    primary.dataset.field = 'primaryCategoryId';
    const info = textarea(original.info || '');
    info.dataset.field = 'info';
    const desc = textarea(original.description || '');
    desc.dataset.field = 'description';
    const ord = select(
      [
        ['0', 'В наличност'],
        ['1', 'По поръчка'],
      ],
      original.madeToOrder ? '1' : '0'
    );
    const delivery = input(original.deliveryText || '');
    delivery.dataset.field = 'deliveryText';
    const type = select(
      [
        ['', 'Без тип'],
        ['ty0', 'Покет пружини'],
        ['ty1', 'Бонел пружини'],
        ['ty2', 'Пяна и мемори пяна'],
        ['ty3', 'Латекс и кокос'],
      ],
      original.typeCode || ''
    );
    type.dataset.field = 'typeCode';
    const firmness = select(
      [
        ['', 'Не е зададена'],
        ['fm0', 'Мек'],
        ['fm1', 'Среден'],
        ['fm2', 'Твърд'],
      ],
      original.firmnessCode || ''
    );
    firmness.dataset.field = 'firmnessCode';
    const height = select(
      [
        ['', 'Не е зададена'],
        ['ht0', 'до 20 см'],
        ['ht1', '21–24 см'],
        ['ht2', 'над 24 см'],
      ],
      original.heightCode || ''
    );
    height.dataset.field = 'heightCode';
    // The URL slug is no longer public (pages use the public id); keep it hidden
    // so old slug links keep redirecting.
    const slug = null;
    if (slug) {
      slug.dataset.field = 'slug';
    }

    const memberSelect = choices.map(([k, n]) => {
      const c = check(n, memberIds.has(Number(k)));
      c.id = k;
      return c;
    });

    const mainInitial = original.mainImage
      ? {
          image: original.mainImage.image || null,
          alt: original.mainImage.alt || '',
          isCutout: !!(
            original.mainImage.image && original.mainImage.image.isCutout
          ),
        }
      : { image: null, alt: '', isCutout: false };
    let m;
    const mainPicker = Images().imagePicker(mainInitial, () => m?.dirty());
    const basePrice = pricing(ruleFromApi(original.base));

    /** @type {Array<{imageId: number|null, alt: string, image: object|null}>} */
    let galleries = (original.gallery || []).map((g) => ({
      imageId: g.imageId ?? null,
      alt: g.alt || '',
      image: g.image || null,
    }));
    /** @type {Array<object>} */
    let variants = (original.variants || []).map((v) => ({
      size: v.size || '',
      madeToOrder: !!v.madeToOrder,
      ...ruleFromApi(v.rule),
    }));
    /** @type {Array<{k: string, v: string}>} */
    let specs = (original.specs || []).map((s) => ({
      k: s.label || '',
      v: s.value || '',
    }));

    /** @type {Array<{size: HTMLInputElement, order: HTMLSelectElement, price: ReturnType<typeof pricing>}>} */
    let variantRows = [];
    /** @type {Array<{k: HTMLInputElement, v: HTMLInputElement}>} */
    let specRows = [];
    const galleryList = el('div', 'admin-tab-panel');
    const variantList = el('div', 'admin-tab-panel');
    const specList = el('div', 'admin-tab-panel');
    const defaultSizeSelect = select([['', 'Първият размер']], '');

    function syncDefaultSizeOptions(selected) {
      const current = selected !== undefined ? selected : defaultSizeSelect.value;
      const sizes = variantRows
        .map((r) => r.size.value.trim())
        .filter(Boolean);
      defaultSizeSelect.replaceChildren();
      const first = /** @type {HTMLOptionElement} */ (
        el('option', '', 'Първият размер')
      );
      first.value = '';
      defaultSizeSelect.append(first);
      for (const size of sizes) {
        const o = /** @type {HTMLOptionElement} */ (el('option', '', size));
        o.value = size;
        defaultSizeSelect.append(o);
      }
      defaultSizeSelect.value = sizes.includes(current) ? current : '';
    }

    function renderGallery() {
      galleryList.replaceChildren();
      galleries.forEach((g, i) => {
        const row = el('div', 'admin-modal-section');
        const pic = el('div', 'admin-image-row');
        const img = /** @type {HTMLImageElement} */ (el('img'));
        const alt = input(g.alt || '');
        alt.dataset.field = 'gallery.' + i + '.alt';
        img.src =
          (g.image && (g.image.thumbUrl || g.image.url)) || '';
        img.alt = g.alt || '';
        alt.addEventListener('input', () => {
          g.alt = alt.value;
        });
        pic.append(img, field('Алтернативен текст', alt));
        const actions = el('div', 'admin-row-actions');
        const up = btn(
          'Премести нагоре',
          () => {
            [galleries[i - 1], galleries[i]] = [galleries[i], galleries[i - 1]];
            m.dirty();
            renderGallery();
          },
          { sym: 'up', iconOnly: true }
        );
        up.disabled = i === 0;
        const down = btn(
          'Премести надолу',
          () => {
            [galleries[i + 1], galleries[i]] = [galleries[i], galleries[i + 1]];
            m.dirty();
            renderGallery();
          },
          { sym: 'down', iconOnly: true }
        );
        down.disabled = i === galleries.length - 1;
        actions.append(
          up,
          down,
          btn(
            'Премахни изображението',
            async () => {
              if (
                await confirmDialog(
                  'Премахване на изображение',
                  'Снимката ще бъде изключена от галерията при запазване.',
                  'Премахни',
                  true
                )
              ) {
                galleries.splice(i, 1);
                m.dirty();
                renderGallery();
              }
            },
            { sym: 'trash', iconOnly: true, kind: 'danger' }
          )
        );
        const changer = Images().uploadControl({
          label: 'Смени снимката',
          onImage(image) {
            g.image = image;
            g.imageId = image.id;
            img.src = image.thumbUrl || image.url || '';
            m.dirty();
          },
        });
        row.append(pic, changer, actions);
        galleryList.append(row);
      });
      if (!galleries.length) {
        galleryList.append(
          el('p', 'admin-hint', 'Няма допълнителни изображения.')
        );
      }
    }

    function readVariants() {
      return variantRows.map((r) => ({
        size: r.size.value,
        madeToOrder: r.order.value === '1',
        ...r.price.get(),
      }));
    }

    function rawVariants() {
      return variantRows.map((r) => {
        try {
          return {
            size: r.size.value,
            madeToOrder: r.order.value === '1',
            ...r.price.get(),
          };
        } catch {
          return null;
        }
      });
    }

    function renderVariants() {
      variantRows = [];
      variantList.replaceChildren();
      variants.forEach((v, i) => {
        const row = el('div', 'admin-variant-row');
        const size = input(v.size || '');
        size.dataset.field = 'variants.' + i + '.size';
        const order = select(
          [
            ['0', 'В наличност'],
            ['1', 'По поръчка'],
          ],
          v.madeToOrder ? '1' : '0'
        );
        const p = pricing(v, { compact: true });
        const head = el('div', 'admin-section-title');
        head.append(
          el('h3', '', 'Вариант ' + (i + 1)),
          btn(
            'Премахни вариант',
            async () => {
              if (
                !(await confirmDialog(
                  'Премахване на вариант',
                  'Размерът ще бъде премахнат при запазване.',
                  'Премахни',
                  true
                ))
              ) {
                return;
              }
              const current = rawVariants();
              if (current.some((x, j) => x === null && j !== i)) {
                m.err.hidden = false;
                m.err.textContent =
                  'Поправете невалидните цени на останалите варианти.';
                return;
              }
              variants = current.filter((_, j) => j !== i);
              m.dirty();
              renderVariants();
            },
            { sym: 'trash', iconOnly: true, kind: 'danger' }
          )
        );
        row.append(
          head,
          grid(
            field('Размер (напр. 160/200)', size),
            field('Наличност', order)
          ),
          p.w
        );
        variantList.append(row);
        variantRows.push({ size, order, price: p });
        size.addEventListener('input', () => syncDefaultSizeOptions());
      });
      if (!variants.length) {
        variantList.append(
          el(
            'p',
            'admin-hint',
            'Без варианти — използва се основната цена.'
          )
        );
      }
      syncDefaultSizeOptions(original.defaultSize || '');
    }

    function renderSpecs() {
      specRows = [];
      specList.replaceChildren();
      specs.forEach((s, i) => {
        const row = el('div', 'admin-spec-row');
        const k = input(s.k);
        const v = input(s.v);
        k.placeholder = 'Характеристика';
        v.placeholder = 'Стойност';
        k.className = v.className = 'admin-control';
        k.dataset.field = 'specs.' + i + '.label';
        v.dataset.field = 'specs.' + i + '.value';
        k.setAttribute('aria-label', 'Име на характеристика ' + (i + 1));
        v.setAttribute('aria-label', 'Стойност на характеристика ' + (i + 1));
        row.append(
          k,
          v,
          btn(
            'Премахни характеристика',
            () => {
              specs = specRows
                .map((x) => ({ k: x.k.value, v: x.v.value }))
                .filter((_, j) => i !== j);
              m.dirty();
              renderSpecs();
            },
            { sym: 'trash', iconOnly: true, kind: 'danger' }
          )
        );
        specRows.push({ k, v });
        specList.append(row);
      });
    }

    /** @type {Record<string, HTMLElement>} */
    const panes = {};
    const tabLabels = [
      ['general', 'Основни данни'],
      ['images', 'Изображения'],
      ['pricing', 'Цени'],
      ['variants', 'Варианти'],
      ['specs', 'Характеристики'],
    ];
    let tab = startTab;

    function showTab(key) {
      tab = key;
      Object.entries(panes).forEach(([k, p]) => {
        p.hidden = k !== key;
      });
      m.f.querySelectorAll('[role=tab]').forEach((b) => {
        const btnEl = /** @type {HTMLElement} */ (b);
        const on = btnEl.dataset.tab === key;
        btnEl.setAttribute('aria-selected', String(on));
        btnEl.tabIndex = on ? 0 : -1;
      });
      m.body.scrollTop = 0;
    }

    const title =
      mode === 'create'
        ? 'Нов продукт'
        : mode === 'duplicate'
          ? 'Дублиране на продукт'
          : 'Редактиране на продукт';

    m = modal(title, {
      wide: true,
      confirmDirty: true,
      onSave: async () => {
        const allVariants = readVariants();
        const memberships = memberSelect
          .filter((c) => c.x.checked)
          .map((c) => Number(c.id));
        if (primary.value && !memberships.includes(Number(primary.value))) {
          memberships.push(Number(primary.value));
        }

        const main = mainPicker.get();
        const galleryPayload = galleries.map((g) => ({
          imageId: g.imageId,
          alt: g.alt || '',
        }));

        const imagesChanged =
          (original.mainImage && original.mainImage.imageId) !==
            (main.imageId || null) ||
          galleries.length !== (original.gallery || []).length ||
          galleries.some(
            (g, i) =>
              g.imageId !==
              ((original.gallery || [])[i] &&
                (original.gallery || [])[i].imageId)
          );

        if (
          imagesChanged &&
          !(await confirmDialog(
            'Потвърждение на снимките',
            'Изображенията на продукта ще бъдат обновени в административния каталог.',
            'Запази снимките'
          ))
        ) {
          return false;
        }

        const payload = {
          name: name.value,
          code: code.value,
          primaryCategoryId: primary.value ? Number(primary.value) : null,
          categoryIds: memberships,
          info: info.value,
          description: desc.value,
          madeToOrder: ord.value === '1',
          deliveryText: delivery.value,
          typeCode: type.value || null,
          firmnessCode: firmness.value || null,
          heightCode: height.value || null,
          defaultSize: defaultSizeSelect.value || null,
          base: ruleToApi(basePrice.get()),
          variants: allVariants.map((v) => ({
            size: v.size,
            madeToOrder: v.madeToOrder,
            rule: ruleToApi(v),
          })),
          specs: specRows.map((r) => ({
            label: r.k.value,
            value: r.v.value,
          })),
          mainImage:
            main.imageId != null
              ? { imageId: main.imageId, alt: main.alt || '' }
              : null,
          gallery: galleryPayload,
        };
        if (mode === 'edit') {
          payload.updatedAt = original.updatedAt;
          if (slug) {
            payload.slug = slug.value;
          }
        }

        try {
          if (mode === 'edit') {
            await Api().post('/api/admin/products/' + original.id, payload);
          } else {
            await Api().post('/api/admin/products', payload);
          }
          reload('Продуктът е запазен.');
        } catch (err) {
          const field = err && err.field ? String(err.field) : '';
          if (field) {
            showTab(tabForField(field));
            const control = m.f.querySelector('[data-field="' + field + '"]');
            if (control && typeof control.focus === 'function') {
              control.focus();
            }
          }
          throw err;
        }
      },
    });

    const nav = el('div', 'admin-tabs');
    nav.setAttribute('role', 'tablist');
    nav.setAttribute('aria-label', 'Раздели на редактора');
    m.h.after(nav);

    for (const [key, label] of tabLabels) {
      const b = el('button', '', label);
      b.type = 'button';
      b.dataset.tab = key;
      b.setAttribute('role', 'tab');
      b.id = 'tab-' + key;
      b.setAttribute('aria-controls', 'pane-' + key);
      b.addEventListener('click', () => showTab(key));
      b.addEventListener('keydown', (e) => {
        if (
          !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)
        ) {
          return;
        }
        e.preventDefault();
        const i = tabLabels.findIndex((t) => t[0] === key);
        const n =
          e.key === 'Home'
            ? 0
            : e.key === 'End'
              ? tabLabels.length - 1
              : (i + (e.key === 'ArrowRight' ? 1 : -1) + tabLabels.length) %
                tabLabels.length;
        showTab(tabLabels[n][0]);
        const next = nav.querySelector('#tab-' + tabLabels[n][0]);
        if (next) {
          /** @type {HTMLElement} */ (next).focus();
        }
      });
      nav.append(b);
      const panel = el('div', 'admin-tab-panel');
      panel.id = 'pane-' + key;
      panel.setAttribute('role', 'tabpanel');
      panel.setAttribute('aria-labelledby', b.id);
      panes[key] = panel;
      m.body.append(panel);
    }

    const allMembers = el('div', 'admin-grid');
    memberSelect.forEach((c) => allMembers.append(c.w));
    panes.general.append(
      field('Име на продукта', name),
      grid(field('Код / SKU', code), field('Основна категория', primary)),
      section('Категории', allMembers),
      field('Кратко описание', info),
      field('Пълно описание', desc),
      grid(field('Наличност', ord), field('Срок на доставка', delivery)),
      section(
        'Данни за филтри',
        grid(
          field('Вид матрак', type),
          field('Твърдост', firmness),
          field('Височина', height)
        )
      )
    );
    if (slug) {
      panes.general.append(
        field(
          'URL адрес',
          slug,
          'Промяната спира старите връзки към продукта.'
        )
      );
    }

    primary.addEventListener('change', () => {
      const match = memberSelect.find((x) => x.id === primary.value);
      if (match) {
        match.x.checked = true;
      }
    });
    memberSelect.forEach((c) =>
      c.x.addEventListener('change', () => {
        if (!c.x.checked && primary.value === c.id) {
          const next = memberSelect.find((x) => x.x.checked);
          primary.value = next ? next.id : '';
        }
      })
    );

    panes.images.append(
      section('Основно изображение', mainPicker.wrap),
      el('h3', '', 'Допълнителни изображения'),
      galleryList,
      Images().uploadControl({
        label: 'Добави снимка към галерията',
        onImage(image) {
          galleries.push({ imageId: image.id, alt: '', image });
          m.dirty();
          renderGallery();
        },
      })
    );
    renderGallery();

    panes.pricing.append(
      el(
        'p',
        'admin-hint',
        'Основната цена се използва при продукти без варианти. Всеки размер има собствена цена и намаление.'
      ),
      basePrice.w
    );

    panes.variants.append(
      field('Размер по подразбиране', defaultSizeSelect),
      variantList,
      btn(
        'Добави вариант',
        () => {
          try {
            variants = readVariants();
            variants.push({
              size: '',
              madeToOrder: ord.value === '1',
              ...basePrice.get(),
            });
            m.dirty();
            renderVariants();
          } catch (e) {
            errorText(m.err, e && e.message ? String(e.message) : '');
          }
        },
        { sym: 'plus' }
      )
    );
    renderVariants();

    panes.specs.append(
      el(
        'p',
        'admin-hint',
        'Добавяйте характеристики според продукта. Системните данни за филтри се редактират в Основни данни.'
      ),
      specList,
      btn(
        'Добави характеристика',
        () => {
          specs = specRows.map((r) => ({ k: r.k.value, v: r.v.value }));
          specs.push({ k: '', v: '' });
          m.dirty();
          renderSpecs();
        },
        { sym: 'plus' }
      )
    );
    renderSpecs();
    showTab(startTab);
  }

  window.DomoraProductEditor = { open };
})();
