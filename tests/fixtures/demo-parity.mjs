/**
 * Demo parity fixture generator (local only; never deployed).
 * Reads database/seed/demo-catalog.json and evaluates storefront rules
 * ported from demo/assets/app.js (non-admin branches). Writes demo-parity.json.
 *
 * Run: node tests/fixtures/demo-parity.mjs
 */
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(__dirname, '../..');
const catalogPath = path.join(root, 'database/seed/demo-catalog.json');
const outPath = path.join(__dirname, 'demo-parity.json');

const catalog = JSON.parse(fs.readFileSync(catalogPath, 'utf8'));
const { categories, products } = catalog;

const standardSizes = ['82/190', '90/200', '120/200', '140/200', '160/200', '180/200'];
// Non-admin filterSizes = standardSizes (app.js line 9).
const filterSizes = standardSizes;

const inCategory = (p, c) => p.category === c;
// X11: per-variant stock. Seed data: every variant matches product.order, so results match the demo.
const orderFor = (p, _size) => !!p.order;

const toCents = (euros) => (euros == null ? null : Math.round(euros * 100));

// --- app.js lines 31–40 (non-admin branch of priceFor) ---
const priceFor = (p, size) => {
  if (p.sizePrices?.[size]) {
    const old = p.sizePrices[size];
    return { old, price: Math.round(old * 75) / 100 };
  }
  const index = standardSizes.indexOf(size);
  const factor = p.sizes && index >= 0 ? [1, 1.08, 1.24, 1.37, 1.48, 1.65][index] : 1;
  return {
    price: Math.round(p.price * factor * 100) / 100,
    old: p.old ? Math.round(p.old * factor * 100) / 100 : null,
  };
};

// --- app.js line 42 ---
const discount = ({ price, old }) => (old ? Math.round((1 - price / old) * 100) : 0);

// --- app.js lines 43–50 (non-admin; stock filter always applied — X11 / seed parity) ---
function offerFor(p, sizes = [], min = null, max = null, fixed = null, stock = [], saleOnly = false) {
  const choices = p.sizes
    ? fixed && p.sizes.includes(fixed)
      ? [fixed]
      : sizes.length
        ? p.sizes.filter((s) => sizes.includes(s))
        : p.sizes
    : [null];
  const variants = choices
    .filter((size) => !stock.length || stock.includes(orderFor(p, size) ? 'st1' : 'st0'))
    .map((size) => ({ size, ...priceFor(p, size) }))
    .filter(
      (v) =>
        (!saleOnly || v.old) &&
        (min === null || v.price >= min) &&
        (max === null || v.price <= max)
    )
    .sort((a, b) => a.price - b.price);
  const v = variants[0];
  return v
    ? {
        ...v,
        from: !!p.sizes && !fixed && !sizes.length && min === null && max === null,
      }
    : null;
}

// --- app.js lines 124–126 ---
function normalize(s) {
  return String(s || '')
    .toLocaleLowerCase('bg')
    .normalize('NFKC')
    .replace(/(\d{2,3})\s*[xх×*\/\-]\s*(\d{2,3})/g, '$1/$2')
    .replace(/[^\p{L}\p{N}\s/.-]/gu, ' ')
    .replace(/\s+/g, ' ')
    .trim();
}

// --- app.js lines 127–135 ---
const synonyms = {
  канапе: ['диван'],
  канапета: ['диван'],
  дивани: ['диван'],
  софа: ['диван'],
  секции: ['гардероб'],
  матраци: ['матрак', 'топ матрак'],
  топер: ['топ матрак'],
  топери: ['топ матрак'],
  спални: ['спалня', 'спални комплекти', 'легло'],
  спалня: ['спални комплекти', 'легло'],
  легла: ['легло'],
  гардероби: ['гардероб'],
  кухненски: ['кухня', 'кухни'],
  кухни: ['кухня'],
  столове: ['стол', 'стола'],
  трапезария: ['трапезна', 'трапезни', 'маси'],
  възглавници: ['възглавница'],
  протектори: ['протектор'],
  детски: ['детска'],
  пружинен: ['пружини'],
  мемори: ['мемори пяна'],
  латексов: ['латекс'],
};

// --- app.js lines 136–141 ---
const typoDistance = (a, b) => {
  if (Math.abs(a.length - b.length) > 1) return false;
  let i = 0,
    j = 0,
    errors = 0;
  while (i < a.length && j < b.length) {
    if (a[i] === b[j]) {
      i++;
      j++;
      continue;
    }
    if (++errors > 1) return false;
    if (a.length > b.length) i++;
    else if (b.length > a.length) j++;
    else {
      i++;
      j++;
    }
  }
  return errors + (a.length - i) + (b.length - j) <= 1;
};

