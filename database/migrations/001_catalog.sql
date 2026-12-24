CREATE TABLE images (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  path          VARCHAR(120) NOT NULL,
  thumb_path    VARCHAR(120) NOT NULL,
  width         SMALLINT UNSIGNED NOT NULL,
  height        SMALLINT UNSIGNED NOT NULL,
  thumb_width   SMALLINT UNSIGNED NOT NULL,
  thumb_height  SMALLINT UNSIGNED NOT NULL,
  bytes         INT UNSIGNED NOT NULL,
  mime          VARCHAR(20) NOT NULL,
  is_cutout     TINYINT(1) NOT NULL DEFAULT 0,
  created_at    DATETIME NOT NULL,
  UNIQUE KEY uq_images_path (path)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
-- statement
CREATE TABLE categories (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug          VARCHAR(80)  NOT NULL,
  name          VARCHAR(100) NOT NULL,
  description   VARCHAR(1200) NOT NULL DEFAULT '',
  image_id      INT UNSIGNED NULL,
  image_alt     VARCHAR(250) NOT NULL DEFAULT '',
  sort_order    INT NOT NULL DEFAULT 0,
  archived_at   DATETIME NULL,
  created_at    DATETIME NOT NULL,
  updated_at    DATETIME NOT NULL,
  UNIQUE KEY uq_categories_slug (slug),
  KEY ix_categories_order (archived_at, sort_order),
  CONSTRAINT fk_categories_image FOREIGN KEY (image_id) REFERENCES images(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
-- statement
CREATE TABLE products (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug                VARCHAR(120) NOT NULL,
  code                VARCHAR(80)  NOT NULL,
  name                VARCHAR(220) NOT NULL,
  info                VARCHAR(500) NOT NULL DEFAULT '',
  description         TEXT NOT NULL,
  primary_category_id INT UNSIGNED NULL,
  type_code           ENUM('ty0','ty1','ty2','ty3') NULL,
  firmness_code       ENUM('fm0','fm1','fm2') NULL,
  height_code         ENUM('ht0','ht1','ht2') NULL,
  made_to_order       TINYINT(1) NOT NULL DEFAULT 0,
  delivery_text       VARCHAR(100) NOT NULL DEFAULT '',
  default_size        VARCHAR(30) NULL,
  sort_order          INT NOT NULL DEFAULT 0,
  search_text         TEXT NOT NULL,
  archived_at         DATETIME NULL,
  created_at          DATETIME NOT NULL,
  updated_at          DATETIME NOT NULL,
  UNIQUE KEY uq_products_slug (slug),
  UNIQUE KEY uq_products_code (code),
  KEY ix_products_active (archived_at, sort_order),
  KEY ix_products_primary (primary_category_id),
  CONSTRAINT fk_products_primary FOREIGN KEY (primary_category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
-- statement
CREATE TABLE product_categories (
  product_id   INT UNSIGNED NOT NULL,
  category_id  INT UNSIGNED NOT NULL,
  PRIMARY KEY (product_id, category_id),
  KEY ix_pc_category (category_id),
  CONSTRAINT fk_pc_product  FOREIGN KEY (product_id)  REFERENCES products(id)   ON DELETE CASCADE,
  CONSTRAINT fk_pc_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
-- statement
CREATE TABLE product_variants (
  id                  INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  product_id          INT UNSIGNED NOT NULL,
  size                VARCHAR(30) NULL,
  regular_price_cents INT UNSIGNED NOT NULL,
  discount_kind       ENUM('percent','amount') NULL,
  discount_value      INT UNSIGNED NOT NULL DEFAULT 0,
  discount_display    ENUM('percent','amount') NOT NULL DEFAULT 'percent',
  discount_start      DATE NULL,
  discount_end        DATE NULL,
  made_to_order       TINYINT(1) NOT NULL DEFAULT 0,
  sort_order          SMALLINT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_variant_size (product_id, size),
  CONSTRAINT fk_variant_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
-- statement
CREATE TABLE product_specs (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  label       VARCHAR(100) NOT NULL,
  value       VARCHAR(400) NOT NULL,
  sort_order  SMALLINT NOT NULL DEFAULT 0,
  UNIQUE KEY uq_spec_label (product_id, label),
  CONSTRAINT fk_spec_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
-- statement
CREATE TABLE product_images (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  product_id  INT UNSIGNED NOT NULL,
  image_id    INT UNSIGNED NOT NULL,
  role        ENUM('main','gallery') NOT NULL,
  alt         VARCHAR(250) NOT NULL DEFAULT '',
  sort_order  SMALLINT NOT NULL DEFAULT 0,
  KEY ix_pi_product (product_id, role, sort_order),
  CONSTRAINT fk_pi_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_pi_image   FOREIGN KEY (image_id)   REFERENCES images(id)   ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
