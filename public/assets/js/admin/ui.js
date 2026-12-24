(() => {
  'use strict';

  const $ = (s, r = document) => r.querySelector(s);

  const icons = {
    pencil: '<path d="m15 5 4 4M4 20l5-1 12-12a2.8 2.8 0 0 0-4-4L5 15z"/>',
    check: '<path d="m5 12 4 4 10-10"/>',
    x: '<path d="m6 6 12 12M18 6 6 18"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    trash:
      '<path d="M3 6h18M8 6V3h8v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/>',
    upload:
      '<path d="M12 16V4m-5 5 5-5 5 5M4 16v4h16v-4"/>',
    eye:
      '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    shield: '<path d="m12 3 8 3v6c0 5-4 8-8 10-4-2-8-5-8-10V6zM8 12l3 3 5-6"/>',
    logout: '<path d="M10 3H4v18h6M10 12h11m-5-5 5 5-5 5"/>',
    up: '<path d="m6 14 6-6 6 6"/>',
    down: '<path d="m6 10 6 6 6-6"/>',
    image:
      '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8" cy="8" r="2"/><path d="m3 17 6-6 4 4 3-3 5 5"/>',
    reset: '<path d="M3 11a9 9 0 1 1 3 7m-3-7V4m0 7h7"/>',
  };

  /**
   * @param {string} tag
   * @param {string} [cls]
   * @param {string} [text]
   * @returns {HTMLElement}
   */
  function el(tag, cls = '', text) {
    const node = document.createElement(tag);
    if (cls) {
      node.className = cls;
    }
    if (text !== undefined) {
      node.textContent = text;
    }
    return node;
  }

  /**
   * @param {string} name
   * @returns {SVGElement}
   */
  function icon(name) {
    const wrap = el('span');
    wrap.innerHTML =
      '<svg class="admin-icon" viewBox="0 0 24 24" aria-hidden="true">' +
      icons[name] +
      '</svg>';
    return /** @type {SVGElement} */ (wrap.firstElementChild);
  }

  /**
   * @param {string} label
   * @param {((e: MouseEvent) => void)|null} [fn]
   * @param {{kind?: string, sym?: string, iconOnly?: boolean}} [opts]
   * @returns {HTMLButtonElement}
   */
  function btn(label, fn, { kind = '', sym = '', iconOnly = false } = {}) {
    const b = /** @type {HTMLButtonElement} */ (
      el('button', iconOnly ? 'admin-icon-btn ' + kind : 'admin-button ' + kind)
    );
    b.type = 'button';
    b.setAttribute('aria-label', label);
    if (iconOnly) {
      b.title = label;
    }
    if (sym) {
      b.append(icon(sym));
    }
    if (!iconOnly) {
      b.append(document.createTextNode(label));
    }
    if (fn) {
      b.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        fn(e);
      });
    }
    return b;
  }

  /**
   * @param {string} label
   * @param {string} href
   * @param {string} [sym]
   * @returns {HTMLAnchorElement}
   */
  function link(label, href, sym) {
    const a = /** @type {HTMLAnchorElement} */ (el('a'));
    a.href = href;
    if (sym) {
      a.append(icon(sym));
    }
    a.append(document.createTextNode(label));
    return a;
  }

  /**
   * @param {string} label
   * @param {HTMLElement} control
   * @param {string} [hint]
   * @returns {HTMLLabelElement}
   */
  function field(label, control, hint) {
    const w = /** @type {HTMLLabelElement} */ (el('label', 'admin-field'));
    control.setAttribute('aria-label', label);
    w.append(el('span', '', label), control);
    if (hint) {
      w.append(el('small', '', hint));
    }
    return w;
  }

  /**
   * @param {string} [value]
   * @param {string} [type]
   * @param {Record<string, unknown>} [opts]
   * @returns {HTMLInputElement}
   */
  function input(value = '', type = 'text', opts = {}) {
    const x = /** @type {HTMLInputElement} */ (el('input'));
    x.type = type;
    x.value = value ?? '';
    Object.assign(x, opts);
    return x;
  }

  /**
   * @param {string} [value]
   * @returns {HTMLTextAreaElement}
   */
  function textarea(value = '') {
    const x = /** @type {HTMLTextAreaElement} */ (el('textarea'));
    x.value = value;
    return x;
  }

  /**
   * @param {Iterable<[string, string]>} values
   * @param {string} [value]
   * @returns {HTMLSelectElement}
   */
  function select(values, value) {
    const x = /** @type {HTMLSelectElement} */ (el('select'));
    for (const [id, title] of values) {
      const o = /** @type {HTMLOptionElement} */ (el('option', '', title));
      o.value = id;
      x.append(o);
    }
    x.value = value ?? '';
    return x;
  }

  /**
   * @param {string} label
   * @param {boolean} [checked]
   * @returns {{w: HTMLLabelElement, x: HTMLInputElement}}
   */
  function check(label, checked) {
    const w = /** @type {HTMLLabelElement} */ (el('label', 'admin-check'));
    const x = input('', 'checkbox');
    x.checked = !!checked;
    w.append(x, document.createTextNode(label));
    return { w, x };
  }

  /**
   * @param {...HTMLElement} items
   * @returns {HTMLDivElement}
   */
  function grid(...items) {
    const g = /** @type {HTMLDivElement} */ (el('div', 'admin-grid'));
    g.append(...items);
    return g;
  }

  /**
   * @param {string} title
   * @param {...HTMLElement} items
   * @returns {HTMLElement}
   */
  function section(title, ...items) {
    const g = el('section', 'admin-modal-section');
    g.append(el('h3', '', title), ...items);
    return g;
  }

  /**
   * @param {HTMLElement} error
   * @param {string} [msg]
   */
  function errorText(error, msg) {
    error.hidden = !msg;
    error.textContent = msg || '';
  }

  /**
   * @param {string} msg
   */
  function notice(msg) {
    let n = $('.admin-toast');
    if (!n) {
      n = el('div', 'admin-toast');
      n.setAttribute('role', 'status');
      document.body.append(n);
    }
    n.replaceChildren(icon('check'), el('span', '', msg));
    clearTimeout(notice.timer);
    notice.timer = setTimeout(() => n.remove(), 3400);
  }
  /** @type {ReturnType<typeof setTimeout>|undefined} */
  notice.timer = undefined;

  /**
   * @param {string} msg
   */
  function reload(msg) {
    try {
      sessionStorage.setItem(
        'domora-admin-feedback',
        JSON.stringify({ message: msg, scroll: window.scrollY })
      );
    } catch {
      /* ignore quota / private mode */
    }
    location.reload();
  }

  /**
   * @param {string} title
   * @param {string} message
   * @param {string} [action]
   * @param {boolean} [danger]
   * @returns {Promise<boolean>}
   */
  function confirmDialog(title, message, action = 'Потвърди', danger = false) {
    return new Promise((resolve) => {
      const d = /** @type {HTMLDialogElement} */ (
        el(
          'dialog',
          'admin-dialog admin-small admin-confirm' +
            (danger ? ' admin-confirm-danger' : '')
        )
      );
      const f = /** @type {HTMLFormElement} */ (el('form'));
      const h = el('header', 'admin-modal-head');
      const heading = el('h2', '', title);
      heading.id = 'confirm-' + Math.random().toString(36).slice(2);
      d.setAttribute('aria-labelledby', heading.id);
      const body = el('div', 'admin-modal-body');
      const foot = el('footer', 'admin-modal-foot');
      let result = false;
      const finish = (ok) => {
        result = ok;
        d.close();
      };
      h.append(
        heading,
        btn('Затвори', () => finish(false), { sym: 'x', iconOnly: true })
      );
      body.append(el('p', 'admin-confirm-copy', message));
      foot.append(
        btn('Отказ', () => finish(false)),
        btn(action, () => finish(true), { kind: danger ? 'danger' : 'primary' })
      );
      f.append(h, body, foot);
      d.append(f);
      document.body.append(d);
      d.addEventListener('cancel', (e) => {
        e.preventDefault();
        finish(false);
      });
      d.addEventListener('close', () => {
        d.remove();
        resolve(result);
      });
      d.showModal();
      /** @type {HTMLElement} */ (foot.firstElementChild).focus();
    });
  }

  /**
   * @param {string} title
   * @param {{
   *   wide?: boolean,
   *   small?: boolean,
   *   saveLabel?: string,
   *   onSave?: () => unknown|Promise<unknown>,
   *   onCancel?: () => void,
   *   confirmDirty?: boolean,
   *   description?: string,
   *   group?: boolean
   * }} [opts]
   */
  function modal(
    title,
    {
      wide = false,
      small = false,
      saveLabel = 'Запази промените',
      onSave,
      onCancel,
      confirmDirty = false,
      description = '',
      group = false,
    } = {}
  ) {
    const d = /** @type {HTMLDialogElement} */ (
      el(
        'dialog',
        'admin-dialog' +
          (wide ? ' admin-wide' : '') +
          (small ? ' admin-small' : '') +
          (group ? ' admin-group-dialog' : '')
      )
    );
    const f = /** @type {HTMLFormElement} */ (el('form'));
    f.noValidate = true;
    const h = el('header', 'admin-modal-head');
    const heading = el('h2', '', title);
    heading.id = 'admin-dialog-' + Math.random().toString(36).slice(2);
    d.setAttribute('aria-labelledby', heading.id);
    let dirty = false;
    let busy = false;
    const body = el('div', 'admin-modal-body');
    const err = el('p', 'admin-error');
    err.role = 'alert';
    err.hidden = true;
    const foot = el('footer', 'admin-modal-foot');
    const close = () => d.close();

    async function cancel() {
      if (busy) {
        return;
      }
      if (
        confirmDirty &&
        dirty &&
        !(await confirmDialog(
          'Отхвърляне на промените',
          'Имате незапазени промени. Искате ли да ги отхвърлите?',
          'Отхвърли',
          true
        ))
      ) {
        return;
      }
      onCancel?.();
      close();
    }

    const titleBlock = el('div', 'admin-modal-title');
    titleBlock.append(heading);
    if (description) {
      titleBlock.append(el('p', '', description));
    }
    h.append(
      titleBlock,
      btn('Затвори', cancel, { sym: 'x', iconOnly: true })
    );
    const cancelButton = btn('Отказ', cancel);
    const save = btn(saveLabel, null, { kind: 'primary', sym: 'check' });
    save.type = 'submit';
    foot.append(cancelButton, save);
    body.append(err);
    f.append(h, body, foot);
    d.append(f);
    document.body.append(d);

    f.addEventListener('input', () => {
      dirty = true;
      errorText(err, '');
    });
    f.addEventListener('change', () => {
      dirty = true;
    });
    f.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (busy) {
        return;
      }
      busy = true;
      save.disabled = true;
      errorText(err, '');
      try {
        if ($('input[type=file]:disabled', f)) {
          throw new Error('Изчакайте обработката на изображението.');
        }
        const result = await onSave?.();
        if (result !== false) {
          close();
        }
      } catch (ex) {
        const message =
          ex && typeof ex === 'object' && 'message' in ex && ex.message
            ? String(ex.message)
            : 'Неуспешно запазване.';
        errorText(err, message);
        err.scrollIntoView({ block: 'nearest' });
      } finally {
        busy = false;
        save.disabled = false;
      }
    });
    d.addEventListener('cancel', (e) => {
      e.preventDefault();
      cancel();
    });
    d.addEventListener('close', () => d.remove());
    d.showModal();
    /** @type {HTMLElement} */ (heading).tabIndex = -1;
    requestAnimationFrame(() =>
      /** @type {HTMLElement} */ (heading).focus({ preventScroll: true })
    );
    return {
      d,
      f,
      h,
      body,
      err,
      foot,
      save,
      close,
      dirty: () => {
        dirty = true;
      },
    };
  }

  function showFeedback() {
    try {
      const raw = sessionStorage.getItem('domora-admin-feedback');
      const feedback = JSON.parse(raw || 'null');
      if (!feedback) {
        return;
      }
      sessionStorage.removeItem('domora-admin-feedback');
      requestAnimationFrame(() => {
        window.scrollTo(0, feedback.scroll || 0);
        notice(feedback.message);
      });
    } catch {
      /* ignore bad storage */
    }
  }

  /**
   * @param {() => boolean} isDirty
   */
  function guardDirty(isDirty) {
    document.addEventListener(
      'click',
      async (e) => {
        const target = /** @type {Element|null} */ (e.target);
        const a = target && target.closest ? target.closest('a[href]') : null;
        if (!a || a.closest('dialog') || a.dataset.publicLink) {
          return;
        }
        if (!isDirty() || a.href === location.href) {
          return;
        }
        e.preventDefault();
        if (
          await confirmDialog(
            'Незапазени промени',
            'Преминаването към друга страница ще отхвърли незапазените промени.',
            'Продължи',
            true
          )
        ) {
          location.href = a.href;
        }
      },
      true
    );
  }

  window.DomoraUI = {
    el,
    icon,
    btn,
    link,
    field,
    input,
    textarea,
    select,
    check,
    grid,
    section,
    errorText,
    notice,
    reload,
    modal,
    confirmDialog,
    showFeedback,
    guardDirty,
  };
})();
