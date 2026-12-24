(() => {
  const $ = (s) => document.querySelector(s);

  const form = $('#portal-form');
  if (!form) {
    return;
  }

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
})();
