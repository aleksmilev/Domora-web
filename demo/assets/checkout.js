(() => {
 'use strict';
 const C=window.DOMORA_CART, root=document.querySelector('#order-content');
 if(!C||!root)return;
 const el=(tag,cls,text)=>{const x=document.createElement(tag);if(cls)x.className=cls;if(text!==undefined)x.textContent=text;return x;};
 const btn=(label,cls,fn)=>{const b=el('button',cls,label);b.type='button';b.addEventListener('click',fn);return b;};
 const link=(label,cls,href)=>{const a=el('a',cls,label);a.href=href;return a;};
 let step=1, reference='', busy=false;
 let details={name:'',phone:'',email:'',deliveryMethod:'delivery',city:'',address:'',postalCode:'',notes:'',acknowledged:false};
 try{if(!C.count()){const s=JSON.parse(sessionStorage.getItem('domora-confirmation')||'null');if(s&&/^\d{7}$/.test(s.reference)&&location.hash==='#confirmed'){reference=s.reference;step=3;}}}catch{}
 function setStep(n){step=n;document.querySelectorAll('.order-stepper li').forEach(li=>{const i=Number(li.dataset.step);li.classList.toggle('completed',i<n);li.classList.toggle('active',i===n);if(i===n)li.setAttribute('aria-current','step');else li.removeAttribute('aria-current');});render();if(n>1)document.querySelector('.order-shell').scrollIntoView({block:'start',behavior:'smooth'});}
 function panel(title){const p=el('section','order-panel');p.append(el('h2','',title));return p;}
 function summary(action){
   const box=panel('Обобщение');
   const r=el('div','order-summary-row');r.append(el('span','','Артикули ('+C.count()+')'),el('strong','',C.money(C.total())));
   const shipping=el('div','order-summary-row subdued');shipping.append(el('span','','Доставка'),el('span','','За уточняване'));
   const total=el('div','order-summary-total');total.append(el('span','','Общо за артикулите'),el('strong','',C.money(C.total())));
   box.append(r,shipping,total);
   if(action)box.append(action);
   box.append(el('p','order-small','Нашият екип ще потвърди наличността, цената за доставка и начина на плащане. Не се извършва онлайн плащане.'));
   return box;
 }
 function render(){
   document.querySelectorAll('.order-stepper li').forEach(li=>li.classList.toggle('active',Number(li.dataset.step)===step));root.replaceChildren();
   if(step===3){const p=el('section','order-confirmed'),mark=el('div','order-confirm-icon');mark.innerHTML='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>';p.append(mark,el('h2','','Поръчката ви е приета успешно!'),el('p','','Благодарим ви, че избрахте Домора.'));const ref=el('div','order-reference');ref.append(el('span','','Номер на поръчката'),el('strong','','#'+reference));p.append(ref,el('p','order-confirm-copy','Наш служител ще се свърже с вас на посочения телефон или имейл, за да потвърди наличността, доставката и останалите подробности.'),link('Продължи към началната страница','order-button order-primary','/'));root.append(p);return;}
   if(!C.count())step=1;
   const layout=el('div','order-layout');
   if(step===1){
     const p=panel('Артикули в количката'),list=el('div','checkout-items');C.renderLines(list);p.append(list);
     const browse=link('Продължи пазаруването','order-back','/categories.html');p.append(browse);layout.append(p);
     if(C.count())layout.append(summary(btn('Продължи към лични данни','order-button order-primary',()=>setStep(2))));
     else layout.classList.add('order-layout-empty');
   }else{
     const p=panel('Данни за контакт и доставка'),form=el('form','checkout-form');form.id='guest-order-form';
     const intro=el('p','order-subtitle','Не е необходима регистрация. Попълнете данните, за да можем да се свържем с вас.');
     function field(name,label,type='text',opts={}){const w=el('label','order-field'),control=el(type==='textarea'?'textarea':'input');if(type!=='textarea')control.type=type;control.name=name;control.value=details[name]??'';Object.assign(control,opts);w.append(el('span','',label),control);control.addEventListener('input',()=>details[name]=control.value);return {w,control};}
     const contact=el('div','order-fields');contact.append(field('name','Име и фамилия *','text',{required:true,maxLength:120,autocomplete:'name'}).w,field('phone','Телефон *','tel',{required:true,maxLength:35,autocomplete:'tel'}).w,field('email','Имейл *','email',{required:true,maxLength:180,autocomplete:'email'}).w);
     const delivery=el('fieldset','order-method');delivery.append(el('legend','','Начин на получаване *'));
     for(const [value,title,sub] of [['delivery','Доставка до адрес','Ще уточним цената и срока при потвърждение.'],['pickup','Вземане от магазин','Нашият екип ще уточни магазина и часа.']]){
       const label=el('label','order-method-option'),r=el('input');r.type='radio';r.name='deliveryMethod';r.value=value;r.checked=details.deliveryMethod===value;const copy=el('span');copy.append(el('strong','',title),el('small','',sub));label.append(r,copy);delivery.append(label);r.addEventListener('change',()=>{details.deliveryMethod=value;toggleAddress();});
     }
     const addressFields=el('div','order-fields'),city=field('city','Населено място *','text',{maxLength:120,autocomplete:'address-level2'}),postal=field('postalCode','Пощенски код','text',{maxLength:20,autocomplete:'postal-code'}),address=field('address','Адрес за доставка *','text',{maxLength:300,autocomplete:'street-address'});
     address.w.classList.add('order-field-wide');addressFields.append(city.w,postal.w,address.w);
     function toggleAddress(){const deliver=details.deliveryMethod==='delivery';addressFields.hidden=!deliver;city.control.required=deliver;address.control.required=deliver;[city,postal,address].forEach(x=>x.control.disabled=!deliver);}
     toggleAddress();
     const note=field('notes','Допълнителни указания (по желание)','textarea',{maxLength:1000,rows:4,placeholder:'Етаж, асансьор, предпочитан час…'});
     const terms=el('label','order-terms'),ack=el('input');ack.type='checkbox';ack.required=true;ack.checked=details.acknowledged;ack.addEventListener('change',()=>details.acknowledged=ack.checked);
     const termsText=el('span');termsText.append(document.createTextNode('Запознат/а съм с '),link('общите условия','inline-link','/terms.html'),document.createTextNode(' и '),link('политиката за поверителност','inline-link','/privacy.html'),document.createTextNode('. Данните ми ще се използват за обработка на поръчката. *'));
     terms.append(ack,termsText);const err=el('p','order-error');err.role='alert';err.hidden=true;
     const back=btn('Обратно към артикулите','order-back',()=>{if(!busy)setStep(1);});
     form.append(intro,contact,delivery,addressFields,note.w,terms,err,back);p.append(form);layout.append(p);
     const submit=el('button','order-button order-primary','Изпрати поръчката');submit.type='submit';submit.setAttribute('form',form.id);layout.append(summary(submit));
     form.addEventListener('submit',async e=>{
       e.preventDefault();if(busy)return;if(!C.count()){setStep(1);return;}busy=true;const cartTrigger=document.querySelector('.cart-trigger');if(cartTrigger)cartTrigger.disabled=true;const submittedItems=C.payload();submit.disabled=true;submit.textContent='Изпращане…';back.disabled=true;err.hidden=true;
       try{
         const result=await fetch('/api/orders',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...details,items:submittedItems,quotedTotalCents:C.total(),requestId:C.requestId()})});
         const data=await result.json();if(!result.ok)throw Error(data.error||'Неуспешно изпращане.');if(!/^\d{7}$/.test(data.reference))throw Error('Не получихме номер на поръчката. Опитайте отново.');
         reference=data.reference;step=3;details={};try{sessionStorage.setItem('domora-confirmation',JSON.stringify({reference}));history.replaceState(null,'','/order.html#confirmed');}catch{}if(JSON.stringify(submittedItems)===JSON.stringify(C.payload()))C.clear();setStep(3);
       }catch(ex){err.hidden=false;err.textContent=ex.message||'Връзката е прекъсната. Опитайте отново.';err.scrollIntoView({block:'nearest'});}finally{busy=false;if(cartTrigger)cartTrigger.disabled=false;submit.disabled=false;submit.textContent='Изпрати поръчката';back.disabled=false;}
     });
   }
   root.append(layout);
 }
 window.addEventListener('domora-cart-change',()=>{if(step===3||busy)return;if(!C.count())setStep(1);else render();});
 setStep(step);
})();
