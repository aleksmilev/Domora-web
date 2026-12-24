#!/usr/bin/env python3
"""
Scrape https://shopcity.bg/ (info pages, categories, products) into one JSON
file shaped like the Domora demo seed (database/seed/demo-catalog.json), plus
`pages`, `shared` and `source` sections.

Polite by design: honours robots.txt Crawl-delay (10 s), caches every response
under tmp/shopcity/raw/ so re-runs and parsing never re-hit the site.

    python3 bin/dev/scrape-shopcity.py crawl   # fetch pages into the cache (slow, resumable)
    python3 bin/dev/scrape-shopcity.py build   # parse the cache into tmp/shopcity/shopcity.json
    python3 bin/dev/scrape-shopcity.py         # both
"""
from __future__ import annotations

import hashlib
import json
import re
import sys
import time
import urllib.error
import urllib.parse
import urllib.request
from collections import deque
from pathlib import Path

from bs4 import BeautifulSoup

BASE = "https://shopcity.bg/"
UA = "Mozilla/5.0 (X11; Linux x86_64; rv:130.0) Gecko/20100101 Firefox/130.0"
DELAY = 10.0  # robots.txt: Crawl-delay: 10
ROOT = Path(__file__).resolve().parents[2]
OUT_DIR = ROOT / "tmp" / "shopcity"
RAW = OUT_DIR / "raw"
OUT_JSON = OUT_DIR / "shopcity.json"
BGN_PER_EUR = 1.95583

# shopcity page -> Domora content page (app/Content/pages/*.php)
INFO_PAGES = {
    "aboutus.php": "about",
    "delivery.php": "delivery",
    "howtopay.php": "payments",
    "guarantee.php": "returns",
    "useful.php": "terms",
    "contacts.php": "stores",
    "promotions.php": "promotions",
    "actual.php": "actual",
    "brochures.php": "brochures",
}
SKIP = {"cart.php", "fpassw.php", "register.php", "index.php"}

CYR = {
    "а": "a", "б": "b", "в": "v", "г": "g", "д": "d", "е": "e", "ж": "zh", "з": "z",
    "и": "i", "й": "y", "к": "k", "л": "l", "м": "m", "н": "n", "о": "o", "п": "p",
    "р": "r", "с": "s", "т": "t", "у": "u", "ф": "f", "х": "h", "ц": "ts", "ч": "ch",
    "ш": "sh", "щ": "sht", "ъ": "a", "ь": "", "ю": "yu", "я": "ya",
}


def slugify(text: str) -> str:
    out = "".join(CYR.get(c, c) for c in text.lower())
    return re.sub(r"[^a-z0-9]+", "-", out).strip("-")[:80] or "item"


def norm(url: str) -> str:
    """Canonical absolute URL (drop fragment, resolve against BASE)."""
    u = urllib.parse.urljoin(BASE, url.strip())
    u, _ = urllib.parse.urldefrag(u)
    return u


def internal(url: str) -> bool:
    p = urllib.parse.urlparse(url)
    return p.netloc in ("shopcity.bg", "www.shopcity.bg")


def cache_path(url: str) -> Path:
    key = url.replace(BASE, "")
    return RAW / (re.sub(r"[^A-Za-z0-9._=-]+", "_", key) + "-" + hashlib.md5(url.encode()).hexdigest()[:6] + ".html")


def fetch(url: str, state: dict) -> str | None:
    path = cache_path(url)
    if path.exists():
        return path.read_text(encoding="utf-8")
    wait = DELAY - (time.time() - state.get("last", 0))
    if wait > 0:
        time.sleep(wait)
    req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept-Language": "bg,en;q=0.5"})
    try:
        with urllib.request.urlopen(req, timeout=40) as r:
            body = r.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        print(f"  ! HTTP {e.code} {url}", flush=True)
        body = None
    except Exception as e:  # network hiccup: don't cache, skip
        print(f"  ! {type(e).__name__} {url}", flush=True)
        state["last"] = time.time()
        return None
    state["last"] = time.time()
    if body is not None:
        RAW.mkdir(parents=True, exist_ok=True)
        path.write_text(body, encoding="utf-8")
    return body


