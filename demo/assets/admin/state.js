/* Browser-local demo state. Never loaded by customer-facing pages. */
(() => {
  'use strict';
  const base=window.DOMORA, KEY='domora-admin-demo-v1';
  const clone=x=>JSON.parse(JSON.stringify(x));
  const baseline=clone(base);
  const sizes=['82/190','90/200','120/200','140/200','160/200','180/200'];
  const round=n=>Math.round((n+Number.EPSILON)*100)/100;
  const money=n=>new Intl.NumberFormat('bg-BG',{style:'currency',currency:'EUR'}).format(n);
  let stored={};
  try{stored=JSON.parse(localStorage.getItem(KEY)||'{}')||{};}catch{}
  const state={texts:stored.texts||{},images:stored.images||{},categories:stored.categories||{},products:stored.products||{}};
  const params=new URLSearchParams(location.search);
  const parts=location.pathname.split('/').filter(Boolean).filter(x=>x!=='index.html');
  if(parts[1]==='category'&&parts[2])params.set('category',parts[2]);
  if(parts[1]==='promotions')params.set('category','offers');
  if(parts[1]==='product'&&parts[2])params.set('product',parts[2]);
  const files={index:'',mobile:'mobile',categories:'categories',category:'category',product:'product',about:'about',stores:'stores',delivery:'delivery',payments:'payments',installments:'installments',returns:'returns',terms:'terms',privacy:'privacy',404:'404'};
  const categoryRoute=(id='mattresses')=>id==='offers'?'/admin/promotions/':'/admin/category/'+encodeURIComponent(id)+'/';
  const productRoute=(p,size)=>'/admin/product/'+encodeURIComponent(typeof p==='string'?p:p.id)+'/'+(size?'?size='+encodeURIComponent(size):'');
  const route=href=>{
    if(!href||href.startsWith('#'))return href;
    const url=new URL(href,location.origin+'/');
    if(url.origin!==location.origin||url.pathname.startsWith('/admin'))return href;
    const f=url.pathname.split('/').pop().replace(/\.html$/,'')||'index';
    if(!(f in files))return href;
    const q=url.searchParams;
    let dest='/admin/'+(files[f]?files[f]+'/':'');
    if(f==='category'&&!q.has('q')){dest=categoryRoute(q.get('category')||'mattresses');q.delete('category');}
    if(f==='product'){dest=productRoute(q.get('product')||'pocket');q.delete('product');}
    return dest+(q.size?'?'+q.toString():'')+url.hash;
  };
  const publicRoute=()=>{
    const f=document.body.dataset.template;
    const q=new URLSearchParams(location.search);
    if(f==='category'&&!q.has('q'))q.set('category',params.get('category')||'mattresses');
    if(f==='product')q.set('product',params.get('product')||'pocket');
    return '/'+(f==='index'?'':f+'.html')+(q.size?'?'+q.toString():'')+location.hash;
  };
  const oldPrice=(p,size)=>{
    if(p.sizePrices?.[size]){const old=p.sizePrices[size];return {regular:old,price:round(old*.75)};}
    const idx=sizes.indexOf(size),factor=p.sizes&&idx>=0?[1,1.08,1.24,1.37,1.48,1.65][idx]:1;
    return {regular:round((p.old||p.price)*factor),price:round(p.price*factor)};
  };
  const rule=(regular,price)=>({regular,discount:regular>price,kind:'percent',value:regular>price?round((1-price/regular)*100):0,display:'percent'});
  const model=p=>{
    const v=oldPrice(p,null);
    const variants=(p.sizes||[]).map(size=>{const x=oldPrice(p,size);return {size,...rule(x.regular,x.price),order:!!p.order};});
    const gallery=p.id==='pocket'?['mattress-detail','foam-cutaway','mattress-alt'].map(image=>({image,alt:'Допълнителна илюстрация'})):[];
    return {id:p.id,name:p.name,code:p.code,category:p.category,memberships:[p.category],info:p.info,description:p.description,
      type:p.type||'',firmness:p.firmness||'',height:p.height||'',order:!!p.order,delivery:p.order?'10–15 дни':'2–5 работни дни',
      image:p.image,alt:'Илюстрация: '+p.name,gallery,...rule(v.regular,v.price),variants,specs:clone(p.specs||{})};
  };
  const productModel=id=>clone(state.products[id]||model(baseline.products.find(p=>p.id===id)));
  const categoryModel=id=>clone(state.categories[id]||{name:baseline.categories[id],description:baseline.categoryDescriptions[id],image:({mattresses:'mattress',beds:'bed',bedrooms:'bedroom',sofas:'sofa',wardrobes:'wardrobe',dining:'dining',kids:'kids',kitchens:'kitchen',accessories:'pillows'})[id],alt:''});
  function calculate(v){
    const regular=round(Number(v.regular)||0), savings=v.discount?round(v.kind==='amount'?Math.min(regular,Number(v.value)||0):regular*Math.min(100,Number(v.value)||0)/100):0;
    return {price:round(regular-savings),old:savings>0?regular:null,display:v.display||'percent'};
  }
  const variant=(p,size)=>p.adminModel?.variants.find(v=>v.size===size)||p.adminModel;
  const price=(p,size)=>p.adminModel?calculate(variant(p,size)):null;
  const stock=(p,size)=>p.adminModel?!!variant(p,size)?.order:!!p.order;
  const membership=(p,id)=>p.adminModel?p.adminModel.memberships.includes(id):p.category===id;
  const badge=(v)=>v.old?'−'+(v.display==='amount'?money(v.old-v.price):Math.round((1-v.price/v.old)*100)+'%'):'';
  const source=image=>image?.startsWith('data:image/')?image:'/assets/images/'+image+'.jpg';
  // Overlay saved data on the public catalogue only inside the admin runtime.
  for(const id of Object.keys(base.categories)){
    const c=categoryModel(id);base.categories[id]=c.name;base.categoryDescriptions[id]=c.description;
  }
  for(const p of base.products){
    const m=state.products[p.id];if(!m)continue;
    const variants=m.variants||[],prices=variants.length?variants.map(calculate):[calculate(m)];
    Object.assign(p,{adminModel:m,name:m.name,code:m.code,category:m.category||m.memberships[0]||p.category,info:m.info,description:m.description,
      type:m.type,firmness:m.firmness,height:m.height,order:m.order,image:m.image,price:Math.min(...prices.map(v=>v.price)),
      old:prices.find(v=>v.old)?.old||null,sizes:variants.length?variants.map(v=>v.size):null,specs:m.specs});
  }
  function commit(mutator){
    const next=clone(state);mutator(next);
    try{localStorage.setItem(KEY,JSON.stringify(next));}catch(e){throw Error('Промяната не е запазена. Локалното хранилище е пълно или недостъпно. Изберете по-малка снимка.');}
    Object.assign(state,next);
  }
  function saveCategory(id,c,selected){
    commit(next=>{
      next.categories[id]=c;
      for(const p of baseline.products){
        const m=clone(next.products[p.id]||model(p)),included=selected.includes(p.id),has=m.memberships.includes(id);
        if(included===has)continue;
        m.memberships=included?[...m.memberships,id]:m.memberships.filter(k=>k!==id);
        if(!m.memberships.includes(m.category))m.category=m.memberships[0]||'';
        next.products[p.id]=m;
      }
    });
  }
  window.DOMORA_ADMIN={base,baseline,state,params,sizes,parts,round,money,route,publicRoute,categoryRoute,productRoute,productModel,categoryModel,
    calculate,price,stock,membership,badge,source,commit,saveCategory,variant,reset:()=>localStorage.removeItem(KEY)};
})();
