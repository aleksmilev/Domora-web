ALTER TABLE categories ADD COLUMN public_id INT UNSIGNED NULL AFTER id
-- statement
UPDATE categories t JOIN (SELECT id, ROW_NUMBER() OVER (ORDER BY RAND()) AS rn FROM categories) x ON x.id = t.id
  SET t.public_id = 100000000 + x.rn * 10000 + FLOOR(RAND() * 10000)
-- statement
ALTER TABLE categories
  MODIFY public_id INT UNSIGNED NOT NULL DEFAULT (100000000 + FLOOR(RAND() * 900000000)),
  ADD UNIQUE KEY uq_categories_public_id (public_id)
-- statement
ALTER TABLE products ADD COLUMN public_id INT UNSIGNED NULL AFTER id
-- statement
UPDATE products t JOIN (SELECT id, ROW_NUMBER() OVER (ORDER BY RAND()) AS rn FROM products) x ON x.id = t.id
  SET t.public_id = 100000000 + x.rn * 10000 + FLOOR(RAND() * 10000)
-- statement
ALTER TABLE products
  MODIFY public_id INT UNSIGNED NOT NULL DEFAULT (100000000 + FLOOR(RAND() * 900000000)),
  ADD UNIQUE KEY uq_products_public_id (public_id)