def discover(html: str, url: str) -> list[str]:
    found = []
    soup = BeautifulSoup(html, "lxml")
    for a in soup.find_all("a", href=True):
        h = a["href"]
        if h.startswith(("javascript:", "mailto:", "tel:", "#")):
            continue
        u = norm(h)
        if not internal(u):
            continue
        p = urllib.parse.urlparse(u)
        name = p.path.rsplit("/", 1)[-1] or "index.php"
        q = urllib.parse.parse_qs(p.query)
        if name == "index.php":
            if any(k in q for k in ("cat_id", "scat_id", "product_id", "page", "p")):
                found.append(u)
        elif name in INFO_PAGES:
            found.append(u)
    return found


def crawl() -> None:
    state: dict = {}
    seen: set[str] = set()
    queue: deque[str] = deque([BASE] + [BASE + n for n in INFO_PAGES])
    n = 0
    while queue:
        url = queue.popleft()
        if url in seen:
            continue
        seen.add(url)
        n += 1
        cached = cache_path(url).exists()
        print(f"[{n:>3}] {'cache' if cached else 'GET  '} {url} (queue {len(queue)})", flush=True)
        html = fetch(url, state)
        if not html:
            continue
        for u in discover(html, url):
            if u not in seen:
                # products last, listings first so the product set is known early
                (queue.append if "product_id" in u else queue.appendleft)(u)
    print(f"crawl done: {len(seen)} urls", flush=True)


# ----------------------------------------------------------------- parsing

def text_of(el) -> str:
    return re.sub(r"\s+", " ", el.get_text(" ", strip=True)).strip()


def money(s: str) -> float | None:
    m = re.search(r"(\d+(?:[.,]\d+)?)", s or "")
    if not m:
        return None
    v = float(m.group(1).replace(",", "."))
    return v if v > 0 else None


def section_of(soup):
    return soup.select_one("div.section")


def parse_listing(soup):
    sec = section_of(soup)
    title = text_of(sec.find("h2")) if sec and sec.find("h2") else ""
    subs = [
        {"name": text_of(a), "href": norm(a["href"])}
        for a in (sec.select("a.sub_category") if sec else [])
    ]
    products = []
    for a in (sec.select("a.product") if sec else []):
        m = re.search(r"product_id=(\d+)", a.get("href", ""))
        if not m:
            continue
        img = a.find("img")
        disc = a.select_one("div.discount")
        products.append({
            "sourceId": int(m.group(1)),
            "name": text_of(a.select_one(".title")) if a.select_one(".title") else "",
            "thumb": norm(img["src"]) if img and img.get("src") else None,
            "discountPercent": int(re.sub(r"\D", "", text_of(disc)) or 0) if disc else None,
            "price": money(text_of(a.select_one(".price"))) if a.select_one(".price") else None,
        })
    return title, subs, products


def parse_product(soup):
    sec = section_of(soup)
    h2 = sec.find("h2")
    name = text_of(h2)
    gallery = []
    for a in sec.find_all("a", href=re.compile(r"^upload/")):
        t = a.find("img")
        gallery.append({
            "image": norm(a["href"]),
            "thumb": norm(t["src"]) if t and t.get("src") else None,
            "alt": (t.get("alt") or "") if t else "",
        })
    sizes = []
    for tr in sec.select("table tr"):
        tds = tr.find_all("td")
        if len(tds) == 2 and "Размер" not in text_of(tds[0]):
            sizes.append({"size": text_of(tds[0]), "priceBgn": money(text_of(tds[1]))})
    desc_parts = []
    desc_html = []
    for p in sec.find_all("p", recursive=False):
        t = text_of(p)
        if t:
            desc_parts.append(t)
            desc_html.append(str(p))
    # description may live in other wrappers; fall back to everything before the table
    if not desc_parts:
        for el in sec.find_all(["p", "ul", "div"], recursive=False):
            if el.find("table") or el.find("select"):
                break
            t = text_of(el)
            if t:
                desc_parts.append(t)
                desc_html.append(str(el))
    return {
        "name": name,
        "gallery": gallery,
        "descriptionText": "\n\n".join(desc_parts),
        "descriptionHtml": "".join(desc_html),
        "variants": sizes,
    }


