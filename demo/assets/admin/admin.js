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
 function modal(title,{wide=false,small=false,saveLabel='Запази промените',onSave,onCancel,confirmDirty=false,description='',group=false}={}){
   const d=el('dialog','admin-dialog'+(wide?' admin-wide':'')+(small?' admin-small':'')+(group?' admin-group-dialog':''));
   const f=el('form');f.noValidate=true;
   const h=el('header','admin-modal-head'),heading=el('h2','',title);heading.id='admin-dialog-'+Math.random().toString(36).slice(2);
   d.setAttribute('aria-labelledby',heading.id);
   let dirty=false,busy=false;
   const body=el('div','admin-modal-body'),err=el('p','admin-error');err.role='alert';err.hidden=true;
   const foot=el('footer','admin-modal-foot');
   const close=()=>d.close();
   async function cancel(){if(busy)return;if(confirmDirty&&dirty&&!await confirmDialog('Отхвърляне на промените','Имате незапазени промени. Искате ли да ги отхвърлите?','Отхвърли',true))return;onCancel?.();close();}
   const titleBlock=el('div','admin-modal-title');titleBlock.append(heading);if(description)titleBlock.append(el('p','',description));h.append(titleBlock,btn('Затвори',cancel,{sym:'x',iconOnly:true}));
   const cancelButton=btn('Отказ',cancel);
   const save=btn(saveLabel,null,{kind:'primary',sym:'check'});save.type='submit';
   foot.append(cancelButton,save);body.append(err);f.append(h,body,foot);d.append(f);document.body.append(d);
   f.addEventListener('input',()=>{dirty=true;errorText(err,'');});f.addEventListener('change',()=>dirty=true);
   f.addEventListener('submit',async e=>{e.preventDefault();if(busy)return;busy=true;save.disabled=true;errorText(err,'');try{if($('input[type=file]:disabled',f))throw Error('Изчакайте обработката на изображението.');const result=await onSave?.();if(result!==false)close();}catch(ex){errorText(err,ex.message||'Неуспешно запазване.');err.scrollIntoView({block:'nearest'});}finally{busy=false;save.disabled=false;}});
   d.addEventListener('cancel',e=>{e.preventDefault();cancel();});d.addEventListener('close',()=>d.remove());
   d.showModal();heading.tabIndex=-1;requestAnimationFrame(()=>heading.focus({preventScroll:true}));
   return {d,f,h,body,err,foot,save,close,dirty:()=>dirty=true};
 }
 function confirmDialog(title,message,action='Потвърди',danger=false){
   return new Promise(resolve=>{
     const d=el('dialog','admin-dialog admin-small admin-confirm'+(danger?' admin-confirm-danger':'')),f=el('form'),h=el('header','admin-modal-head'),heading=el('h2','',title);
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
 function save(mutator,msg){A.commit(mutator,msg);reload(msg);}
 // Image processing stays local: selected raster images are resized to limit demo storage usage.
 async function readImage(file){
   if(!file||!['image/jpeg','image/png','image/webp','image/avif'].includes(file.type))throw Error('Изберете JPG, PNG, WebP или AVIF изображение.');
   if(file.size>15*1024*1024)throw Error('Максималният размер на файла е 15 MB.');
   const url=URL.createObjectURL(file),img=new Image();
   try{img.src=url;await img.decode();let factor=Math.min(1,1400/Math.max(img.naturalWidth,img.naturalHeight));const canvas=document.createElement('canvas');canvas.width=Math.max(1,Math.round(img.naturalWidth*factor));canvas.height=Math.max(1,Math.round(img.naturalHeight*factor));const ctx=canvas.getContext('2d');ctx.drawImage(img,0,0,canvas.width,canvas.height);let result=canvas.toDataURL('image/webp',.82);while(result.length>480000&&canvas.width>420){const small=document.createElement('canvas');small.width=Math.round(canvas.width*.8);small.height=Math.round(canvas.height*.8);small.getContext('2d').drawImage(canvas,0,0,small.width,small.height);canvas.width=small.width;canvas.height=small.height;canvas.getContext('2d').drawImage(small,0,0);result=canvas.toDataURL('image/webp',.75);}return result;}finally{URL.revokeObjectURL(url);}
 }
 function uploadControl(onFile,initial='Изберете или плъзнете изображение'){
   const label=el('label','admin-upload'),file=input('','file',{accept:'image/jpeg,image/png,image/webp,image/avif'}),status=el('span','admin-status','JPG, PNG, WebP, AVIF · до 15 MB');
   file.setAttribute('aria-label','Избери изображение');label.append(icon('upload'),el('strong','',initial),file,el('span','admin-upload-action','Избери файл'),status);
   async function handle(f){if(!f)return;status.textContent='Обработване на изображението…';file.disabled=true;try{const image=await readImage(f);onFile(image,f.name);status.textContent=f.name;}catch(e){status.textContent=e.message;status.setAttribute('role','alert');}finally{file.disabled=false;file.value='';}}
   file.addEventListener('change',()=>handle(file.files[0]));label.addEventListener('dragover',e=>{e.preventDefault();label.classList.add('drag');});label.addEventListener('dragleave',()=>label.classList.remove('drag'));label.addEventListener('drop',e=>{e.preventDefault();label.classList.remove('drag');handle(e.dataTransfer.files[0]);});
   return label;
 }
 function imagePicker(initial,onChange){
   let data={image:initial.image,alt:initial.alt||''};const wrap=el('div','admin-image-picker'),preview=el('img','admin-image-preview');preview.src=A.source(data.image);preview.alt=data.alt||'Преглед';
   const alt=input(data.alt||'');alt.addEventListener('input',()=>{data.alt=alt.value;preview.alt=data.alt||'Преглед';onChange?.(data);});
   const tools=el('div','admin-image-tools');tools.append(uploadControl((image,name)=>{data.image=image;preview.src=A.source(image);onChange?.(data);}),field('Алтернативен текст',alt,'Кратко описание за потребители на екранен четец.'));wrap.append(preview,tools);
   return {wrap,get:()=>({...data})};
 }
 function overlay(host,label,fn){
   if(!host||$(':scope > .admin-overlay',host))return;
   host.classList.add('admin-edit-host');const b=btn(label,fn,{sym:'pencil',iconOnly:true});b.classList.add('admin-overlay');host.append(b);
 }
 function categoryEdit(id,mode='edit'){
   const original=mode==='create'?A.newCategory():A.categoryModel(id);id=original.id;const members=A.allProducts().filter(p=>p.memberships.includes(id)).map(p=>p.id),selected=new Set(members);
   const name=input(original.name),slug=input(original.slug),description=textarea(original.description||'');let picker;
   const m=modal(mode==='create'?'Нова категория':'Редактиране на категория',{wide:true,onSave:async()=>{
     const key=validateText(slug.value,'URL адрес',80).toLowerCase();if(!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(key)||['offers','unknown','all','home'].includes(key)||A.allCategories().some(c=>c.id!==id&&(c.slug===key||c.id===key)))throw Error('Изберете уникален URL адрес с латински букви, цифри и тирета.');
     const next={...original,slug:key,name:validateText(name.value,'Име на категорията',100),description:validateText(description.value,'Описание',1200),...picker.get()};
     if(next.image!==original.image&&!await confirmDialog('Потвърждение на изображението','Изображението на категорията ще бъде заменено.','Замени изображението'))return false;
     const removed=members.filter(id=>!selected.has(id));if(removed.length&&!await confirmDialog('Премахване от категорията',removed.length+' продукт(а) ще бъдат премахнати само от тази категория. Те остават в каталога.','Премахни от категорията',true))return false;
     A.saveCategory(id,next,[...selected]);if(template==='category'&&A.params.get('category')===id&&original.slug!==next.slug){location.href=A.categoryRoute(id);}else reload('Категорията е запазена.');
   }});
   picker=imagePicker(original,()=>m.dirty());picker.wrap.classList.add('admin-category-picker');
   m.body.append(grid(field('Име на категорията',name),field('URL адрес',slug,'Напр. office-furniture')),field('Описание',description),section('Изображение',picker.wrap));
   const search=input('','search',{placeholder:'Търсене по продукт или код…'}),list=el('div','admin-list'),count=el('span','admin-hint'),heading=el('div','admin-section-title');heading.append(el('h3','','Продукти в категорията'),count);
   const render=()=>{
      list.replaceChildren();const q=search.value.toLocaleLowerCase('bg').trim();
      const items=A.allProducts().filter(p=>(p.name+' '+p.code).toLocaleLowerCase('bg').includes(q)).sort((a,b)=>Number(selected.has(b.id))-Number(selected.has(a.id)));
      count.textContent=selected.size+' избрани';
      for(const p of items){const row=el('label','admin-list-row'),img=el('img'),t=el('span','admin-row-text'),c=input('','checkbox');img.src=A.source(p.image);img.alt='';t.append(el('strong','',p.name),el('small','',p.code+(p.archived?' · Архивиран':'')));c.checked=selected.has(p.id);c.setAttribute('aria-label',p.name);c.addEventListener('change',()=>{c.checked?selected.add(p.id):selected.delete(p.id);count.textContent=selected.size+' избрани';m.dirty();});row.append(c,img,t);list.append(row);}
      if(!items.length)list.append(el('p','admin-list-row','Няма съвпадащи продукти.'));
   };
   search.setAttribute('aria-label','Търсене на продукти в категорията');search.className='admin-control';search.addEventListener('input',render);render();
   m.body.append(heading,el('p','admin-hint','Маркирайте, за да добавите продукт; премахнете отметката, за да го изключите. Можете да търсите във всички продукти.'),search,list);
 }
 // Reusable price editor, including independent discount calculation and badge presentation.
 function pricing(v,{compact=false}={}){
   const regular=input(v.regular,'number',{min:0,step:.01}),active=check('Настроено намаление',v.discount),kind=select([['percent','Процент (%)'],['amount','Фиксирана сума (€)']],v.kind),value=input(v.value,'number',{min:0,step:.01}),display=select([['percent','Процент (%)'],['amount','Сума (€)']],v.display);
   const w=el('div','admin-tab-panel'),opts=grid(field('Начин на изчисляване',kind),field('Стойност на намалението',value),field('Показване на етикета',display)),prev=el('div','admin-price-preview');
   const start=input(v.start||'','date'),end=input(v.end||'','date'),dates=grid(field('Начална дата',start,'Празно = веднага'),field('Крайна дата',end,'Празно = без крайна дата'));opts.append(dates);w.append(field('Редовна цена (€)',regular),active.w,opts,prev);
   const get=()=>{const r=number(regular.value,'Редовна цена'),n=active.x.checked?number(value.value,'Намаление'):0;if(active.x.checked&&(kind.value==='percent'&&n>100||kind.value==='amount'&&n>r))throw Error('Намалението не може да надвишава редовната цена (100%).');if(active.x.checked&&start.value&&end.value&&start.value>end.value)throw Error('Крайната дата трябва да е след или равна на началната.');return {regular:r,discount:active.x.checked,kind:kind.value,value:n,display:display.value,start:start.value,end:end.value};};
   function render(){opts.hidden=!active.x.checked;value.max=String(kind.value==='percent'?100:Number(regular.value)||0);prev.replaceChildren();try{const rule=get(),status=A.status(rule),x=A.calculate(rule);if(status==='scheduled'||status==='expired')prev.append(el('span','admin-hint',status==='scheduled'?'Планирана промоция · от '+rule.start:'Изтекла промоция · до '+rule.end));if(x.old)prev.append(el('span','admin-price-badge',A.badge(x)));const r=el('div');r.append(el('strong','',money(x.price)));if(x.old)r.append(el('s','',money(x.old)));prev.append(r);if(x.old)prev.append(el('span','admin-hint','Спестявате '+money(x.old-x.price)));}catch(e){prev.append(el('span','admin-error',e.message));}}
   w.addEventListener('input',render);w.addEventListener('change',render);render();
   return {w,get};
 }
 function productEdit(id,mode='edit',startTab='general',category=''){
   let original=mode==='create'?A.newProduct(category):A.productModel(id);if(!original)return;if(mode==='duplicate'){original={...original,id:A.newId('p'),name:original.name+' (копие)',code:original.code+'-COPY',archived:false};let i=2;const stem=original.code;while(A.allProducts().some(p=>p.code.toLowerCase()===original.code.toLowerCase()))original.code=stem+'-'+i++;}id=original.id;let m,tab;const choices=A.allCategories().filter(c=>!c.archived||original.memberships.includes(c.id)).map(c=>[c.id,c.name+(c.archived?' (архив)':'')]);
   const name=input(original.name),code=input(original.code),primary=select([['','Без категория'],...choices],original.category),info=textarea(original.info),desc=textarea(original.description),ord=select([['0','В наличност'],['1','По поръчка']],original.order?'1':'0'),delivery=input(original.delivery);
   const type=select([['','Без тип'],['ty0','Покет пружини'],['ty1','Бонел пружини'],['ty2','Пяна и мемори пяна'],['ty3','Латекс и кокос']],original.type),firmness=select([['','Не е зададена'],['fm0','Мек'],['fm1','Среден'],['fm2','Твърд']],original.firmness),height=select([['','Не е зададена'],['ht0','до 20 см'],['ht1','21–24 см'],['ht2','над 24 см']],original.height);
   const memberSelect=choices.map(([k,n])=>({id:k,...check(n,original.memberships.includes(k))}));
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
   function readVariants(){return variantRows.map(r=>({size:r.size.value,...r.price.get(),order:r.order.value==='1'}));}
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
   m=modal(mode==='create'?'Нов продукт':mode==='duplicate'?'Дублиране на продукт':'Редактиране на продукт',{wide:true,onSave:async()=>{
      try{
       const allVariants=readVariants(),seen=new Set();for(const v of allVariants){v.size=validateText(v.size,'Размер',30).replace(/\s*[xх×]\s*/g,'/');if(!/^\d{2,3}\/\d{2,3}$/.test(v.size))throw Error('Размерът трябва да е във формат 160/200.');if(seen.has(v.size))throw Error('Размерите трябва да са уникални.');seen.add(v.size);}
       const props=Object.create(null);for(const r of specRows){const k=validateText(r.k.value,'Характеристика',100);if(Object.hasOwn(props,k))throw Error('Характеристиките трябва да имат уникални имена.');props[k]=validateText(r.v.value,'Стойност',400);}
       const memberships=memberSelect.filter(c=>c.x.checked).map(c=>c.id);if(primary.value&&!memberships.includes(primary.value))memberships.push(primary.value);
       const newCode=validateText(code.value,'Код',80);if(A.allProducts().some(p=>p.id!==id&&p.code.toLocaleLowerCase('bg')===newCode.toLocaleLowerCase('bg')))throw Error('Този продуктов код вече се използва.');
       const next={id,archived:original.archived,name:validateText(name.value,'Име',220),code:newCode,category:primary.value||memberships[0]||'',memberships,info:validateText(info.value,'Кратко описание',500),description:validateText(desc.value,'Описание',12000),order:ord.value==='1',delivery:validateText(delivery.value,'Срок на доставка',100),type:type.value,firmness:firmness.value,height:height.value,...mainPicker.get(),gallery:galleries,...price.get(),variants:allVariants,specs:props};
       if((galleries.length!==original.gallery.length||next.image!==original.image||galleries.some((g,i)=>g.image!==original.gallery[i]?.image))&&!await confirmDialog('Потвърждение на снимките','Изображенията на продукта ще бъдат обновени в административния каталог.','Запази снимките'))return false;
       A.commit(s=>s.products[id]=next,(mode==='edit'?'Редактиран продукт: ':'Нов продукт: ')+next.name);reload('Продуктът е запазен.');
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
   panes.variants.append(variantList,btn('Добави вариант',()=>{try{variants=readVariants();variants.push({size:'',...price.get(),order:ord.value==='1'});m.dirty();renderVariants();}catch(e){errorText(m.err,e.message);}},{sym:'plus'}));renderVariants();
   panes.specs.append(el('p','admin-hint','Добавяйте характеристики според продукта. Системните данни за филтри се редактират в Основни данни.'),specList,btn('Добави характеристика',()=>{specs=specRows.map(r=>({k:r.k.value,v:r.v.value}));specs.push({k:'',v:''});m.dirty();renderSpecs();},{sym:'plus'}));renderSpecs();showTab(startTab);
 }
 // Turn the original customer links into admin links, without changing customer markup.
 function rewriteLinks(root=document){
   $$('a[href]',root).forEach(a=>{if(a.dataset.publicLink||a.dataset.adminRewritten)return;const href=a.getAttribute('href');if(href.startsWith('#'))a.href=location.pathname+location.search+href;else a.href=A.route(href);a.dataset.adminRewritten='1';});
 }
 function categoryCards(){
   const categories=A.allCategories().filter(c=>!c.archived);
   for(const [container,directory] of [[$('#categories .layout-049'),false],[$('#category-directory'),true]]){
     if(!container)continue;container.replaceChildren();
     for(const c of (directory?categories:categories.slice(0,6))){
       const wrapper=el('div','admin-category-card-wrap'),a=el('a','link-050'+(directory?' directory-card':'')),photo=el('div','layout-051 photo-slot'+(c.id==='mattresses'?' isolated-photo':'')),img=el('img');a.href=A.categoryRoute(c.id);img.src=A.source(c.image);img.alt=c.alt||c.name;img.loading='lazy';photo.append(img);a.append(photo);
       if(directory){const label=el('div','directory-label');label.append(el('span','',c.name),el('p','',c.description),el('small','',((n)=>n+(n===1?' продукт':' продукта'))(D.products.filter(p=>A.membership(p,c.id)).length)));a.append(label);}else a.append(el('span','text-052',c.name));
       wrapper.append(a);container.append(wrapper);
     }
     if(!categories.length)container.append(el('p','admin-hint','Няма активни категории.'));
   }
 }
 // Content groups keep editable values together without replacing links or surrounding markup.
 const sharedDefaults={
   brandName:['Име на сайта','ДОМОРА'],brandTagline:['Подзаглавие на логото','МЕБЕЛИ И МАТРАЦИ'],
   company:['Фирма и ЕИК','Домора Мебели ЕООД, ЕИК 000000000'],address:['Адрес','бул. „Примерен“ 24'],
   phone:['Телефон','02 000 00 00'],email:['Имейл','info@domora.example'],shop:['Име на магазин','Домора, София'],
   hours:['Работно време','Понеделник – събота: 10:00–19:00'],
   'product.delivery':['Информация за доставка в продуктовите страници','Доставка до стаята: 2–5 работни дни · от 19 €']
 };
 const sharedValue=k=>A.state.texts['shared.'+k]??sharedDefaults[k][1];
 function descriptor(key,label,value,opts={}){return {...opts,key,label,value:A.state.texts[key]??value};}
 function sharedField(k,opts={}){const [label,value]=sharedDefaults[k];return descriptor('shared.'+k,label,value,{inputType:k==='email'?'email':k==='phone'?'tel':'text',...opts});}
 function bindText(target,key,label,opts={}){
   if(!target)return null;
   const raw=opts.value??target.textContent.trim(),d=descriptor(key,label,raw,opts);
   // Store and edit the canonical value, while preserving required prefixes and inline elements.
   const format=opts.format||((x)=>x);if(target.nodeType===3){const old=target.textContent;target.textContent=old.match(/^\s*/)[0]+format(d.value)+old.match(/\s*$/)[0];}else{target.textContent=format(d.value);target.dataset.adminBound='1';}
   return d;
 }
 function bindSharedText(target,k,format){
   if(!target)return null;const d=sharedField(k);target.textContent=format?format(d.value):d.value;target.dataset.adminBound='1';return d;
 }
 function bindFragments(node,key,label,opts={}){
   if(!node)return [];const ns=[...node.childNodes].filter(n=>n.nodeType===3&&/[\p{L}\p{N}]/u.test(n.textContent));
   return ns.map((n,i)=>bindText(n,key+(ns.length>1?'.'+i:''),label+(ns.length>1?' '+(i+1):''),opts));
 }
 function bindImage(img,key,label='Изображение'){
   if(!img)return null;
   const value=A.state.images[key]||{image:img.getAttribute('src').split('/').pop().replace(/\.jpg$/,''),alt:img.alt};
   img.src=A.source(value.image);img.alt=value.alt;return {key,label,value};
 }
 function editGroup(title,fields,images=[],{wide=false,description=''}={}){
   fields=[...new Map(fields.filter(Boolean).map(f=>[f.key,f])).values()];images=[...new Map(images.filter(Boolean).map(i=>[i.key,i])).values()];
   let editors=[],pickers=[];
   const m=modal(title,{wide:wide||images.length>0,description,group:true,onSave:async()=>{
     const texts=Object.fromEntries(editors.map(({d,c})=>{const value=validateText(c.value,d.label,d.long?12000:600);if(!c.checkValidity())throw Error('Проверете „'+d.label+'“.');return [d.key,value];}));
     const newImages=Object.fromEntries(pickers.map(({d,p})=>[d.key,p.get()]));
     const changed=pickers.some(({d,p})=>p.get().image!==d.value.image);
     if(changed&&!await confirmDialog('Замяна на изображение','Новото изображение ще замени текущото при запазване на промените.','Замени изображението'))return false;
     save(s=>{Object.assign(s.texts,texts);Object.assign(s.images,newImages);},'Промените са запазени.');
   }});
   const layout=el('div','admin-group-form'+(images.length?' with-images':''));
   const main=el('div','admin-group-fields'),groups=new Map();
   for(const d of fields){
     const key=d.group||'Съдържание';if(!groups.has(key)){const block=el('section','admin-group-panel');if(fields.some(f=>f.group))block.append(el('h3','',key));groups.set(key,block);main.append(block);}
     const c=d.long?textarea(d.value):input(d.value,d.inputType||'text');c.required=true;if(d.long){c.rows=d.rows||3;}
     editors.push({d,c});groups.get(key).append(field(d.label,c,d.hint));
   }
   layout.append(main);
   if(images.length){const aside=el('div','admin-group-images');for(const d of images){const p=imagePicker(d.value,()=>m.dirty());pickers.push({d,p});aside.append(section(d.label,p.wrap));}layout.append(aside);}
   m.body.append(layout);
 }
 function group(host,title,fields,images=[],opts={}){
   if(!host)return;overlay(host,'Редактирай: '+title,()=>editGroup(title,fields,images,opts));
 }
 function toolbar(){
   const bar=el('div','admin-toolbar'),inner=el('div','admin-toolbar-inner'),brand=el('a','admin-brand');brand.href='/admin/';brand.append(icon('shield'),document.createTextNode('Административен панел'));
   const actions=el('div','admin-toolbar-actions'),manager=link('Управление','/admin/manage/'),logout=link('Изход','/signout-with-chatgpt?return_to=%2Fadmin%2Fportal%2F','logout');logout.dataset.publicLink='1';logout.target='_top';
   if(template==='manage')manager.setAttribute('aria-current','page');
   actions.append(manager,logout);inner.append(brand,actions);bar.append(inner);document.body.prepend(bar);
   bar.setAttribute('role','navigation');bar.setAttribute('aria-label','Административна навигация');
 }
 function stretched(a){
   if(!a||a.tagName!=='A')return a;const box=el('div',a.className+' admin-link-box'),href=a.getAttribute('href'),label=a.textContent.trim();
   box.append(...a.childNodes);const anchor=el('a','admin-stretched-link');anchor.href=href;anchor.setAttribute('aria-label',label);box.prepend(anchor);a.replaceWith(box);return box;
 }
 function bindShared(){
   // Shared data is displayed everywhere, edited through header, footer and store groups only.
   const defaults=Object.entries(sharedDefaults).filter(([k])=>['phone','address','company','email','shop','hours'].includes(k));
   const candidates=$$('header .text-018, footer .layout-087 > span, .layout-081 span, .layout-081 b, .store-info dd, .store-info h2, .layout-154 a b');
   const found=new Map();
   for(const node of candidates){if(node.dataset.adminBound||node.querySelector('b'))continue;const t=node.textContent.trim();let matched=false;
     for(const [key,[label,value]] of defaults){if(t===value){found.set(node,bindSharedText(node,key));matched=true;break;}}
     if(matched)continue;
     if(t==='бул. „Примерен“ 24, София')found.set(node,bindSharedText(node,'address',x=>x+', София'));
     else if(t==='Домора Мебели ЕООД · ЕИК 000000000')found.set(node,bindSharedText(node,'company',x=>x.replace(', ЕИК',' · ЕИК')));
     else if(t.startsWith('Работно време: Пон.'))found.set(node,bindSharedText(node,'hours',x=>'Работно време: '+x));
   }
   const copy=$('.layout-098>span');if(copy)copy.textContent='© 2026 '+sharedValue('company').split(/[,·]\s*ЕИК/)[0]+'. Всички права запазени.';
   return found;
 }
 function bindHome(){
   const hero=$('.layout-029'),date=$('.text-032'),parts=date.textContent.match(/(\d{2})\.(\d{2})\.(\d{4})/);
   const fields=[bindText(date,'home.promo.date','Крайна дата',{value:parts?parts[3]+'-'+parts[2]+'-'+parts[1]:'2027-01-31',inputType:'date',format:x=>'до '+x.split('-').reverse().join('.')}),
     bindText($('.heading-033'),'home.promo.title','Заглавие'),bindText($('.paragraph-034'),'home.promo.description','Описание',{long:true}),bindText($('.link-035'),'home.promo.cta','Текст на бутона')];
   group(hero,'Основен банер',fields,[bindImage($('.hero-photo img'),'home.hero','Снимка на банера')]);
   ['.link-037','.link-041'].forEach((selector,i)=>{
     const a=$(selector);if(!a)return;
     const fields=[...bindFragments($('.text-039',a),'home.banner.'+i+'.title','Заглавие'),bindText($('.text-040',a),'home.banner.'+i+'.subtitle','Подзаглавие')];
     const img=bindImage($('img',a),'home.banner.'+i,'Снимка на банера');group(stretched(a),'Банер – '+fields[0]?.value,fields,[img]);
   });
   $$('.section-043 .service-link').forEach((a,i)=>{
     const fields=[bindText($('.b-046',a),'home.service.'+i+'.title','Заглавие'),bindText($('.text-017',a),'home.service.'+i+'.description','Описание')];
     group(stretched(a),'Услуга – '+fields[0].value,fields);
   });
   // The three catalogue section headings remain editable as groups, not per product/category.
   const headings=$$('main .section-047 h2');
   headings.slice(0,3).forEach((h,i)=>{
     const d=bindText(h,'home.section.'+i,'Заглавие на секцията'),bar=h.parentElement,cta=$('a',bar),f=bindText(cta,'home.section.'+i+'.cta','Текст на връзката');
     group(bar,'Секция – '+d.value,[d,f]);
   });
   $$('.section-068 .layout-069').forEach((n,i)=>{
     const h=$('.text-070',n),p=$('.text-071',n),raw=p.textContent.replace('02 000 00 00','{{phone}}');
     const fields=[bindText(h,'home.feature.'+i+'.0','Заглавие'),bindText(p,'home.feature.'+i+'.1','Описание',{long:true,value:raw,format:v=>v.replaceAll('{{phone}}',sharedValue('phone')),hint:i===0?'{{phone}} се заменя с общия телефон.':undefined}),bindText($('.link-072',n),'home.feature.'+i+'.cta','Текст на бутона')];
     group(n,'Информационен блок – '+fields[0].value,fields);
   });
   const store=$('#stores'),shopFields=[bindText($('h2',store),'home.section.3','Заглавие на секцията'),...['shop','address','hours','phone'].map(k=>sharedField(k)),bindText($('.layout-081 .text-083'),'home.shop.description','Описание',{long:true}),bindText($('.link-084',store),'home.shop.cta','Текст на бутона')];
   group(store,'Нашият магазин',shopFields,[bindImage($('.layout-080 img'),'shared.showroom','Снимка на магазина')]);
 }
 function bindInfo(shared){
   const h=$('main h1'),title=bindText(h,template+'.title','Заглавие на страницата',{group:'Заглавие'});
   const crumb=$('main .nav-100 [aria-current=page]');if(crumb&&title)crumb.textContent=title.value;
   const fields=[title],images=[],groupLabels=new Map($$('.info-copy section').map(n=>[n,n.querySelector('h2')?.textContent||'Съдържание']));
   for(const [i,n] of $$('.info-copy h2,.info-copy p,.info-copy li,.info-copy td,.store-info p').entries()){
     if(n.classList.contains('demo-note'))continue;
     const key=template+'.content.'+i,heading=n.tagName==='H2',parent=n.closest('section'),groupName=parent?groupLabels.get(parent)||'Съдържание':'Основна информация';
     const label=heading?'Заглавие на раздела':n.tagName==='LI'?'Елемент от списък':n.tagName==='TD'?'Текст в таблицата':'Текст';
     if(n.children.length){fields.push(...bindFragments(n,key,label,{long:true,group:groupName}));$$('a',n).forEach((a,j)=>fields.push(bindText(a,key+'.link.'+j,'Текст на връзката',{group:groupName})));}
     else fields.push(bindText(n,key,label,{long:!heading,group:groupName}));
   }
   if(template==='stores'){
     for(const [i,n] of $$('.store-info dd').entries()){const f=shared.get(n);fields.push(f?{...f,group:'Данни за магазина'}:bindText(n,'stores.detail.'+i,n.previousElementSibling?.textContent||'Данни за магазина',{group:'Данни за магазина'}));}
     fields.push({...sharedField('shop'),group:'Данни за магазина'});
   }
   if(template==='delivery')fields.push({...sharedField('product.delivery'),group:'Кратка информация за доставка'});
   $$('.info-copy img,.store-photo img').forEach(img=>images.push(bindImage(img,'shared.showroom','Снимка на магазина')));
   // One page-level pencil controls every editable heading, text and photo.
   group($('.layout-102'),'Страница – '+title.value,fields,images,{wide:true});
 }
 const orderStatuses=[['placed','Нова'],['confirmed','Потвърдена'],['processing','В обработка'],['shipped','Изпратена'],['delivered','Доставена'],['cancelled','Отказана']];
 const orderLabel=status=>orderStatuses.find(s=>s[0]===status)?.[1]||status;
 const orderMoney=cents=>money(cents/100);
 const orderDate=date=>new Intl.DateTimeFormat('bg-BG',{dateStyle:'short',timeStyle:'short',timeZone:'Europe/Sofia'}).format(new Date(date));
 async function orderAPI(path,options){
   const resp=await fetch('/api/admin/orders'+path,{...options,headers:{'Content-Type':'application/json',...(options?.headers||{})}});
   const d=await resp.json();if(!resp.ok)throw Error(d.error||'Възникна грешка при зареждане.');return d;
 }
 function orderItemTable(items){
   const table=el('table','cms-orders-table order-detail-table'),head=el('thead'),tr=el('tr');
   for(const t of ['Продукт','Размер','Брой','Ед. цена','Стойност'])tr.append(el('th','',t));head.append(tr);const body=el('tbody');
   for(const i of items){const row=el('tr'),name=el('div','order-admin-product'),img=el('img');img.src='/assets/images/'+i.image+'.jpg';img.alt='';const copy=el('div');copy.append(el('strong','',i.name),el('small','',i.code));name.append(img,copy);const cell=el('td');cell.append(name);row.append(cell,el('td','',i.size?.replace('/',' × ')||'—'),el('td','',String(i.quantity)),el('td','',orderMoney(i.unitCents)),el('td','',orderMoney(i.unitCents*i.quantity)));body.append(row);}
   table.append(head,body);const wrap=el('div','cms-orders-table-wrap');wrap.append(table);return wrap;
 }
 async function editOrder(id,refresh){
   let data;
   try{data=await orderAPI('/'+encodeURIComponent(id));}catch(e){notice(e.message);return;}
   const order=data;
   const locked=(label,value,type='text')=>{const ctrl=type==='textarea'?textarea(value||''):input(value||'',type);ctrl.disabled=true;return field(label,ctrl);};
   const status=select(orderStatuses,order.status),adminNote=textarea(order.admin_note||''),ship=input(order.shipment_reference||'');
   adminNote.maxLength=2000;ship.maxLength=120;
   const m=modal('Поръчка #'+order.reference,{wide:true,description:'Получена на '+orderDate(order.created_at),saveLabel:'Запази промените',onSave:async()=>{
     await orderAPI('/'+encodeURIComponent(order.id),{method:'PATCH',body:JSON.stringify({status:status.value,adminNote:adminNote.value,shipmentReference:ship.value})});
     notice('Поръчката е обновена.');refresh();
   }});
   const received=section('Данни от клиента',grid(locked('Име и фамилия',order.name),locked('Телефон',order.phone,'tel'),locked('Имейл',order.email,'email'),locked('Начин на получаване',order.delivery_method==='delivery'?'Доставка до адрес':'Вземане от магазин'),locked('Населено място',order.city),locked('Пощенски код',order.postal_code)),locked('Адрес за доставка',order.address),locked('Допълнителни указания',order.notes,'textarea'));
   const total=el('div','order-admin-total');total.append(el('span','','Общо за артикулите'),el('strong','',orderMoney(order.total_cents)));
   m.body.append(section('Поръчани артикули',orderItemTable(order.items),total),received,section('Обработка на поръчката',grid(field('Статус',status),field('Номер на пратка (по желание)',ship)),field('Вътрешна бележка',adminNote,'Вижда се само от администратора.')));
 }
 function renderOrders(content,actions,error){
   const q=input('','search',{placeholder:'Номер, име, телефон, имейл, продукт…'}),status=select([['all','Всички статуси'],...orderStatuses],'placed'),from=input('','date'),to=input('','date');
   const filters=el('div','cms-filters order-filters'),count=el('span','admin-hint'),tableWrap=el('div','cms-orders-table-wrap'),pagination=el('div','cms-orders-pagination');
   filters.append(field('Търсене на поръчка',q),field('Статус',status),field('От дата',from),field('До дата',to),btn('Изчисти',()=>{q.value='';status.value='placed';from.value='';to.value='';page=1;draw();},{sym:'reset'}));
   const subtitle=el('div','cms-orders-subtitle');subtitle.append(count);
   content.append(filters,subtitle,tableWrap,pagination);
   actions.append(btn('Обнови',()=>{draw();},{sym:'reset'}));
   let page=1,seq=0,timer;
   async function draw(){
     const call=++seq;clearTimeout(timer);errorText(error,'');count.textContent='Зареждане…';tableWrap.replaceChildren();pagination.replaceChildren();
     const params=new URLSearchParams({status:status.value,q:q.value.trim(),from:from.value,to:to.value,page:String(page)});
     try{
       const data=await orderAPI('?'+params);if(call!==seq)return;
       const pages=Math.max(1,Math.ceil(data.total/data.pageSize));if(page>pages){page=pages;draw();return;}
       count.textContent=data.total+(data.total===1?' поръчка':' поръчки');
       const table=el('table','cms-orders-table'),thead=el('thead'),headers=el('tr');
       for(const t of ['Номер','Дата','Клиент','Артикули','Обща стойност','Статус','Действие'])headers.append(el('th','',t));thead.append(headers);const body=el('tbody');
       for(const o of data.orders){
         const row=el('tr'),customer=el('td'),ref=el('td'),item=el('td'),state=el('td'),op=el('td');
         ref.append(el('strong','order-admin-ref','#'+o.reference));
         customer.append(el('strong','',o.name),el('small','',o.phone),el('small','',o.email));
         const itemsCount=o.items.reduce((s,i)=>s+i.quantity,0);item.append(el('strong','',itemsCount+(itemsCount===1?' бр.':' бр.')),el('small','',o.delivery_method==='pickup'?'Вземане от магазин':o.city||'Доставка'));
         const badge=el('span','cms-chip order-status-'+o.status,orderLabel(o.status));state.append(badge);
         op.append(btn('Редактирай',()=>editOrder(o.id,draw),{sym:'pencil'}));
         row.append(ref,el('td','',orderDate(o.created_at)),customer,item,el('td','cms-price',orderMoney(o.total_cents)),state,op);body.append(row);
       }
       table.append(thead,body);tableWrap.append(table);
       if(!data.orders.length){const empty=el('div','cms-orders-empty');empty.append(el('strong','',status.value==='placed'?'Няма нови поръчки.':'Няма поръчки по избраните филтри.'),el('p','','Променете филтрите или обновете списъка.'));tableWrap.append(empty);}
       if(data.total>data.pageSize){const prev=btn('Предишна',()=>{page--;draw();}),next=btn('Следваща',()=>{page++;draw();});prev.disabled=page<=1;next.disabled=page>=pages;pagination.append(prev,el('span','',page+' / '+pages),next);}
     }catch(e){if(call!==seq)return;count.textContent='';errorText(error,e.message);if(/достъп/.test(e.message)){const auth=link('Вход в администрацията','/admin/portal/');auth.dataset.publicLink='1';tableWrap.append(auth);}}
   }
   function change(){page=1;draw();}
   q.addEventListener('input',()=>{page=1;clearTimeout(timer);timer=setTimeout(draw,250);});[status,from,to].forEach(x=>x.addEventListener('change',change));draw();
 }
 function renderManager(){
   const root=$('#cms-root');if(!root)return;
   const tabs=[['products','Продукти'],['categories','Категории'],['home','Начална страница'],['promotions','Промоции'],['orders','Поръчки']];
   const active=tabs.some(t=>t[0]===A.params.get('tab'))?A.params.get('tab'):'products';
   const header=el('div','cms-heading'),heading=el('div');heading.append(el('h1','','Управление на сайта'));
   header.append(heading);const nav=el('nav','cms-tabs');nav.setAttribute('aria-label','Раздели за управление');
   tabs.forEach(([id,label])=>{const a=link(label,'/admin/manage/?tab='+id);if(id===active)a.setAttribute('aria-current','page');nav.append(a);});
   const content=el('div','cms-content');root.append(header,nav,content);if(active==='home')content.addEventListener('input',()=>managerDirty=true);
   const titles={products:'Продукти',categories:'Категории',home:'Начална страница',promotions:'Промоции',orders:'Поръчки'};
   const head=el('div','cms-panel-head'),h=el('h2','',titles[active]),actions=el('div','cms-actions');head.append(h,actions);content.append(head);
   const error=el('p','admin-error');error.role='alert';error.hidden=true;content.append(error);
   function perform(fn,msg){try{fn();managerDirty=false;reload(msg);}catch(e){errorText(error,e.message);}}
   const categoryName=id=>A.allCategories().find(c=>c.id===id)?.name||'Без категория';
   const statuses={active:'Активна',scheduled:'Планирана',expired:'Изтекла',none:'Без намаление'};

   const chip=(label,kind='')=>el('span','cms-chip '+kind,label);
   const empty=label=>el('p','cms-empty',label);
   function rowIdentity(item,subtitle,url){const w=el('div','cms-identity'),img=el('img'),t=el('div');img.src=A.source(item.image);img.alt='';img.loading='lazy';const title=url?link(item.name,url):el('strong','',item.name);t.append(title,el('small','',subtitle));w.append(img,t);return w;}
   function archiveProduct(p){(async()=>{if(!await confirmDialog(p.archived?'Възстановяване на продукт':'Архивиране на продукт',p.archived?'Продуктът отново ще се показва в каталога.':'Продуктът ще бъде скрит от административния каталог, търсенето и началната страница. Данните му се запазват.',p.archived?'Възстанови':'Архивирай',!p.archived))return;perform(()=>A.commit(s=>s.products[p.id]={...p,archived:!p.archived},(p.archived?'Възстановен продукт: ':'Архивиран продукт: ')+p.name),'Промяната е запазена.');})();}
   if(active==='orders'){renderOrders(content,actions,error);return;}
   if(active==='products'){
     actions.append(btn('Нов продукт',()=>productEdit(null,'create'),{sym:'plus',kind:'primary'}));
     const search=input('','search',{placeholder:'Име или продуктов код…'}),filter=select([['active','Активни'],['archived','Архивирани'],['all','Всички']],'active'),tools=el('div','cms-filters'),count=el('span','admin-hint'),list=el('div','cms-list');
     tools.append(field('Търсене на продукт',search),field('Състояние',filter),count);content.append(tools,list);
     function draw(){const q=search.value.toLocaleLowerCase('bg').trim(),items=A.allProducts().filter(p=>(filter.value==='all'||p.archived===(filter.value==='archived'))&&(p.name+' '+p.code).toLocaleLowerCase('bg').includes(q));count.textContent=items.length+' продукта';list.replaceChildren();if(!items.length)list.append(empty('Няма продукти, отговарящи на филтрите.'));
       for(const p of items){const row=el('div','cms-row product-row'),info=rowIdentity(p,p.code+' · '+(p.memberships.map(categoryName).join(', ')||'Без категория'),p.archived?null:A.productRoute(p.id)),prices=p.variants.length?p.variants.map(v=>A.calculate(v)):[A.calculate(p)],price=el('strong','cms-price',(p.variants.length?'от ':'')+money(Math.min(...prices.map(v=>v.price)))),ops=el('div','cms-actions');ops.append(btn('Редактирай',()=>productEdit(p.id),{sym:'pencil'}),btn('Дублирай',()=>productEdit(p.id,'duplicate')),btn(p.archived?'Възстанови':'Архивирай',()=>archiveProduct(p),{kind:p.archived?'':'danger'}));row.append(info,price,chip(p.archived?'Архивиран':'Активен',p.archived?'neutral':'good'),ops);list.append(row);}
     }search.addEventListener('input',draw);filter.addEventListener('change',draw);draw();
   }
   if(active==='categories'){
     actions.append(btn('Нова категория',()=>categoryEdit(null,'create'),{sym:'plus',kind:'primary'}));
     content.append(el('p','admin-hint','Подредбата определя менюто и списъка с категории. Първите шест активни категории се показват в навигацията и на началната страница.'));
     const list=el('div','cms-list');content.append(list);const all=A.allCategories(),activeCats=all.filter(c=>!c.archived);
     function move(id,delta){const ids=all.map(c=>c.id),visible=activeCats.map(c=>c.id),index=visible.indexOf(id),other=visible[index+delta];if(!other)return;const a=ids.indexOf(id),b=ids.indexOf(other);[ids[a],ids[b]]=[ids[b],ids[a]];perform(()=>A.commit(s=>s.categoryOrder=ids,'Променена подредба на категориите'),'Подредбата е запазена.');}
     for(const c of [...activeCats,...all.filter(c=>c.archived)]){const row=el('div','cms-row category-row'),i=activeCats.indexOf(c),moves=el('div','cms-actions'),ops=el('div','cms-actions'),up=btn('Премести '+c.name+' нагоре',()=>move(c.id,-1),{sym:'up',iconOnly:true}),down=btn('Премести '+c.name+' надолу',()=>move(c.id,1),{sym:'down',iconOnly:true});
       up.disabled=c.archived||i===0;down.disabled=c.archived||i===activeCats.length-1;moves.append(up,down);
       ops.append(btn('Редактирай',()=>categoryEdit(c.id),{sym:'pencil'}),btn(c.archived?'Възстанови':'Архивирай',async()=>{if(await confirmDialog(c.archived?'Възстановяване на категория':'Архивиране на категория',c.archived?'Категорията отново ще присъства в менюто.':'Категорията ще бъде премахната от навигацията. Продуктите и връзките им с категорията се запазват.',c.archived?'Възстанови':'Архивирай',!c.archived))perform(()=>A.commit(s=>s.categories[c.id]={...c,archived:!c.archived},(c.archived?'Възстановена категория: ':'Архивирана категория: ')+c.name),'Категорията е обновена.');},{kind:c.archived?'':'danger'}));
       const count=A.allProducts().filter(p=>!p.archived&&p.memberships.includes(c.id)).length;row.append(moves,rowIdentity(c,'/'+c.slug+' · '+count+(count===1?' активен продукт':' активни продукта'),c.archived?null:A.categoryRoute(c.id)),chip(c.archived?'Архивирана':'Активна',c.archived?'neutral':'good'),ops);list.append(row);
     }
   }
   if(active==='home'){
     const home=JSON.parse(JSON.stringify(A.state.home)),labels={hero:'Основен банер',services:'Услуги',categories:'Категории',offers:'Специални предложения',guides:'Информация и предимства',popular:'Популярни продукти',stores:'Магазини'};
     const saveHome=()=>perform(()=>A.commit(s=>s.home=home,'Настройки на началната страница'),'Началната страница е запазена.');
     actions.append(btn('Отказ',()=>{managerDirty=false;location.reload();}),btn('Запази подредбата',saveHome,{sym:'check',kind:'primary'}));
     const panels=el('div','cms-home-panels'),sectionList=el('div','cms-list');content.append(el('p','admin-hint','Премествайте секциите, скривайте ги или подбирайте продуктите във витрините. Натиснете „Запази подредбата“, за да приложите промените.'),panels);
     const sectionPanel=el('section','cms-subpanel');sectionPanel.append(el('h3','','Секции на началната страница'),sectionList);panels.append(sectionPanel);
     function orderButtons(arr,index,draw){const group=el('div','cms-actions'),up=btn('Премести нагоре',()=>{[arr[index-1],arr[index]]=[arr[index],arr[index-1]];managerDirty=true;draw();},{sym:'up',iconOnly:true}),down=btn('Премести надолу',()=>{[arr[index+1],arr[index]]=[arr[index],arr[index+1]];managerDirty=true;draw();},{sym:'down',iconOnly:true});up.disabled=index===0;down.disabled=index===arr.length-1;group.append(up,down);return group;}
     function drawSections(){sectionList.replaceChildren();home.sections.forEach((id,i)=>{const row=el('div','cms-row home-row'),visibility=check('Видима',!home.hidden.includes(id));visibility.x.addEventListener('change',()=>{home.hidden=visibility.x.checked?home.hidden.filter(k=>k!==id):[...home.hidden,id];});row.append(orderButtons(home.sections,i,drawSections),el('strong','',labels[id]||id),visibility.w);sectionList.append(row);});}drawSections();
     for(const [key,title] of [['featured','Специални предложения'],['popular','Популярни продукти']]){const panel=el('section','cms-subpanel'),list=el('div','cms-list'),picker=el('div','cms-add-row');panel.append(el('h3','',title),list,picker);panels.append(panel);
       function draw(){list.replaceChildren();picker.replaceChildren();const arr=home[key];if(!arr.length)list.append(empty('Няма избрани продукти.'));arr.forEach((id,i)=>{const p=A.allProducts().find(p=>p.id===id);if(!p)return;const row=el('div','cms-row selection-row');row.append(orderButtons(arr,i,draw),rowIdentity(p,p.archived?'Архивиран · няма да се показва':p.code),btn('Премахни '+p.name,()=>{arr.splice(i,1);managerDirty=true;draw();},{sym:'trash',iconOnly:true,kind:'danger'}));list.append(row);});const available=A.allProducts().filter(p=>!p.archived&&!arr.includes(p.id)),sel=select([['','Изберете продукт'],...available.map(p=>[p.id,p.name])],'');sel.setAttribute('aria-label','Добавяне на продукт в '+title);sel.className='admin-control';picker.append(sel,btn('Добави',()=>{if(sel.value){arr.push(sel.value);managerDirty=true;draw();}},{sym:'plus'}));}draw();
     }
   }
   if(active==='promotions'){
     const filter=select([['all','Всички продукти'],['active','Активни'],['scheduled','Планирани'],['expired','Изтекли'],['none','Без намаление']],'all'),search=input('','search',{placeholder:'Име или код…'}),filters=el('div','cms-filters'),list=el('div','cms-list');filters.append(field('Търсене',search),field('Състояние на промоцията',filter));content.append(el('p','admin-hint','Промоциите се изчисляват по календарната дата в София. Началната и крайната дата са включени; при варианти всеки размер има отделна промоция.'),filters,list);
     function draw(){list.replaceChildren();const q=search.value.toLocaleLowerCase('bg').trim();for(const p of A.allProducts().filter(p=>!p.archived&&(p.name+' '+p.code).toLocaleLowerCase('bg').includes(q))){const rules=p.variants.length?p.variants:[p];const matching=rules.filter(v=>filter.value==='all'||A.status(v)===filter.value);if(!matching.length)continue;const row=el('div','cms-row promotion-row'),details=el('div','cms-promotion-rules');for(const v of matching){const status=A.status(v),line=el('div','cms-rule'),range=[v.start||'Веднага',v.end||'Без краен срок'].join(' – ');line.append(el('span','',v.size||'Основна цена'),chip(statuses[status],status==='active'?'good':status==='scheduled'?'pending':'neutral'),el('small','',status==='none'?'—':(v.kind==='amount'?money(v.value):v.value+'%')+' · '+range));details.append(line);}row.append(rowIdentity(p,p.code,A.productRoute(p.id)),details,btn('Настрой промоция',()=>productEdit(p.id,'edit',p.variants.length?'variants':'pricing'),{sym:'pencil'}));list.append(row);}if(!list.children.length)list.append(empty('Няма съвпадащи промоции.'));}
     search.addEventListener('input',draw);filter.addEventListener('change',draw);draw();
   }

 }

 let managerDirty=false;
 const template=document.body.dataset.template;
 toolbar();
 document.title='Админ · '+document.title;
 categoryCards();
 const nav=$('.layout-024');if(template==='manage')$$('[data-category]').forEach(a=>{a.classList.remove('nav-active');a.removeAttribute('aria-current');});
 if(nav){const promo=$('[data-category=offers]',nav);let active=$('.nav-active',nav)?.dataset.category;
   if(template==='category'&&!A.params.has('q'))active=A.params.get('category')||'mattresses';
   if(template==='product')active=D.products.find(p=>p.id===(A.params.get('product')||'pocket'))?.category;
   if(template==='manage')active=undefined;
   $$('[data-category]',nav).forEach(a=>{a.classList.remove('nav-active');a.removeAttribute('aria-current');});
   $$('[data-category]',nav).filter(a=>!['home','all','offers'].includes(a.dataset.category)).forEach(a=>a.remove());
   const visible=A.allCategories().filter(c=>!c.archived).slice(0,6);
   for(const c of visible){const a=el('a','link-025',c.name);a.dataset.category=c.id;a.href=A.categoryRoute(c.id);
     nav.insertBefore(a,promo);}
   if(active){const target=$$('[data-category]',nav).find(a=>a.dataset.category===active)||$('[data-category=all]',nav);target?.classList.add('nav-active');target?.setAttribute('aria-current',template==='product'||target.dataset.category!==active?'location':'page');}
 }
 // Preserve saved legacy text on both shared and grouped surfaces.
 const brandName=$('.demo-logo-name'),brandTagline=$('.demo-logo-caption');bindSharedText(brandName,'brandName');bindSharedText(brandTagline,'brandTagline');
 if(A.state.texts['shared.brandName']){const brand=sharedValue('brandName');document.title=document.title.replace(/Домора/i,brand);$('.link-008')?.setAttribute('aria-label',brand+' – начало');$('.demo-logo')?.setAttribute('aria-label',brand+', '+(brandTagline?.textContent||''));}
 const shared=bindShared();
 const contact=$('.storefront-contact');if(contact)group(stretched(contact),'Заглавна част',[sharedField('brandName'),sharedField('brandTagline'),sharedField('phone')]);
 group($('footer .layout-087'),'Контакти',[sharedField('company'),sharedField('address'),sharedField('phone'),sharedField('email')]);
 if(template==='index'||template==='mobile'){
   bindHome();
   const names=A.homeDefaults.sections,sections=$$('main > section');const map=Object.fromEntries(names.map((k,i)=>[k,sections[i]]));for(const k of A.state.home.sections){if(map[k]){map[k].hidden=A.state.home.hidden.includes(k);map[k].parentElement.append(map[k]);}}
 }
 if(template==='categories')bindText($('main h1'),'categories.heading','Заглавие на страницата');
 if(template==='product'&&$('#product-title')){
   $$('main .section-157 h2,main #related-section h2').forEach((h,i)=>bindText(h,'product.section.'+i,'Заглавие на секция'));
   bindSharedText($('#product-delivery'),'product.delivery');
 }
 if(['about','stores','delivery','payments','installments','returns','terms','privacy'].includes(template))bindInfo(shared);
 const search=$('#store-search');if(search?.form)search.form.action='/admin/category/';
 if(template==='manage')renderManager();
 rewriteLinks();
 const observer=new MutationObserver(records=>{for(const r of records){if(!r.addedNodes.length)continue;if(r.target instanceof Element&&r.target.closest('#catalog-grid'))rewriteLinks(r.target);}});
 const gridRoot=$('#catalog-grid');if(gridRoot)observer.observe(gridRoot,{childList:true,subtree:true});
 // Home layout fields are transient until the explicit save action.
 document.addEventListener('click',async e=>{const a=e.target.closest('a[href]');if(!a||a.closest('dialog')||a.dataset.publicLink)return;
   if(managerDirty&&a.href!==location.href){e.preventDefault();if(await confirmDialog('Незапазени промени','Преминаването към друга страница ще отхвърли незапазените промени.','Продължи',true)){managerDirty=false;location.href=a.href;}}
 },true);
 try{const feedback=JSON.parse(sessionStorage.getItem('domora-admin-feedback')||'null');if(feedback){sessionStorage.removeItem('domora-admin-feedback');requestAnimationFrame(()=>{window.scrollTo(0,feedback.scroll||0);notice(feedback.message);});}}catch{}
})();
