/* Local CMS prototype. Public customer pages do not load this file. */
(() => {
 'use strict';
 const base=window.DOMORA, KEY='domora-admin-cms-v3', PREVIOUS='domora-admin-cms-v2', LEGACY='domora-admin-demo-v1';
 const clone=x=>JSON.parse(JSON.stringify(x)), baseline=clone(base);
 const sizes=['82/190','90/200','120/200','140/200','160/200','180/200'];
 const round=n=>Math.round((n+Number.EPSILON)*100)/100;
 const money=n=>new Intl.NumberFormat('bg-BG',{style:'currency',currency:'EUR'}).format(n);
 const homeDefaults={featured:['pocket','storage-bed','corner-sofa','sliding-wardrobe'],popular:['bonnell','cold-foam','coconut','topper'],sections:['hero','services','categories','offers','guides','popular','stores'],hidden:[]};
 const empty=()=>({texts:{},images:{},categories:{},products:{},home:clone(homeDefaults),categoryOrder:Object.keys(baseline.categories)});
 const normalize=s=>({...empty(),...(s||{}),home:{...clone(homeDefaults),...(s?.home||{})}});
 const read=key=>{try{return JSON.parse(localStorage.getItem(key)||'null');}catch{return null;}};
 // The latest saved edit from v2 becomes the single saved state; older browser data is left intact.
 const current=unpack(read(KEY)),previous=unpack(read(PREVIOUS)),legacy=read(LEGACY);
 const state=normalize(current||previous?.draft||legacy);
 const today=()=>new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Sofia',year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date());
 function status(v,date=today()){
   if(!v.discount||!Number(v.value))return 'none';
   if(v.start&&date<v.start)return 'scheduled';
   if(v.end&&date>v.end)return 'expired';
   return 'active';
 }
 function calculate(v,date=today()){
   const regular=round(Number(v.regular)||0), savings=status(v,date)==='active'?round(v.kind==='amount'?Math.min(regular,Number(v.value)||0):regular*Math.min(100,Number(v.value)||0)/100):0;
   return {price:round(regular-savings),old:savings>0?regular:null,display:v.display||'percent'};
 }
 const params=new URLSearchParams(location.search), parts=location.pathname.split('/').filter(Boolean).filter(x=>x!=='index.html');
 params.delete('preview');
 if(parts[1]==='category'&&parts[2])params.set('category',decodeURIComponent(parts[2]));
 if(parts[1]==='promotions')params.set('category','offers');
 if(parts[1]==='product'&&parts[2])params.set('product',decodeURIComponent(parts[2]));
 const files={index:'',mobile:'mobile',categories:'categories',category:'category',product:'product',about:'about',stores:'stores',delivery:'delivery',payments:'payments',installments:'installments',returns:'returns',terms:'terms',privacy:'privacy',404:'404'};
 const defaultImages={mattresses:'mattress',beds:'bed',bedrooms:'bedroom',sofas:'sofa',wardrobes:'wardrobe',dining:'dining',kids:'kids',kitchens:'kitchen',accessories:'pillows'};
 const defaultCategory=id=>({id,slug:id,name:baseline.categories[id],description:baseline.categoryDescriptions[id],image:defaultImages[id]||'showroom',alt:'',archived:false});
 const categoryModel=id=>clone({...defaultCategory(id),...(state.categories[id]||{})});
 const categoryIds=()=>[...new Set([...state.categoryOrder,...Object.keys(baseline.categories),...Object.keys(state.categories)])].filter(id=>Object.hasOwn(baseline.categories,id)||Object.hasOwn(state.categories,id));
 const allCategories=()=>categoryIds().map(categoryModel);
 const resolveCategory=value=>allCategories().find(c=>c.id===value||c.slug===value)?.id||value;
 if(params.has('category'))params.set('category',resolveCategory(params.get('category')));
 const categoryRoute=(id='mattresses')=>{
   if(id==='offers')return '/admin/promotions/';
   const c=categoryModel(id),slug=c.slug||id;
   return Object.hasOwn(baseline.categories,id)&&slug===id?'/admin/category/'+encodeURIComponent(id)+'/':'/admin/category/?category='+encodeURIComponent(slug);
 };
 const productRoute=(p,size)=>{
   const id=typeof p==='string'?p:p.id;
   const path=baseline.products.some(p=>p.id===id)?'/admin/product/'+encodeURIComponent(id)+'/':'/admin/product/?product='+encodeURIComponent(id);
   const u=new URL(path,location.origin);if(size)u.searchParams.set('size',size);return u.pathname+u.search;
 };
 function route(href){
   if(!href||href.startsWith('#'))return href;
   const url=new URL(href,location.origin+'/');
   if(url.origin!==location.origin)return href;
   url.searchParams.delete('preview');
   if(url.pathname.startsWith('/admin'))return url.pathname+url.search+url.hash;
   const f=url.pathname.split('/').pop().replace(/\.html$/,'')||'index';
   if(!(f in files))return href;
   const q=new URLSearchParams(url.search);let dest='/admin/'+(files[f]?files[f]+'/':'');
   if(f==='category'&&!q.has('q')){dest=categoryRoute(resolveCategory(q.get('category')||'mattresses'));q.delete('category');}
   if(f==='product'){dest=productRoute(q.get('product')||'pocket');q.delete('product');}
   const target=new URL(dest,location.origin);q.forEach((v,k)=>target.searchParams.set(k,v));target.hash=url.hash;
   return target.pathname+target.search+target.hash;
 }
 const oldPrice=(p,size)=>{
   if(p.sizePrices?.[size]){const old=p.sizePrices[size];return {regular:old,price:round(old*.75)};}
   const idx=sizes.indexOf(size),factor=p.sizes&&idx>=0?[1,1.08,1.24,1.37,1.48,1.65][idx]:1;
   return {regular:round((p.old||p.price)*factor),price:round(p.price*factor)};
 };
 const rule=(regular,price)=>({regular,discount:regular>price,kind:'percent',value:regular>price?round((1-price/regular)*100):0,display:'percent',start:'',end:''});
 function model(p){
   if(!p)return null;
   const v=oldPrice(p,null), variants=(p.sizes||[]).map(size=>{const x=oldPrice(p,size);return {size,...rule(x.regular,x.price),order:!!p.order};});
   const gallery=p.id==='pocket'?['mattress-detail','foam-cutaway','mattress-alt'].map(image=>({image,alt:'Допълнителна илюстрация'})):[];
   return {id:p.id,name:p.name,code:p.code,category:p.category,memberships:[p.category],info:p.info,description:p.description,
     type:p.type||'',firmness:p.firmness||'',height:p.height||'',order:!!p.order,delivery:p.order?'10–15 дни':'2–5 работни дни',
     image:p.image,alt:'Илюстрация: '+p.name,gallery,...rule(v.regular,v.price),variants,specs:clone(p.specs||{}),archived:false};
 }
 const productModel=id=>{const p=state.products[id]||model(baseline.products.find(p=>p.id===id));return p?clone({archived:false,...p}):null;};
 const allProducts=()=>[...new Set([...baseline.products.map(p=>p.id),...Object.keys(state.products)])].map(productModel).filter(Boolean);
 const newId=prefix=>prefix+'-'+(globalThis.crypto?.randomUUID?.()||Date.now().toString(36)+'-'+Math.random().toString(36).slice(2,9)).slice(0,20);
 const newProduct=(category='')=>({id:newId('p'),name:'',code:'',category,memberships:category?[category]:[],info:'',description:'',type:'',firmness:'',height:'',order:false,delivery:'2–5 работни дни',image:'showroom',alt:'',gallery:[],...rule(0,0),variants:[],specs:{},archived:false});
 const newCategory=()=>({id:newId('c'),slug:'',name:'',description:'',image:'showroom',alt:'',archived:false});
 const variant=(p,size)=>p.adminModel?.variants?.find(v=>v.size===size)||p.adminModel;
 const price=(p,size)=>p.adminModel?calculate(variant(p,size)):null;
 const stock=(p,size)=>p.adminModel?!!variant(p,size)?.order:!!p.order;
 const membership=(p,id)=>p.adminModel?p.adminModel.memberships.includes(id):p.memberships?p.memberships.includes(id):p.category===id;
 const badge=v=>v.old?'−'+(v.display==='amount'?money(v.old-v.price):Math.round((1-v.price/v.old)*100)+'%'):'';
 const source=image=>image?.startsWith('data:image/')?image:'/assets/images/'+(image||'showroom')+'.jpg';
 // Active order and catalogue projection; archives are retained only in management.
 base.categories=Object.fromEntries(allCategories().filter(c=>!c.archived).map(c=>[c.id,c.name]));
 base.categoryDescriptions=Object.fromEntries(allCategories().filter(c=>!c.archived).map(c=>[c.id,c.description]));
 base.products=allProducts().filter(m=>!m.archived).map(m=>{
   const original=baseline.products.find(p=>p.id===m.id), variants=m.variants||[],prices=variants.length?variants.map(v=>calculate(v)):[calculate(m)];
   const category=Object.hasOwn(base.categories,m.category)?m.category:m.memberships.find(c=>Object.hasOwn(base.categories,c))||'';
   return {...original,adminModel:m,id:m.id,name:m.name,code:m.code,category,info:m.info,description:m.description,
     type:m.type,firmness:m.firmness,height:m.height,order:m.order,image:m.image,price:Math.min(...prices.map(v=>v.price)),
     old:prices.find(v=>v.old)?.old||null,sizes:variants.length?variants.map(v=>v.size):null,specs:m.specs};
 });
 // Deduplicate repeated image data (for example a duplicated product) in the saved state.
 function pack(value){const images={},ids=new Map();const json=JSON.stringify(value,(k,v)=>{if(typeof v==='string'&&v.startsWith('data:image/')){if(!ids.has(v)){const id='i'+ids.size;ids.set(v,id);images[id]=v;}return {__localImg:ids.get(v)};}return v;});return JSON.stringify({value:JSON.parse(json),images});}
 function unpack(value){if(!value?.value||!value.images)return value;return JSON.parse(JSON.stringify(value.value),(k,v)=>v&&typeof v==='object'&&Object.keys(v).length===1&&v.__localImg?value.images[v.__localImg]||'showroom':v);}
 function commit(mutator){
   const next=clone(state);mutator(next);
   if(JSON.stringify(next)===JSON.stringify(state))return;
   try{localStorage.setItem(KEY,pack(next));}catch(e){throw Error('Промяната не е запазена. Локалното хранилище е пълно или недостъпно. По-малки снимки ще освободят място.');}
   Object.assign(state,next);
 }
 function saveCategory(id,c,selected){
   commit(next=>{
     next.categories[id]={...c,id};
     if(!next.categoryOrder.includes(id))next.categoryOrder.push(id);
     for(const p of allProducts()){
       const m=clone(next.products[p.id]||p),included=selected.includes(p.id),has=m.memberships.includes(id);
       if(included===has)continue;
       m.memberships=included?[...m.memberships,id]:m.memberships.filter(k=>k!==id);
       if(!m.memberships.includes(m.category))m.category=m.memberships[0]||'';
       next.products[p.id]=m;
     }
   },'Категория: '+c.name);
 }
 window.DOMORA_ADMIN={base,baseline,state,params,sizes,parts,round,money,route,categoryRoute,productRoute,productModel,categoryModel,
   allProducts,allCategories,newProduct,newCategory,newId,homeDefaults,calculate,status,today,price,stock,membership,badge,source,commit,saveCategory,variant};
})();