def specs_from_text(text: str) -> dict:
    """Pull 'Label - value' / 'Label: value' lines (height, warranty, ...) from descriptions."""
    specs = {}
    for line in re.split(r"[\n]|(?<=[.!])\s+(?=[А-ЯA-Z])", text):
        m = re.match(r"^\s*([А-Яа-яA-Za-z ]{3,30}?)\s*[-–:]\s*(.{1,120})$", line.strip())
        if m:
            label, val = m.group(1).strip().capitalize(), m.group(2).strip().rstrip(".")
            if label.lower() in ("височина на матрака", "височина", "гаранция", "размери", "цвят", "материал"):
                specs.setdefault(label, val)
    return specs


def parse_info_page(soup):
    sec = section_of(soup)
    h2 = sec.find("h2") if sec else None
    title = text_of(h2) if h2 else ""
    if h2:
        h2.extract()
    blocks = []
    for el in sec.find_all(["p", "h1", "h2", "h3", "h4", "ul", "ol", "table", "div"], recursive=False) if sec else []:
        t = text_of(el)
        if not t:
            continue
        kind = {"ul": "ul", "ol": "ol", "table": "table"}.get(el.name, "h" if el.name.startswith("h") else "p")
        item = {"type": kind, "text": t}
        if kind in ("ul", "ol"):
            item["items"] = [text_of(li) for li in el.find_all("li")]
        blocks.append(item)
    imgs = [norm(i["src"]) for i in (sec.find_all("img") if sec else []) if i.get("src")]
    return {
        "title": title,
        "html": "".join(str(c) for c in sec.contents).strip() if sec else "",
        "text": "\n\n".join(b["text"] for b in blocks),
        "blocks": blocks,
        "images": imgs,
    }


