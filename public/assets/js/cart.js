(() => {
  'use strict';

  if (document.body.classList.contains('admin-view')) {
    return;
  }

  const STORAGE_KEY = 'domora-cart';
  const TOKEN_KEY = 'domora-checkout-request';

  const money = (cents) =>
    new Intl.NumberFormat('bg-BG', { style: 'currency', currency: 'EUR' }).format(
      (Number(cents) || 0) / 100
    );

  const el = (tag, cls, text) => {
    const node = document.createElement(tag);
    if (cls) {
      node.className = cls;
    }
    if (text !== undefined) {
      node.textContent = text;
    }
    return node;
  };

  const button = (label, cls, click) => {
    const node = el('button', cls, label);
    node.type = 'button';
    node.addEventListener('click', click);
    return node;
  };

  const entryKey = (slug, size) => slug + '|' + (size || '');

  function normalizeSize(raw) {
    if (raw == null || raw === '') {
      return null;
    }
    if (typeof raw !== 'string') {
      return undefined;
    }
    const size = raw.trim().replace(/\s*[xх×]\s*/gu, '/');
    if (!/^\d{2,3}\/\d{2,3}$/.test(size)) {
      return undefined;
    }
    return size;
  }

  function clean(raw) {
    if (!Array.isArray(raw)) {
      return [];
    }
    const result = new Map();
    for (const row of raw) {
      if (!row || typeof row !== 'object') {
        continue;
      }
      const slug = row.slug;
      if (typeof slug !== 'string' || slug === '' || slug.length > 120) {
        continue;
      }
      const size = normalizeSize(row.size);
      if (size === undefined) {
        continue;
      }
      const quantity = row.quantity;
      if (!Number.isInteger(quantity) || quantity < 1 || quantity > 99) {
        continue;
      }
      const key = entryKey(slug, size);
      const prev = result.get(key);
      result.set(key, {
        slug,
        size,
        quantity: Math.min(99, quantity + (prev ? prev.quantity : 0)),
      });
    }
    return [...result.values()].slice(0, 50);
  }

  function read() {
    try {
      return clean(JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]'));
    } catch {
      return [];
    }
  }

  let items = read();
  let cachedQuote = null;
  let quotePromise = null;
  let fallbackToken = null;

  function save(next) {
    items = clean(next);
    cachedQuote = null;
    quotePromise = null;
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(items));
      localStorage.removeItem(TOKEN_KEY);
    } catch {
      /* ignore quota / private mode */
    }
    fallbackToken = null;
    update();
    window.dispatchEvent(new CustomEvent('domora-cart-change'));
  }

  function count() {
    return items.reduce((sum, row) => sum + row.quantity, 0);
  }

  function payload() {
    return items.map((row) => ({ ...row }));
  }

  function requestId() {
    try {
      const fingerprint = JSON.stringify(items);
      const old = JSON.parse(localStorage.getItem(TOKEN_KEY) || 'null');
      if (old && old.fingerprint === fingerprint && typeof old.id === 'string') {
        return old.id;
      }
      const id = crypto.randomUUID();
      localStorage.setItem(TOKEN_KEY, JSON.stringify({ fingerprint, id }));
      return id;
    } catch {
      return crypto.randomUUID();
    }
  }

  function add(slug, size, qty = 1) {
    const normalizedSize = normalizeSize(size === undefined ? null : size);
    if (typeof slug !== 'string' || slug === '' || normalizedSize === undefined) {
      throw new Error('Невалидни данни.');
    }
    if (!Number.isInteger(qty) || qty < 1) {
      throw new Error('Невалидни данни.');
    }
    const key = entryKey(slug, normalizedSize);
    const current = items.find((row) => entryKey(row.slug, row.size) === key);
    if (current && current.quantity + qty > 99) {
      throw new Error('Максималното количество е 99 броя на вариант.');
    }
    if (!current && items.length >= 50) {
      throw new Error('Количката може да съдържа до 50 различни артикула.');
    }
    save([...items, { slug, size: normalizedSize, quantity: qty }]);
  }

  function set(key, qty) {
    if (!Number.isInteger(qty) || qty > 99 || qty < 0) {
      return;
    }
    save(
      items
        .map((row) =>
          entryKey(row.slug, row.size) === key ? { ...row, quantity: qty } : row
        )
        .filter((row) => row.quantity > 0)
    );
  }

  function remove(key) {
    set(key, 0);
  }

  function invalidateQuote() {
    cachedQuote = null;
    quotePromise = null;
  }

  function applyQuote(q) {
    cachedQuote = q && typeof q === 'object' ? q : null;
    quotePromise = null;
  }

  async function quote() {
    if (cachedQuote) {
      return cachedQuote;
    }
    if (quotePromise) {
      return quotePromise;
    }
    quotePromise = (async () => {
      const response = await fetch('/api/cart/quote', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ items: payload() }),
      });
      if (!response.ok) {
        throw new Error('quote_failed');
      }
      const json = await response.json();
      if (!json || json.ok !== true || !json.data) {
        throw new Error('quote_failed');
      }
      cachedQuote = json.data;
      return cachedQuote;
    })();
    try {
      return await quotePromise;
    } finally {
      quotePromise = null;
    }
  }

  function renderEmpty(container) {
    const empty = el('div', 'order-empty');
    empty.append(
      el('strong', '', 'Количката ви е празна.'),
      el('p', '', 'Разгледайте нашите мебели и матраци.')
    );
    const browse = el('a', 'order-button order-secondary', 'Към категориите');
    browse.href = '/categories';
    empty.append(browse);
    container.append(empty);
  }

  function renderQuoteError(container) {
    container.replaceChildren();
    const wrap = el('div', 'order-empty');
    wrap.append(el('p', '', 'Връзката е прекъсната. Опитайте отново.'));
    const retry = button('Опитай отново', 'order-button order-secondary', () => {
      void renderLines(container, { editable: true });
    });
    wrap.append(retry);
    container.append(wrap);
  }

  function appendAvailableLine(container, line, editable) {
    const row = el('article', 'cart-item');
    const img = el('img', 'cart-item-image');
    if (line.imageUrl) {
      img.src = line.imageUrl;
      if (line.imageWidth) {
        img.width = line.imageWidth;
      }
      if (line.imageHeight) {
        img.height = line.imageHeight;
      }
    }
    img.alt = '';
    img.loading = 'lazy';

    const desc = el('div', 'cart-item-description');
    const name = el('a', 'cart-item-name', line.name || '');
    name.href = line.url || '#';
    const sizeBit = line.size
      ? 'Размер: ' + String(line.size).replace('/', ' × ') + ' см · '
      : '';
    const meta = el('small', 'cart-item-meta', sizeBit + (line.code || ''));
    desc.append(name, meta, el('span', 'cart-unit-price', money(line.unitCents) + ' / бр.'));

    const actions = el('div', 'cart-item-actions');
    const qty = el('div', 'cart-quantity');
    if (editable) {
      const minus = button('−', 'cart-qty-btn', () => set(line.key, line.quantity - 1));
      const plus = button('+', 'cart-qty-btn', () => set(line.key, line.quantity + 1));
      minus.setAttribute('aria-label', 'Намали количество – ' + line.name);
      minus.disabled = line.quantity <= 1;
      plus.setAttribute('aria-label', 'Увеличи количество – ' + line.name);
      plus.disabled = line.quantity >= 99;
      const input = el('input');
      input.type = 'number';
      input.min = '1';
      input.max = '99';
      input.value = String(line.quantity);
      input.setAttribute('aria-label', 'Количество – ' + line.name);
      input.addEventListener('change', () => {
        const next = Number(input.value);
        if (Number.isInteger(next) && next >= 1 && next <= 99) {
          set(line.key, next);
        } else {
          input.value = String(line.quantity);
        }
      });
      qty.append(minus, input, plus);
    } else {
      qty.append(el('span', '', 'Количество: ' + line.quantity));
    }

    const priceEl = el('strong', 'cart-line-price', money(line.lineCents));
    actions.append(qty, priceEl);
    if (editable) {
      const removeBtn = button('Премахни', 'cart-remove', () => remove(line.key));
      removeBtn.setAttribute('aria-label', 'Премахни ' + line.name);
      actions.append(removeBtn);
    }

    row.append(img, desc, actions);
    container.append(row);
  }

  function appendUnavailableLine(container, line, editable) {
    const row = el('article', 'cart-item');
    const img = el('img', 'cart-item-image');
    img.alt = '';
    img.loading = 'lazy';

    const desc = el('div', 'cart-item-description');
    const name = el('span', 'cart-item-name', line.slug || '');
    const meta = el(
      'small',
      'cart-item-meta',
      line.reason || 'Продуктът вече не е наличен.'
    );
    desc.append(name, meta);

    const actions = el('div', 'cart-item-actions');
    if (editable) {
      const removeBtn = button('Премахни', 'cart-remove', () => remove(line.key));
      removeBtn.setAttribute('aria-label', 'Премахни');
      actions.append(removeBtn);
    }

    row.append(img, desc, actions);
    container.append(row);
  }

  async function renderLines(container, { editable = true } = {}) {
    container.replaceChildren();
    if (!items.length) {
      renderEmpty(container);
      return null;
    }
    container.append(el('p', '', 'Зареждане…'));
    try {
      const q = await quote();
      container.replaceChildren();
      for (const line of q.lines || []) {
        appendAvailableLine(container, line, editable);
      }
      for (const line of q.unavailable || []) {
        appendUnavailableLine(container, line, editable);
      }
      if (!(q.lines || []).length && !(q.unavailable || []).length) {
        renderEmpty(container);
      }
      return q;
    } catch {
      renderQuoteError(container);
      return null;
    }
  }

  const header = document.querySelector('.storefront-header');
  let trigger = null;
  let countBadge = null;
  let dialog = null;
  let list = null;
  let totalValue = null;
  let footer = null;

  function updateBadge() {
    if (!trigger || !countBadge) {
      return;
    }
    const n = count();
    countBadge.textContent = String(n);
    trigger.setAttribute('aria-label', 'Количка, ' + n + ' артикула');
  }

  async function refreshOpenDialog() {
    if (!dialog || !dialog.open || !list || !totalValue || !footer) {
      return;
    }
    footer.hidden = !items.length;
    const q = await renderLines(list, { editable: true });
    totalValue.textContent = money(q ? q.totalCents : 0);
    footer.hidden = !items.length;
  }

  function update() {
    updateBadge();
    if (dialog && dialog.open) {
      void refreshOpenDialog();
    }
  }

  function open() {
    if (!dialog) {
      return;
    }
    if (!dialog.open) {
      dialog.showModal();
    }
    void refreshOpenDialog().then(() => {
      const closeBtn = dialog.querySelector('.cart-close');
      if (closeBtn) {
        closeBtn.focus();
      }
    });
  }

  if (header) {
    trigger = button('', 'cart-trigger', () => open());
    trigger.setAttribute('aria-label', 'Количка, 0 артикула');
    trigger.setAttribute('aria-haspopup', 'dialog');
    trigger.innerHTML =
      '<svg class="i cart-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h2l2.5 12h11l2.5-9H6"/><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/></svg>';
    trigger.append(el('span', 'cart-trigger-label', 'Количка'));
    countBadge = el('span', 'cart-badge', '0');
    trigger.append(countBadge);
    header.append(trigger);

    dialog = el('dialog', 'cart-dialog');
    dialog.setAttribute('aria-labelledby', 'cart-heading');
    const head = el('div', 'cart-dialog-head');
    const heading = el('h2', '', 'Моята количка');
    heading.id = 'cart-heading';
    const close = button('×', 'cart-close', () => dialog.close());
    close.setAttribute('aria-label', 'Затвори количката');
    head.append(heading, close);

    list = el('div', 'cart-dialog-list');
    footer = el('div', 'cart-dialog-footer');
    const sum = el('div', 'cart-total');
    sum.append(el('span', '', 'Общо за артикулите'), (totalValue = el('strong')));
    const continueLink = el('a', 'order-button order-primary', 'Продължи към поръчката');
    continueLink.href = '/order';
    footer.append(
      sum,
      el('p', 'order-small', 'Доставката се уточнява допълнително.'),
      continueLink
    );
    dialog.append(head, list, footer);
    document.body.append(dialog);

    dialog.addEventListener('click', (e) => {
      if (e.target === dialog) {
        const box = dialog.getBoundingClientRect();
        if (
          e.clientX < box.left ||
          e.clientX > box.right ||
          e.clientY < box.top ||
          e.clientY > box.bottom
        ) {
          dialog.close();
        }
      }
    });
    dialog.addEventListener('close', () => trigger.focus());
  }

  function initProductCart() {
    const wrap = document.getElementById('product-cart');
    const dataNode = document.getElementById('product-data');
    if (!wrap || !dataNode) {
      return;
    }

    let selected = null;
    let priced = false;
    try {
      const data = JSON.parse(dataNode.textContent || '{}');
      selected = data.selected != null ? data.selected : null;
      priced = Array.isArray(data.variants) && data.variants.length > 0;
    } catch {
      selected = null;
    }
    if (!priced) {
      return;
    }

    wrap.hidden = false;
    const quantity = wrap.querySelector('.order-quantity');
    const addBtn = wrap.querySelector('.order-button');
    const msg = wrap.querySelector('.product-cart-message');
    if (!quantity || !addBtn) {
      return;
    }

    document.addEventListener('domora-size-change', (e) => {
      if (e && e.detail && 'size' in e.detail) {
        selected = e.detail.size;
      }
    });

    addBtn.addEventListener('click', () => {
      const n = Number(quantity.value);
      if (!Number.isInteger(n) || n < 1 || n > 99) {
        quantity.reportValidity();
        return;
      }
      let slug = '';
      try {
        slug = JSON.parse(dataNode.textContent || '{}').slug || '';
      } catch {
        slug = '';
      }
      if (!slug) {
        return;
      }
      try {
        add(slug, selected, n);
        if (msg) {
          msg.textContent = 'Продуктът е добавен в количката.';
        }
        open();
      } catch (err) {
        if (msg) {
          msg.textContent = err && err.message ? err.message : 'Възникна грешка.';
        }
      }
    });
  }

  window.DOMORA_CART = {
    add,
    set,
    remove,
    open,
    count,
    payload,
    requestId: () => fallbackToken ?? (fallbackToken = requestId()),
    clear: () => {
      save([]);
      fallbackToken = null;
    },
    quote,
    invalidateQuote,
    applyQuote,
    renderLines,
    money,
  };

  window.addEventListener('storage', (e) => {
    if (e.key !== STORAGE_KEY) {
      return;
    }
    items = read();
    cachedQuote = null;
    quotePromise = null;
    fallbackToken = null;
    update();
    window.dispatchEvent(new CustomEvent('domora-cart-change'));
  });

  window.addEventListener('domora-cart-change', () => {
    fallbackToken = null;
  });

  updateBadge();
  initProductCart();
})();
