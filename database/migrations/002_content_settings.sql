CREATE TABLE content_blocks (
  `key`       VARCHAR(160) NOT NULL PRIMARY KEY,
  value       TEXT NOT NULL,
  updated_at  DATETIME NOT NULL,
  updated_by  INT UNSIGNED NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
-- statement
CREATE TABLE content_images (
  `key`       VARCHAR(160) NOT NULL PRIMARY KEY,
  image_id    INT UNSIGNED NOT NULL,
  alt         VARCHAR(250) NOT NULL DEFAULT '',
  updated_at  DATETIME NOT NULL,
  updated_by  INT UNSIGNED NULL,
  CONSTRAINT fk_ci_image FOREIGN KEY (image_id) REFERENCES images(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
-- statement
CREATE TABLE settings (
  `key`       VARCHAR(80) NOT NULL PRIMARY KEY,
  value       LONGTEXT NOT NULL CHECK (JSON_VALID(value)),
  updated_at  DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_520_ci;