def build() -> None:
    pages_html = {}
    for f in RAW.glob("*.html"):
        pages_html[f] = f.read_text(encoding="utf-8")
    if not pages_html:
        sys.exit("no cached pages; run `crawl` first")

    # ---- map cache back to urls by re-deriving from a manifest-free scan
    by_url: dict[str, str] = {}
    for url in _all_known_urls():
        p = cache_path(url)
        if p.exists():
            by_url[url] = p.read_text(encoding="utf-8")

    home = BeautifulSoup(by_url[BASE], "lxml")
    site = {
        "title": text_of(home.title) if home.title else "",
        "metaDescription": (home.find("meta", attrs={"name": "description"}) or {}).get("content", ""),
        "keywords": [k.strip() for k in ((home.find("meta", attrs={"name": "keywords"}) or {}).get("content", "")).split(",") if k.strip()],
        "banner": text_of(home.select_one(".banner span")) if home.select_one(".banner span") else None,
        "navigation": [{"label": text_of(a), "href": norm(a["href"])} for a in home.select(".navmenu ul a")],
        "footer": [{"label": text_of(a), "href": norm(a["href"])} for a in home.select(".footer ul a")],
        "copyright": text_of(home.select_one(".footer .fr")) if home.select_one(".footer .fr") else None,
        "sideBlocks": [text_of(h) for h in home.select(".aside .delivery h3")],
        "sliderImages": [norm(i["src"]) for i in home.select("#slider img") if i.get("src")],
    }

    # ---- categories (top-level from the sidebar, subs from listing pages)
    categories = []
    used_slugs: set[str] = set()
    for i, a in enumerate(home.select(".aside ul.list-1 a")):
        sid = int(re.search(r"cat_id=(\d+)", a["href"]).group(1))
        name = text_of(a)
        slug = slugify(name)
        while slug in used_slugs:
            slug += f"-{sid}"
        used_slugs.add(slug)
        categories.append({"sourceId": sid, "slug": slug, "name": name, "order": i, "url": norm(a["href"]),
                           "subcategories": [], "productSourceIds": []})
    cat_by_id = {c["sourceId"]: c for c in categories}

    products: dict[int, dict] = {}
    listing_membership: dict[int, set[tuple[int, int | None]]] = {}
    for url, html in by_url.items():
        q = urllib.parse.parse_qs(urllib.parse.urlparse(url).query)
        if "cat_id" not in q:
            continue
        cid = int(q["cat_id"][0])
        scid = int(q["scat_id"][0]) if "scat_id" in q else None
        cat = cat_by_id.get(cid)
        if not cat:
            continue
        soup = BeautifulSoup(html, "lxml")
        title, subs, plist = parse_listing(soup)
        if scid is None:
            for s in subs:
                sm = re.search(r"scat_id=(\d+)", s["href"])
                if sm and not any(x["sourceId"] == int(sm.group(1)) for x in cat["subcategories"]):
                    cat["subcategories"].append({"sourceId": int(sm.group(1)), "name": s["name"],
                                                 "slug": slugify(s["name"]), "url": s["href"]})
        for p in plist:
            listing_membership.setdefault(p["sourceId"], set()).add((cid, scid))
            products.setdefault(p["sourceId"], {}).update({k: v for k, v in p.items() if v is not None})

    # home / promotions / actual listings: tag products too
    for url, html in by_url.items():
        name = urllib.parse.urlparse(url).path.rsplit("/", 1)[-1]
        if url == BASE or name in ("promotions.php", "actual.php"):
            _, _, plist = parse_listing(BeautifulSoup(html, "lxml"))
            tag = "new" if url == BASE else name.replace(".php", "")
            for p in plist:
                products.setdefault(p["sourceId"], {}).update({k: v for k, v in p.items() if v is not None})
                products[p["sourceId"]].setdefault("tags", []).append(tag)

    # ---- product detail pages
    out_products = []
    used_codes: set[str] = set()
    for pid in sorted(products, reverse=True):
        url = f"{BASE}index.php?product_id={pid}"
        html = by_url.get(url)
        base = products[pid]
        if not html:
            base["missingDetail"] = True
            detail = {"name": base.get("name", ""), "gallery": [], "descriptionText": "", "descriptionHtml": "", "variants": []}
        else:
            detail = parse_product(BeautifulSoup(html, "lxml"))
        name = detail["name"] or base.get("name", "")
        memberships = sorted(listing_membership.get(pid, set()), key=lambda t: (t[0], t[1] or 0))
        cats = []
        for cid, scid in memberships:
            c = cat_by_id[cid]
            if c["slug"] not in cats:
                cats.append(c["slug"])
            if pid not in c["productSourceIds"]:
                c["productSourceIds"].append(pid)
        sub_names = []
        for cid, scid in memberships:
            if scid:
                for s in cat_by_id[cid]["subcategories"]:
                    if s["sourceId"] == scid and s["name"] not in sub_names:
                        sub_names.append(s["name"])
        variants = detail["variants"]
        priced = [v["priceBgn"] for v in variants if v["priceBgn"]]
        main_bgn = min(priced) if priced else base.get("price")
        sizes = [v["size"] for v in variants]
        slug = f"{slugify(name)}-{pid}"
        code = f"SC-{pid}"
        used_codes.add(code)
        specs = specs_from_text(detail["descriptionText"])
        if sub_names:
            specs.setdefault("Марка", ", ".join(sub_names))
        disc = base.get("discountPercent")
        out_products.append({
            # --- Domora demo-catalog.json fields
            "id": slug,
            "category": cats[0] if cats else None,
            "name": name,
            "image": (detail["gallery"][0]["image"] if detail["gallery"] else base.get("thumb")),
            "price": round(main_bgn / BGN_PER_EUR, 2) if main_bgn else None,
            "old": (round(main_bgn / (1 - disc / 100) / BGN_PER_EUR, 2) if main_bgn and disc else None),
            "info": ("Размери: " + ", ".join(sizes[:3]) + (" …" if len(sizes) > 3 else "")) if sizes else "",
            "order": False,
            "sizes": sizes,
            "sizePrices": {v["size"]: round(v["priceBgn"] / BGN_PER_EUR, 2) for v in variants if v["priceBgn"]},
            "description": detail["descriptionText"],
            "specs": specs,
            "code": code,
            # --- extra fidelity / mapping info
            "categories": cats,
            "subcategories": sub_names,
            "gallery": detail["gallery"],
            "descriptionHtml": detail["descriptionHtml"],
            "discountPercent": disc,
            "variants": variants,
            "tags": sorted(set(base.get("tags", []))),
            "currencyNote": "Prices on the source site are in BGN (лв.) and every price is served as 0.00 лв.; EUR = BGN / 1.95583. null = no price published.",
            "source": {"id": pid, "url": url, "thumb": base.get("thumb"), "missingDetail": base.get("missingDetail", False)},
        })

    # ---- info pages
    pages = {}
    for name, key in INFO_PAGES.items():
        html = by_url.get(BASE + name)
        if html:
            info = parse_info_page(BeautifulSoup(html, "lxml"))
            info["source"] = BASE + name
            pages[key] = info

    shared = extract_shared(pages.get("stores", {}), home)

    # ---- seed-shaped dictionaries
    cat_dict = {c["slug"]: c["name"] for c in categories}
    first_img = {}
    for p in out_products:
        for slug in p["categories"]:
            if p["image"] and slug not in first_img:
                first_img[slug] = p["image"]

    result = {
        "meta": {
            "source": BASE,
            "scrapedAt": time.strftime("%Y-%m-%dT%H:%M:%S%z"),
            "scraper": "bin/dev/scrape-shopcity.py",
            "counts": {"categories": len(categories), "products": len(out_products), "pages": len(pages)},
            "notes": [
                "categories/products/categoryImages/categoryDescriptions follow database/seed/demo-catalog.json (image fields hold absolute source URLs instead of seed image names).",
                "Source prices are all 0.00 лв.; price/old/sizePrices are therefore empty. variants[].priceBgn keeps the raw value.",
                "Products can belong to several categories; `category` is the first, `categories` is the full list (Domora product_categories).",
            ],
        },
        "site": site,
        "shared": shared,
        "categories": cat_dict,
        "categoryDetails": categories,
        "categoryImages": first_img,
        "categoryDescriptions": {c["slug"]: ", ".join(s["name"] for s in c["subcategories"]) for c in categories},
        "products": out_products,
        "pages": pages,
    }
    OUT_DIR.mkdir(parents=True, exist_ok=True)
    OUT_JSON.write_text(json.dumps(result, ensure_ascii=False, indent=2), encoding="utf-8")
    print(f"wrote {OUT_JSON} ({OUT_JSON.stat().st_size // 1024} KiB): "
          f"{len(categories)} categories, {len(out_products)} products, {len(pages)} pages")


