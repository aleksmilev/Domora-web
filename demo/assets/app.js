(function () {
  'use strict';
  var catalog = window.DOMORA, params = new URLSearchParams(location.search);
  var categories = catalog.categories, products = catalog.products;
  var $ = function (selector, root) { return (root || document).querySelector(selector); };
  var $$ = function (selector, root) { return Array.from((root || document).querySelectorAll(selector)); };
  function money(n) { return n.toLocaleString('bg-BG', {minimumFractionDigits:2,maximumFractionDigits:2}) + ' €'; }
  function categoryUrl(category) { return category === 'mattresses' ? 'category.html' : 'category.html?category=' + encodeURIComponent(category); }
  function productUrl(id) { return id === 'pocket' ? 'product.html' : 'product.html?product=' + encodeURIComponent(id); }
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
  document.addEventListener('click',function(e) {
    var a=e.target.closest('a'); if(!a) return;
    if(a.getAttribute('href') === '#') e.preventDefault();
  });
  function markActive(key) {
    $$('[data-category]').forEach(function(a) {
      if (a.dataset.category === key) { a.classList.add('nav-active'); a.setAttribute('aria-current','page'); }
      else { a.classList.remove('nav-active'); a.removeAttribute('aria-current'); }
    });
  }

  function buildCard(p) {
    var card=document.createElement('article');
    card.className='card-057';
    var url=productUrl(p.id);
    // Values come from the local catalog, not the URL or user input.
    card.innerHTML='<a class="layout-058 card-photo-link" href="'+url+'"><div class="layout-051 photo-slot'+(p.id==='pocket'?' isolated-photo':'')+'"><img src="assets/images/'+p.image+'.jpg" alt="" loading="lazy" decoding="async"></div>'+(p.old?'<span class="text-059">−'+discount(p)+'%</span>':'')+'</a>'+
      '<div class="layout-060"><a class="link-061" href="'+url+'"></a><span class="text-017"></span><div class="layout-122">'+(p.old?'<span class="text-064">'+money(p.price)+'</span><s class="s-065">'+money(p.old)+'</s>':(p.category==='mattresses'?'<span class="text-076">от</span>':'')+'<span class="text-077">'+money(p.price)+'</span>')+'</div><a class="link-078" href="'+url+'">'+(p.category==='mattresses'?'Избери размер':'Виж продукта')+'</a></div>';
    $('.link-061',card).textContent=p.name; $('.text-017',card).textContent=p.info;
    $('.card-photo-link',card).setAttribute('aria-label',p.name);
    return card;
  }

  var grid=$('#catalog-grid');
  if(grid) {
    var group=params.get('category') || 'mattresses', q=(params.get('q')||'').trim();
    if (!categories[group] && group!=='offers') group='mattresses';
    var title=q?'Резултати за „'+q+'“':group==='offers'?(params.get('group')==='mattresses'?'Намалени матраци':'Промоции'):categories[group];
    $('#catalog-title').textContent=title; $('#category-crumb').textContent=title; document.title=title+' – Домора';
    if(!q) markActive(group);
    var base=products.filter(function(p) {
      if(q) { var text=(p.name+' '+p.info+' '+categories[p.category]+(p.category==='mattresses'?' 82/190 90/200 120/200 140/200 160/200 180/200':'')).toLocaleLowerCase('bg'); return q.toLocaleLowerCase('bg').split(/\s+/).every(function(word){return text.includes(word);}); }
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
      var items=base.slice();
      if(useFilters) {
        var type=selected('ty'), firm=selected('fm'), height=selected('ht'), avail=selected('st');
        var lo=numberValue('#pmin'), hi=numberValue('#pmax');
        items=items.filter(function(p){return (!type.length||type.includes(p.type))&&(!firm.length||firm.includes(p.firmness))&&(!height.length||height.includes(p.height))&&(!avail.length||avail.includes(p.order?'st1':'st0'))&&(lo===null||!Number.isFinite(lo)||p.price>=lo)&&(hi===null||!Number.isFinite(hi)||p.price<=hi);});
      }
      var sort=$('#srt').selectedIndex;
      if(sort===1)items.sort(function(a,b){return a.price-b.price;});
      if(sort===2)items.sort(function(a,b){return b.price-a.price;});
      if(sort===3)items.sort(function(a,b){return discount(b)-discount(a);});
      grid.replaceChildren();
      $('#catalog-count').textContent=productCount(items.length);
      if(!items.length) {
        var empty=document.createElement('div'); empty.className='catalog-empty';
        empty.innerHTML='<h2>Няма намерени продукти</h2><p></p><a class="link-084" href="index.html#contacts">Запитване към магазина</a>';
        $('p',empty).textContent=!base.length&&!q?'Все още няма добавени продукти в тази категория.': 'Опитайте с друго търсене или променете филтрите.';
        grid.append(empty);
      } else items.forEach(function(p){grid.append(buildCard(p));});
    }
    $('#srt').addEventListener('change',render);
    $('.button-116',filters).addEventListener('click',render);
    $('.button-117',filters).addEventListener('click',function(){ $$('input[type="checkbox"]',filters).forEach(function(x){x.checked=false;});$('#pmin').value='';$('#pmax').value='';render();});
    render();
  }

  if($('#product-title')) {
    var prod=products.find(function(p){return p.id===params.get('product');}) || products[0];
    var isMattress=prod.category==='mattresses', isOriginal=prod.id==='pocket';
    markActive(prod.category);
    var sizes=['82/190','90/200','120/200','140/200','160/200','180/200'];
    var oldBy={'82/190':329,'90/200':359,'120/200':479,'140/200':539,'160/200':599,'180/200':669};
    var size=isOriginal?'160/200':'82/190',qty=1;
    document.title=prod.name+' – Домора';
    $('#product-title').textContent=prod.name; $('#product-crumb').textContent=prod.name;
    $('#product-cat').textContent=categories[prod.category]; $('#product-cat').href=categoryUrl(prod.category);
    $('#product-stock').textContent=prod.order?'По поръчка: 10–15 дни':'В наличност';
    var firmness={fm0:'мек',fm1:'среден',fm2:'твърд'};
    var type={ty0:'Покет пружини',ty1:'Бонел пружини',ty2:'Пяна и мемори пяна',ty3:'Латекс и кокос'};
    if(!isOriginal) {
      $('#product-code').textContent='Код: DM-'+prod.id.toUpperCase();
      $('#product-firmness').textContent=isMattress?'Твърдост: '+firmness[prod.firmness]:prod.info;
      $('#product-sizes').hidden=!isMattress;
      $('#product-desc').textContent=prod.name+'. '+prod.info+'.';
      $('#product-desc2').textContent='За подробности относно материалите, наличността и размерите се свържете с магазина.';
      var specs=isMattress?[['Вид',type[prod.type]],['Твърдост',firmness[prod.firmness]],['Размери',prod.info],['Гаранция','2 години']]:[['Категория',categories[prod.category]],['Размер / комплект',prod.info],['Гаранция','2 години']];
      $('#product-specs').replaceChildren();
      specs.forEach(function(pair){var tr=document.createElement('tr'),th=document.createElement('th'),td=document.createElement('td');th.scope='row';th.textContent=pair[0];td.textContent=pair[1];tr.append(th,td);$('#product-specs').append(tr);});
      $('#product-thumbs').hidden=true;
      $('#product-image').classList.remove('isolated-photo');
      $('#product-image img').src='assets/images/'+prod.image+'.jpg';$('#product-image img').alt=prod.name;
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
    function priceForSize(){
      if(isOriginal){var o=oldBy[size];return {old:o,price:Math.round(o*75)/100};}
      // Demo variants scale from the listed starting price.
      var factor=isMattress?[1,1.08,1.24,1.37,1.48,1.65][sizes.indexOf(size)]:1;
      return {price:Math.round(prod.price*factor*100)/100,old:prod.old?Math.round(prod.old*factor*100)/100:null};
    }
    function draw(){
      var current=priceForSize();
      $('#p-price').textContent=money(current.price); $('#p-old').textContent=current.old?money(current.old):'';$('#p-old').parentElement.hidden=!current.old;
      $('#product-discount').hidden=!current.old; if(current.old) $('#product-discount').textContent='−'+Math.round((1-current.price/current.old)*100)+'%';
      $('#p-save').textContent=(current.old?'Спестявате '+money(current.old-current.price)+' · ':'')+(isMattress?'цена за размер '+size+', с ДДС':'Цена с ДДС');
      $('#p-installment').textContent=money(current.price/12);$('#p-qty').textContent=qty;
      $$('.szb').forEach(function(b){var on=b.dataset.size===size;b.setAttribute('aria-pressed',String(on));b.style.background=on?'#1d3557':'#ffffff';b.style.color=on?'#ffffff':'#222222';b.style.borderColor=on?'#1d3557':'#b5b5b5';});
      $('#inquiry-summary').textContent=prod.name+(isMattress?' · '+size:'')+' · '+qty+' бр. · '+money(current.price*qty);
    }
    $$('.szb').forEach(function(b){b.addEventListener('click',function(){size=b.dataset.size;draw();});});
    $('#p-dec').addEventListener('click',function(){qty=Math.max(1,qty-1);draw();});
    $('#p-inc').addEventListener('click',function(){qty+=1;draw();});
    $('#p-add').addEventListener('click',function(){$('#inquiry-panel').hidden=false;$('#inquiry-panel').scrollIntoView({block:'nearest',behavior:'smooth'});});
    draw();
  }
  if($('#pg-home')) markActive('home');
})();
