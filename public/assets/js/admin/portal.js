(() => {
  const $ = (s) => document.querySelector(s);

  const form = $('#portal-form');
  if (form) {
    const email = $('#admin-email');
    const password = $('#admin-password');
    const submit = $('#portal-submit');
    const msg = $('#portal-message');
    form.addEventListener('submit', (e) => {
      const emailOk = /^\S+@\S+\.\S+$/.test((email?.value || '').trim());
      const passOk = !!(password && password.value);
      if (!emailOk || !passOk) {
        e.preventDefault();
        if (msg) {
          msg.hidden = false;
          msg.textContent = 'Попълнете имейл и парола.';
        }
        (!emailOk ? email : password)?.focus();
        return;
      }
      if (submit) {
        submit.disabled = true;
        submit.textContent = 'Проверка…';
      }
      if (msg) {
        msg.hidden = true;
      }
    });
  }

  const recoveryBtn = $('#use-recovery');
  const label = $('#twofactor-label');
  const codeInput = $('#twofactor-code');
  if (recoveryBtn && label && codeInput) {
    recoveryBtn.addEventListener('click', () => {
      label.childNodes[0].textContent = 'Код за възстановяване';
      codeInput.setAttribute('inputmode', 'text');
      codeInput.setAttribute('autocomplete', 'off');
      codeInput.focus();
    });
  }
})();
