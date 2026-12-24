# Production seed: data from the old shopcity.bg

SQL migrations that load the old site's data into a database that already has the schema from `database/migrations/`. They use the same format as the schema migrations (statements split by `-- statement`). The `prod_` file names keep them apart from the schema files in `schema_migrations`.

| File | Loads |
|---|---|
| `prod_001_categories.sql` | 12 categories from the old sidebar. 8 of them have no products on the old site. |
| `prod_002_products.sql` | 14 products (all mattresses and toppers) and their category links. Slugs are `<transliterated-name>-<old id>`, codes are `SC-<old id>`. |
| `prod_003_variants.sql` | 221 size variants. Discount % comes from the old listing badges. |
| `prod_004_specs.sql` | Specs taken from the descriptions: brand, height, warranty. |
| `prod_005_content.sql` | Contact details (`shared.*`), page titles, the stores page text, home `featured` (old promotions) and `popular` (old "new products"), and the `legacy.shopcity` setting. |

## Running

    php bin/migrate.php                            # schema first
    php bin/migrate.php --dir=database/prod_seed   # then this data
    php bin/reindex-search.php

Running it again prints "Nothing to migrate".

## Before going live

- **Prices are 0.** Every price on the old site is published as 0.00 лв., so every variant has `regular_price_cents = 0`. Set the real prices in admin.
- **No images.** Image files can't be loaded with SQL: `images` rows need processed files under `public/uploads`. The old image URLs for every product are in the `legacy.shopcity` setting, under `productImages`.
- **Long page text.** Your about, delivery, payments, returns and terms templates have fixed text slots. The old pages' full text and HTML are in `legacy.shopcity` → `pages`, ready to copy in through the content editor. That includes the privacy policy, which on the old site is part of the about page.
- Brand subcategories (НАНИ, ТЕД, ISleep, …) became a `Марка` spec, because Domora categories are flat.
