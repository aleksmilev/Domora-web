(() => {
  'use strict';
  const {categories, products, imageDimensions, categoryDescriptions} = window.DOMORA;
  const $ = (selector, root = document) => root.querySelector(selector);
  const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];
  const admin=window.DOMORA_ADMIN;
  const params = admin?.params || new URLSearchParams(location.search);
  const standardSizes = ['82/190','90/200','120/200','140/200','160/200','180/200'];
  const filterSizes=admin?[...new Set([...standardSizes,...products.flatMap(p=>p.sizes||[])])]:standardSizes;
  const inCategory=(p,c)=>admin?admin.membership(p,c):p.category===c;
  const orderFor=(p,size)=>admin?admin.stock(p,size):p.order;
  const badgeText=v=>admin?admin.badge(v):'−'+discount(v)+'%';
  const imageSrc=image=>admin?admin.source(image):'assets/images/'+image+'.jpg';
  const currency = new Intl.NumberFormat('bg-BG',{style:'currency',currency:'EUR'});
  const money = n => currency.format(n);
  const countText = n => n === 1 ? '1 продукт' : n + ' продукта';
  const categoryUrl = category => admin?admin.categoryRoute(category):category === 'mattresses' ? 'category.html' : 'category.html?category=' + encodeURIComponent(category);
  const productUrl = (p, size) => {
    if(admin)return admin.productRoute(p,size);
    const query = new URLSearchParams();
    if (p.id !== 'pocket') query.set('product',p.id);
    if (size) query.set('size',size);
    return 'product.html' + (query.size?'?'+query.toString():'');
  };
  const make = (tag, cls, text) => {
    const el = document.createElement(tag);
    if (cls) el.className = cls;
    if (text !== undefined) el.textContent = text;
    return el;
  };
  const priceFor = (p, size) => {
    if(admin&&p.adminModel)return admin.price(p,size);
    if (p.sizePrices?.[size]) {
      const old = p.sizePrices[size];
      return {old,price:Math.round(old*75)/100};
    }
    const index = standardSizes.indexOf(size);
    const factor = p.sizes && index>=0 ? [1,1.08,1.24,1.37,1.48,1.65][index] : 1;
    return {price:Math.round(p.price*factor*100)/100,old:p.old?Math.round(p.old*factor*100)/100:null};
  };
  const defaultSize = p => p.id==='pocket' && (!admin||p.sizes?.includes('160/200')) ? '160/200' : p.sizes?.[0] || null;
  const discount = ({price,old}) => old ? Math.round((1-price/old)*100) : 0;
  function offerFor(p, sizes = [], min = null, max = null, fixed = null, stock = [], saleOnly = false) {
    const choices = p.sizes ? fixed && p.sizes.includes(fixed) ? [fixed] : sizes.length ? p.sizes.filter(s=>sizes.includes(s)) : p.sizes : [null];
    const variants = choices.filter(size=>!admin||!stock.length||stock.includes(orderFor(p,size)?'st1':'st0')).map(size=>({size,...priceFor(p,size)}))
      .filter(v=>(!saleOnly||v.old)&&(min===null||v.price>=min)&&(max===null||v.price<=max))
      .sort((a,b)=>a.price-b.price);
    const v=variants[0];
    return v ? {...v,from:!!p.sizes && !fixed && !sizes.length && min===null && max===null} : null;
  }
  function markActive(key, currentPage=true) {
    if(!admin&&key&&!$$('[data-category]').some(a=>a.dataset.category===key)){key='all';currentPage=false;}
    $$('[data-category]').forEach(a=>{
      const active=a.dataset.category===key;
      a.classList.toggle('nav-active',active);
      if(active) a.setAttribute('aria-current',currentPage?'page':'location'); else a.removeAttribute('aria-current');
    });
  }

  // Shared header: short search label, mobile menu, keyboard and empty-query recovery.
  const menu=$('.menu-toggle'), nav=$('#storefront-nav');
  if(menu&&nav){
    const showMenu = open => {
      menu.setAttribute('aria-expanded',String(open));
      menu.setAttribute('aria-label',open?'Затвори менюто':'Отвори менюто');
      nav.classList.toggle('is-open',open);
    };
    menu.addEventListener('click',()=>showMenu(menu.getAttribute('aria-expanded')!=='true'));
    document.addEventListener('keydown',e=>{
      if(e.key==='Escape'&&menu.getAttribute('aria-expanded')==='true'){showMenu(false);menu.focus();}
    });
    document.addEventListener('click',e=>{
      if(menu.getAttribute('aria-expanded')==='true'&&!nav.contains(e.target)&&!menu.contains(e.target))showMenu(false);
    });
    nav.addEventListener('click',e=>{if(e.target.closest('a'))showMenu(false);});
  }
  const search=$('#store-search');
  if(search){
    if(params.has('q'))search.value=params.get('q');
    search.form.addEventListener('submit',e=>{
      search.value=search.value.trim();
      if(!search.value){e.preventDefault();location.href=admin?'/admin/categories/':'categories.html';}
    });
  }

  // A single, consistent product card. One keyboard tab stop instead of three identical links.
  function buildCard(p, offer=offerFor(p), eager=false) {
    const card=make('article','card-057 catalogue-card'), link=make('a','product-card-link');
    link.href=productUrl(p,offer.size);
    if(admin)card.dataset.productId=p.id;
    const photo=make('div','layout-058'), slot=make('div','layout-051 photo-slot'+(p.id==='pocket'?' isolated-photo':''));
    const img=make('img'); img.src=imageSrc(p.image);img.alt=admin?p.adminModel?.alt||'':'';img.decoding='async';img.loading=eager?'eager':'lazy';
    const dim=imageDimensions[p.image];if(dim){img.width=dim[0];img.height=dim[1];}
    slot.append(img);photo.append(slot);
    if(offer.old){const sale=make('span','text-059',badgeText(offer));sale.setAttribute('aria-label',admin?'Намаление '+badgeText(offer):'Намаление '+discount(offer)+' процента');photo.append(sale);}
    const body=make('div','product-card-body');
    const title=make($('#catalog-grid')?'h2':'h3','product-card-name',p.name);
    const meta=make('p','product-card-meta',p.sizes?(offer.from?p.info:'Размер '+offer.size.replace('/',' × ')+' см'):p.info);
    const order=orderFor(p,offer.size);const stock=make('p','product-card-stock'+(order?' on-order':''),order?'По поръчка':'В наличност');
    const prices=make('div','product-card-price');
    if(offer.from)prices.append(make('span','price-prefix','от'));
    prices.append(make('span','card-price'+(offer.old?' sale-price':''),money(offer.price)));
    if(offer.old)prices.append(make('s','card-old-price',money(offer.old)));
    const action=make('span','product-card-action',p.sizes?'Виж размерите':'Виж продукта');
    body.append(title,meta,stock,prices,action);link.append(photo,body);card.append(link);
    return card;
  }
  const featured=$('#home-offers'), popular=$('#home-mattresses');
  if(featured){
    featured.replaceChildren(...(admin?admin.state.home.featured:['pocket','storage-bed','corner-sofa','sliding-wardrobe']).map(id=>products.find(p=>p.id===id)).filter(Boolean).map(p=>buildCard(p,p.id==='pocket'?offerFor(p,[],null,null,'160/200'):offerFor(p))));
    popular.replaceChildren(...(admin?admin.state.home.popular:['bonnell','cold-foam','coconut','topper']).map(id=>products.find(p=>p.id===id)).filter(Boolean).map(p=>buildCard(p)));
    markActive('home');
  }
  if($('#pg-directory')){
    markActive('all');
    $$('.directory-card').forEach((a,i)=>{
      const key=Object.keys(categories)[i];
      if(!key)return;
      const count=$('small',a);if(count)count.textContent=countText(products.filter(p=>inCategory(p,key)).length);
    });
  }

  // Search supports common Bulgarian terms, product codes, and different dimension notations.
  function normalize(s) {
    return String(s||'').toLocaleLowerCase('bg').normalize('NFKC').replace(/(\d{2,3})\s*[xх×*\/\-]\s*(\d{2,3})/g,'$1/$2').replace(/[^\p{L}\p{N}\s/.-]/gu,' ').replace(/\s+/g,' ').trim();
  }
  const synonyms={
    'канапе':['диван'],'канапета':['диван'],'дивани':['диван'],'софа':['диван'],'секции':['гардероб'],
    'матраци':['матрак','топ матрак'],'топер':['топ матрак'],'топери':['топ матрак'],
    'спални':['спалня','спални комплекти','легло'],'спалня':['спални комплекти','легло'],
    'легла':['легло'],'гардероби':['гардероб'],'кухненски':['кухня','кухни'],'кухни':['кухня'],
    'столове':['стол','стола'],'трапезария':['трапезна','трапезни','маси'],
    'възглавници':['възглавница'],'протектори':['протектор'],'детски':['детска'],
    'пружинен':['пружини'],'мемори':['мемори пяна'],'латексов':['латекс']
  };
  const typoDistance=(a,b)=>{
    if(Math.abs(a.length-b.length)>1)return false;
    let i=0,j=0,errors=0;
    while(i<a.length&&j<b.length){if(a[i]===b[j]){i++;j++;continue;}if(++errors>1)return false;if(a.length>b.length)i++;else if(b.length>a.length)j++;else {i++;j++;}}
    return errors+(a.length-i)+(b.length-j)<=1;
  };
  const searchable=p=>normalize([p.name,p.info,p.description,p.code,categories[p.category],...(p.sizes||[]),...Object.values(p.specs||{})].join(' '));
  const terms=q=>normalize(q).split(' ').filter(Boolean);
  function searchMatches(p,q,allowTypo=false) {
    const text=searchable(p),words=text.split(' '), exactCode=normalize(p.code);
    if(normalize(q)===exactCode)return true;
    return terms(q).every(token=>[token,...(synonyms[token]||[])].some(term=>text.includes(term))||
      (allowTypo&&token.length>=5&&words.some(w=>w.length>=5&&typoDistance(token,w))));
  }
  const matchSearch=q=>{
    const exact=products.filter(p=>searchMatches(p,q));
    return exact.length?{items:exact,approx:false}:{items:products.filter(p=>searchMatches(p,q,true)),approx:true};
  };

  const grid=$('#catalog-grid');
  if(grid){
    const q=(params.get('q')||'').trim();
    let group=params.get('category')||(admin?Object.keys(categories)[0]:'mattresses');
    if(!Object.hasOwn(categories,group)&&group!=='offers')group='unknown';
    const match=q?matchSearch(q):null;
    const base=q?match.items:products.filter(p=>group==='offers'?!!p.old&&(!params.get('group')||inCategory(p,params.get('group'))):inCategory(p,group));
    const title=q?'Резултати за „'+q+'“':group==='offers'?(params.get('group')==='mattresses'?'Намалени матраци':'Промоции'):group==='unknown'?'Категорията не е намерена':categories[group];
    $('#catalog-title').textContent=title;$('#category-crumb').textContent=q?'Търсене':title;document.title=title+' – Домора';
    if(!q)markActive(group);
    const filters=$('#catalog-filters'), filterToggle=$('.mobile-filter-toggle'), sort=$('#srt'), chips=$('#active-filters');
    const useMattress = base.length>0&&base.every(p=>inCategory(p,'mattresses'));
    const useFilters=base.length>0;
    filters.hidden=!useFilters;filterToggle.hidden=!useFilters;
    $$('.mattress-filter',filters).forEach(fs=>fs.hidden=!useMattress);
    if(admin&&useMattress){const fs=$('.size-filter',filters);filterSizes.slice(standardSizes.length).forEach((size,i)=>{const label=make('label','label-109'),input=make('input','input-110');input.type='checkbox';input.id='sz'+(standardSizes.length+i);label.append(input,make('span','',size));fs.append(label);});}
    const sizeQuery=q?filterSizes.filter(s=>normalize(q).includes(s)):[];
    if(sizeQuery.length) $('.size-filter',filters).hidden=true;
    const mapping={sz:'size',ty:'type',fm:'firmness',ht:'height',st:'stock'};
    const groups=useMattress?Object.keys(mapping).filter(key=>key!=='sz'||!sizeQuery.length):['st'];
    const controls=$$('input[type="checkbox"]',filters).filter(c=>groups.includes(c.id.slice(0,2)));
    function valueOf(el){return el.id.startsWith('sz')?filterSizes[Number(el.id.slice(2))]:el.id;}
    const fieldIds={min:'#pmin', max:'#pmax'};
    const parsePrice=v=>v.trim()===''?null:Number(v.trim().replace(',','.'));
    function restore(){
      controls.forEach(c=>c.checked=params.get(mapping[c.id.slice(0,2)])?.split(',').includes(valueOf(c))||false);
      $('#pmin').value=params.get('min')||'';$('#pmax').value=params.get('max')||'';
      const n=Number(params.get('sort')||0); sort.selectedIndex=Number.isInteger(n)&&n>=0&&n<=3?n:0;
    }
    function readState(){
      const state={sz:[],ty:[],fm:[],ht:[],st:[],min:parsePrice($('#pmin').value),max:parsePrice($('#pmax').value),sort:sort.selectedIndex};
      controls.filter(c=>c.checked).forEach(c=>state[c.id.slice(0,2)].push(valueOf(c)));
      return state;
    }
    function valid(s){return [s.min,s.max].every(n=>n===null||Number.isFinite(n)&&n>=0)&&(s.min===null||s.max===null||s.min<=s.max);}
    function selectedSizes(state){return sizeQuery.length?sizeQuery:state.sz;}
    function offers(state){
      return base.filter(p=>(!state.ty.length||state.ty.includes(p.type))&&(!state.fm.length||state.fm.includes(p.firmness))&&(!state.ht.length||state.ht.includes(p.height))&&(admin||!state.st.length||state.st.includes(p.order?'st1':'st0')))
        .map(p=>({p,offer:offerFor(p,selectedSizes(state),state.min,state.max,null,state.st,!!admin&&!q&&group==='offers')})).filter(x=>x.offer);
    }
    let applied;
    function writeUrl(){
      const url=new URL(location.href);
      Object.entries(mapping).forEach(([key,param])=>applied[key].length?url.searchParams.set(param,applied[key].join(',')):url.searchParams.delete(param));
      for(const field of ['min','max'])applied[field]!==null?url.searchParams.set(field,String(applied[field])):url.searchParams.delete(field);
      applied.sort?url.searchParams.set('sort',String(applied.sort)):url.searchParams.delete('sort');
      history.replaceState(null,'',url);
    }
    function setControls(state){
      controls.forEach(c=>c.checked=state[c.id.slice(0,2)].includes(valueOf(c)));
      $('#pmin').value=state.min??'';$('#pmax').value=state.max??'';sort.selectedIndex=state.sort;
    }
    function reset(){
      const state={sz:[],ty:[],fm:[],ht:[],st:[],min:null,max:null,sort:applied?.sort||0};
      setControls(state);apply();
    }
    function clearError(){
      $('#filter-error').hidden=true;
      Object.values(fieldIds).forEach(id=>$(id).removeAttribute('aria-invalid'));
    }
    function setError(){
      const el=$('#filter-error');
      el.textContent='Въведете валидни неотрицателни цени. Минималната цена не може да надвишава максималната.';
      el.hidden=false;
      Object.values(fieldIds).forEach(id=>$(id).setAttribute('aria-invalid','true'));
    }
    function focusAfterChip(){ ($('#active-filters button')||sort).focus(); }
    function showChips(){
      chips.replaceChildren();
      function chip(label,fn){
        const b=make('button','filter-chip',label+' ×');b.type='button';b.setAttribute('aria-label','Премахни филтъра: '+label);b.addEventListener('click',fn);chips.append(b);
      }
      controls.filter(c=>applied[c.id.slice(0,2)].includes(valueOf(c))).forEach(c=>{
        const key=c.id.slice(0,2),label=$('span',c.parentElement).textContent, value=valueOf(c);
        chip(label,()=>{applied[key]=applied[key].filter(x=>x!==value);setControls(applied);apply();focusAfterChip();});
      });
      if(applied.min!==null||applied.max!==null){
        chip((applied.min!==null?money(applied.min):'0 €')+' – '+(applied.max!==null?money(applied.max):'без максимум'),()=>{applied.min=null;applied.max=null;setControls(applied);apply();focusAfterChip();});
      }
      if(chips.children.length){
        const resetButton=make('button','clear-filters-link','Изчисти всички');resetButton.type='button';resetButton.addEventListener('click',()=>{reset();focusAfterChip();});chips.append(resetButton);chips.hidden=false;
      }else chips.hidden=true;
      const n=Object.keys(mapping).reduce((total,k)=>total+applied[k].length,0)+(applied.min!==null||applied.max!==null?1:0);
      filterToggle.textContent='Филтри'+(n?' ('+n+')':'');
    }
    function updateFacetCounts(state){
      controls.forEach(c=>{
        const key=c.id.slice(0,2), value=valueOf(c);
        const n=offers({...state,[key]:[value]}).length;
        let counter=$('.facet-count',c.parentElement);
        if(!counter){counter=make('span','facet-count');counter.id='facet-count-'+c.id;c.setAttribute('aria-label',$('span',c.parentElement).textContent);c.setAttribute('aria-describedby',counter.id);c.parentElement.append(counter);}
        counter.textContent=String(n);counter.setAttribute('aria-label',countText(n));
        c.disabled=n===0&&!c.checked&&!state[key].includes(value);
      });
    }
    function emptyState(){
      const empty=make('div','catalog-empty'), heading=make('h2','',q?'Няма съвпадения за това търсене':'Няма продукти, отговарящи на избора');
      const p=make('p','',q?'Опитайте по-кратко търсене или потърсете по вид продукт.':group==='unknown'?'Изберете друга категория.':'Променете или премахнете някой от филтрите.');
      const paths=make('div','empty-actions');empty.append(heading,p,paths);
      if(useFilters&&base.length){
        const btn=make('button','button-116','Изчисти филтрите');btn.addEventListener('click',reset);paths.append(btn);
      }
      if(q){
        const suggestions=[...new Set(terms(q).filter(t=>t.length>=3&&!/^\d/.test(t)).filter(t=>matchSearch(t).items.length))].slice(0,3);
        suggestions.forEach(t=>{const a=make('a','link-072','Потърси „'+t+'“');a.href='category.html?q='+encodeURIComponent(t);paths.append(a);});
      }
      const all=make('a','link-084','Всички категории');all.href='categories.html';paths.append(all);
      if(q){const guide=make('p','empty-hint','Например: диван, матрак 160/200, гардероб.');empty.append(guide);}
      return empty;
    }
    function render(){
      const items=offers(applied);
      if(applied.sort===1)items.sort((a,b)=>a.offer.price-b.offer.price);
      if(applied.sort===2)items.sort((a,b)=>b.offer.price-a.offer.price);
      if(applied.sort===3)items.sort((a,b)=>discount(b.offer)-discount(a.offer));
      grid.replaceChildren();
      $('#catalog-count').textContent=countText(items.length);
      const sizes=selectedSizes(applied);
      $('#catalog-context').textContent=sizes.length?'Размер: '+sizes.join(', ')+' см':q?(match.approx&&base.length?'Близки съвпадения':'Резултати от каталога'):group==='offers'?'Намалени модели с текуща и предишна цена':'Цени в евро с ДДС';
      if(items.length)items.forEach((x,i)=>grid.append(buildCard(x.p,x.offer,i<3)));
      else grid.append(emptyState());
      grid.setAttribute('aria-busy','false');
      showChips();updateFacetCounts(applied);
    }
    function apply(){
      const s=readState();
      if(!valid(s)){setError();return false;}
      clearError();applied=s;writeUrl();render();return true;
    }
    function showFilters(open){
      filterToggle.setAttribute('aria-expanded',String(open));filters.classList.toggle('filters-open',open);
    }
    filterToggle.addEventListener('click',()=>showFilters(filterToggle.getAttribute('aria-expanded')!=='true'));
    $('.button-116',filters).addEventListener('click',()=>{
      if(apply()&&filterToggle.getAttribute('aria-expanded')==='true'){showFilters(false);filterToggle.focus();}
    });
    $('.button-117',filters).addEventListener('click',reset);
    [$('#pmin'),$('#pmax')].forEach(el=>el.addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();apply();}}));
    controls.forEach(c=>c.addEventListener('change',()=>{const draft=readState();if(valid(draft))updateFacetCounts(draft);}));
    sort.addEventListener('change',()=>{applied.sort=sort.selectedIndex;writeUrl();render();});
    restore();applied=readState();
    if(!valid(applied)){applied.min=null;applied.max=null;setControls(applied);}
    render();
  }

  if($('#product-title')){
    const requested=params.get('product'), p=requested?products.find(p=>p.id===requested):products[0];
    if(!p){
      document.title='Продуктът не е намерен – Домора';
      $('main').innerHTML='<nav class="nav-100"><a class="link-006" href="index.html">Начало</a></nav><div class="catalog-empty"><h1>Продуктът не е намерен</h1><p>Разгледайте останалите модели или опитайте с търсене.</p><a class="link-084" href="categories.html">Всички категории</a></div>';
      return;
    }
    markActive(p.category,false);
    let size=p.sizes?.includes(params.get('size'))?params.get('size'):defaultSize(p);
    document.title=p.name+' – Домора';$('meta[name="description"]').content=p.description;
    $('#product-title').textContent=p.name;$('#product-crumb').textContent=p.name;
    $('#product-cat').textContent=admin&&!p.category?'Без категория':categories[p.category];$('#product-cat').href=admin&&!p.category?'/admin/categories/':categoryUrl(p.category);
    $('#product-code').textContent='Код: '+p.code;
    $('#product-stock').textContent=p.order?'По поръчка · 10–15 дни':'В наличност';
    $('#product-stock').classList.toggle('stock-order',!!p.order);
    $('#product-firmness').hidden=true;
    $('#product-sizes').hidden=!p.sizes;
    $('#product-desc').textContent=p.description;
    $('#product-desc2').textContent='Характеристиките и снимките са примерни. За точни размери, материали и наличност проверете информацията в магазина.';
    $('#product-specs').replaceChildren();
    function drawSpecs(){
      $('#product-specs').replaceChildren();
      const specs={...p.specs};
      if(size)specs['Избран размер']=size.replace('/',' × ')+' см';
      for(const [label,value] of Object.entries(specs)){
        const tr=make('tr'), th=make('th','',label), td=make('td','',value);
        th.scope='row';tr.append(th,td);$('#product-specs').append(tr);
      }
    }
    const photo=$('#product-image img');
    function setImage(image,alt){
      photo.src=imageSrc(image);photo.alt=alt;
      const dims=imageDimensions[image];if(dims){photo.width=dims[0];photo.height=dims[1];}
      $('#product-image').classList.toggle('isolated-photo',image==='mattress');
    }
    setImage(p.image,admin?p.adminModel?.alt||'Илюстрация: '+p.name:'Илюстрация: '+p.name);
    const thumbs=$('#product-thumbs');
    if(admin&&p.adminModel){
      const gallery=[{image:p.image,alt:p.adminModel.alt},...p.adminModel.gallery];
      thumbs.replaceChildren();thumbs.hidden=gallery.length<2;
      gallery.forEach((g,i)=>{const btn=make('button','thumbnail-control'),wrap=make('div',i?'layout-134':'layout-132'),slot=make('div','layout-133 photo-slot'),img=make('img');btn.type='button';btn.setAttribute('aria-label','Изображение '+(i+1));btn.setAttribute('aria-pressed',String(!i));img.src=imageSrc(g.image);img.alt=g.alt;slot.append(img);wrap.append(slot);btn.append(wrap);thumbs.append(btn);btn.addEventListener('click',()=>{setImage(g.image,g.alt);$$('.thumbnail-control').forEach(b=>{b.setAttribute('aria-pressed',String(b===btn));b.firstElementChild.className=b===btn?'layout-132':'layout-134';});});});
    }else if(p.id==='pocket'){
      $$('#product-thumbs>div').forEach((thumb,i)=>{
        const img=$('img',thumb), btn=make('button','thumbnail-control');
        btn.type='button';btn.setAttribute('aria-label',['Основна илюстрация','Илюстрация на текстил','Илюстрация на слоеве пяна','Илюстрация в спалня'][i]);btn.setAttribute('aria-pressed',String(i===0));
        thumb.replaceWith(btn);btn.append(thumb);
        btn.addEventListener('click',()=>{
          setImage(img.getAttribute('src').split('/').pop().replace('.jpg',''),img.alt);
          $$('.thumbnail-control').forEach(b=>{b.setAttribute('aria-pressed',String(b===btn));b.firstElementChild.className=b===btn?'layout-132':'layout-134';});
        });
      });
    }else thumbs.hidden=true;
    const dialog=$('.image-dialog'), zoom=$('.photo-zoom');
    zoom.addEventListener('click',()=>{
      const img=$('img',dialog);img.src=photo.src;img.alt=photo.alt;
      if(typeof dialog.showModal==='function')dialog.showModal();else window.open(photo.src,'_blank','noopener');
    });
    $('.dialog-close',dialog).addEventListener('click',()=>dialog.close());
    dialog.addEventListener('click',e=>{if(e.target===dialog)dialog.close();});
    dialog.addEventListener('close',()=>zoom.focus());
    function draw(){
      const v=priceFor(p,size);
      $('#p-price').textContent=money(v.price);$('#p-old').textContent=v.old?money(v.old):'';$('#p-old').parentElement.hidden=!v.old;
      $('#product-discount').hidden=!v.old;$('#product-discount').textContent=v.old?badgeText(v):'';
      if(admin){const ord=orderFor(p,size);$('#product-stock').textContent=ord?'По поръчка · '+(p.adminModel?.delivery||'10–15 дни'):'В наличност';$('#product-stock').classList.toggle('stock-order',ord);}
      $('#p-save').textContent=(v.old?'Спестявате '+money(v.old-v.price)+' · ':'')+'Цена с ДДС'+(size?' за '+size.replace('/',' × ')+' см':'');
      $('#p-installment').textContent=money(v.price/12);
      $$('.szb').forEach(b=>{b.hidden=!!p.sizes&&!p.sizes.includes(b.dataset.size);b.setAttribute('aria-pressed',String(b.dataset.size===size));});
      drawSpecs();
    }
    if(admin&&p.adminModel){const sizesEl=$('.layout-145',$('#product-sizes'));sizesEl.replaceChildren(...(p.sizes||[]).map(size=>{const b=make('button','szb button-146',size);b.type='button';b.dataset.size=size;return b;}));}
    $$('.szb').forEach(b=>b.addEventListener('click',()=>{
      size=b.dataset.size;draw();
      const url=new URL(location.href);url.searchParams.set('size',size);history.replaceState(null,'',url);
    }));
    if(!admin && window.DOMORA_CART){
      const wrap=make('div','product-cart-action'), quantity=make('input','order-quantity');
      quantity.type='number';quantity.min='1';quantity.max='99';quantity.value='1';quantity.setAttribute('aria-label','Количество');
      const qLabel=make('label','product-cart-quantity');qLabel.append(make('span','','Количество'),quantity);
      const add=make('button','order-button order-primary','Добави в количката');add.type='button';
      const msg=make('p','product-cart-message');msg.setAttribute('role','status');
      add.addEventListener('click',()=>{const n=Number(quantity.value);if(!Number.isInteger(n)||n<1||n>99){quantity.reportValidity();return;}try{window.DOMORA_CART.add(p.id,size,n);msg.textContent='Продуктът е добавен в количката.';window.DOMORA_CART.open();}catch(e){msg.textContent=e.message;}});
      wrap.append(qLabel,add,msg);$('.layout-154').before(wrap);
    }
    const relatedGroups={mattresses:['accessories','beds','mattresses'],beds:['mattresses','accessories','bedrooms'],bedrooms:['beds','wardrobes','mattresses'],sofas:['dining','wardrobes','bedrooms'],wardrobes:['bedrooms','beds','dining'],dining:['sofas','kitchens','wardrobes'],kids:['beds','mattresses','wardrobes'],kitchens:['dining','wardrobes','sofas'],accessories:['mattresses','beds','accessories']};
    const groupRank=relatedGroups[p.category]||[];
    const ranked=products.filter(x=>x.id!==p.id&&groupRank.includes(x.category)).sort((a,b)=>groupRank.indexOf(a.category)-groupRank.indexOf(b.category)).slice(0,4);
    $('#related-grid').replaceChildren(...ranked.map(x=>buildCard(x)));
    $('#related-section').hidden=!ranked.length;
    draw();
  }
})();