def extract_shared(contacts: dict, home) -> dict:
    text = contacts.get("text", "")
    shared = {"brandName": "Shop City", "brandTagline": None}
    m = re.search(r"[\w.+-]+@[\w-]+(?:\.[\w-]+)+", text)
    shared["email"] = m.group(0) if m else None
    phones = re.findall(r"(?:\+359|0)[\d\s/()-]{7,}\d", text)
    shared["phones"] = [re.sub(r"\s+", " ", p).strip() for p in phones]
    shared["phone"] = shared["phones"][0] if shared["phones"] else None
    m = re.search(r"(?:гр\.|ул\.|бул\.)[^\n]{5,120}", text)
    shared["address"] = m.group(0).strip() if m else None
    m = re.search(r"(?:Работно време|работим)[^\n]{0,160}", text, re.I)
    shared["hours"] = m.group(0).strip() if m else None
    m = re.search(r"„?ШОП СИТИ“?\s*ЕООД[^\n]{0,80}", text + " " + " ".join(b["text"] for b in contacts.get("blocks", [])))
    shared["company"] = m.group(0).strip() if m else "„ШОП СИТИ“ ЕООД"
    shared["contactsRaw"] = text
    return shared


_KNOWN: list[str] | None = None


def _all_known_urls() -> list[str]:
    """Re-run discovery over the cache to recover every crawled URL."""
    global _KNOWN
    if _KNOWN is not None:
        return _KNOWN
    seen: set[str] = set()
    queue = deque([BASE] + [BASE + n for n in INFO_PAGES])
    while queue:
        url = queue.popleft()
        if url in seen:
            continue
        seen.add(url)
        p = cache_path(url)
        if p.exists():
            for u in discover(p.read_text(encoding="utf-8"), url):
                if u not in seen:
                    queue.append(u)
    _KNOWN = sorted(seen)
    return _KNOWN


if __name__ == "__main__":
    cmd = sys.argv[1] if len(sys.argv) > 1 else "all"
    if cmd in ("crawl", "all"):
        crawl()
    if cmd in ("build", "all"):
        build()
