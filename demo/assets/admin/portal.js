(() => {
 const $=s=>document.querySelector(s),f=$('#portal-form'),p=$('#admin-password'),u=$('#admin-name'),b=$('#portal-submit'),msg=$('#portal-message'),toggle=$('#toggle-password');
 toggle.addEventListener('click',()=>{p.type=p.type==='password'?'text':'password';toggle.setAttribute('aria-label',p.type==='password'?'Покажи паролата':'Скрий паролата');});
 f.addEventListener('submit',e=>{e.preventDefault();msg.hidden=false;if(!u.value.trim()||!p.value){msg.textContent='Попълнете потребителско име и парола.';(!u.value.trim()?u:p).focus();return;}b.disabled=true;b.textContent='Проверка…';msg.hidden=true;setTimeout(()=>{b.disabled=false;b.textContent='Вход';msg.textContent='Демонстрационен режим: няма свързана система за вход. Използвайте демонстрационния изглед.';msg.hidden=false;p.value='';},350);});
})();