// --- app.js line 142 ---
const searchable = (p) =>
  normalize(
    [
      p.name,
      p.info,
      p.description,
      p.code,
      categories[p.category],
      ...(p.sizes || []),
      ...Object.values(p.specs || {}),
    ].join(' ')
  );

// --- app.js line 143 ---
const terms = (q) => normalize(q).split(' ').filter(Boolean);

// --- app.js lines 144–149 ---
function searchMatches(p, q, allowTypo = false) {
  const text = searchable(p),
    words = text.split(' '),
    exactCode = normalize(p.code);
  if (normalize(q) === exactCode) return true;
  return terms(q).every(
    (token) =>
      [token, ...(synonyms[token] || [])].some((term) => text.includes(term)) ||
      (allowTypo &&
        token.length >= 5 &&
        words.some((w) => w.length >= 5 && typoDistance(token, w)))
  );
}

// --- app.js lines 150–153 ---
const matchSearch = (q) => {
  const exact = products.filter((p) => searchMatches(p, q));
  return exact.length
    ? { items: exact, approx: false }
    : { items: products.filter((p) => searchMatches(p, q, true)), approx: true };
};

// --- Listing helpers (app.js lines 155–298, as standalone functions) ---
function parseListingCase(caseStr) {
  const params = new URLSearchParams(caseStr);
  const q = (params.get('q') || '').trim();
  let group = params.get('category') || 'mattresses';
  if (!Object.hasOwn(categories, group) && group !== 'offers') group = 'unknown';
  const state = {
    sz: (params.get('size') || '').split(',').filter(Boolean),
    ty: (params.get('type') || '').split(',').filter(Boolean),
    fm: (params.get('firmness') || '').split(',').filter(Boolean),
    ht: (params.get('height') || '').split(',').filter(Boolean),
    st: (params.get('stock') || '').split(',').filter(Boolean),
    min: params.has('min') ? Number(String(params.get('min')).replace(',', '.')) : null,
    max: params.has('max') ? Number(String(params.get('max')).replace(',', '.')) : null,
    sort: (() => {
      const n = Number(params.get('sort') || 0);
      return Number.isInteger(n) && n >= 0 && n <= 3 ? n : 0;
    })(),
  };
  if ([state.min, state.max].some((n) => n !== null && !(Number.isFinite(n) && n >= 0))) {
    state.min = null;
    state.max = null;
  }
  if (state.min !== null && state.max !== null && state.min > state.max) {
    state.min = null;
    state.max = null;
  }
  return { q, group, offersGroup: params.get('group'), state };
}

function selectedSizes(state, sizeQuery) {
  return sizeQuery.length ? sizeQuery : state.sz;
}

function offers(base, state, sizeQuery, saleOnly) {
  return base
    .filter(
      (p) =>
        (!state.ty.length || state.ty.includes(p.type)) &&
        (!state.fm.length || state.fm.includes(p.firmness)) &&
        (!state.ht.length || state.ht.includes(p.height))
    )
    .map((p) => ({
      p,
      offer: offerFor(
        p,
        selectedSizes(state, sizeQuery),
        state.min,
        state.max,
        null,
        state.st,
        saleOnly
      ),
    }))
    .filter((x) => x.offer);
}

function sortItems(items, sort) {
  const out = items.slice();
  if (sort === 1) out.sort((a, b) => a.offer.price - b.offer.price);
  if (sort === 2) out.sort((a, b) => b.offer.price - a.offer.price);
  if (sort === 3) out.sort((a, b) => discount(b.offer) - discount(a.offer));
  return out;
}

function facetCountsFor(base, state, sizeQuery, saleOnly, useMattress) {
  const mapping = { sz: 'size', ty: 'type', fm: 'firmness', ht: 'height', st: 'stock' };
  const groups = useMattress
    ? Object.keys(mapping).filter((key) => key !== 'sz' || !sizeQuery.length)
    : ['st'];
  const options = {
    sz: filterSizes.map((size, i) => [`sz${i}`, size]),
    ty: ['ty0', 'ty1', 'ty2', 'ty3'].map((id) => [id, id]),
    fm: ['fm0', 'fm1', 'fm2'].map((id) => [id, id]),
    ht: ['ht0', 'ht1', 'ht2'].map((id) => [id, id]),
    st: [
      ['st0', 'st0'],
      ['st1', 'st1'],
    ],
  };
  const counts = {};
  for (const key of groups) {
    for (const [id, value] of options[key]) {
      const n = offers(base, { ...state, [key]: [value] }, sizeQuery, saleOnly).length;
      counts[id] = n;
    }
  }
  return counts;
}

