-- Size variants. The old site publishes every price as 0.00 лв., so regular_price_cents is 0: set real prices in admin before going live. Discount % comes from the old listing badges.
-- Source: shopcity.bg (scraped 2026-12-24T20:38:02+0200). Generated; do not hand-edit row data.
INSERT INTO product_variants (product_id, size, regular_price_cents, discount_kind, discount_value, discount_display, discount_start, discount_end, made_to_order, sort_order)
SELECT id, '82/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '90/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '114/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '120/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '144/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '164/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '90/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '120/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '140/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '160/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '164/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '180/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '200/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-770'
UNION ALL
SELECT id, '60/120', 0, NULL, 0, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-769'
UNION ALL
SELECT id, '70/130', 0, NULL, 0, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-769'
UNION ALL
SELECT id, '70/140', 0, NULL, 0, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-769'
UNION ALL
SELECT id, '65/110', 0, NULL, 0, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-769'
UNION ALL
SELECT id, '82/190', 0, 'percent', 17, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '90/190', 0, 'percent', 17, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '114/190', 0, 'percent', 17, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '120/190', 0, 'percent', 17, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '144/190', 0, 'percent', 17, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '164/190', 0, 'percent', 17, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '90/200', 0, 'percent', 17, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '120/200', 0, 'percent', 17, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '140/200', 0, 'percent', 17, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '160/200', 0, 'percent', 17, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '164/200', 0, 'percent', 17, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '180/200', 0, 'percent', 17, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '200/200', 0, 'percent', 17, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-768'
UNION ALL
SELECT id, '82/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '90/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '114/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '120/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '144/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '164/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '90/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '120/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '140/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '160/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '164/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '180/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '200/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-766'
UNION ALL
SELECT id, '82/190', 0, 'percent', 10, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '90/190', 0, 'percent', 10, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '114/190', 0, 'percent', 10, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '120/190', 0, 'percent', 10, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '144/190', 0, 'percent', 10, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '164/190', 0, 'percent', 10, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '90/200', 0, 'percent', 10, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '120/200', 0, 'percent', 10, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '140/200', 0, 'percent', 10, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '160/200', 0, 'percent', 10, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '164/200', 0, 'percent', 10, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '180/200', 0, 'percent', 10, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '200/200', 0, 'percent', 10, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-765'
UNION ALL
SELECT id, '82/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '90/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '114/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '120/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '144/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '164/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '90/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '120/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '140/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '160/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '164/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '180/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '200/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-764'
UNION ALL
SELECT id, '82/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '90/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '114/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '120/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '144/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '164/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '90/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '120/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '140/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '160/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '164/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '180/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '200/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-761'
UNION ALL
SELECT id, '72/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '82/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '90/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '114/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '120/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '140/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '144/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '160/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '164/190', 0, 'percent', 5, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '82/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '90/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '100/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '120/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '140/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 13 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '144/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 14 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '160/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 15 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '164/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 16 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '180/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 17 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '200/200', 0, 'percent', 5, 'percent', NULL, NULL, 0, 18 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, 'кв.м', 0, 'percent', 5, 'percent', NULL, NULL, 0, 19 FROM products WHERE code = 'SC-459'
UNION ALL
SELECT id, '72/190', 6902, NULL, 0, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '82/190', 7516, NULL, 0, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '90/190', 8232, NULL, 0, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '114/190', 10481, NULL, 0, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '120/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '140/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '144/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '160/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '164/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '82/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '90/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '100/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '120/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '140/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 13 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '144/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 14 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '160/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 15 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '164/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 16 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '180/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 17 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '200/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 18 FROM products WHERE code = 'SC-455'
UNION ALL
SELECT id, '72/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '82/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '90/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '114/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '120/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '140/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '144/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '160/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '164/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '82/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '90/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '100/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '120/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '140/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 13 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '144/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 14 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '160/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 15 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '164/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 16 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '180/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 17 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '200/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 18 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, 'кв.м', 0, NULL, 0, 'percent', NULL, NULL, 0, 19 FROM products WHERE code = 'SC-454'
UNION ALL
SELECT id, '72/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '82/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '90/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '114/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '120/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '140/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '144/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '160/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '164/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '82/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '90/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '100/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '120/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '140/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 13 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '144/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 14 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '160/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 15 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '164/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 16 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '180/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 17 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '200/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 18 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, 'кв.м', 0, NULL, 0, 'percent', NULL, NULL, 0, 19 FROM products WHERE code = 'SC-453'
UNION ALL
SELECT id, '72/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '82/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '90/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '114/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '120/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '140/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '144/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '160/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '164/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '82/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '90/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '100/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '120/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '140/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 13 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '144/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 14 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '160/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 15 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '164/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 16 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '180/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 17 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '200/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 18 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, 'кв.м', 0, NULL, 0, 'percent', NULL, NULL, 0, 19 FROM products WHERE code = 'SC-452'
UNION ALL
SELECT id, '72/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '82/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '90/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '114/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '120/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '140/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '144/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '160/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '164/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '82/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '90/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '100/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '120/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '140/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 13 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '144/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 14 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '160/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 15 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '164/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 16 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '180/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 17 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '200/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 18 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, 'кв.м', 0, NULL, 0, 'percent', NULL, NULL, 0, 19 FROM products WHERE code = 'SC-451'
UNION ALL
SELECT id, '72/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 0 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '82/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 1 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '90/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 2 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '114/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 3 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '120/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 4 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '140/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 5 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '144/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 6 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '160/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 7 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '164/190', 0, NULL, 0, 'percent', NULL, NULL, 0, 8 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '82/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 9 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '90/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 10 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '100/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 11 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '120/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 12 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '140/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 13 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '144/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 14 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '160/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 15 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '164/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 16 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '180/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 17 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, '200/200', 0, NULL, 0, 'percent', NULL, NULL, 0, 18 FROM products WHERE code = 'SC-449'
UNION ALL
SELECT id, 'кв.м', 0, NULL, 0, 'percent', NULL, NULL, 0, 19 FROM products WHERE code = 'SC-449'
