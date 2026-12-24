(() => {
 const $=s=>document.querySelector(s),f=$('#portal-form'),p=$('#admin-password'),u=$('#admin-email'),b=$('#portal-submit'),msg=$('#portal-message');
 f.addEventListener('submit',e=>{e.preventDefault();msg.hidden=false;if(!/^\S+@\S+\.\S+$/.test(u.value.trim())||!p.value){msg.textContent='Попълнете имейл и парола.';(!/^\S+@\S+\.\S+$/.test(u.value.trim())?u:p).focus();return;}b.disabled=true;b.textContent='Проверка…';msg.hidden=true;setTimeout(()=>{b.disabled=false;b.textContent='Вход';msg.textContent='Демонстрационен режим: няма свързана система за вход.';msg.hidden=false;p.value='';},350);});
})();
