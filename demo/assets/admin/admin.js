(() => {
 'use strict';
 const A=window.DOMORA_ADMIN, D=A.base;
 const $=(s,r=document)=>r.querySelector(s), $$=(s,r=document)=>[...r.querySelectorAll(s)];
 const el=(tag,cls='',text)=>{const x=document.createElement(tag);if(cls)x.className=cls;if(text!==undefined)x.textContent=text;return x;};
 const icons={pencil:'<path d="m15 5 4 4M4 20l5-1 12-12a2.8 2.8 0 0 0-4-4L5 15z"/>',check:'<path d="m5 12 4 4 10-10"/>',x:'<path d="m6 6 12 12M18 6 6 18"/>',plus:'<path d="M12 5v14M5 12h14"/>',trash:'<path d="M3 6h18M8 6V3h8v3M5 6l1 15h12l1-15M10 10v7m4-7v7"/>',upload:'<path d="M12 16V4m-5 5 5-5 5 5M4 16v4h16v-4"/>',eye:'<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',shield:'<path d="m12 3 8 3v6c0 5-4 8-8 10-4-2-8-5-8-10V6zM8 12l3 3 5-6"/>',logout:'<path d="M10 3H4v18h6M10 12h11m-5-5 5 5-5 5"/>',up:'<path d="m6 14 6-6 6 6"/>',down:'<path d="m6 10 6 6 6-6"/>',image:'<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8" cy="8" r="2"/><path d="m3 17 6-6 4 4 3-3 5 5"/>',reset:'<path d="M3 11a9 9 0 1 1 3 7m-3-7V4m0 7h7"/>'};
 function icon(name){const wrap=el('span');wrap.innerHTML='<svg class="admin-icon" viewBox="0 0 24 24" aria-hidden="true">'+icons[name]+'</svg>';return wrap.firstElementChild;}
 function btn(label,fn,{kind='',sym='',iconOnly=false}={}){const b=el('button',iconOnly?'admin-icon-btn '+kind:'admin-button '+kind);b.type='button';b.setAttribute('aria-label',label);if(iconOnly)b.title=label;if(sym)b.append(icon(sym));if(!iconOnly)b.append(document.createTextNode(label));if(fn)b.addEventListener('click',e=>{e.preventDefault();e.stopPropagation();fn(e);});return b;}
 function link(label,href,sym){const a=el('a');a.href=href;if(sym)a.append(icon(sym));a.append(document.createTextNode(label));return a;}
 function field(label,control,hint){const w=el('label','admin-field');control.setAttribute('aria-label',label);w.append(el('span','',label),control);if(hint)w.append(el('small','',hint));return w;}
 function input(v='',type='text',opts={}){const x=el('input');x.type=type;x.value=v??'';Object.assign(x,opts);return x;}
 function textarea(v=''){const x=el('textarea');x.value=v;return x;}
 function select(values,v){const x=el('select');for(const [id,title] of values){const o=el('option','',title);o.value=id;x.append(o);}x.value=v??'';return x;}
 function check(label,checked){const w=el('label','admin-check'),x=input('','checkbox');x.checked=!!checked;w.append(x,document.createTextNode(label));return {w,x};}
 function grid(...items){const g=el('div','admin-grid');g.append(...items);return g;}
 function section(title,...items){const g=el('section','admin-modal-section');g.append(el('h3','',title),...items);return g;}
 function errorText(error,msg){error.hidden=!msg;error.textContent=msg||'';}
 function notice(msg){let n=$('.admin-toast');if(!n){n=el('div','admin-toast');n.setAttribute('role','status');document.body.append(n);}n.replaceChildren(icon('check'),el('span','',msg));clearTimeout(notice.timer);notice.timer=setTimeout(()=>n.remove(),3400);}
 function reload(msg){try{sessionStorage.setItem('domora-admin-feedback',JSON.stringify({message:msg,scroll:window.scrollY}));}catch{}location.reload();}
 const money=A.money;
 function modal(title,{wide=false,small=false,saveLabel='Запази промените',onSave,onCancel,confirmDirty=true}={}){
   const d=el('dialog','admin-dialog'+(wide?' admin-wide':'')+(small?' admin-small':''));
   const f=el('form');f.noValidate=true;
   const h=el('header','admin-modal-head'),heading=el('h2','',title);heading.id='admin-dialog-'+Math.random().toString(36).slice(2);
   d.setAttribute('aria-labelledby',heading.id);
   let dirty=false,busy=false;
   const body=el('div','admin-modal-body'),err=el('p','admin-error');err.role='alert';err.hidden=true;
   const foot=el('footer','admin-modal-foot');
   const close=()=>d.close();
   async function cancel(){if(busy)return;if(confirmDirty&&dirty&&!await confirmDialog('Отхвърляне на промените','Имате незапазени промени. Искате ли да ги отхвърлите?','Отхвърли',true))return;onCancel?.();close();}
   h.append(heading,btn('Затвори',cancel,{sym:'x',iconOnly:true}));
   const cancelButton=btn('Отказ',cancel);
   const save=btn(saveLabel,null,{kind:'primary',sym:'check'});save.type='submit';
   foot.append(cancelButton,save);body.append(err);f.append(h,body,foot);d.append(f);document.body.append(d);
   f.addEventListener('input',()=>{dirty=true;errorText(err,'');});f.addEventListener('change',()=>dirty=true);
   f.addEventListener('submit',async e=>{e.preventDefault();if(busy)return;busy=true;save.disabled=true;errorText(err,'');try{const result=await onSave?.();if(result!==false)close();}catch(ex){errorText(err,ex.message||'Неуспешно запазване.');err.scrollIntoView({block:'nearest'});}finally{busy=false;save.disabled=false;}});
   d.addEventListener('cancel',e=>{e.preventDefault();cancel();});d.addEventListener('close',()=>d.remove());
   d.showModal();
   return {d,f,h,body,err,foot,save,close,dirty:()=>dirty=true};
 }
 function confirmDialog(title,message,action='Потвърди',danger=false){
   return new Promise(resolve=>{
     const d=el('dialog','admin-dialog admin-small'),f=el('form'),h=el('header','admin-modal-head'),heading=el('h2','',title);
     heading.id='confirm-'+Math.random().toString(36).slice(2);d.setAttribute('aria-labelledby',heading.id);
     const body=el('div','admin-modal-body'),foot=el('footer','admin-modal-foot');
     let result=false;const finish=ok=>{result=ok;d.close();};
     h.append(heading,btn('Затвори',()=>finish(false),{sym:'x',iconOnly:true}));
     body.append(el('p','admin-confirm-copy',message));foot.append(btn('Отказ',()=>finish(false)),btn(action,()=>finish(true),{kind:danger?'danger':'primary'}));
     f.append(h,body,foot);d.append(f);document.body.append(d);d.addEventListener('cancel',e=>{e.preventDefault();finish(false);});d.addEventListener('close',()=>{d.remove();resolve(result);});d.showModal();foot.firstElementChild.focus();
   });
 }
 function validateText(value,label,limit=5000){const v=value.trim();if(!v)throw Error('Попълнете „'+label+'“.');if(v.length>limit)throw Error('„'+label+'“ е твърде дълго.');return v;}
 function number(v,label){if(String(v).trim()===''||!Number.isFinite(Number(v))||Number(v)<0)throw Error('Въведете валидна неотрицателна стойност за „'+label+'“.');return A.round(Number(v));}
 function save(mutator,msg){A.commit(mutator);reload(msg);}
 // Shared site text fields. Binding is canonical by field; repeated page values stay in sync.
 const bindings=new Map();
 function textEditor(target,key,{long=false,label='Текст',value,format=x=>x,parse=x=>x,block=false,inputType='text'}={}){
   if(!target||target.dataset?.adminBound)return;
   target.dataset.adminBound='1';
   const raw=value??target.textContent.trim();
   const w=el('span','admin-editable'+(block?' admin-block':''));
   const v=el('span','admin-value');let current=A.state.texts[key]??raw;v.textContent=format(current);
   const ctrl=btn('Редактирай: '+label,begin,{sym:'pencil',iconOnly:true});
   const isAnchor=target.closest('a');
   if(isAnchor)ctrl.addEventListener('keydown',e=>e.stopPropagation());
   // Do not nest controls within an anchor: preserve its linked text and place the pencil beside it.
   if(target.tagName==='A'){target.after(w);w.append(ctrl);target.textContent=format(current);bindings.set(key,[...(bindings.get(key)||[]),{update:n=>{current=n;target.textContent=format(n);}}]);}
   else{target.replaceChildren(w);w.append(v,ctrl);bindings.set(key,[...(bindings.get(key)||[]),{update:n=>{current=n;v.textContent=format(n);}}]);}
   function begin(){
     if(w.classList.contains('is-editing'))return;
     const c=long?textarea(current):input(current,inputType);c.setAttribute('aria-label',label);
     const form=el('span','admin-inline-controls'),err=el('span','admin-inline-error');err.hidden=true;err.setAttribute('role','alert');
     const apply=()=>{try{const next=parse(validateText(c.value,label,long?12000:500));A.commit(s=>s.texts[key]=next);(bindings.get(key)||[]).forEach(b=>b.update(next));finish();notice('Промяната е запазена локално.');}catch(ex){errorText(err,ex.message);}};
     function finish(){w.classList.remove('is-editing');w.replaceChildren(...(target.tagName==='A'?[ctrl]:[v,ctrl]));ctrl.focus();}
     form.append(c,btn('Запази',apply,{sym:'check',iconOnly:true,kind:'save'}),btn('Отказ',finish,{sym:'x',iconOnly:true,kind:'danger'}),err);
     w.replaceChildren(form);w.classList.add('is-editing');c.addEventListener('click',e=>{e.stopPropagation();});c.addEventListener('keydown',e=>{if(e.key==='Escape'){e.preventDefault();finish();}else if(e.key==='Enter'&&!long){e.preventDefault();apply();}});c.focus();c.select();
   }
 }
 // Image processing stays local: selected raster images are resized to limit demo storage usage.
 async function readImage(file){
   if(!file||!['image/jpeg','image/png','image/webp','image/avif'].includes(file.type))throw Error('Изберете JPG, PNG, WebP или AVIF изображение.');
   if(file.size>15*1024*1024)throw Error('Максималният размер на файла е 15 MB.');
   const url=URL.createObjectURL(file),img=new Image();
   try{img.src=url;await img.decode();let factor=Math.min(1,1400/Math.max(img.naturalWidth,img.naturalHeight));const canvas=document.createElement('canvas');canvas.width=Math.max(1,Math.round(img.naturalWidth*factor));canvas.height=Math.max(1,Math.round(img.naturalHeight*factor));const ctx=canvas.getContext('2d');ctx.drawImage(img,0,0,canvas.width,canvas.height);let result=canvas.toDataURL('image/webp',.82);while(result.length>480000&&canvas.width>420){const small=document.createElement('canvas');small.width=Math.round(canvas.width*.8);small.height=Math.round(canvas.height*.8);small.getContext('2d').drawImage(canvas,0,0,small.width,small.height);canvas.width=small.width;canvas.height=small.height;canvas.getContext('2d').drawImage(small,0,0);result=canvas.toDataURL('image/webp',.75);}return result;}finally{URL.revokeObjectURL(url);}
 }
 function uploadControl(onFile,initial='Изберете или плъзнете изображение'){
   const label=el('label','admin-upload'),file=input('','file',{accept:'image/jpeg,image/png,image/webp,image/avif'}),status=el('span','admin-status','JPG, PNG, WebP, AVIF · до 15 MB');
   label.append(icon('upload'),el('strong','',initial),file,status);
   async function handle(f){if(!f)return;status.textContent='Обработване на изображението…';file.disabled=true;try{const image=await readImage(f);onFile(image,f.name);status.textContent=f.name;}catch(e){status.textContent=e.message;status.setAttribute('role','alert');}finally{file.disabled=false;file.value='';}}
   file.addEventListener('change',()=>handle(file.files[0]));label.addEventListener('dragover',e=>{e.preventDefault();label.classList.add('drag');});label.addEventListener('dragleave',()=>label.classList.remove('drag'));label.addEventListener('drop',e=>{e.preventDefault();label.classList.remove('drag');handle(e.dataTransfer.files[0]);});
   return label;
 }
 function imagePicker(initial,onChange){
   let data={image:initial.image,alt:initial.alt||''};const wrap=el('div','admin-modal-section'),preview=el('img','admin-image-preview');preview.src=A.source(data.image);preview.alt=data.alt||'Преглед';
   const alt=input(data.alt||'');alt.addEventListener('input',()=>{data.alt=alt.value;preview.alt=data.alt||'Преглед';onChange?.(data);});
   wrap.append(preview,uploadControl((image,name)=>{data.image=image;preview.src=A.source(image);onChange?.(data);}),field('Алтернативен текст',alt,'Кратко описание за потребители на екранен четец.'));
   return {wrap,get:()=>({...data})};
 }
 function editImage(key,img){
   const original=A.state.images[key]||{image:img.getAttribute('src').split('/').pop().replace(/\.jpg$/,''),alt:img.alt};
   let picker;
   const m=modal('Промяна на изображение',{saveLabel:'Продължи',onSave:async()=>{
     const next=picker.get();if(next.image===original.image&&next.alt===original.alt)return true;
     if(!await confirmDialog('Потвърждение на изображението','Новото изображение и описанието му ще заменят текущите в административния преглед.','Замени изображението'))return false;
     save(s=>s.images[key]=next,'Изображението е обновено.');
   }});
   picker=imagePicker(original,()=>m.dirty());m.body.append(picker.wrap);
 }
 function overlay(host,label,fn){
   if(!host||$(':scope > .admin-overlay',host))return;
   host.classList.add('admin-edit-host');const b=btn(label,fn,{sym:'pencil',iconOnly:true});b.classList.add('admin-overlay');host.append(b);
 }
 function imageBinding(img,key,host=img.parentElement){
   if(!img||!host)return;const data=A.state.images[key];if(data){img.src=A.source(data.image);img.alt=data.alt;}
   overlay(host,'Промени изображението',()=>editImage(key,img));
 }
 function categoryId(href){const u=new URL(href,location.origin);const p=u.pathname.split('/').filter(Boolean);return p[0]==='admin'&&p[1]==='category'?p[2]||'mattresses':u.searchParams.get('category')||'mattresses';}
 function categoryEdit(id){
   const original=A.categoryModel(id),members=D.products.filter(p=>A.membership(p,id)).map(p=>p.id),selected=new Set(members);
   const name=input(original.name),description=textarea(original.description||'');let picker;
   const m=modal('Редактиране на категория',{wide:true,onSave:async()=>{
     const next={name:validateText(name.value,'Име на категорията',100),description:validateText(description.value,'Описание',1200),...picker.get()};
     if(next.image!==original.image&&!await confirmDialog('Потвърждение на изображението','Изображението на категорията ще бъде заменено.','Замени изображението'))return false;
     const removed=members.filter(id=>!selected.has(id));if(removed.length&&!await confirmDialog('Премахване от категорията',removed.length+' продукт(а) ще бъдат премахнати само от тази категория. Те остават в каталога.','Премахни от категорията',true))return false;
     A.saveCategory(id,next,[...selected]);reload('Категорията е запазена.');
   }});
   picker=imagePicker(original,()=>m.dirty());picker.wrap.classList.add('admin-category-picker');
   m.body.append(grid(field('Име на категорията',name),field('Описание',description)),section('Изображение',picker.wrap));
   const search=input('','search',{placeholder:'Търсене по продукт или код…'}),list=el('div','admin-list'),count=el('span','admin-hint'),heading=el('div','admin-section-title');heading.append(el('h3','','Продукти в категорията'),count);
   const render=()=>{
      list.replaceChildren();const q=search.value.toLocaleLowerCase('bg').trim();
      const items=D.products.filter(p=>(p.name+' '+p.code).toLocaleLowerCase('bg').includes(q)).sort((a,b)=>Number(selected.has(b.id))-Number(selected.has(a.id)));
      count.textContent=selected.size+' избрани';
      for(const p of items){const row=el('label','admin-list-row'),img=el('img'),t=el('span','admin-row-text'),c=input('','checkbox');img.src=A.source(p.image);img.alt='';t.append(el('strong','',p.name),el('small','',p.code));c.checked=selected.has(p.id);c.setAttribute('aria-label',p.name);c.addEventListener('change',()=>{c.checked?selected.add(p.id):selected.delete(p.id);count.textContent=selected.size+' избрани';m.dirty();});row.append(c,img,t);list.append(row);}
      if(!items.length)list.append(el('p','admin-list-row','Няма съвпадащи продукти.'));
   };
   search.setAttribute('aria-label','Търсене на продукти в категорията');search.className='admin-control';search.addEventListener('input',render);render();
   m.body.append(heading,el('p','admin-hint','Маркирайте, за да добавите продукт; премахнете отметката, за да го изключите. Можете да търсите във всички продукти.'),search,list);
 }
 // Reusable price editor, including independent discount calculation and badge presentation.
 function pricing(v,{compact=false}={}){
   const regular=input(v.regular,'number',{min:0,step:.01}),active=check('Активно намаление',v.discount),kind=select([['percent','Процент (%)'],['amount','Фиксирана сума (€)']],v.kind),value=input(v.value,'number',{min:0,step:.01}),display=select([['percent','Процент (%)'],['amount','Сума (€)']],v.display);
   const w=el('div','admin-tab-panel'),opts=grid(field('Начин на изчисляване',kind),field('Стойност на намалението',value),field('Показване на етикета',display)),prev=el('div','admin-price-preview');
   w.append(field('Редовна цена (€)',regular),active.w,opts,prev);
   const get=()=>{const r=number(regular.value,'Редовна цена'),n=active.x.checked?number(value.value,'Намаление'):0;if(active.x.checked&&(kind.value==='percent'&&n>100||kind.value==='amount'&&n>r))throw Error('Намалението не може да надвишава редовната цена (100%).');return {regular:r,discount:active.x.checked,kind:kind.value,value:n,display:display.value};};
   function render(){opts.hidden=!active.x.checked;value.max=String(kind.value==='percent'?100:Number(regular.value)||0);prev.replaceChildren();try{const x=A.calculate(get());if(x.old)prev.append(el('span','admin-price-badge',A.badge(x)));const r=el('div');r.append(el('strong','',money(x.price)));if(x.old)r.append(el('s','',money(x.old)));prev.append(r);if(x.old)prev.append(el('span','admin-hint','Спестявате '+money(x.old-x.price)));}catch(e){prev.append(el('span','admin-error',e.message));}}
   w.addEventListener('input',render);w.addEventListener('change',render);render();
   return {w,get};
 }
 function productEdit(id){
   const original=A.productModel(id);let m,tab;
   const name=input(original.name),code=input(original.code),primary=select([['','Без категория'],...Object.entries(D.categories)],original.category),info=textarea(original.info),desc=textarea(original.description),ord=select([['0','В наличност'],['1','По поръчка']],original.order?'1':'0'),delivery=input(original.delivery);
   const type=select([['','Без тип'],['ty0','Покет пружини'],['ty1','Бонел пружини'],['ty2','Пяна и мемори пяна'],['ty3','Латекс и кокос']],original.type),firmness=select([['','Не е зададена'],['fm0','Мек'],['fm1','Среден'],['fm2','Твърд']],original.firmness),height=select([['','Не е зададена'],['ht0','до 20 см'],['ht1','21–24 см'],['ht2','над 24 см']],original.height);
   const memberSelect=Object.entries(D.categories).map(([k,n])=>({id:k,...check(n,original.memberships.includes(k))}));
   const mainPicker=imagePicker({image:original.image,alt:original.alt},()=>m?.dirty()),price=pricing(original);
   let galleries=original.gallery.map(x=>({...x})),variants=original.variants.map(x=>({...x})),specs=Object.entries(original.specs||{}).map(([k,v])=>({k,v}));
   let variantRows=[],specRows=[];
   const galleryList=el('div','admin-tab-panel'),variantList=el('div','admin-tab-panel'),specList=el('div','admin-tab-panel');
   function renderGallery(){
     galleryList.replaceChildren();
     galleries.forEach((g,i)=>{const row=el('div','admin-modal-section'),pic=el('div','admin-image-row'),img=el('img'),alt=input(g.alt||'');img.src=A.source(g.image);img.alt=g.alt||'';alt.addEventListener('input',()=>g.alt=alt.value);pic.append(img,field('Алтернативен текст',alt));const actions=el('div','admin-row-actions');
       const up=btn('Премести нагоре',()=>{[galleries[i-1],galleries[i]]=[galleries[i],galleries[i-1]];m.dirty();renderGallery();},{sym:'up',iconOnly:true});up.disabled=i===0;
       const down=btn('Премести надолу',()=>{[galleries[i+1],galleries[i]]=[galleries[i],galleries[i+1]];m.dirty();renderGallery();},{sym:'down',iconOnly:true});down.disabled=i===galleries.length-1;
       actions.append(up,down,btn('Премахни изображението',async()=>{if(await confirmDialog('Премахване на изображение','Снимката ще бъде изключена от галерията при запазване.','Премахни',true)){galleries.splice(i,1);m.dirty();renderGallery();}},{sym:'trash',iconOnly:true,kind:'danger'}));
       row.append(pic,uploadControl(image=>{g.image=image;img.src=A.source(image);m.dirty();},'Смени снимката'),actions);galleryList.append(row);
     });
     if(!galleries.length)galleryList.append(el('p','admin-hint','Няма допълнителни изображения.'));
   }
   function draftVariants(){return variantRows.map(r=>({size:r.size.value,...r.price.get(),order:r.order.value==='1'}));}
   function rawVariants(){return variantRows.map(r=>{try{return {size:r.size.value,...r.price.get(),order:r.order.value==='1'};}catch{return null;}});}
   function renderVariants(){
     variantRows=[];variantList.replaceChildren();
     variants.forEach((v,i)=>{const row=el('div','admin-variant-row'),size=input(v.size),order=select([['0','В наличност'],['1','По поръчка']],v.order?'1':'0'),p=pricing(v,{compact:true}),head=el('div','admin-section-title');
       head.append(el('h3','','Вариант '+(i+1)),btn('Премахни вариант',async()=>{if(await confirmDialog('Премахване на вариант','Размерът ще бъде премахнат при запазване.','Премахни',true)){const current=rawVariants();if(current.some((v,j)=>v===null&&j!==i)){m.err.hidden=false;m.err.textContent='Поправете невалидните цени на останалите варианти.';return;}variants=current.filter((v,j)=>j!==i);m.dirty();renderVariants();}},{sym:'trash',iconOnly:true,kind:'danger'}));
       row.append(head,grid(field('Размер (напр. 160/200)',size),field('Наличност',order)),p.w);variantList.append(row);variantRows.push({size,order,price:p});});
     if(!variants.length)variantList.append(el('p','admin-hint','Без варианти — използва се основната цена.'));
   }
   function renderSpecs(){
     specRows=[];specList.replaceChildren();specs.forEach((s,i)=>{const row=el('div','admin-spec-row'),k=input(s.k),v=input(s.v);k.placeholder='Характеристика';v.placeholder='Стойност';k.className=v.className='admin-control';k.setAttribute('aria-label','Име на характеристика '+(i+1));v.setAttribute('aria-label','Стойност на характеристика '+(i+1));row.append(k,v,btn('Премахни характеристика',()=>{specs=specRows.map(x=>({k:x.k.value,v:x.v.value})).filter((_,j)=>i!==j);m.dirty();renderSpecs();},{sym:'trash',iconOnly:true,kind:'danger'}));specRows.push({k,v});specList.append(row);});
   }
   const panes={};
   const tabLabels=[['general','Основни данни'],['images','Изображения'],['pricing','Цени'],['variants','Варианти'],['specs','Характеристики']];
   function showTab(key){tab=key;Object.entries(panes).forEach(([k,p])=>p.hidden=k!==key);$$('[role=tab]',m.f).forEach(b=>{b.setAttribute('aria-selected',String(b.dataset.tab===key));b.tabIndex=b.dataset.tab===key?0:-1;});m.body.scrollTop=0;}
   m=modal('Редактиране на продукт',{wide:true,onSave:async()=>{
      try{
       const allVariants=draftVariants(),seen=new Set();for(const v of allVariants){v.size=validateText(v.size,'Размер',30).replace(/\s*[xх×]\s*/g,'/');if(!/^\d{2,3}\/\d{2,3}$/.test(v.size))throw Error('Размерът трябва да е във формат 160/200.');if(seen.has(v.size))throw Error('Размерите трябва да са уникални.');seen.add(v.size);}
       const props=Object.create(null);for(const r of specRows){const k=validateText(r.k.value,'Характеристика',100);if(Object.hasOwn(props,k))throw Error('Характеристиките трябва да имат уникални имена.');props[k]=validateText(r.v.value,'Стойност',400);}
       const memberships=memberSelect.filter(c=>c.x.checked).map(c=>c.id);if(primary.value&&!memberships.includes(primary.value))memberships.push(primary.value);
       const newCode=validateText(code.value,'Код',80);if(D.products.some(p=>p.id!==id&&p.code.toLocaleLowerCase('bg')===newCode.toLocaleLowerCase('bg')))throw Error('Този продуктов код вече се използва.');
       const next={id,name:validateText(name.value,'Име',220),code:newCode,category:primary.value||memberships[0]||'',memberships,info:validateText(info.value,'Кратко описание',500),description:validateText(desc.value,'Описание',12000),order:ord.value==='1',delivery:validateText(delivery.value,'Срок на доставка',100),type:type.value,firmness:firmness.value,height:height.value,...mainPicker.get(),gallery:galleries,...price.get(),variants:allVariants,specs:props};
       if((galleries.length!==original.gallery.length||next.image!==original.image||galleries.some((g,i)=>g.image!==original.gallery[i]?.image))&&!await confirmDialog('Потвърждение на снимките','Изображенията на продукта ще бъдат обновени в административния преглед.','Запази снимките'))return false;
       A.commit(s=>s.products[id]=next);reload('Продуктът е запазен локално.');
      }catch(e){throw e;}
   }});
   const nav=el('div','admin-tabs');nav.setAttribute('role','tablist');nav.setAttribute('aria-label','Раздели на редактора');m.h.after(nav);
   for(const [key,label] of tabLabels){const b=el('button','',label);b.type='button';b.dataset.tab=key;b.setAttribute('role','tab');b.id='tab-'+key;b.setAttribute('aria-controls','pane-'+key);b.addEventListener('click',()=>showTab(key));b.addEventListener('keydown',e=>{if(['ArrowLeft','ArrowRight','Home','End'].includes(e.key)){e.preventDefault();const i=tabLabels.findIndex(t=>t[0]===key),n=e.key==='Home'?0:e.key==='End'?tabLabels.length-1:(i+(e.key==='ArrowRight'?1:-1)+tabLabels.length)%tabLabels.length;showTab(tabLabels[n][0]);$('#tab-'+tabLabels[n][0],nav).focus();}});nav.append(b);const panel=el('div','admin-tab-panel');panel.id='pane-'+key;panel.setAttribute('role','tabpanel');panel.setAttribute('aria-labelledby',b.id);panes[key]=panel;m.body.append(panel);}
   const allMembers=el('div','admin-grid');memberSelect.forEach(c=>allMembers.append(c.w));
   panes.general.append(field('Име на продукта',name),grid(field('Код / SKU',code),field('Основна категория',primary)),section('Категории',allMembers),field('Кратко описание',info),field('Пълно описание',desc),grid(field('Наличност',ord),field('Срок на доставка',delivery)),section('Данни за филтри',grid(field('Вид матрак',type),field('Твърдост',firmness),field('Височина',height))));
   primary.addEventListener('change',()=>{const match=memberSelect.find(x=>x.id===primary.value);if(match)match.x.checked=true;});
   memberSelect.forEach(c=>c.x.addEventListener('change',()=>{if(!c.x.checked&&primary.value===c.id)primary.value=memberSelect.find(x=>x.x.checked)?.id||'';}));
   panes.images.append(section('Основно изображение',mainPicker.wrap),el('h3','','Допълнителни изображения'),galleryList,uploadControl((image)=>{galleries.push({image,alt:''});m.dirty();renderGallery();},'Добави снимка към галерията'));renderGallery();
   panes.pricing.append(el('p','admin-hint','Основната цена се използва при продукти без варианти. Всеки размер има собствена цена и намаление.'),price.w);
   panes.variants.append(variantList,btn('Добави вариант',()=>{try{variants=draftVariants();variants.push({size:'',...price.get(),order:ord.value==='1'});m.dirty();renderVariants();}catch(e){errorText(m.err,e.message);}},{sym:'plus'}));renderVariants();
   panes.specs.append(el('p','admin-hint','Добавяйте характеристики според продукта. Системните данни за филтри се редактират в Основни данни.'),specList,btn('Добави характеристика',()=>{specs=specRows.map(r=>({k:r.k.value,v:r.v.value}));specs.push({k:'',v:''});m.dirty();renderSpecs();},{sym:'plus'}));renderSpecs();showTab('general');
 }
 // Turn the original customer links into admin links, without changing customer markup.
 function rewriteLinks(root=document){
   $$('a[href]',root).forEach(a=>{if(a.dataset.publicLink||a.dataset.adminRewritten)return;const href=a.getAttribute('href');if(href.startsWith('#'))a.href=location.pathname+location.search+href;else a.href=A.route(href);a.dataset.adminRewritten='1';});
 }
 function categoryCards(){
   $$('#category-directory .directory-card, #categories .link-050').forEach(a=>{
     if(a.dataset.adminCategory)return;const id=categoryId(a.getAttribute('href'));if(!Object.hasOwn(D.categories,id))return;
     a.dataset.adminCategory=id;const c=A.categoryModel(id),img=$('img',a),name=$('.directory-label span,.text-052',a),desc=$('.directory-label p',a);
     if(name)name.textContent=c.name;if(desc)desc.textContent=c.description;if(img){img.src=A.source(c.image);img.alt=c.alt||c.name;}
     const wrapper=el('div','admin-category-card-wrap');a.replaceWith(wrapper);wrapper.append(a);overlay(wrapper,'Редактирай категория: '+c.name,()=>categoryEdit(id));
   });
 }
 function productCards(root=document){$$('[data-product-id]',root).forEach(card=>overlay(card,'Редактирай продукт: '+D.products.find(p=>p.id===card.dataset.productId)?.name,()=>productEdit(card.dataset.productId)));}
 function toolbar(){
   const bar=el('div','admin-toolbar'),inner=el('div','admin-toolbar-inner'),brand=el('a','admin-brand');brand.href='/admin/';brand.append(icon('shield'),document.createTextNode('Административен панел'));
   const mode=el('span','admin-mode','Демо · локални промени');const actions=el('div','admin-toolbar-actions');
   const customer=link('Потребителски изглед',A.publicRoute(),'eye');customer.dataset.publicLink='1';customer.addEventListener('click',()=>customer.href=A.publicRoute());
   const reset=btn('Нулирай демото',async()=>{if(await confirmDialog('Нулиране на демото','Всички локално запазени административни промени в този браузър ще бъдат изтрити. Потребителският каталог няма да се промени.','Нулирай',true)){A.reset();reload('Демонстрационните данни са възстановени.');}},{sym:'reset'});
   const logout=link('Изход','/admin/portal/','logout');
   function responsiveLabel(node,full,short){const text=[...node.childNodes].find(n=>n.nodeType===3);if(text){const label=el('span','admin-action-full',full),mobile=el('span','admin-action-short',short);mobile.setAttribute('aria-hidden','true');text.replaceWith(label,mobile);node.setAttribute('aria-label',full);}}
   responsiveLabel(customer,'Потребителски изглед','Преглед');responsiveLabel(reset,'Нулирай демото','Нулирай');
   actions.append(customer,reset,logout);inner.append(brand,mode,actions);bar.append(inner);document.body.prepend(bar);
   bar.setAttribute('role','navigation');bar.setAttribute('aria-label','Административна навигация');
 }
 function stretched(a){
   if(!a||a.tagName!=='A')return a;const box=el('div',a.className+' admin-link-box'),href=a.getAttribute('href'),label=a.textContent.trim();
   box.append(...a.childNodes);const anchor=el('a','admin-stretched-link');anchor.href=href;anchor.setAttribute('aria-label',label);box.prepend(anchor);a.replaceWith(box);return box;
 }
 function standaloneText(node,key,label,opts={}){if(!node)return;const t=el('span','admin-text-fragment');t.textContent=node.textContent;node.replaceWith(t);textEditor(t,key,{label,...opts});}
 function directText(node,key,label,opts={}){if(!node)return;const textNodes=[...node.childNodes].filter(n=>n.nodeType===3&&/[\p{L}\p{N}]/u.test(n.textContent));textNodes.forEach((n,i)=>standaloneText(n,key+(textNodes.length>1?'.'+i:''),label,opts));}
 function bindShared(){
   const phone='02 000 00 00',address='бул. „Примерен“ 24',company='Домора Мебели ЕООД, ЕИК 000000000',email='info@domora.example',shop='Домора, София',hours='Понеделник – събота: 10:00–19:00';
   const match=[['phone',phone,'Телефон'],['address',address,'Адрес'],['company',company,'Фирма и ЕИК'],['email',email,'Имейл'],['shop',shop,'Магазин'],['hours',hours,'Работно време']];
   // Use leaf elements, excluding the administrative toolbar and structural controls.
   const candidates=$$('header .text-018, footer .layout-087 > span, .layout-081 span, .layout-081 b, .store-info dd, .store-info h2, #product-title ~ .layout-154 a:has(b)');
   for(const node of candidates){if(node.dataset.adminBound||(node.querySelector('b')&&node.tagName!=='A'))continue;const t=node.textContent.trim();let matched=false;
     for(const [key,value,label] of match){if(t===value){textEditor(node,'shared.'+key,{label,value});matched=true;break;}}
     if(matched)continue;
     if(t==='бул. „Примерен“ 24, София')textEditor(node,'shared.address',{label:'Адрес',value:address,format:x=>x+', София'});
     else if(t==='Домора Мебели ЕООД · ЕИК 000000000')textEditor(node,'shared.company',{label:'Фирма и ЕИК',value:company,format:x=>x.replace(', ЕИК',' · ЕИК')});
     else if(t.startsWith('Работно време: Пон.'))textEditor(node,'shared.hours',{label:'Работно време',value:hours,format:x=>'Работно време: '+x});
   }
   const copy=$('.layout-098>span');if(copy){const update=x=>copy.textContent='© 2026 '+x.split(/[,·]\s*ЕИК/)[0]+'. Всички права запазени.';update(A.state.texts['shared.company']||company);bindings.set('shared.company',[...(bindings.get('shared.company')||[]),{update}]);}
 }
 const template=document.body.dataset.template;
 // Header contact is a clickable label plus separately editable contact number.
 const contact=$('.storefront-contact');if(contact){const box=stretched(contact);const s=$('.text-016',box);if(s)s.style.position='relative';}
 toolbar();
 document.title='Админ · '+document.title;
 categoryCards();
 $$('[data-category]').forEach(a=>{const key=a.dataset.category;if(Object.hasOwn(D.categories,key))a.textContent=D.categories[key];});
 bindShared();
 if(template==='index'||template==='mobile'){
   const hero=$('.layout-029');imageBinding($('.hero-photo img'),'home.hero',hero);
   const fields=[['.text-032','home.promo.date','Крайна дата на промоцията'],['.heading-033','home.promo.title','Заглавие на промоцията'],['.paragraph-034','home.promo.description','Описание на промоцията'],['.link-035','home.promo.cta','Текст на бутона']];
   fields.forEach(([selector,key,label])=>{const t=$(selector);if(selector==='.text-032'){const parts=t.textContent.match(/(\d{2})\.(\d{2})\.(\d{4})/);const value=parts?parts[3]+'-'+parts[2]+'-'+parts[1]:'2027-01-31';textEditor(t,key,{label,value,inputType:'date',format:x=>'до '+x.split('-').reverse().join('.')});}else textEditor(t,key,{label,block:true,long:selector==='.paragraph-034'});});
   ['.link-037','.link-041'].forEach((selector,i)=>{
     const old=$(selector),box=stretched(old);if(!box)return;
     const img=$('img',box);imageBinding(img,'home.banner.'+i,box);const title=$('.text-039',box),sub=$('.text-040',box);
     directText(title,'home.banner.'+i+'.title','Заглавие');textEditor(sub,'home.banner.'+i+'.subtitle',{label:'Подзаглавие'});
   });
   $$('.section-043 .service-link').forEach((a,i)=>{const box=stretched(a);textEditor($('.b-046',box),'home.service.'+i+'.title',{label:'Услуга'});textEditor($('.text-017',box),'home.service.'+i+'.description',{label:'Описание на услугата'});});
   $$('main .section-047 h2').forEach((h,i)=>textEditor(h,'home.section.'+i,{label:'Заглавие на секция'}));
   imageBinding($('.layout-080 img'),'shared.showroom',$('.layout-080'));
   textEditor($('.layout-081 .text-083'),'home.shop.description',{label:'Описание на магазина',long:true,block:true});
   $$('.layout-081 > span').forEach((n,i)=>{if(!n.dataset.adminBound&&!n.querySelector('b')&&!n.querySelector('.admin-editable'))textEditor(n,'home.shop.'+i,{label:'Информация за магазина'});});
   $$('.section-068 .layout-069').forEach((n,i)=>{$$('.text-070,.text-071',n).forEach((x,j)=>{if(x.textContent.includes('02 000 00 00')){const label='Текст',key='home.feature.'+i+'.'+j,raw=x.textContent.replace('02 000 00 00','{{phone}}');textEditor(x,key,{label,long:true,block:true,value:raw,format:v=>v.replace('{{phone}}',A.state.texts['shared.phone']||'02 000 00 00')});}else textEditor(x,'home.feature.'+i+'.'+j,{label:'Текст',long:j===1,block:true});});});
 }
 if(template==='categories')textEditor($('main h1'),'categories.heading',{label:'Заглавие на страницата'});
 if(template==='category'){
   const id=A.params.get('category')||'mattresses';
   if(!A.params.get('q')&&Object.hasOwn(D.categories,id)){const h=$('#catalog-title');h.parentElement.classList.add('admin-category-heading');h.after(btn('Редактирай категорията',()=>categoryEdit(id),{sym:'pencil'}));}
 }
 if(template==='product'&&$('#product-title')){
   const id=A.params.get('product')||'pocket';if(D.products.some(p=>p.id===id)){
     const b=btn('Редактирай продукта',()=>productEdit(id),{sym:'pencil'});b.classList.add('admin-product-button');$('.layout-154').before(b);
   }
   $$('main .section-157 h2,main #related-section h2').forEach((h,i)=>textEditor(h,'product.section.'+i,{label:'Заглавие на секция'}));
   const delivery=$('#product-delivery');if(delivery)textEditor(delivery,'shared.product.delivery',{label:'Информация за доставка'});
 }
 if(['about','stores','delivery','payments','installments','returns','terms','privacy'].includes(template)){
   textEditor($('main h1'),template+'.title',{label:'Заглавие на страницата',block:true});
   $$('.info-copy h2,.info-copy p,.info-copy li,.info-copy td,.store-info p').forEach((n,i)=>{
     if(n.classList.contains('demo-note'))return; // Preserve prototype disclaimers.
     const key=template+'.content.'+i,label=n.tagName==='H2'?'Заглавие':'Съдържание';
     if(n.children.length){directText(n,key,label,{long:true});}
     else textEditor(n,key,{label,long:n.tagName!=='H2',block:true});
   });
   $$('.store-info dd').forEach((n,i)=>{if(!n.dataset.adminBound)textEditor(n,'stores.detail.'+i,{label:n.previousElementSibling?.textContent||'Данни за магазина'});});
   $$('.info-copy img,.store-photo img').forEach((img,i)=>{const host=img.closest('.photo-slot')||el('div','admin-info-image');if(!host.contains(img)){img.replaceWith(host);host.append(img);}imageBinding(img,'shared.showroom',host);});
 }
 const search=$('#store-search');if(search?.form)search.form.action='/admin/category/';
 productCards();rewriteLinks();
 const observer=new MutationObserver(records=>{for(const r of records){if(!r.addedNodes.length)continue;if(r.target instanceof Element&&(r.target.closest('#catalog-grid,#related-grid,#home-offers,#home-mattresses'))){productCards(r.target);rewriteLinks(r.target);}}});
 const gridRoot=$('#catalog-grid');if(gridRoot)observer.observe(gridRoot,{childList:true,subtree:true});
 // Keep internal navigation in edit mode, and warn before abandoning an active inline draft.
 document.addEventListener('click',async e=>{const a=e.target.closest('a[href]');if(!a||a.closest('dialog')||a.dataset.publicLink)return;
   if(e.target.closest('.admin-editable')&&!a.matches('.admin-editable a')){e.preventDefault();return;}
   if($$('.is-editing').length&&a.href!==location.href){e.preventDefault();if(await confirmDialog('Незапазени промени','Преминаването към друга страница ще отхвърли незапазения текст.','Продължи',true))location.href=a.href;}
 },true);
 try{const feedback=JSON.parse(sessionStorage.getItem('domora-admin-feedback')||'null');if(feedback){sessionStorage.removeItem('domora-admin-feedback');requestAnimationFrame(()=>{window.scrollTo(0,feedback.scroll||0);notice(feedback.message);});}}catch{}
})();
