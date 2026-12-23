(function () {
  'use strict';
  var catalog = window.DOMORA, params = new URLSearchParams(location.search);
  var categories = catalog.categories, products = catalog.products;
  var $ = function (selector, root) { return (root || document).querySelector(selector); };
  var $$ = function (selector, root) { return Array.from((root || document).querySelectorAll(selector)); };
  function money(n) { return n.toLocaleString('bg-BG', {minimumFractionDigits:2,maximumFractionDigits:2}) + ' €'; }
  function categoryUrl(category) { return category === 'mattresses' ? 'category.html' : 'category.html?category=' + encodeURIComponent(category); }
  function productUrl(id, size) {
    var url=id === 'pocket' ? 'product.html' : 'product.html?product=' + encodeURIComponent(id);
    return size ? url + (url.includes('?')?'&':'?') + 'size=' + encodeURIComponent(size) : url;
  }
  var standardSizes=['82/190','90/200','120/200','140/200','160/200','180/200'];
  function variantPrice(p,size) {
    if(p.sizePrices && size && p.sizePrices[size]) { var old=p.sizePrices[size];return {old:old,price:Math.round(old*75)/100}; }
    var index=standardSizes.indexOf(size), factor=p.sizes && index>=0?[1,1.08,1.24,1.37,1.48,1.65][index]:1;
    return {price:Math.round(p.price*factor*100)/100,old:p.old?Math.round(p.old*factor*100)/100:null};
  }
  function defaultVariant(p) {return p.id==='pocket'?'160/200':p.sizes?p.sizes[0]:null;}
  function displayOffer(p,sizes,lo,hi) {
    var choices=p.sizes?(sizes.length?p.sizes.filter(function(s){return sizes.includes(s);}):[defaultVariant(p)]):[null];
    var variants=choices.map(function(s){return Object.assign({size:s},variantPrice(p,s));}).filter(function(v){return (lo===null||v.price>=lo)&&(hi===null||v.price<=hi);});
    return variants.sort(function(a,b){return a.price-b.price;})[0];
  }
  function discount(p) { return p.old ? Math.round((1-p.price/p.old)*100) : 0; }
  function productCount(n) { return n === 1 ? '1 продукт' : n + ' продукта'; }

  // The actual storefront menu replaces the old preview toolbar.
  var toggle = $('.menu-toggle'), nav = $('#storefront-nav');
  if (toggle && nav) {
    function closeMenu() { toggle.setAttribute('aria-expanded','false'); toggle.setAttribute('aria-label','Отвори менюто'); nav.classList.remove('is-open'); }
    toggle.addEventListener('click',function () {
      var open = toggle.getAttribute('aria-expanded') === 'true';
      if (open) closeMenu(); else { toggle.setAttribute('aria-expanded','true'); toggle.setAttribute('aria-label','Затвори менюто'); nav.classList.add('is-open'); }
    });
    nav.addEventListener('click', function(e) { if(e.target.closest('a')) closeMenu(); });
    document.addEventListener('keydown', function(e) { if(e.key==='Escape') closeMenu(); });
  }
  var search = $('#store-search');
  if (search && params.has('q')) search.value = params.get('q');

  function markActive(key) {
    $$('[data-category]').forEach(function(a) {
      if (a.dataset.category === key) { a.classList.add('nav-active'); a.setAttribute('aria-current','page'); }
      else { a.classList.remove('nav-active'); a.removeAttribute('aria-current'); }
    });
  }

  function buildCard(p, offer) {
    var card=document.createElement('article');
    card.className='card-057';
    var v=offer||Object.assign({size:defaultVariant(p)},variantPrice(p,defaultVariant(p))),url=productUrl(p.id,v.size);
    // Values come from the local catalog, not the URL or user input.
    card.innerHTML='<a class="layout-058 card-photo-link" href="'+url+'"><div class="layout-051 photo-slot'+(p.id==='pocket'?' isolated-photo':'')+'"><img src="assets/images/'+p.image+'.jpg" alt="" loading="lazy" decoding="async"></div>'+(p.old?'<span class="text-059">−'+discount(p)+'%</span>':'')+'</a>'+
      '<div class="layout-060"><a class="link-061" href="'+url+'"></a><span class="text-017"></span><div class="layout-122">'+(p.old?'<span class="text-064">'+money(v.price)+'</span><s class="s-065">'+money(v.old)+'</s>':'<span class="text-077">'+money(v.price)+'</span>')+'</div><a class="link-078" href="'+url+'">'+(p.sizes?'Избери размер':'Виж продукта')+'</a></div>';
    $('.link-061',card).textContent=p.name; $('.text-017',card).textContent=v.size?'Размер '+v.size+' · '+(p.order?'по поръчка':'в наличност'):p.info+' · '+(p.order?'по поръчка':'в наличност');
    $('.card-photo-link',card).setAttribute('aria-label',p.name);
    return card;
  }

  var grid=$('#catalog-grid');
  if(grid) {
    var group=params.get('category') || 'mattresses', q=(params.get('q')||'').trim();
    if (!Object.prototype.hasOwnProperty.call(categories,group) && group!=='offers') group='unknown';
    var title=q?'Резултати за „'+q+'“':group==='offers'?(params.get('group')==='mattresses'?'Намалени матраци':'Промоции'):group==='unknown'?'Категорията не е намерена':categories[group];
    $('#catalog-title').textContent=title; $('#category-crumb').textContent=title; document.title=title+' – Домора';
    if(!q) markActive(group==='accessories'?'all':group);
    var base=products.filter(function(p) {
      if(q) { var text=(p.name+' '+p.info+' '+categories[p.category]+' '+(p.sizes||[]).join(' ')).toLocaleLowerCase('bg'); return q.toLocaleLowerCase('bg').split(/\s+/).every(function(word){return text.includes(word);}); }
      if(group==='offers') return !!p.old && (!params.get('group')||p.category===params.get('group'));
      return p.category===group;
    });
    var filters=$('#catalog-filters'), filterToggle=$('.mobile-filter-toggle');
    var useFilters=!q && group==='mattresses';
    if(!useFilters){filters.hidden=true;filterToggle.hidden=true;$('#catalog-context').textContent=q?'Резултати от каталога':group==='offers'?'Актуални предложения':'Продукти от каталога';}
    else { filterToggle.addEventListener('click',function(){var open=filterToggle.getAttribute('aria-expanded')==='true';filterToggle.setAttribute('aria-expanded',String(!open));filters.classList.toggle('filters-open',!open);}); }
    function selected(prefix){return $$('input[id^="'+prefix+'"]:checked',filters).map(function(x){return x.id;});}
    function numberValue(id){var v=$(id).value.trim().replace(',','.');return v===''?null:Number(v);}
    function render() {
      var items=base.slice(), sizes=q?standardSizes.filter(function(size){return q.includes(size);}):[], lo=null, hi=null;
      if(useFilters) {
        var type=selected('ty'), firm=selected('fm'), height=selected('ht'), avail=selected('st');
        sizes=selected('sz').map(function(id){return standardSizes[Number(id.slice(2))];});
        lo=numberValue('#pmin'); hi=numberValue('#pmax');
        if(!Number.isFinite(lo))lo=null;if(!Number.isFinite(hi))hi=null;
        items=items.filter(function(p){return (!type.length||type.includes(p.type))&&(!firm.length||firm.includes(p.firmness))&&(!height.length||height.includes(p.height))&&(!avail.length||avail.includes(p.order?'st1':'st0'));});
        $('#catalog-context').textContent=sizes.length?'Цени за '+sizes.join(', '):'Цени според размера на продукта';
      }
      var results=items.map(function(p){return {product:p,offer:displayOffer(p,sizes,lo,hi)};}).filter(function(x){return !!x.offer;});
      var sort=$('#srt').selectedIndex;
      if(sort===1)results.sort(function(a,b){return a.offer.price-b.offer.price;});
      if(sort===2)results.sort(function(a,b){return b.offer.price-a.offer.price;});
      if(sort===3)results.sort(function(a,b){return discount(b.product)-discount(a.product);});
      grid.replaceChildren();
      $('#catalog-count').textContent=productCount(results.length);
      if(!results.length) {
        var empty=document.createElement('div'); empty.className='catalog-empty';
        empty.innerHTML='<h2>Няма намерени продукти</h2><p></p><a class="link-084" href="categories.html">Всички категории</a>';
        $('p',empty).textContent=group==='unknown'&&!q?'Тази категория не съществува.':!base.length&&!q?'Все още няма добавени продукти в тази категория.': 'Опитайте с друго търсене или променете филтрите.';
        grid.append(empty);
      } else results.forEach(function(x){grid.append(buildCard(x.product,x.offer));});
    }
    $('#srt').addEventListener('change',render);
    $('.button-116',filters).addEventListener('click',render);
    $('.button-117',filters).addEventListener('click',function(){ $$('input[type="checkbox"]',filters).forEach(function(x){x.checked=false;});$('#pmin').value='';$('#pmax').value='';render();});
    render();
  }

  if($('#product-title')) {
    var requested=params.get('product');
    var prod=requested?products.find(function(p){return p.id===requested;}):products[0];
    if(!prod) {
      document.title='Продуктът не е намерен – Домора';
      var main=$('main');main.innerHTML='<nav class="nav-100"><a class="link-006" href="index.html">Начало</a></nav><div class="catalog-empty"><h1>Продуктът не е намерен</h1><p>Разгледайте останалите продукти в каталога.</p><a class="link-084" href="categories.html">Всички категории</a></div>';
      return;
    }
    var isMattress=prod.category==='mattresses', isOriginal=prod.id==='pocket', hasSizes=!!prod.sizes;
    markActive(prod.category==='accessories'?'all':prod.category);
    var size=hasSizes&&prod.sizes.includes(params.get('size'))?params.get('size'):defaultVariant(prod);
    document.title=prod.name+' – Домора';
    $('#product-title').textContent=prod.name; $('#product-crumb').textContent=prod.name;
    $('#product-cat').textContent=categories[prod.category]; $('#product-cat').href=categoryUrl(prod.category);
    $('#product-stock').textContent=prod.order?'По поръчка: 10–15 дни':'В наличност';
    $('#product-stock').classList.toggle('stock-order',!!prod.order);
    if(prod.order) $('#product-delivery').textContent='Доставка: срок и цена след потвърждение';
    var firmness={fm0:'мек',fm1:'среден',fm2:'твърд'};
    var type={ty0:'Покет пружини',ty1:'Бонел пружини',ty2:'Пяна и мемори пяна',ty3:'Латекс и кокос'};
    if(!isOriginal) {
      $('#product-code').textContent='Код: DM-'+prod.id.toUpperCase();
      $('#product-firmness').textContent=isMattress?'Твърдост: '+firmness[prod.firmness]:prod.info;
      $('#product-sizes').hidden=!hasSizes;
      $('#product-desc').textContent=prod.name+'. '+prod.info+'.';
      $('#product-desc2').textContent='За подробности относно материалите, наличността и размерите се свържете с магазина.';
      var specs=isMattress?[['Вид',type[prod.type]],['Твърдост',firmness[prod.firmness]],['Размери',prod.info],['Гаранция','2 години']]:[['Категория',categories[prod.category]],['Размер / комплект',prod.info],['Гаранция','2 години']];
      $('#product-specs').replaceChildren();
      specs.forEach(function(pair){var tr=document.createElement('tr'),th=document.createElement('th'),td=document.createElement('td');th.scope='row';th.textContent=pair[0];td.textContent=pair[1];tr.append(th,td);$('#product-specs').append(tr);});
      $('#product-thumbs').hidden=true;
      $('#product-image').classList.remove('isolated-photo');
      $('#product-image img').src='assets/images/'+prod.image+'.jpg';$('#product-image img').alt=prod.name;
      $('#product-image').classList.toggle('sofa-photo',prod.category==='sofas');
    } else {
      $$('#product-thumbs > div').forEach(function(thumb){
        var img=$('img',thumb),btn=document.createElement('button');btn.type='button';btn.className='thumbnail-control';btn.setAttribute('aria-label',img.alt);btn.setAttribute('aria-pressed',String(thumb.classList.contains('layout-132')));
        thumb.parentNode.replaceChild(btn,thumb);btn.append(thumb);
        btn.addEventListener('click',function(){
          $('#product-image img').src=img.src;$('#product-image img').alt=img.alt;
          $('#product-image').classList.toggle('isolated-photo',img.src.endsWith('/mattress.jpg'));
          $$('.thumbnail-control').forEach(function(b){var on=b===btn;b.setAttribute('aria-pressed',String(on));b.firstElementChild.className=on?'layout-132':'layout-134';});
        });
      });
    }
    function draw(){
      var current=variantPrice(prod,size);
      $('#p-price').textContent=money(current.price); $('#p-old').textContent=current.old?money(current.old):'';$('#p-old').parentElement.hidden=!current.old;
      $('#product-discount').hidden=!current.old; if(current.old) $('#product-discount').textContent='−'+Math.round((1-current.price/current.old)*100)+'%';
      $('#p-save').textContent=(current.old?'Спестявате '+money(current.old-current.price)+' · ':'')+(hasSizes?'цена за размер '+size+', с ДДС':'Цена с ДДС');
      $('#p-installment').textContent=money(current.price/12);
      $$('.szb').forEach(function(b){var on=b.dataset.size===size;b.setAttribute('aria-pressed',String(on));b.style.background=on?'#1d3557':'#ffffff';b.style.color=on?'#ffffff':'#222222';b.style.borderColor=on?'#1d3557':'#b5b5b5';});

    }
    $$('.szb').forEach(function(b){b.addEventListener('click',function(){size=b.dataset.size;draw();});});
    var relatedGroups={mattresses:['accessories','beds','mattresses'],beds:['mattresses','accessories','bedrooms'],bedrooms:['beds','wardrobes','mattresses'],sofas:['dining','wardrobes','bedrooms'],wardrobes:['bedrooms','beds','dining'],dining:['sofas','kitchens','wardrobes'],kids:['beds','mattresses','wardrobes'],kitchens:['dining','wardrobes','sofas'],accessories:['mattresses','beds','accessories']};
    var ranked=products.filter(function(p){return p.id!==prod.id;}).sort(function(a,b){var groups=relatedGroups[prod.category]||[];function score(p){var i=groups.indexOf(p.category);return i<0?99:i;}return score(a)-score(b);});
    ranked.slice(0,4).forEach(function(p){$('#related-grid').append(buildCard(p));});
    draw();
  }
  if($('#pg-home')) markActive('home');
  if($('#pg-directory')) markActive('all');
})();
