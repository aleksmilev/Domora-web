(() => {
  'use strict';

  const C = window.DOMORA_CART;
  const root = document.querySelector('#order-content');
  if (!C || !root) {
    return;
  }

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

  const btn = (label, cls, fn) => {
    const node = el('button', cls, label);
    node.type = 'button';
    node.addEventListener('click', fn);
    return node;
  };

  const link = (label, cls, href) => {
    const node = el('a', cls, label);
    node.href = href;
    return node;
  };

  let step = 1;
  let reference = '';
  let busy = false;
  let currentQuote = null;
  let flashError = '';
  let details = {
    name: '',
    phone: '',
    email: '',
    deliveryMethod: 'delivery',
    city: '',
    address: '',
    postalCode: '',
    notes: '',
    acknowledged: false,
    website: '',
  };

  try {
    if (!C.count()) {
      const saved = JSON.parse(sessionStorage.getItem('domora-confirmation') || 'null');
      if (
        saved &&
        /^\d{7}$/.test(saved.reference) &&
        location.hash === '#confirmed'
      ) {
        reference = saved.reference;
        step = 3;
      }
    }
  } catch {
    /* ignore */
  }

  function setStep(n) {
    const changed = n !== step;
    step = n;
    document.querySelectorAll('.order-stepper li').forEach((li) => {
      const i = Number(li.dataset.step);
      li.classList.toggle('completed', i < n);
      li.classList.toggle('active', i === n);
      if (i === n) {
        li.setAttribute('aria-current', 'step');
      } else {
        li.removeAttribute('aria-current');
      }
    });
    void render().then(() => {
      // Keep keyboard and screen-reader users oriented: focus the new step's heading.
      if (!changed) {
        return;
      }
      const heading = root.querySelector('h2');
      if (heading) {
        heading.setAttribute('tabindex', '-1');
        heading.focus({ preventScroll: true });
      }
    });
    if (n > 1) {
      const shell = document.querySelector('.order-shell');
      if (shell) {
        shell.scrollIntoView({
          block: 'start',
          behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth',
        });
      }
    }
  }

  function panel(title) {
    const p = el('section', 'order-panel');
    p.append(el('h2', '', title));
    return p;
  }

  function summary(action, quote, continueDisabled) {
    const box = panel('Обобщение');
    const count = quote ? quote.count : C.count();
    const total = quote ? quote.totalCents : 0;
    const row = el('div', 'order-summary-row');
    row.append(el('span', '', 'Артикули (' + count + ')'), el('strong', '', C.money(total)));
    const shipping = el('div', 'order-summary-row subdued');
    shipping.append(el('span', '', 'Доставка'), el('span', '', 'За уточняване'));
    const totalRow = el('div', 'order-summary-total');
    totalRow.append(el('span', '', 'Общо за артикулите'), el('strong', '', C.money(total)));
    box.append(row, shipping, totalRow);
    if (action) {
      if (continueDisabled) {
        action.disabled = true;
      }
      box.append(action);
    }
    if (continueDisabled) {
      box.append(
        el('p', 'order-small', 'Премахнете артикулите, които вече не са налични.')
      );
    } else {
      box.append(
        el(
          'p',
          'order-small',
          'Нашият екип ще потвърди наличността, цената за доставка и начина на плащане. Не се извършва онлайн плащане.'
        )
      );
    }
    return box;
  }

  function field(name, label, type, opts) {
    const wrap = el('label', 'order-field');
    const control = el(type === 'textarea' ? 'textarea' : 'input');
    if (type !== 'textarea') {
      control.type = type;
    }
    control.name = name;
    control.id = 'order-field-' + name;
    control.value = details[name] ?? '';
    Object.assign(control, opts || {});
    wrap.append(el('span', '', label), control);
    control.addEventListener('input', () => {
      details[name] = control.value;
      control.removeAttribute('aria-invalid');
    });
    return { wrap, control };
  }

  async function render() {
    document.querySelectorAll('.order-stepper li').forEach((li) => {
      li.classList.toggle('active', Number(li.dataset.step) === step);
    });
    root.replaceChildren();

    if (step === 3) {
      const p = el('section', 'order-confirmed');
      const mark = el('div', 'order-confirm-icon');
      mark.innerHTML =
        '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>';
      p.append(
        mark,
        el('h2', '', 'Поръчката ви е приета успешно!'),
        el('p', '', 'Благодарим ви за поръчката.')
      );
      const ref = el('div', 'order-reference');
      ref.append(el('span', '', 'Номер на поръчката'), el('strong', '', '#' + reference));
      p.append(
        ref,
        el(
          'p',
          'order-confirm-copy',
          'Наш служител ще се свърже с вас на посочения телефон или имейл, за да потвърди наличността, доставката и останалите подробности.'
        ),
        link('Продължи към началната страница', 'order-button order-primary', '/')
      );
      root.append(p);
      return;
    }

    if (!C.count()) {
      step = 1;
    }

    const layout = el('div', 'order-layout');

    if (step === 1) {
      const p = panel('Артикули в количката');
      if (flashError) {
        const notice = el('p', 'order-error', flashError);
        notice.setAttribute('role', 'alert');
        p.append(notice);
        flashError = '';
      }
      const list = el('div', 'checkout-items');
      p.append(list);
      p.append(link('Продължи пазаруването', 'order-back', '/categories'));
      layout.append(p);

      if (C.count()) {
        const continueBtn = btn('Продължи към лични данни', 'order-button order-primary', () =>
          setStep(2)
        );
        const summaryBox = summary(continueBtn, currentQuote, false);
        layout.append(summaryBox);
        root.append(layout);
        const quote = await C.renderLines(list, { editable: true });
        currentQuote = quote;
        const unavailable = quote && Array.isArray(quote.unavailable) && quote.unavailable.length > 0;
        summaryBox.replaceWith(summary(continueBtn, quote, unavailable));
        return;
      }

      layout.classList.add('order-layout-empty');
      root.append(layout);
      await C.renderLines(list, { editable: true });
      return;
    }

    const p = panel('Данни за контакт и доставка');
    const form = el('form', 'checkout-form');
    form.id = 'guest-order-form';
    form.method = 'post';
    form.action = '/api/orders';
    form.noValidate = false;

    const intro = el(
      'p',
      'order-subtitle',
      'Не е необходима регистрация. Попълнете данните, за да можем да се свържем с вас.'
    );

    const contact = el('div', 'order-fields');
    contact.append(
      field('name', 'Име и фамилия *', 'text', {
        required: true,
        maxLength: 120,
        autocomplete: 'name',
      }).wrap,
      field('phone', 'Телефон *', 'tel', {
        required: true,
        maxLength: 35,
        autocomplete: 'tel',
      }).wrap,
      field('email', 'Имейл *', 'email', {
        required: true,
        maxLength: 180,
        autocomplete: 'email',
      }).wrap
    );

    const delivery = el('fieldset', 'order-method');
    delivery.append(el('legend', '', 'Начин на получаване *'));
    const methods = [
      ['delivery', 'Доставка до адрес', 'Ще уточним цената и срока при потвърждение.'],
      ['pickup', 'Вземане от магазин', 'Нашият екип ще уточни магазина и часа.'],
    ];
    for (const [value, title, sub] of methods) {
      const label = el('label', 'order-method-option');
      const radio = el('input');
      radio.type = 'radio';
      radio.name = 'deliveryMethod';
      radio.value = value;
      radio.checked = details.deliveryMethod === value;
      const copy = el('span');
      copy.append(el('strong', '', title), el('small', '', sub));
      label.append(radio, copy);
      delivery.append(label);
      radio.addEventListener('change', () => {
        details.deliveryMethod = value;
        toggleAddress();
      });
    }

    const addressFields = el('div', 'order-fields');
    const city = field('city', 'Населено място *', 'text', {
      maxLength: 120,
      autocomplete: 'address-level2',
    });
    const postal = field('postalCode', 'Пощенски код', 'text', {
      maxLength: 20,
      autocomplete: 'postal-code',
    });
    const address = field('address', 'Адрес за доставка *', 'text', {
      maxLength: 300,
      autocomplete: 'street-address',
    });
    address.wrap.classList.add('order-field-wide');
    addressFields.append(city.wrap, postal.wrap, address.wrap);

    function toggleAddress() {
      const deliver = details.deliveryMethod === 'delivery';
      addressFields.hidden = !deliver;
      city.control.required = deliver;
      address.control.required = deliver;
      [city, postal, address].forEach((item) => {
        item.control.disabled = !deliver;
      });
    }
    toggleAddress();

    const note = field('notes', 'Допълнителни указания (по желание)', 'textarea', {
      maxLength: 1000,
      rows: 4,
      placeholder: 'Етаж, асансьор, предпочитан час…',
    });

    const hpWrap = el('div', 'order-hp');
    // Spam trap: invisible to people and to assistive technology.
    hpWrap.setAttribute('aria-hidden', 'true');
    const hp = el('input');
    hp.type = 'text';
    hp.name = 'website';
    hp.tabIndex = -1;
    hp.autocomplete = 'off';
    hp.value = details.website || '';
    hp.addEventListener('input', () => {
      details.website = hp.value;
    });
    hpWrap.append(hp);

    const terms = el('label', 'order-terms');
    const ack = el('input');
    ack.type = 'checkbox';
    ack.name = 'acknowledged';
    ack.required = true;
    ack.checked = !!details.acknowledged;
    ack.addEventListener('change', () => {
      details.acknowledged = ack.checked;
      ack.removeAttribute('aria-invalid');
    });
    const termsText = el('span');
    termsText.append(
      document.createTextNode('Запознат/а съм с '),
      link('общите условия', 'inline-link', '/terms'),
      document.createTextNode(' и '),
      link('политиката за поверителност', 'inline-link', '/privacy'),
      document.createTextNode(
        '. Данните ми ще се използват за обработка на поръчката. *'
      )
    );
    terms.append(ack, termsText);

    const err = el('p', 'order-error');
    err.setAttribute('role', 'alert');
    err.hidden = true;

    const back = btn('Обратно към артикулите', 'order-back', () => {
      if (!busy) {
        setStep(1);
      }
    });

    form.append(intro, contact, delivery, addressFields, note.wrap, hpWrap, terms, err, back);
    p.append(form);
    layout.append(p);

    const submit = el('button', 'order-button order-primary', 'Изпрати поръчката');
    submit.type = 'submit';
    submit.setAttribute('form', form.id);
    layout.append(summary(submit, currentQuote, false));
    root.append(layout);

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (busy) {
        return;
      }
      if (!C.count()) {
        setStep(1);
        return;
      }

      busy = true;
      const cartTrigger = document.querySelector('.cart-trigger');
      if (cartTrigger) {
        cartTrigger.disabled = true;
      }
      const submittedItems = C.payload();
      submit.disabled = true;
      submit.textContent = 'Изпращане…';
      back.disabled = true;
      err.hidden = true;
      form.querySelectorAll('[aria-invalid]').forEach((node) => {
        node.removeAttribute('aria-describedby');
        node.removeAttribute('aria-invalid');
      });

      try {
        C.invalidateQuote();
        const quote = await C.quote();
        currentQuote = quote;

        const payload = {
          name: details.name,
          phone: details.phone,
          email: details.email,
          deliveryMethod: details.deliveryMethod,
          city: details.city,
          postalCode: details.postalCode,
          address: details.address,
          notes: details.notes,
          acknowledged: !!details.acknowledged,
          website: details.website || '',
          items: submittedItems,
          quotedTotalCents: quote.totalCents,
          requestId: C.requestId(),
        };

        const result = await fetch('/api/orders', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload),
        });

        let data = null;
        try {
          data = await result.json();
        } catch {
          data = null;
        }

        if (result.status === 409 && data && data.code === 'price_changed') {
          flashError =
            data.error ||
            'Цените в количката са променени. Прегледайте ги и изпратете поръчката отново.';
          if (data.data && data.data.quote) {
            C.applyQuote(data.data.quote);
            currentQuote = data.data.quote;
          }
          setStep(1);
          return;
        }

        if (result.status === 422 && data && data.code === 'item_unavailable') {
          flashError =
            data.error ||
            'Някои продукти вече не са налични. Прегледайте количката.';
          if (data.data && data.data.quote) {
            C.applyQuote(data.data.quote);
            currentQuote = data.data.quote;
          }
          setStep(1);
          return;
        }

        if (result.status === 422 && data && data.field) {
          err.hidden = false;
          err.textContent = data.error || 'Невалидни данни.';
          const control =
            form.querySelector('[name="' + data.field + '"]') ||
            document.getElementById('order-field-' + data.field);
          if (control) {
            control.setAttribute('aria-invalid', 'true');
            if (!err.id) {
              err.id = 'order-error-message';
            }
            control.setAttribute('aria-describedby', err.id);
            control.focus();
          }
          err.scrollIntoView({ block: 'center' });
          return;
        }

        if (!result.ok || !data || data.ok !== true) {
          const message =
            (data && data.error) ||
            (result.status === 429 || result.status === 403
              ? data && data.error
              : null) ||
            'Връзката е прекъсната. Опитайте отново.';
          throw new Error(message);
        }

        const ref = data.data && data.data.reference;
        if (!/^\d{7}$/.test(String(ref || ''))) {
          throw new Error('Не получихме номер на поръчката. Опитайте отново.');
        }

        reference = String(ref);
        try {
          sessionStorage.setItem(
            'domora-confirmation',
            JSON.stringify({ reference })
          );
          history.replaceState(null, '', '/order#confirmed');
        } catch {
          /* ignore */
        }
        if (JSON.stringify(submittedItems) === JSON.stringify(C.payload())) {
          C.clear();
        }
        details = {
          name: '',
          phone: '',
          email: '',
          deliveryMethod: 'delivery',
          city: '',
          address: '',
          postalCode: '',
          notes: '',
          acknowledged: false,
          website: '',
        };
        setStep(3);
      } catch (ex) {
        err.hidden = false;
        err.textContent =
          (ex && ex.message) || 'Връзката е прекъсната. Опитайте отново.';
        err.scrollIntoView({ block: 'nearest' });
      } finally {
        busy = false;
        if (cartTrigger) {
          cartTrigger.disabled = false;
        }
        submit.disabled = false;
        submit.textContent = 'Изпрати поръчката';
        back.disabled = false;
      }
    });
  }

  window.addEventListener('domora-cart-change', () => {
    if (step === 3 || busy) {
      return;
    }
    currentQuote = null;
    if (!C.count()) {
      setStep(1);
    } else {
      void render();
    }
  });

  setStep(step);
})();
