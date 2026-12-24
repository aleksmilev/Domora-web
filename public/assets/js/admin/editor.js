(() => {
  'use strict';

  const UI = window.DomoraUI;
  const Api = window.DomoraApi;
  const Images = window.DomoraImages;

  if (!UI || !Api || !Images) {
    return;
  }

  /**
   * @param {HTMLAnchorElement} a
   * @returns {HTMLElement}
   */
  function stretched(a) {
    if (!a || a.tagName !== 'A') {
      return a;
    }
    const box = UI.el('div', a.className + ' admin-link-box');
    const href = a.getAttribute('href') || '';
    const label = (a.getAttribute('aria-label') || a.textContent || '').trim();
    box.append(...a.childNodes);
    const anchor = /** @type {HTMLAnchorElement} */ (UI.el('a', 'admin-stretched-link'));
    anchor.href = href;
    if (label) {
      anchor.setAttribute('aria-label', label);
    }
    box.prepend(anchor);
    a.replaceWith(box);
    return box;
  }

  /**
   * @param {HTMLElement} host
   * @param {string} label
   * @param {() => void} fn
   */
  function overlay(host, label, fn) {
    if (!host || host.querySelector(':scope > .admin-overlay')) {
      return;
    }
    host.classList.add('admin-edit-host');
    const b = UI.btn(label, fn, { sym: 'pencil', iconOnly: true });
    b.classList.add('admin-overlay');
    host.append(b);
  }

  /**
   * @param {string} groupId
   * @param {string} titleHint
   */
  async function openGroup(groupId, titleHint) {
    const data = await Api.get('/api/admin/content/groups/' + encodeURIComponent(groupId));
    const title = typeof data.title === 'string' && data.title !== '' ? data.title : titleHint;
    const sections = Array.isArray(data.sections) ? data.sections : [];
    const images = Array.isArray(data.images) ? data.images : [];
    const wide = !!(data.wide || images.length);
    const hasSectionTitles = sections.some(
      (s) => s && typeof s.title === 'string' && s.title !== ''
    );

    /** @type {{key: string, label: string, control: HTMLInputElement|HTMLTextAreaElement, max: number}[]} */
    const editors = [];
    /** @type {{key: string, label: string, originalId: number|null, picker: {wrap: HTMLElement, get: () => {imageId: number|null, alt: string}}}[]} */
    const pickers = [];

    const m = UI.modal(title, {
      wide,
      group: true,
      confirmDirty: true,
      onSave: async () => {
        const values = {};
        for (const ed of editors) {
          const raw = ed.control.value;
          const value = typeof raw === 'string' ? raw.trim() : '';
          if (value === '') {
            ed.control.focus();
            throw new Error('Попълнете „' + ed.label + '“.');
          }
          if (value.length > ed.max) {
            ed.control.focus();
            throw new Error('„' + ed.label + '“ е твърде дълго.');
          }
          if (!ed.control.checkValidity()) {
            ed.control.focus();
            throw new Error('Проверете „' + ed.label + '“.');
          }
          values[ed.key] = value;
        }

        /** @type {Record<string, {imageId: number, alt: string}>} */
        const imagePayload = {};
        let imageChanged = false;
        for (const p of pickers) {
          const state = p.picker.get();
          if (state.imageId === null) {
            continue;
          }
          if (state.imageId !== p.originalId) {
            imageChanged = true;
          }
          imagePayload[p.key] = { imageId: state.imageId, alt: state.alt };
        }

        if (
          imageChanged &&
          !(await UI.confirmDialog(
            'Замяна на изображение',
            'Новото изображение ще замени текущото при запазване на промените.',
            'Замени изображението'
          ))
        ) {
          return false;
        }

        try {
          await Api.post('/api/admin/content/groups/' + encodeURIComponent(groupId), {
            version: data.version,
            values,
            images: imagePayload,
          });
        } catch (ex) {
          const err = /** @type {Error & {code?: string|null, field?: string|null, status?: number}} */ (
            ex
          );
          const message =
            err && typeof err.message === 'string' && err.message !== ''
              ? err.message
              : 'Неуспешно запазване.';

          if (err.status === 409 || err.code === 'conflict') {
            UI.errorText(m.err, message);
            let actions = m.err.querySelector('.admin-conflict-actions');
            if (!actions) {
              actions = UI.el('div', 'admin-conflict-actions');
              actions.append(
                UI.btn(
                  'Презареди',
                  () => {
                    location.reload();
                  },
                  { kind: 'primary' }
                )
              );
              m.err.append(actions);
            }
            m.err.hidden = false;
            m.err.scrollIntoView({ block: 'nearest' });
            return false;
          }

          if (err.field) {
            const ed = editors.find((e) => e.key === err.field);
            if (ed) {
              ed.control.setAttribute('aria-invalid', 'true');
              ed.control.focus();
            }
          }
          throw new Error(message);
        }

        UI.reload('Промените са запазени.');
        return false;
      },
    });

    const layout = UI.el(
      'div',
      'admin-group-form' + (images.length ? ' with-images' : '')
    );
    const main = UI.el('div', 'admin-group-fields');

    for (const section of sections) {
      const block = UI.el('section', 'admin-group-panel');
      if (hasSectionTitles && section.title) {
        block.append(UI.el('h3', '', String(section.title)));
      }
      const fields = Array.isArray(section.fields) ? section.fields : [];
      for (const field of fields) {
        const key = String(field.key || '');
        const label = String(field.label || key);
        const type = String(field.type || 'text');
        const max =
          typeof field.max === 'number'
            ? field.max
            : type === 'long'
              ? 12000
              : 600;
        const value = field.value == null ? '' : String(field.value);
        /** @type {HTMLInputElement|HTMLTextAreaElement} */
        let control;
        if (type === 'long') {
          control = UI.textarea(value);
          control.rows = 3;
        } else {
          const inputType =
            type === 'date' || type === 'email' || type === 'tel' ? type : 'text';
          control = UI.input(value, inputType);
        }
        control.required = true;
        control.maxLength = max;
        control.dataset.contentKey = key;
        control.addEventListener('input', () => {
          control.removeAttribute('aria-invalid');
        });
        editors.push({ key, label, control, max });
        block.append(
          UI.field(label, control, field.hint ? String(field.hint) : undefined)
        );
      }
      main.append(block);
    }

    layout.append(main);

    if (images.length) {
      const aside = UI.el('div', 'admin-group-images');
      for (const img of images) {
        const key = String(img.key || '');
        const label = String(img.label || key);
        const original = img.image && typeof img.image === 'object' ? img.image : null;
        const originalId =
          original && typeof original.id === 'number' ? original.id : null;
        const picker = Images.imagePicker(
          {
            image: original,
            alt: img.alt ? String(img.alt) : '',
            isCutout: !!(original && original.isCutout),
          },
          () => m.dirty()
        );
        pickers.push({ key, label, originalId, picker });
        aside.append(UI.section(label, picker.wrap));
      }
      layout.append(aside);
    }

    m.body.append(layout);
  }

  function bindHosts() {
    document.querySelectorAll('[data-edit-group]').forEach((node) => {
      if (!(node instanceof HTMLElement)) {
        return;
      }
      const id = node.getAttribute('data-edit-group') || '';
      if (!id) {
        return;
      }
      const title = node.getAttribute('data-edit-title') || id;
      let host = node;
      if (node.tagName === 'A') {
        host = stretched(/** @type {HTMLAnchorElement} */ (node));
      }
      overlay(host, 'Редактирай: ' + title, () => {
        openGroup(id, title).catch((ex) => {
          const message =
            ex && typeof ex === 'object' && 'message' in ex && ex.message
              ? String(ex.message)
              : 'Възникна грешка. Опитайте отново.';
          UI.notice(message);
        });
      });
    });

    const main = document.querySelector('main[data-category-id]');
    if (
      main instanceof HTMLElement &&
      document.body.getAttribute('data-template') === 'category'
    ) {
      const raw = main.getAttribute('data-category-id') || '';
      if (/^\d+$/.test(raw)) {
        const categoryId = Number(raw);
        const host = main.querySelector('div.layout-102');
        if (host instanceof HTMLElement) {
          overlay(host, 'Редактирай категорията', () => {
            if (
              !window.DomoraCategoryEditor ||
              typeof window.DomoraCategoryEditor.open !== 'function'
            ) {
              UI.notice('Редакторът на категории не е зареден.');
              return;
            }
            window.DomoraCategoryEditor.open({
              id: categoryId,
              mode: 'edit',
            });
          });
        }
      }
    }
  }

  UI.showFeedback();
  bindHosts();
})();