function runListing(caseStr) {
  const { q, group, offersGroup, state } = parseListingCase(caseStr);
  const match = q ? matchSearch(q) : null;
  const base = q
    ? match.items
    : products.filter((p) =>
        group === 'offers'
          ? !!p.old && (!offersGroup || inCategory(p, offersGroup))
          : inCategory(p, group)
      );
  const useMattress = base.length > 0 && base.every((p) => inCategory(p, 'mattresses'));
  const sizeQuery = q ? filterSizes.filter((s) => normalize(q).includes(s)) : [];
  const saleOnly = !q && group === 'offers';
  const items = sortItems(offers(base, state, sizeQuery, saleOnly), state.sort);
  const facetCounts = facetCountsFor(base, state, sizeQuery, saleOnly, useMattress);
  return {
    case: caseStr,
    ids: items.map((x) => x.p.id),
    offers: items.map((x) => ({
      slug: x.p.id,
      size: x.offer.size,
      price: toCents(x.offer.price),
      old: toCents(x.offer.old),
      from: !!x.offer.from,
    })),
    facetCounts,
  };
}

// --- Related (app.js lines 384–386) ---
const relatedGroups = {
  mattresses: ['accessories', 'beds', 'mattresses'],
  beds: ['mattresses', 'accessories', 'bedrooms'],
  bedrooms: ['beds', 'wardrobes', 'mattresses'],
  sofas: ['dining', 'wardrobes', 'bedrooms'],
  wardrobes: ['bedrooms', 'beds', 'dining'],
  dining: ['sofas', 'kitchens', 'wardrobes'],
  kids: ['beds', 'mattresses', 'wardrobes'],
  kitchens: ['dining', 'wardrobes', 'sofas'],
  accessories: ['mattresses', 'beds', 'accessories'],
};

function relatedFor(p) {
  const groupRank = relatedGroups[p.category] || [];
  return products
    .filter((x) => x.id !== p.id && groupRank.includes(x.category))
    .sort(
      (a, b) => groupRank.indexOf(a.category) - groupRank.indexOf(b.category)
    )
    .slice(0, 4)
    .map((x) => x.id);
}

// --- Build fixture ---
const prices = [];
for (const p of products) {
  prices.push({
    slug: p.id,
    size: null,
    ...(() => {
      const r = priceFor(p, null);
      return { price: toCents(r.price), old: toCents(r.old) };
    })(),
  });
  for (const size of p.sizes || []) {
    const r = priceFor(p, size);
    prices.push({
      slug: p.id,
      size,
      price: toCents(r.price),
      old: toCents(r.old),
    });
  }
}

const searchQueries = [
  'матрак',
  'Матраци',
  'канапе',
  'софа',
  'топер',
  'мемори',
  'DM-MAT-024',
  'dm-mat-024',
  'матрак 160х200',
  'матрак 160x200',
  '160*200',
  '160 × 200',
  'гардероб',
  'гардероби',
  'латексов',
  'покетт',
  'матракк',
  'детски',
  'кухненски',
  'възглавници',
  'несъществуващо',
  '',
  'диван сив',
];

const searches = searchQueries.map((q) => {
  const result = matchSearch(q);
  const sizeQuery = filterSizes.filter((s) => normalize(q).includes(s));
  return {
    q,
    ids: result.items.map((p) => p.id),
    approx: result.approx,
    sizeQuery,
  };
});

const listingCases = [
  'category=mattresses',
  'category=mattresses&size=160/200',
  'category=mattresses&type=ty0,ty2&sort=1',
  'category=mattresses&firmness=fm1&height=ht0',
  'category=mattresses&min=200&max=400&sort=2',
  'category=offers',
  'category=offers&group=mattresses',
  'category=accessories',
  'category=sofas',
  'q=матрак 160/200&sort=3',
  'category=mattresses&stock=st1',
];

const listings = listingCases.map(runListing);

const related = {};
for (const p of products) {
  related[p.id] = relatedFor(p);
}

const fixture = { prices, searches, listings, related };
fs.writeFileSync(outPath, JSON.stringify(fixture, null, 2) + '\n', 'utf8');

const mattressListing = listings[0];
const sizedListing = listings[1];
console.log(`Wrote ${path.relative(root, outPath)}`);
console.log(`prices: ${prices.length}`);
console.log(`searches: ${searches.length}`);
console.log(`listings: ${listings.length}`);
console.log(`related products: ${Object.keys(related).length}`);
console.log(`case1 mattresses count: ${mattressListing.ids.length} (expect 9)`);
console.log(
  `case2 mattresses size=160/200: ${sizedListing.ids.length} products; sample offers:`,
  sizedListing.offers.slice(0, 3)
);
