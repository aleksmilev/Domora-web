(() => {
  'use strict';

  const UI = () => window.DomoraUI;
  const Api = () => window.DomoraApi;
  const Images = () => window.DomoraImages;

  /**
   * @param {{id?: number|null, mode?: 'edit'|'create'}} [opts]
   */
  async function open(opts = {}) {
    const mode = opts.mode || (opts.id ? 'edit' : 'create');
    const {
      el,
      field,
      input,
      textarea,
      grid,
      section,
      modal,
      confirmDialog,
      reload,
    } = UI();

    let original;
    try {
      if (mode === 'create') {
        original = await Api().get('/api/admin/categories/new');
      } else {
        original = await Api().get('/api/admin/categories/' + opts.id);
      }
    } catch (err) {
      window.alert(
        err && err.message ? String(err.message) : 'Категорията не е намерена.'
      );
      return;
    }

    const members = Array.isArray(original.productIds)
      ? original.productIds.map(Number)
      : [];
    const selected = new Set(members);
    const products = Array.isArray(original.products) ? original.products : [];
    const originalImageId =
      original.image && typeof original.image.id === 'number'
        ? original.image.id
        : null;

    const name = input(original.name || '');
    name.dataset.field = 'name';
    const slug = input(original.slug || '');
    slug.dataset.field = 'slug';
    const description = textarea(original.description || '');
    description.dataset.field = 'description';

    /** @type {{wrap: HTMLElement, get: () => {imageId: number|null, alt: string}}} */
    let picker;

    const m = modal(
      mode === 'create' ? 'Нова категория' : 'Редактиране на категория',
      {
        wide: true,
        confirmDirty: true,
        onSave: async () => {
          const picked = picker.get();
          if (
            picked.imageId !== originalImageId &&
            !(await confirmDialog(
              'Потвърждение на изображението',
              'Изображението на категорията ще бъде заменено.',
              'Замени изображението'
            ))
          ) {
            return false;
          }

          const removed = members.filter((id) => !selected.has(id));
          if (
            removed.length &&
            !(await confirmDialog(
              'Премахване от категорията',
              removed.length +
                ' продукт(а) ще бъдат премахнати само от тази категория. Те остават в каталога.',
              'Премахни от категорията',
              true
            ))
          ) {
            return false;
          }

          const body = {
            name: name.value,
            slug: slug.value,
            description: description.value,
            imageId: picked.imageId,
            alt: picked.alt || '',
            productIds: [...selected],
          };
          if (mode !== 'create') {
            body.updatedAt = original.updatedAt;
          }

          let result;
          try {
            if (mode === 'create') {
              result = await Api().post('/api/admin/categories', body);
            } else {
              result = await Api().post(
                '/api/admin/categories/' + original.id,
                body
              );
            }
          } catch (err) {
            const message =
              err && err.message ? String(err.message) : 'Възникна грешка.';
            const fieldName =
              err && typeof err.field === 'string' ? err.field : '';
            if (fieldName) {
              const control = m.body.querySelector(
                '[data-field="' + fieldName + '"]'
              );
              if (control instanceof HTMLElement) {
                control.setAttribute('aria-invalid', 'true');
                control.focus();
              }
            }
            throw new Error(message);
          }

          const onTwin =
            document.body.getAttribute('data-template') === 'category';
          const twinRaw = document
            .querySelector('main[data-category-id]')
            ?.getAttribute('data-category-id');
          const twinId =
            twinRaw && /^\d+$/.test(twinRaw) ? Number(twinRaw) : null;
          const newSlug =
            result && typeof result.slug === 'string' ? result.slug : '';
          if (
            onTwin &&
            twinId !== null &&
            Number(original.id) === twinId &&
            original.slug &&
            newSlug &&
            original.slug !== newSlug
          ) {
            location.href =
              '/admin/category/' + encodeURIComponent(newSlug);
            return false;
          }

          reload('Категорията е запазена.');
          return false;
        },
      }
    );

    picker = Images().imagePicker(
      {
        image: original.image || null,
        alt: original.alt || '',
        isCutout: !!(original.image && original.image.isCutout),
      },
      () => m.dirty()
    );
    picker.wrap.classList.add('admin-category-picker');

    name.addEventListener('input', () => m.dirty());
    slug.addEventListener('input', () => m.dirty());
    description.addEventListener('input', () => m.dirty());

    m.body.append(
      original.id
        ? grid(field('Име на категорията', name))
        : grid(
            field('Име на категорията', name),
            field('Технически код (латиница)', slug, 'Напр. office-furniture')
          ),
      field('Описание', description),
      section('Изображение', picker.wrap)
    );

    const search = input('', 'search', {
      placeholder: 'Търсене по продукт или код…',
    });
    search.setAttribute('aria-label', 'Търсене на продукти в категорията');
    search.className = 'admin-control';
    const list = el('div', 'admin-list');
    const count = el('span', 'admin-hint');
    const heading = el('div', 'admin-section-title');
    heading.append(el('h3', '', 'Продукти в категорията'), count);

    function renderChecklist() {
      list.replaceChildren();
      const q = search.value.toLocaleLowerCase('bg').trim();
      const items = products
        .filter((p) =>
          (p.name + ' ' + p.code).toLocaleLowerCase('bg').includes(q)
        )
        .sort(
          (a, b) =>
            Number(selected.has(Number(b.id))) -
            Number(selected.has(Number(a.id)))
        );
      count.textContent = selected.size + ' избрани';
      for (const p of items) {
        const row = el('label', 'admin-list-row');
        const img = /** @type {HTMLImageElement} */ (el('img'));
        const t = el('span', 'admin-row-text');
        const c = /** @type {HTMLInputElement} */ (input('', 'checkbox'));
        const image = p.image;
        img.src =
          (image && (image.thumbUrl || image.url)) || '';
        img.alt = '';
        t.append(
          el('strong', '', p.name),
          el(
            'small',
            '',
            p.code + (p.archived ? ' · Архивиран' : '')
          )
        );
        c.checked = selected.has(Number(p.id));
        c.setAttribute('aria-label', p.name);
        c.addEventListener('change', () => {
          if (c.checked) {
            selected.add(Number(p.id));
          } else {
            selected.delete(Number(p.id));
          }
          count.textContent = selected.size + ' избрани';
          m.dirty();
        });
        row.append(c, img, t);
        list.append(row);
      }
      if (!items.length) {
        list.append(el('p', 'admin-list-row', 'Няма съвпадащи продукти.'));
      }
    }

    search.addEventListener('input', renderChecklist);
    renderChecklist();

    m.body.append(
      heading,
      el(
        'p',
        'admin-hint',
        'Маркирайте, за да добавите продукт; премахнете отметката, за да го изключите. Можете да търсите във всички продукти.'
      ),
      search,
      list
    );
  }

  window.DomoraCategoryEditor = { open };
})();
