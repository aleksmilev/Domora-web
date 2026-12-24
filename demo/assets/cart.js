(() => {
 'use strict';
 if(document.body.classList.contains('admin-view'))return;
 const products=window.DOMORA.products, key='domora-cart-v1', tokenKey='domora-checkout-request-v1';
 const sizes=['82/190','90/200','120/200','140/200','160/200','180/200'];
 const money=cents=>new Intl.NumberFormat('bg-BG',{style:'currency',currency:'EUR'}).format(cents/100);
 const el=(tag,cls,text)=>{const x=document.createElement(tag);if(cls)x.className=cls;if(text!==undefined)x.textContent=text;return x;};
 const button=(label,cls,click)=>{const x=el('button',cls,label);x.type='button';x.addEventListener('click',click);return x;};
 function price(p,size){if(p.sizePrices?.[size])return Math.round(p.sizePrices[size]*75);const idx=sizes.indexOf(size),factor=p.sizes&&idx>=0?[1,1.08,1.24,1.37,1.48,1.65][idx]:1;return Math.round(p.price*factor*100);}
 const entryKey=(id,size)=>id+'|'+(size||'');
 function clean(raw){
   if(!Array.isArray(raw))return [];const result=new Map();
   for(const v of raw){
     if(!v||typeof v.productId!=='string')continue;
     const p=products.find(p=>p.id===v.productId),s=v.size||null,q=v.quantity;
     if(!p|| (p.sizes?!p.sizes.includes(s):s!==null)||!Number.isInteger(q)||q<1)continue;
     const k=entryKey(p.id,s);result.set(k,{productId:p.id,size:s,quantity:Math.min(99,q+(result.get(k)?.quantity||0))});
   }
   return [...result.values()].slice(0,50);
 }
 function read(){try{return clean(JSON.parse(localStorage.getItem(key)||'[]'));}catch{return [];}}
 let items=read();
 function lines(){return items.map(v=>{const p=products.find(p=>p.id===v.productId);return {...v,key:entryKey(v.productId,v.size),name:p.name,code:p.code,image:p.image,unitCents:price(p,v.size)};});}
 function total(){return lines().reduce((s,i)=>s+i.unitCents*i.quantity,0);}
 function count(){return items.reduce((s,i)=>s+i.quantity,0);}
 function save(next){
   items=clean(next);
   try{localStorage.setItem(key,JSON.stringify(items));localStorage.removeItem(tokenKey);}catch{}
   update();
   window.dispatchEvent(new CustomEvent('domora-cart-change'));
 }
 function add(id,size,qty=1){
   const current=items.find(v=>entryKey(v.productId,v.size)===entryKey(id,size));
   if(current&&current.quantity+qty>99)throw Error('Максималното количество е 99 броя на вариант.');
   if(!current&&items.length>=50)throw Error('Количката може да съдържа до 50 различни артикула.');
   save([...items,{productId:id,size:size||null,quantity:qty}]);
 }
 function set(k,q){if(!Number.isInteger(q)||q>99||q<0)return;save(items.map(v=>entryKey(v.productId,v.size)===k?{...v,quantity:q}:v).filter(v=>v.quantity>0));}
 function productLink(line){const url=new URL('/product.html',location.origin);url.searchParams.set('product',line.productId);if(line.size)url.searchParams.set('size',line.size);return url.pathname+url.search;}
 function renderLines(container,{editable=true}={}){
   container.replaceChildren();
   const data=lines();
   if(!data.length){const empty=el('div','order-empty');empty.append(el('strong','','Количката ви е празна.'),el('p','','Разгледайте нашите мебели и матраци.'));const browse=el('a','order-button order-secondary','Към категориите');browse.href='/categories.html';empty.append(browse);container.append(empty);return;}
   for(const line of data){
     const row=el('article','cart-item'),img=el('img','cart-item-image');img.src='/assets/images/'+line.image+'.jpg';img.alt='';img.loading='lazy';
     const desc=el('div','cart-item-description'),name=el('a','cart-item-name',line.name);name.href=productLink(line);
     const meta=el('small','cart-item-meta',(line.size?'Размер: '+line.size.replace('/',' × ')+' см · ':'')+line.code);
     desc.append(name,meta,el('span','cart-unit-price',money(line.unitCents)+' / бр.'));
     const actions=el('div','cart-item-actions'),qty=el('div','cart-quantity');
     if(editable){
       const minus=button('−','cart-qty-btn',()=>set(line.key,line.quantity-1)),plus=button('+','cart-qty-btn',()=>set(line.key,line.quantity+1));minus.setAttribute('aria-label','Намали количество – '+line.name);minus.disabled=line.quantity<=1;plus.setAttribute('aria-label','Увеличи количество – '+line.name);plus.disabled=line.quantity>=99;
       const n=el('input');n.type='number';n.min='1';n.max='99';n.value=String(line.quantity);n.setAttribute('aria-label','Количество – '+line.name);n.addEventListener('change',()=>{const q=Number(n.value);if(Number.isInteger(q)&&q>=1&&q<=99)set(line.key,q);else n.value=String(line.quantity);});qty.append(minus,n,plus);
     } else qty.append(el('span','','Количество: '+line.quantity));
     const priceEl=el('strong','cart-line-price',money(line.unitCents*line.quantity));actions.append(qty,priceEl);
     if(editable){const remove=button('Премахни','cart-remove',()=>set(line.key,0));remove.setAttribute('aria-label','Премахни '+line.name);actions.append(remove);}
     row.append(img,desc,actions);container.append(row);
   }
 }
 const header=document.querySelector('.storefront-header');
 let trigger,countBadge,dialog,list,totalValue,continueLink,footer,heading;
 if(header){
   trigger=button('','cart-trigger',()=>open());trigger.setAttribute('aria-label','Количка');trigger.setAttribute('aria-haspopup','dialog');
   trigger.innerHTML='<svg class="i cart-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M3 3h2l2.5 12h11l2.5-9H6"/><circle cx="9" cy="20" r="1.5"/><circle cx="18" cy="20" r="1.5"/></svg>';
   trigger.append(el('span','cart-trigger-label','Количка'));countBadge=el('span','cart-badge','0');trigger.append(countBadge);header.append(trigger);
   dialog=el('dialog','cart-dialog');dialog.setAttribute('aria-labelledby','cart-heading');
   const head=el('div','cart-dialog-head');heading=el('h2','','Моята количка');heading.id='cart-heading';
   const close=button('×','cart-close',()=>dialog.close());close.setAttribute('aria-label','Затвори количката');head.append(heading,close);
   list=el('div','cart-dialog-list');footer=el('div','cart-dialog-footer');const sum=el('div','cart-total');sum.append(el('span','','Общо за артикулите'),totalValue=el('strong'));
   continueLink=el('a','order-button order-primary','Продължи към поръчката');continueLink.href='/order.html';footer.append(sum,el('p','order-small','Доставката се уточнява допълнително.'),continueLink);
   dialog.append(head,list,footer);document.body.append(dialog);
   dialog.addEventListener('click',e=>{if(e.target===dialog){const b=dialog.getBoundingClientRect();if(e.clientX<b.left||e.clientX>b.right||e.clientY<b.top||e.clientY>b.bottom)dialog.close();}});
   dialog.addEventListener('close',()=>trigger.focus());
 }
 function update(){
   if(!trigger)return;
   countBadge.textContent=String(count());trigger.setAttribute('aria-label','Количка, '+count()+' артикула');
   if(dialog.open){renderLines(list);totalValue.textContent=money(total());footer.hidden=!items.length;}
 }
 function open(){if(!dialog)return;if(!dialog.open)dialog.showModal();update();dialog.querySelector('.cart-close').focus();}
 function requestId(){try{const fingerprint=JSON.stringify(items),old=JSON.parse(localStorage.getItem(tokenKey)||'null');if(old?.fingerprint===fingerprint)return old.id;const id=crypto.randomUUID();localStorage.setItem(tokenKey,JSON.stringify({fingerprint,id}));return id;}catch{return crypto.randomUUID();}}
 let fallbackToken=null;
 window.DOMORA_CART={add,set,open,renderLines,lines,total,count,money,clear:()=>{save([]);fallbackToken=null;},payload:()=>items.map(v=>({...v})),requestId:()=>fallbackToken??(fallbackToken=requestId())};
 window.addEventListener('storage',e=>{if(e.key===key){items=read();fallbackToken=null;update();window.dispatchEvent(new CustomEvent('domora-cart-change'));}});
 window.addEventListener('domora-cart-change',()=>fallbackToken=null);
 update();
})();
