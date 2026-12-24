(() => {
  'use strict';

  const UI = () => window.DomoraUI;
  const Api = () => window.DomoraApi;

  const ORDER_STATUSES = [
    ['placed', 'Нова'],
    ['confirmed', 'Потвърдена'],
    ['processing', 'В обработка'],
    ['shipped', 'Изпратена'],
    ['delivered', 'Доставена'],
    ['cancelled', 'Отказана'],
  ];

  const currency = new Intl.NumberFormat('bg-BG', {
    style: 'currency',
    currency: 'EUR',
  });

  const dateFmt = new Intl.DateTimeFormat('bg-BG', {
    dateStyle: 'short',
    timeStyle: 'short',
    timeZone: 'Europe/Sofia',
  });

  const historyFmt = new Intl.DateTimeFormat('bg-BG', {
    day: '2-digit',
    month: '2-digit',
    year: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    timeZone: 'Europe/Sofia',
  });

  /** @param {number} cents */
  function money(cents) {
    return currency.format((Number(cents) || 0) / 100);
  }

  /** @param {string} status */
  function orderLabel(status) {
    const row = ORDER_STATUSES.find(([id]) => id === status);
    return row ? row[1] : status;
  }

  /** @param {string} iso */
  function orderDate(iso) {
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) {
      return iso || '';
    }
    return dateFmt.format(d);
  }

  /** @param {string} iso */
  function historyDate(iso) {
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) {
      return iso || '';
    }
    return historyFmt.format(d).replace(', ', ' ');
  }

  /**
   * @param {string|null|undefined} size
   * @returns {string}
   */
  function formatSize(size) {
    if (!size) {
      return '—';
    }
    return String(size).replace('/', ' × ');
  }

  /**
   * @param {Array<{type: string, fromStatus?: string|null, toStatus?: string|null}>} event
   * @returns {string}
   */
  function eventSummary(event) {
    if (event.type === 'status') {
      return (
        orderLabel(String(event.fromStatus || '')) +
        ' → ' +
        orderLabel(String(event.toStatus || ''))
      );
    }
    if (event.type === 'note') {
      return 'бележка';
    }
    if (event.type === 'shipment') {
      return 'пратка';
    }
    if (event.type === 'created') {
      return orderLabel(String(event.toStatus || 'placed'));
    }
    return event.type;
  }

  /**
   * @param {Array<{name: string, code: string, size?: string|null, quantity: number, unitCents: number, lineCents?: number, imageUrl?: string|null, productUrl?: string|null}>} items
   * @returns {HTMLElement}
   */
  function orderItemTable(items) {
    const { el, link } = UI();
    const table = el('table', 'cms-orders-table order-detail-table');
    const head = el('thead');
    const tr = el('tr');
    for (const title of ['Продукт', 'Размер', 'Брой', 'Ед. цена', 'Стойност']) {
      tr.append(el('th', '', title));
    }
    head.append(tr);
    const body = el('tbody');
    for (const item of items) {
      const row = el('tr');
      const product = el('div', 'order-admin-product');
      if (item.imageUrl) {
        const img = /** @type {HTMLImageElement} */ (el('img'));
        img.src = item.imageUrl;
        img.alt = '';
        img.loading = 'lazy';
        product.append(img);
      }
      const copy = el('div');
      const nameNode = item.productUrl
        ? link(item.name, item.productUrl)
        : el('strong', '', item.name);
      copy.append(nameNode, el('small', '', item.code));
      product.append(copy);
      const cell = el('td');
      cell.append(product);
      const lineCents =
        item.lineCents !== undefined
          ? item.lineCents
          : item.unitCents * item.quantity;
      row.append(
        cell,
        el('td', '', formatSize(item.size)),
        el('td', '', String(item.quantity)),
        el('td', '', money(item.unitCents)),
        el('td', '', money(lineCents))
      );
      body.append(row);
    }
    table.append(head, body);
    const wrap = el('div', 'cms-orders-table-wrap');
    wrap.append(table);
    return wrap;
  }

  /**
   * @param {string} label
   * @param {string} value
   * @param {string} [type]
   * @param {HTMLElement|null} [extra]
   * @returns {HTMLElement}
   */
  function lockedField(label, value, type = 'text', extra = null) {
    const { field, input, textarea } = UI();
    const ctrl =
      type === 'textarea' ? textarea(value || '') : input(value || '', type);
    ctrl.disabled = true;
    const wrap = field(label, ctrl);
    if (extra) {
      wrap.append(extra);
    }
    return wrap;
  }

  /**
   * @param {number|string} id
   * @param {() => void} refresh
   */
  async function editOrder(id, refresh) {
    const { modal, notice, section, grid, field, select, input, textarea, el, btn, errorText, link } =
      UI();
    let order;
    try {
      order = await Api().get('/api/admin/orders/' + encodeURIComponent(String(id)));
    } catch (ex) {
      const message =
        ex && typeof ex === 'object' && 'message' in ex && ex.message
          ? String(ex.message)
          : 'Възникна грешка при зареждане.';
      notice(message);
      return;
    }

    const status = select(ORDER_STATUSES, order.status);
    const adminNote = textarea(order.adminNote || '');
    adminNote.maxLength = 2000;
    const ship = input(order.shipmentReference || '');
    ship.maxLength = 120;

    const m = modal('Поръчка #' + order.reference, {
      wide: true,
      description: 'Получена на ' + orderDate(order.createdAt),
      saveLabel: 'Запази промените',
      onSave: async () => {
        try {
          await Api().post('/api/admin/orders/' + encodeURIComponent(String(order.id)), {
            status: status.value,
            adminNote: adminNote.value,
            shipmentReference: ship.value,
            updatedAt: order.updatedAt,
          });
        } catch (ex) {
          const err = /** @type {Error & {code?: string|null, status?: number}} */ (ex);
          const message =
            err && typeof err.message === 'string' && err.message !== ''
              ? err.message
              : 'Неуспешно запазване.';

          if (err.status === 409 || err.code === 'conflict') {
            errorText(m.err, message);
            let actions = m.err.querySelector('.admin-conflict-actions');
            if (!actions) {
              actions = el('div', 'admin-conflict-actions');
              actions.append(
                btn(
                  'Презареди',
                  () => {
                    m.close();
                    editOrder(id, refresh);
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
          throw new Error(message);
        }
        notice('Поръчката е обновена.');
        refresh();
      },
    });

    const phoneExtra =
      order.phone && !order.anonymized
        ? link('Обади', 'tel:' + String(order.phone).replace(/\s+/g, ''))
        : null;
    const emailExtra =
      order.email && !order.anonymized
        ? link('Имейл', 'mailto:' + String(order.email))
        : null;
    if (phoneExtra) {
      phoneExtra.dataset.publicLink = '1';
    }
    if (emailExtra) {
      emailExtra.dataset.publicLink = '1';
    }

    const deliveryLabel =
      order.deliveryMethod === 'delivery'
        ? 'Доставка до адрес'
        : 'Вземане от магазин';

    const received = section(
      'Данни от клиента',
      grid(
        lockedField('Име и фамилия', order.name || ''),
        lockedField('Телефон', order.phone || '', 'tel', phoneExtra),
        lockedField('Имейл', order.email || '', 'email', emailExtra),
        lockedField('Начин на получаване', deliveryLabel),
        lockedField('Населено място', order.city || ''),
        lockedField('Пощенски код', order.postalCode || '')
      ),
      lockedField('Адрес за доставка', order.address || ''),
      lockedField('Допълнителни указания', order.notes || '', 'textarea')
    );

    const total = el('div', 'order-admin-total');
    total.append(
      el('span', '', 'Общо за артикулите'),
      el('strong', '', money(order.totalCents))
    );

    const historyList = el('ul', 'order-admin-history');
    const events = Array.isArray(order.events) ? order.events : [];
    if (events.length === 0) {
      historyList.append(el('li', '', 'Няма записи.'));
    } else {
      for (const event of events) {
        const who = event.adminName || 'Система';
        historyList.append(
          el(
            'li',
            '',
            historyDate(event.createdAt) + ' · ' + who + ' · ' + eventSummary(event)
          )
        );
      }
    }

    m.body.append(
      section('Поръчани артикули', orderItemTable(order.items || []), total),
      received,
      section(
        'Обработка на поръчката',
        grid(
          field('Статус', status),
          field('Номер на пратка (по желание)', ship)
        ),
        field(
          'Вътрешна бележка',
          adminNote,
          'Вижда се само от администратора.'
        )
      ),
      section('История', historyList)
    );
  }

  /**
   * @param {HTMLElement} content
   * @param {HTMLElement} actions
   * @param {HTMLElement} error
   */
  function render(content, actions, error) {
    const { el, field, input, select, btn, link, errorText } = UI();

    const q = input('', 'search', {
      placeholder: 'Номер, име, телефон, имейл, продукт…',
    });
    const status = select([['all', 'Всички статуси'], ...ORDER_STATUSES], 'placed');
    const from = input('', 'date');
    const to = input('', 'date');

    const filters = el('div', 'cms-filters order-filters');
    filters.append(
      field('Търсене на поръчка', q),
      field('Статус', status),
      field('От дата', from),
      field('До дата', to),
      btn(
        'Изчисти',
        () => {
          q.value = '';
          status.value = 'placed';
          from.value = '';
          to.value = '';
          page = 1;
          draw();
        },
        { sym: 'reset' }
      )
    );

    const count = el('span', 'admin-hint');
    const subtitle = el('div', 'cms-orders-subtitle');
    subtitle.append(count);
    const tableWrap = el('div', 'cms-orders-table-wrap');
    const pagination = el('div', 'cms-orders-pagination');
    content.append(filters, subtitle, tableWrap, pagination);
    actions.append(btn('Обнови', () => draw(), { sym: 'reset' }));

    let page = 1;
    let seq = 0;
    /** @type {ReturnType<typeof setTimeout>|undefined} */
    let timer;

    async function draw() {
      const call = ++seq;
      clearTimeout(timer);
      errorText(error, '');
      count.textContent = 'Зареждане…';
      tableWrap.replaceChildren();
      pagination.replaceChildren();

      try {
        const data = await Api().get('/api/admin/orders', {
          status: status.value,
          q: q.value.trim(),
          from: from.value,
          to: to.value,
          page,
        });
        if (call !== seq) {
          return;
        }

        page = Number(data.page) || 1;
        const pageSize = Number(data.pageSize) || 20;
        const total = Number(data.total) || 0;
        const pages = Math.max(1, Math.ceil(total / pageSize));
        count.textContent = total + (total === 1 ? ' поръчка' : ' поръчки');

        const table = el('table', 'cms-orders-table');
        const thead = el('thead');
        const headers = el('tr');
        for (const title of [
          'Номер',
          'Дата',
          'Клиент',
          'Артикули',
          'Обща стойност',
          'Статус',
          'Действие',
        ]) {
          headers.append(el('th', '', title));
        }
        thead.append(headers);
        const body = el('tbody');
        const orders = Array.isArray(data.orders) ? data.orders : [];

        for (const o of orders) {
          const row = el('tr');
          const ref = el('td');
          ref.append(el('strong', 'order-admin-ref', '#' + o.reference));
          const customer = el('td');
          customer.append(
            el('strong', '', o.name || ''),
            el('small', '', o.phone || ''),
            el('small', '', o.email || '')
          );
          const item = el('td');
          const itemsCount = Number(o.itemsCount) || 0;
          item.append(
            el('strong', '', itemsCount + ' бр.'),
            el(
              'small',
              '',
              o.deliveryMethod === 'pickup'
                ? 'Вземане от магазин'
                : o.city || 'Доставка'
            )
          );
          const state = el('td');
          state.append(
            el('span', 'cms-chip order-status-' + o.status, orderLabel(o.status))
          );
          const op = el('td');
          op.append(
            btn('Редактирай', () => editOrder(o.id, draw), { sym: 'pencil' })
          );
          row.append(
            ref,
            el('td', '', orderDate(o.createdAt)),
            customer,
            item,
            el('td', 'cms-price', money(o.totalCents)),
            state,
            op
          );
          body.append(row);
        }

        table.append(thead, body);
        tableWrap.append(table);

        if (!orders.length) {
          const empty = el('div', 'cms-orders-empty');
          empty.append(
            el(
              'strong',
              '',
              status.value === 'placed'
                ? 'Няма нови поръчки.'
                : 'Няма поръчки по избраните филтри.'
            ),
            el('p', '', 'Променете филтрите или обновете списъка.')
          );
          tableWrap.append(empty);
        }

        if (total > pageSize) {
          const prev = btn(
            'Предишна',
            () => {
              page -= 1;
              draw();
            }
          );
          const next = btn(
            'Следваща',
            () => {
              page += 1;
              draw();
            }
          );
          prev.disabled = page <= 1;
          next.disabled = page >= pages;
          pagination.append(prev, el('span', '', page + ' / ' + pages), next);
        }
      } catch (ex) {
        if (call !== seq) {
          return;
        }
        count.textContent = '';
        const message =
          ex && typeof ex === 'object' && 'message' in ex && ex.message
            ? String(ex.message)
            : 'Възникна грешка при зареждане.';
        errorText(error, message);
        if (/достъп/.test(message)) {
          const auth = link('Вход в администрацията', '/admin/portal');
          auth.dataset.publicLink = '1';
          tableWrap.append(auth);
        }
      }
    }

    function change() {
      page = 1;
      draw();
    }

    q.addEventListener('input', () => {
      page = 1;
      clearTimeout(timer);
      timer = setTimeout(draw, 250);
    });
    [status, from, to].forEach((x) => x.addEventListener('change', change));
    draw();
  }

  window.DomoraOrders = {
    render,
  };
})();
